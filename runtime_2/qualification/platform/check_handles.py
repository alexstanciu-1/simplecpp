"""Reject wrong descriptor ownership before replacing the installed filesystem archive."""
from pathlib import Path
import subprocess
import sys


def check(sdk, php):
    catalog = sdk / 'runtime_2/module.json'
    previous = catalog.read_bytes()
    source = sdk / 'filesystem'
    cases = [
        ('pin', 'filesystem_pin_host_close($this->descriptor);', '', 'Missing'),
        ('pin', 'filesystem_pin_host_close($this->descriptor);', 'filesystem_pin_host_close($this->descriptor); ' * 2, 'Duplicate'),
        ('pin', 'private int $descriptor', 'public int $descriptor', 'acquire'),
        ('pin', 'private int $descriptor = -1;', 'private int $descriptor = 0;', 'acquire'),
        ('pin', '$this->descriptor = filesystem_pin_host_open', '$copy = filesystem_pin_host_open', 'acquire'),
        ('pin', 'filesystem_pin_host_read($this->descriptor,', 'filesystem_pin_host_read(0,', 'borrow'),
        ('pin', 'filesystem_pin_host_close($this->descriptor)', 'filesystem_pin_host_close(1)', 'drop'),
        ('lock', 'filesystem_lock_host_apply($this->descriptor,', 'filesystem_lock_host_apply($this->process,', 'borrow'),
        ('lock', 'filesystem_lock_host_close($this->descriptor)', 'filesystem_lock_host_close($this->process)', 'close'),
        ('lock', 'filesystem_pin_host_close($this->descriptor)', 'filesystem_lock_host_close($this->descriptor)', 'close'),
    ]
    for unit, before, after, effect in cases:
        path = source / (unit + '.phs')
        original = path.read_bytes()
        if original.count(before.encode()) != 1:
            raise RuntimeError(f'Obsolete test case for {before}')
        try:
            path.write_bytes(original.replace(before.encode(), after.encode()))
            result = subprocess.run([php, sdk / 'publish_filesystem.php'], capture_output=True, timeout=30)
            message = (effect + ' native SDK handle operation in owner method' if effect in ('Duplicate', 'Missing')
                       else 'Expected the private SDK handle owner for native ' + effect)
            if result.returncode == 0 or message.encode() not in result.stderr or catalog.read_bytes() != previous:
                raise RuntimeError((before, after, result))
        finally:
            path.write_bytes(original)
    subprocess.run([php, sdk / 'publish_filesystem.php'], check=True, timeout=30)
    if catalog.read_bytes() != previous:
        raise RuntimeError('Restoring the original provider changed the published catalog')
    print(f'{len(cases)} invalid SDK handle bindings rejected, catalog preserved and provider restored')


if __name__ == '__main__':
    check(Path(sys.argv[1]).resolve(), sys.argv[2] if len(sys.argv) > 2 else 'php')
