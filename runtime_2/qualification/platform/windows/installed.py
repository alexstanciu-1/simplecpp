"""Check an ordinary installed Windows SDK, including relocation and rejection of changed inputs."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time

from process import CASES, run


def reject(stage, sdk, manifest, php):
    work = sdk.parent
    installer = [*php, stage / 'install_windows.php']
    destination = work / 'rejected'
    before = (sdk / 'windows-install.json').read_bytes()

    def failure(reason, *args, dest=destination):
        result = subprocess.run([*installer, dest, *args], cwd=work, capture_output=True, timeout=15)
        assert result.returncode == 1 and reason in result.stderr, result
        assert not destination.exists() and not list(work.glob('.scpp-*'))
        assert (sdk / 'windows-install.json').read_bytes() == before

    failure(b'Expected a new SDK directory', dest=sdk)
    failure(b'WebView provider selection', *([] if manifest else ['--wide-input=absent']))
    if manifest:
        bad = work / 'bad'
        bad.mkdir()
        data = json.loads(manifest.read_bytes())
        for role in data['inputs']:
            shutil.copytree(manifest.parent / role, bad / role)
        shutil.copyfile(manifest, bad / 'wide.json')
        option = f'--wide-input={bad / "wide.json"}'
        receipt = bad / 'fcgi/input.json'
        original = receipt.read_bytes()
        receipt.write_bytes(original + b' ')
        failure(b'input mismatch for input.json', option)
        receipt.write_bytes(original)
        notice = bad / 'fcgi' / json.loads(original)['notice']['path']
        notice.write_bytes(b'changed')
        failure(b'input mismatch for ' + notice.name.encode(), option)
        print('Rejected changed receipt and notice without partial publication')
    print('Rejected existing SDK and wrong WebView provider selection')


def core(sdk, work, php):
    app = work / 'core'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'name': 'core', 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': ['filesystem', 'json']}}}))
    (app / 'main.phs').write_text(r'''$decoded mixed = json_decode_mixed('{"symbol":"A B"}');
$data = http_build_query($decoded) . "\0" . json_encode($decoded);
$written int = fs_put("sample.bin", $data);
$read string = fs_get("sample.bin");
if ($read !== $data || !fs_remove("sample.bin") || !fs_is_windows()) return 1;
echo $read;''')
    for flags in ([], ['--release']):
        exe = Path(os.fsdecode(run([*php, sdk / 'scpp', 'build', app, *flags], work)))
        run([exe], work, b'symbol=A+B\0{"symbol":"A B"}')
        assert not (work / 'sample.bin').exists()
        assert not (exe.parent / 'libmariadb.dll').exists()
    print('Core JSON, query, binary filesystem and cleanup verified in both modes')


def check(stage, installed, manifest):
    work = installed.parent
    sdk = work / 'relocated SDK'
    installed.rename(sdk)
    receipt = json.loads((sdk / 'windows-install.json').read_bytes())
    assert receipt['format'] == 'runtime-2-windows-install-v1' and receipt['target'] == 'windows-x86_64'
    assert not (stage / 'compiler/generated').exists()
    assert not list(work.glob('.scpp-*'))
    php = [shutil.which('php.exe'), '-n']
    reject(stage, sdk, manifest, php)
    run([*php, sdk / 'scpp', 'doctor', '--target=windows-x86_64'], work)
    if manifest:
        assert receipt['profile'] == 'wide' and receipt['webview_provider'] == 'webview2'
        assert receipt['manifest_sha256'] == sha256(manifest.read_bytes()).hexdigest()
        assert receipt['inputs'] == json.loads(manifest.read_bytes())['inputs']
        profile = work / 'browser profile'
        os.environ['WEBVIEW2_USER_DATA_FOLDER'] = str(profile)
        os.environ['WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS'] = '--disable-background-networking --no-first-run'
        try:
            subprocess.run([sys.executable, '-B', CASES / 'wide_selection/check.py', sdk, work / 'clients'], cwd=work, check=True, timeout=240)
        finally:
            for _ in range(50):
                if not profile.exists():
                    break
                try:
                    shutil.rmtree(profile)
                except OSError:
                    time.sleep(.1)
    else:
        assert receipt['profile'] == 'core' and receipt['webview_provider'] is None
        assert not receipt['inputs'] and receipt['manifest_sha256'] is None
        core(sdk, work, php)
        print(run([sys.executable, '-B', CASES / 'platform/check_webview.py', sdk], work).decode())


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    check(Path(sys.argv[1]), Path(sys.argv[2]), Path(sys.argv[3].removeprefix('--wide-input=')) if len(sys.argv) > 3 else None)
