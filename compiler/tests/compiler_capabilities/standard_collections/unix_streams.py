"""Unix-only IO gate using streams.py's SDK layout. Local file sockets only.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/unix_streams.py WORK --sanitize
"""
from pathlib import Path
import subprocess
import sys
import tempfile

from fields import clients
from run import ENV

SOURCE = r'''
if (io_unix_listening(io_unix_listen("local.sock\0suffix"))) { return 1; }
$server unix_listener = io_unix_listen("local.sock");
if (!io_unix_listening($server)) { return 2; }
if (io_unix_connected(io_unix_accept($server, 0.0))) { return 3; }
$client unix_connection = io_unix_connect("local.sock");
if (!io_unix_connected($client)) { return 4; }
$peer = io_unix_accept($server, 1.0);
if (!io_unix_connected($peer)) { return 5; }
io_unix_set_timeout($peer, 2);
io_unix_set_timeout($client, 2);
io_unix_write_all($client, "first\nsecond\0line\n");
$first string = io_unix_read_line($peer, 100);
$next string = io_unix_read_line($peer, 4);
$last string = io_unix_read_line($peer, 100);
if ($first !== "first\n" || $next !== "sec" || $last !== "ond\0line\n") { return 6; }
io_unix_write_all($peer, "reply\n");
$reply string = io_unix_read_line($client, 100);
if ($reply !== "reply\n") { return 7; }
$alias=$peer;
io_unix_close_connection($peer);
if (io_unix_connected($alias) || isset(io_unix_read_line($client, 100))) { return 8; }
io_unix_close_connection($client);
$copy=$server;
io_unix_close_listener($copy);
if (io_unix_listening($server) || io_unix_connected(io_unix_connect("local.sock"))) { return 9; }
$fresh = io_unix_listen("local.sock");
if (!io_unix_listening($fresh)) { return 10; }
return 0;
'''


def verify(program):
    # Bound waits, isolate the relative path, check listener unlink on final release.
    result = subprocess.run([program], cwd=program.parent, capture_output=True, env=ENV, timeout=10)
    assert (result.returncode, result.stdout, result.stderr) == (0, b'', b''), result
    assert not (program.parent/'local.sock').exists()


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='unix-', dir=work))
    print('Unix trial', trial, flush=True)
    for client, sanitized in clients(work, trial):
        client.build('gated', '$h=io_unix_listen("local.sock");', error='runtime-io')
        client.build('gated', '$conn unix_connection;', error='runtime-io')
        out, _, paths = client.build('unix', SOURCE, modules=('io',))
        verify(out/'bin/program')
        if sanitized:
            verify(client.instrument(out, paths, sanitized))
        _, report, _ = client.build('unix', SOURCE, modules=('io',))
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        print(client.name, 'local Unix stream IO and activation checks passed', flush=True)


if __name__ == '__main__':
    main()
