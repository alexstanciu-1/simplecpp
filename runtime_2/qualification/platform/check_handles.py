"""Reject wrong descriptor ownership before replacing the installed archive."""
from pathlib import Path
import subprocess
import sys


def check(sdk, php, streams=False):
    catalog = sdk / 'runtime_2/module.json'
    previous = catalog.read_bytes()
    module = 'io' if streams else 'filesystem'
    source = sdk / module
    cases = [
        ('stream', 'private int $token = 0;', 'private int $token = -1;', 'acquire'),
        ('stream', 'private int $token = 0;', 'public int $token = 0;', 'acquire'),
        ('stream', '$this->token = io_host_stream_open', '$raw = io_host_stream_open', 'acquire'),
        ('stream', 'io_host_stream_read($this->token,', 'io_host_stream_read(1,', 'borrow'),
        ('stream', 'io_host_stream_getc($this->token)', 'io_host_stream_getc($remaining)', 'borrow'),
        ('stream', 'io_host_stream_close($this->token)', 'io_host_stream_close(0)', 'close'),
        ('stream', 'io_host_stream_flush($this->token)', 'io_host_stream_close($this->token)', 'close'),
        ('standard', '$this->token = io_host_stdin()', '$raw = io_host_stdin()', 'attach'),
        ('standard', 'io_host_stdout()', 'io_host_stderr()', 'attach'),
        ('standard', '$this->token = io_host_stderr();', '$this->token = 1;', 'Missing'),
    ] if streams else [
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
            result = subprocess.run([php, sdk / f'publish_{module}.php'], capture_output=True, timeout=30)
            message = (effect + ' native SDK handle operation in owner method' if effect in ('Duplicate', 'Missing')
                       else 'Expected the private SDK handle owner for native ' + effect)
            if result.returncode == 0 or message.encode() not in result.stderr or catalog.read_bytes() != previous:
                raise RuntimeError((before, after, result))
        finally:
            path.write_bytes(original)
    subprocess.run([php, sdk / f'publish_{module}.php'], check=True, timeout=30)
    if catalog.read_bytes() != previous:
        raise RuntimeError('Restoring the original provider changed the published catalog')
    print(f'{len(cases)} invalid SDK handle bindings rejected, catalog preserved and provider restored ({module})')


if __name__ == '__main__':
    check(Path(sys.argv[1]).resolve(), sys.argv[2] if len(sys.argv) > 2 else 'php', streams='--streams' in sys.argv[3:])
