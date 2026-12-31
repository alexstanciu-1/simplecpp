"""Qualify file pins through the normal installed filesystem module."""

import json
import os
from pathlib import Path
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

pin = subprocess.check_output(['php8.5', sdk/'publish_filesystem.php'], timeout=30).decode().strip()
package = sdk/'runtime_2/filesystem'/pin
interface = json.loads((package/'interface.json').read_bytes())
assert interface['records']['file_pin_handle'] == {'storage':'nullable-shared-owner-v3'}, interface
assert interface['functions']['filesystem_pin_open']['result'] == 'result<file_pin_handle>', interface
[digest] = interface['archives']
archive = package/(digest + '.a')
(sdk/'filesystem').rename(root/'detached-filesystem')
original, renamed, link, fifo = (root/name for name in ('original', 'renamed', 'link', 'fifo'))
link.symlink_to(renamed)
os.mkfifo(fifo)

for profile, flags in [('debug', ()), ('release', ('--release',))]:
    original.write_bytes(b'A\0B\n'+b'x'*40000)
    run = subprocess.run([sdk/'scpp', 'run', *flags, app, '--', original, renamed, link, fifo],
                         capture_output=True, timeout=30)
    assert (run.returncode, run.stdout, run.stderr) == (0, b'verified', b''), run
    manifest = json.loads((app/'.scpp'/profile/'compiler/generated/llvm-manifest.json').read_bytes())
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), manifest
(app/'main.phs').write_text('''
$args=cli_arguments();
$path string=$args[1];
$pin file_pin_handle=fs_pin_open($path);
$alias=$pin;
$destination string="prior";
take($destination,$error,$ok)=fs_pin_read($alias);
if ($ok || $destination !== "prior" || !fs_pin_present($pin)) { return 1; }
try { throw $error; }
catch (SystemException $failure) {
    if ($failure->domain !== SystemErrorDomain::Posix || $failure->native_code !== 5
        || $failure->status !== SystemStatus::IoError || !str_contains($failure->get_message(), "pin read: ")) { return 2; }
}
echo "verified";
''')
hook = root/'pin-probe.so'
subprocess.run(['clang','-std=c17','-Wall','-Wextra','-Werror','-shared','-fPIC',here/'interpose.c','-o',hook],
               check=True, timeout=30)
original.write_bytes(b'AB')
for flags in [(), ('--release',)]:
    executable = Path(os.fsdecode(subprocess.check_output([sdk/'scpp','build',*flags,app],timeout=30).strip()))
    run = subprocess.run([executable,original], capture_output=True, timeout=30,
                         env=os.environ | {'LD_PRELOAD':str(hook),'SCPP_TRACE_PIN':str(original)})
    assert (run.returncode, run.stdout, run.stderr) == (0, b'verified', b''), run
print(f'Installed file pin identity, binary read, ownership and failure: {pin}, {digest}')
