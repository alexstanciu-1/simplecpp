"""Qualify a relocatable Connector/C application using only a missing local named pipe."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import uuid

from process import CASES, run


DLL = 'libmariadb.dll'
SOURCE = r'''$args = cli_arguments();
$db = new mysqli(".", "", "", "", 0, $args[1]);
if ($db->connect_errno === 0 || $db->connect_error === "" || $db->error !== $db->connect_error) { return 1; }
$db->close();
$bad = new mysqli("host\0hidden", "", "", "", 0, "");
if ($bad->connect_errno !== 1 || $bad->connect_error !== "invalid connection arguments") { return 2; }
$checked = db_connect(".", "", "", "", 65536, $args[1]);
if (is_success($checked) || $checked->error()->get_message() !== "invalid connection arguments") { return 3; }
echo "offline|checked";'''


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def check(sdk, work, receipt):
    php = [Path(shutil.which('php.exe')), '-n']
    scpp = [*php, sdk / 'scpp']
    data = json.loads(receipt.read_bytes())
    run([*php, sdk / 'publish_mysqli.php', '--activate', f'--mariadb-input={receipt}'], work)
    pkg = sdk / 'runtime_2/mysqli'
    generation = pkg / json.loads((pkg / 'module.json').read_bytes())['publication']
    archive = data['archive']['sha256']
    dll = generation / DLL
    pin = data['dll']['sha256']
    assert digest(dll) == pin and digest(generation / (archive + '.a')) == archive
    assert digest(generation / 'LICENSE.mariadb.txt') == data['notice']['sha256']
    assert json.loads((generation / 'mariadb-notice.json').read_bytes()) == {
        'format': 'runtime-2-mariadb-notice-v1', 'origin': data['origin'],
        'archive_sha256': archive, 'notice_sha256': data['notice']['sha256'],
    }
    assert json.loads((generation / 'runtime-dlls.json').read_bytes()) == {
        'format': 'runtime-2-dlls-v1', 'archive_sha256': archive, 'files': [{'name': DLL, 'sha256': pin}],
    }
    app = work / 'database'
    app.mkdir()
    shutil.copyfile(CASES / 'mysqli/module.json', app / 'module.json')
    (app / 'main.phs').write_text(SOURCE)
    control = work / 'control'
    control.mkdir()
    (control / 'main.phs').write_text('echo "ambient";')
    (control / 'module.json').write_text(json.dumps({'name': 'control', 'sources': ['main.phs']}))
    pipe = 'scpp-absent-' + uuid.uuid4().hex
    products = []
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        build = [*scpp, 'build', *flags, app]
        exe = Path(os.fsdecode(run(build, work)))
        sidecar = exe.parent / DLL
        assert exe.name == 'program.exe' and digest(sidecar) == pin
        products.extend([exe, sidecar])
        assert Path(os.fsdecode(run(build, work))) == exe
        run([exe, pipe], work, b'offline|checked')
        original = dll.read_bytes()
        try:
            dll.write_bytes(original + b'changed')
            rejected = subprocess.run(build, cwd=work, capture_output=True, timeout=60)
            assert rejected.returncode and b'Invalid Windows runtime DLL' in rejected.stderr, rejected
            run([exe, pipe], work, b'offline|checked')
        finally:
            dll.write_bytes(original)
        assert Path(os.fsdecode(run(build, work))) == exe
        isolated = work / ('moved ' + profile)
        shutil.copytree(exe.parent, isolated)
        env = dict(os.environ, PATH=str(Path(os.environ['SystemRoot']) / 'System32'))
        result = subprocess.run([isolated / exe.name, pipe], cwd=isolated, env=env, capture_output=True, timeout=15)
        assert (result.returncode, result.stdout, result.stderr) == (0, b'offline|checked', b''), result
        plain = Path(os.fsdecode(run([*scpp, 'build', *flags, control], work)))
        assert not (plain.parent / DLL).exists() and b'libmariadb' not in run(['llvm-readobj', '--coff-imports', plain], work).lower()
        run([plain], work, b'ambient')
        print(profile, 'Connector/C diagnostics, reuse, corruption, relocation and control passed', flush=True)
    run([*scpp, 'clean', app], work)
    assert not any(file.exists() for file in products)
    print('Both executable sets cleaned', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 3:
        raise SystemExit('Use Windows Python with an isolated staged SDK and a pinned Connector/C receipt')
    with tempfile.TemporaryDirectory(prefix='scpp mariadb ') as root:
        check(Path(sys.argv[1]).resolve(), Path(root), Path(sys.argv[2]).resolve())
