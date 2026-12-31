"""Reject wrong descriptor ownership before replacing the installed archive."""
from pathlib import Path
import argparse
import subprocess


def check(sdk, php, module):
    catalog = sdk / 'runtime_2/module.json'
    previous = catalog.read_bytes()
    publisher = [php, sdk / f'publish_{module}.php']
    if module == 'process':
        publisher = [php, sdk / 'publish_process_peak_rss.php', '--activate']
    source = sdk / module
    streams = [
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
    ]
    filesystem = [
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
    pipes = [
        ('shell', 'private int $token = 0;', 'private int $token = -1;', 'acquire'),
        ('shell', 'private int $token = 0;', 'public int $token = 0;', 'acquire'),
        ('shell', r'$this->token = \process_pipe_open', r'$copy = \process_pipe_open', 'acquire'),
        ('shell', 'process_pipe_read($this->token)', 'process_pipe_read(0)', 'borrow'),
        ('shell', 'process_pipe_failed($this->token)', 'process_pipe_close($this->token)', 'close'),
        ('shell', 'process_pipe_close($this->token)', 'process_pipe_close(1)', 'close'),
        ('shell', r'$ok = \process_pipe_close($this->token);', '$ok = true;', 'Missing'),
    ]
    cases = {'io': streams, 'filesystem': filesystem, 'process': pipes}[module]
    selection = sdk / 'runtime_2' / module / 'module.json'
    original_selection = selection.read_bytes()
    for unit, before, after, effect in cases:
        path = source / (unit + '.phs')
        original = path.read_bytes()
        if original.count(before.encode()) != 1:
            raise RuntimeError(f'Obsolete test case for {before}')
        try:
            path.write_bytes(original.replace(before.encode(), after.encode()))
            result = subprocess.run(publisher, capture_output=True, timeout=30)
            message = (effect + ' native SDK handle operation in owner method' if effect in ('Duplicate', 'Missing')
                       else 'Expected the private SDK handle owner for native ' + effect)
            if (result.returncode == 0 or message.encode() not in result.stderr
                    or catalog.read_bytes() != previous or selection.read_bytes() != original_selection):
                raise RuntimeError((before, after, result))
        finally:
            path.write_bytes(original)
    subprocess.run(publisher, check=True, timeout=30)
    if catalog.read_bytes() != previous or selection.read_bytes() != original_selection:
        raise RuntimeError('Restoring the original provider changed the published catalog')
    print(f'{len(cases)} invalid SDK handle bindings rejected, catalog preserved and provider restored ({module})')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('php', nargs='?', default='php')
    provider = parser.add_mutually_exclusive_group()
    provider.add_argument('--streams', action='store_const', const='io', dest='module')
    provider.add_argument('--pipes', action='store_const', const='process', dest='module')
    args = parser.parse_args()
    check(args.sdk.resolve(), args.php, args.module or 'filesystem')
