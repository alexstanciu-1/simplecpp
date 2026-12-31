"""Replay Windows static libcurl lifecycle and detached file transfer without networking."""

from hashlib import sha256
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

from process import CASES, run


SERVICE = 'curl-lifecycle-companion'
BODY = b'capture\0binary\0with heap payload across detached sources'
IMPORTS = {b'kernel32.dll', b'ws2_32.dll', b'normaliz.dll', b'crypt32.dll',
           b'secur32.dll', b'bcrypt.dll', b'iphlpapi.dll'}


def check(sdk, work, receipt):
    php = [Path(shutil.which('php.exe')), '-n']
    engine = work / 'engine'
    engine.mkdir()
    data = json.loads(receipt.read_bytes())
    for key in ['archive', 'notice']:
        name = data[key]['path']
        assert name == Path(name).name
        shutil.copyfile(receipt.parent / name, engine / name)
    shutil.copytree(receipt.parent / 'curl', engine / 'curl')
    shutil.copyfile(receipt, engine / 'input.json')
    publish = [*php, sdk / 'publish_curl.php', '--activate', f'--curl-input={engine / "input.json"}']
    run(publish, work)
    pkg = sdk / 'runtime_2/curl'
    manifest = pkg / 'module.json'
    original = manifest.read_bytes()
    generation = pkg / json.loads(original)['publication']
    meta = json.loads((generation / 'interface.json').read_bytes())
    pin = data['archive']['sha256']
    assert len(meta['archives']) == 2 and meta['archives'][-1] == pin
    assert sha256((generation / (pin + '.a')).read_bytes()).hexdigest() == pin
    assert sha256((generation / 'LICENSE.curl.txt').read_bytes()).hexdigest() == data['notice']['sha256']
    assert json.loads((generation / 'curl-notice.json').read_bytes()) == {
        'format': 'runtime-2-curl-notice-v1', 'origin': data['origin'],
        'archive_sha256': pin, 'notice_sha256': data['notice']['sha256'],
    }
    with (engine / 'curl/curlver.h').open('ab') as header:
        header.write(b'\n')
    rejected = subprocess.run(publish, cwd=work, capture_output=True, timeout=60)
    assert rejected.returncode and b'curlver.h does not match' in rejected.stderr, rejected
    assert manifest.read_bytes() == original
    print('Static curl receipt, archive and header rollback passed', flush=True)
    (work / 'body').write_bytes(BODY)
    (work / 'empty').touch()
    # libcurl returns drive URLs as file://C:/... even when given file:///C:/...
    urls = [(work / name).as_uri().replace('file:///', 'file://', 1) for name in ['body', 'absent', 'empty']]
    for name in ['lifecycle', 'transfer', 'control']:
        app = work / name
        app.mkdir()
        if name == 'control':
            (app / 'main.phs').write_text('echo "ambient";')
            (app / 'module.json').write_text(json.dumps({'name': 'control', 'sources': ['main.phs']}))
        else:
            fixture = CASES / 'curl' if name == 'lifecycle' else CASES / 'curl/transfer'
            for file in ['main.phs', 'module.json']:
                shutil.copyfile(fixture / file, app / file)
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        for name in ['lifecycle', 'transfer', 'control']:
            app = work / name
            exe = Path(os.fsdecode(run([*php, sdk / 'scpp', 'build', *flags, app], work)))
            imports = run(['llvm-readobj', '--coff-imports', exe], work)
            dlls = set(re.findall(rb'\bName: (\S+)', imports.lower(), re.IGNORECASE))
            manifest = app / '.scpp' / profile / 'compiler/generated/llvm-manifest.json'
            plan = json.loads(manifest.read_bytes())
            assert not plan.get('runtime_curl_library')
            assert (SERVICE in plan.get('runtime_import_services', [])) == (name != 'control')
            assert sum(Path(p).stem == pin for p in plan['link_inputs']) == int(name != 'control')
            if name == 'control':
                assert dlls == {b'kernel32.dll'}, dlls
                run([exe], work, b'ambient')
            else:
                assert dlls == IMPORTS, dlls
                if name == 'lifecycle':
                    run([exe, 'witness'], work, b'curl text option contains NUL|invalid or closed curl handle|verified')
                else:
                    output = run([exe, *urls], work)
                    assert output.startswith(b'0|' + BODY + b'|') and output.endswith(b'|detached|rollback'), output
            print(profile, name, 'passed', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 3:
        raise SystemExit('Use Windows Python with an isolated staged SDK and a pinned libcurl receipt')
    with tempfile.TemporaryDirectory(prefix='scpp curl ') as root:
        check(Path(sys.argv[1]).resolve(), Path(root), Path(sys.argv[2]).resolve())
