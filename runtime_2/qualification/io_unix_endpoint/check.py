"""Qualify installed Unix endpoint ownership and binary line transport."""

import json
import os
from pathlib import Path
import selectors
import shutil
import stat
import subprocess
import sys

here = Path(__file__).resolve().parent
sdk, root = (Path(arg).resolve() for arg in sys.argv[1:])
root.mkdir()
app = root/'client'
app.mkdir()
for name in ('main.phs', 'listener.phs', 'module.json'):
    shutil.copyfile(here/name, app/name)
main = app/'main.phs'
smoke = main.read_text()
launcher = sdk/'scpp'
pin = subprocess.check_output(['php8.5', sdk/'publish_io.php'], timeout=30).decode().strip()
package = sdk/'runtime_2/io'/pin
interface = json.loads((package/'interface.json').read_bytes())
assert interface['records']['unix_listener']['storage'] == 'nullable-shared-owner-v3', interface
assert interface['records']['unix_connection']['storage'] == 'nullable-shared-owner-v3', interface
assert interface['functions']['endpoint_read_line']['result'] == 'nullable<string>', interface
[digest] = interface['archives']
archive = package/(digest+'.a')
(sdk/'io').rename(root/'detached-io')
hook = root/'unix-probe.so'
subprocess.run(['clang','-std=c17','-Wall','-Wextra','-Werror','-shared','-fPIC',here/'interpose.c','-o',hook],
               check=True, timeout=30)


def build(flags):
    seen = subprocess.run([launcher,'build',*flags,app], capture_output=True, timeout=30)
    assert (seen.returncode, seen.stderr) == (0, b''), seen
    return Path(os.fsdecode(seen.stdout.strip()))

for profile, flags in [('debug', ()), ('release', ('--release',))]:
    main.write_text(smoke)
    path = root/(profile+'.sock')
    assert len(os.fsencode(path)) < 108
    executable = build(flags)
    for extra_env in ({}, {'LD_PRELOAD':str(hook)}):
        seen = subprocess.run([executable,path], capture_output=True, timeout=15, env=os.environ | extra_env)
        assert (seen.returncode, seen.stdout, seen.stderr) == (0, b'verified', b''), seen
        assert not path.exists()
    manifest = json.loads((app/'.scpp'/profile/'compiler/generated/llvm-manifest.json').read_bytes())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))

    main.write_text('''
$args=cli_arguments();
$listener=io_unix_listen($args[1]);
if (!io_unix_listening($listener)) { return 1; }
echo "ready\\n";
if (!fflush(io_stdout())) { return 2; }
$ignored string = fgets(io_stdin());
io_unix_close_listener($listener);
echo "closed";
''')
    renamed = root/(profile+'.moved')
    with subprocess.Popen([build(flags),path], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                          stderr=subprocess.PIPE) as process:
        try:
            with selectors.DefaultSelector() as selector:
                selector.register(process.stdout, selectors.EVENT_READ)
                assert selector.select(10)
                assert process.stdout.readline() == b'ready\n'
            mode = path.lstat().st_mode
            assert stat.S_ISSOCK(mode) and stat.S_IMODE(mode) == 0o600
            path.rename(renamed)
            path.write_bytes(b'replacement')
            out, err = process.communicate(b'go\n', timeout=10)
            assert (process.returncode, out, err) == (0, b'closed', b''), (out, err)
        finally:
            if process.poll() is None:
                process.kill()
    assert stat.S_ISSOCK(renamed.lstat().st_mode) and path.read_bytes() == b'replacement'
    path.unlink()
    renamed.unlink()

    for operation, diagnostic in (
        ('io_unix_set_timeout($closed,1);', b'Invalid Unix stream timeout\n'),
        ('io_unix_write_all($closed,"");', b'Cannot write service message\n'),
    ):
        main.write_text('''
$closed = io_unix_connect("");
try { OPERATION }
catch (Exception $error) { return 2; }
finally { echo "finally"; }
'''.replace('OPERATION', operation))
        seen = subprocess.run([build(flags)], capture_output=True, timeout=10)
        assert (seen.returncode, seen.stdout, seen.stderr) == (1, b'finally', diagnostic), seen

print(f'Installed Unix endpoints, binary line delivery, cleanup and diagnostics passed: {pin}, {digest}')
