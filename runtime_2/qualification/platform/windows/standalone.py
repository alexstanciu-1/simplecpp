"""Build disposable, application-only deployment fixtures using a private Windows SDK."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import sys
import tempfile

from mariadb_client import SOURCE as CONNECTOR
from process import CASES, run


CORE = r'''$decoded mixed = json_decode_mixed('{"symbol":"A B"}');
$data = http_build_query($decoded) . "\0" . json_encode($decoded);
$written int = fs_put("sample.bin", $data);
$read string = fs_get("sample.bin");
if ($read !== $data || !fs_remove("sample.bin") || !fs_is_windows()) return 10;
echo $read;
'''
OBSERVE = r'''
async function wait_for_observer(): int {
    $tries = 0;
    while ($tries < 500) {
        if (fs_exists("resume")) return 0;
        await async_sleep_ms(10);
        $tries += 1;
    }
    return 12;
}
$signal int = fs_put("ready", "ok");
if ($signal !== 2) return 11;
return async_wait(wait_for_observer());
'''
SELECTION = CASES / 'wide_selection'


def prepare(sdk, dest):
    if dest.exists() or dest.is_relative_to(sdk):
        raise ValueError('Expected a new application trial outside the SDK')
    pack = json.loads((sdk / 'host-tools/manifest.json').read_bytes())
    profile = pack['profile']
    if pack['target'] != 'windows-x86_64' or profile not in ('core', 'wide'):
        raise ValueError('Expected a Windows desktop package')
    module = json.loads((SELECTION / 'module.json').read_bytes())
    source = CORE
    if profile == 'wide':
        source += CONNECTOR + '\n' + (SELECTION / 'main.phs').read_text()
        dll_pin = json.loads((sdk / 'windows-inputs/mariadb.json').read_bytes())['dll']['sha256']
    else:
        module['dependencies']['runtime']['modules'] = ['filesystem', 'json']
    with tempfile.TemporaryDirectory(dir=dest.parent) as scratch:
        work = Path(scratch)
        app = work / 'source'
        app.mkdir()
        (app / 'module.json').write_text(json.dumps(module))
        (app / 'main.phs').write_text(source + OBSERVE)
        trial = work / 'trial'
        trial.mkdir()
        pins = {}
        for mode, flags in [('debug', []), ('release', ['--release'])]:
            exe = Path(os.fsdecode(run([sdk / 'scpp.cmd', 'build', app, *flags], work)))
            folder = trial / mode
            folder.mkdir()
            shutil.copyfile(exe, folder / 'program.exe')
            if profile == 'wide':
                dll = folder / 'libmariadb.dll'
                shutil.copyfile(exe.parent / dll.name, dll)
                if sha256(dll.read_bytes()).hexdigest() != dll_pin:
                    raise ValueError('Wrong application-local Connector/C')
            pins[mode] = {p.name: sha256(p.read_bytes()).hexdigest() for p in folder.iterdir()}
        (trial / 'trial.json').write_text(json.dumps({'profile': profile, 'files': pins}, indent=2))
        shutil.copyfile(Path(__file__).with_suffix('.ps1'), trial / 'standalone.ps1')
        trial.rename(dest)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 3:
        raise SystemExit('Usage: python -B standalone.py PACK NEW_TRIAL (native Windows)')
    prepare(*(Path(arg).resolve() for arg in sys.argv[1:]))
