"""Qualify advisory locks through the installed Runtime 2 filesystem package."""

import fcntl
import json
import os
from pathlib import Path
import selectors
import shutil
import subprocess
import sys

here = Path(__file__).resolve().parent
sdk, root = (Path(arg).resolve() for arg in sys.argv[1:])
root.mkdir()
app = root/'client'
app.mkdir()
for name in ('main.phs', 'relay.phs', 'module.json'):
    shutil.copyfile(here/name, app/name)

launcher = sdk/'scpp'
pin = subprocess.check_output(['php8.5', sdk/'publish_filesystem.php'], timeout=30).decode().strip()
package = sdk/'runtime_2/filesystem'/pin
interface = json.loads((package/'interface.json').read_bytes())
assert interface['records']['file_lock_handle'] == {'storage':'nullable-shared-owner-v3'}, interface
for name in ('filesystem_lock_try_default', 'filesystem_lock_try', 'filesystem_lock_wait'):
    assert interface['functions'][name]['parameters'][0] == {
        'name':'out', 'mode':'reference', 'type':'opaque<file_lock_handle>',
    }, interface
[digest] = interface['archives']
archive = package/(digest + '.a')
(sdk/'filesystem').rename(root/'detached-filesystem')
original, link = root/'original', root/'link'
link.symlink_to(original)
hook = root/'lock-trace.so'
subprocess.run(['clang','-std=c17','-Wall','-Wextra','-Werror','-shared','-fPIC',here/'interpose.c','-o',hook],
               check=True, timeout=30)

def build(flags):
    return Path(os.fsdecode(subprocess.check_output([launcher,'build',*flags,app],timeout=30).strip()))

for profile, flags in [('debug', ()), ('release', ('--release',))]:
    shutil.copyfile(here/'main.phs', app/'main.phs')
    run = subprocess.run([build(flags), original, link], capture_output=True, timeout=15)
    assert (run.returncode, run.stdout, run.stderr) == (0, b'verified', b''), run
    assert original.read_bytes() == b''
    manifest = json.loads((app/'.scpp'/profile/'compiler/generated/llvm-manifest.json').read_bytes())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))

    shutil.copyfile(here/'fault.phs', app/'main.phs')
    executable = build(flags)
    for mode in ('unlock', 'close', 'inherited', 'allocation', 'stat', 'acquire', 'pin-stat'):
        run = subprocess.run([executable,original,mode], capture_output=True, timeout=15,
                             env=os.environ | {'LD_PRELOAD':str(hook),'SCPP_TRACE_LOCK':mode})
        expected = (1, b'prior', b'allocation_failed\n') if mode == 'allocation' else (0, b'verified', b'')
        assert (run.returncode, run.stdout, run.stderr) == expected, run
        with original.open('rb') as handle:
            fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)

    shutil.copyfile(here/'wait.phs', app/'main.phs')
    executable = build(flags)
    with original.open('rb') as handle:
        fcntl.flock(handle, fcntl.LOCK_EX)
        with subprocess.Popen([executable,original], stdout=subprocess.PIPE, stderr=subprocess.PIPE) as process:
            try:
                with selectors.DefaultSelector() as selector:
                    selector.register(process.stdout, selectors.EVENT_READ)
                    assert selector.select(10)
                    assert process.stdout.readline() == b'waiting\n'
                    assert not selector.select(0.1) and process.poll() is None
                fcntl.flock(handle, fcntl.LOCK_UN)
                out, err = process.communicate(timeout=10)
                assert (process.returncode, out, err) == (0, b'verified', b''), (out, err)
            finally:
                if process.poll() is None:
                    process.kill()

print(f'Installed locks, transfer, rollback, inherited cleanup and blocking wait: {pin}, {digest}')
