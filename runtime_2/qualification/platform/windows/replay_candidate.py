"""Orchestrate the private x64 Windows replay from WSL with the frozen source export."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[3]
TOOLS = ROOT / 'runtime_2/platform/windows/tools'
sys.path.insert(0, str(TOOLS))
from inventory import check, digest, read
from guest import frozen_libraries


def check_frozen_trial():
    """Reject changed library bytes even when no replay was requested."""
    with tempfile.TemporaryDirectory() as name:
        work = Path(name)
        sdk = work / 'pack'
        (sdk / 'host-tools').mkdir(parents=True)
        (sdk / 'targets').mkdir()
        (sdk / 'targets/.lock').touch()
        files = read(HERE / 'guest-pins.json')['files']
        external = dict(msvc_x64=list(files['vc']), windows_sdk_x64=['libucrt.lib', 'kernel32.lib', 'uuid.lib'])
        for group in external.values():
            for library in group:
                (work / library).write_bytes(b'changed')
        manifest = dict(format='scpp-windows-host-tools-v1', target='windows-x86_64',
                        profile='core', private=True, external=external)
        (sdk / 'host-tools/manifest.json').write_text(json.dumps(manifest))
        trial = work / 'trial'
        result = subprocess.run([sys.executable, '-B', HERE / 'guest.py', sdk, work, work, work, trial, '--frozen'],
                                capture_output=True, timeout=30)
        if not result.returncode or b'Unexpected frozen vc library' not in result.stderr or trial.exists():
            raise RuntimeError('Expected frozen trial rejection before publication', result)


def native(notices):
    from bundle import installed_tools
    from selection import WIDE
    if not __debug__ or not sys.flags.utf8_mode:
        raise RuntimeError('Expected native Python with UTF-8 and assertions')
    inputs = read(TOOLS / 'inputs.json')
    check_frozen_trial()
    tools = installed_tools(notices)
    if tools.keys() != inputs['sha256'].keys():
        raise ValueError('Unexpected host tool set')
    for name, file in tools.items():
        check(file, inputs['sha256'][name])
    for name, record in inputs['wide_notices'].items():
        check(notices / name, record['sha256'])
    for name in ('llvm-readobj.exe', 'powershell.exe'):
        if not shutil.which(name):
            raise FileNotFoundError(name)
    shell = shutil.which('powershell.exe')
    subprocess.run([shell, '-NoProfile', '-NonInteractive', '-Command',
                    "$ErrorActionPreference = 'Stop'; foreach ($file in 'standalone.ps1','clean_consumer.ps1','host_loader.ps1') "
                    "{ [void][scriptblock]::Create((Get-Content -Raw -LiteralPath $file)) }"],
                   cwd=HERE, check=True)
    os.chdir(ROOT)
    tests = ROOT / 'compiler/tests'
    sys.path[:0] = [str(tests / 'compiler_capabilities/standard_collections'), str(tests)]
    import independent_modules
    labels = [f'{module}.{case}' for module, case, *_ in independent_modules.cases()]
    if len(labels) != 28 or len(set(labels)) != 28 or {s.split('.')[0] for s in labels} != WIDE:
        raise ValueError('Unexpected Windows independent case set')
    print(json.dumps(dict(labels=labels, temp=tempfile.gettempdir(), php=str(tools['php.exe']),
                          shell=shell, windows=sys.getwindowsversion().build)))


def win(path):
    return subprocess.check_output(['wslpath', '-w', path.resolve()], text=True).strip()


def linux(path):
    return Path(subprocess.check_output(['wslpath', '-u', path], text=True).strip())


def private_inputs(wide, upstream):
    check(wide, digest(HERE / 'wide-pins.json'))
    for role, pin in read(wide)['inputs'].items():
        folder = wide.parent / role
        check(folder / 'input.json', pin)
        data = read(folder / 'input.json')
        for key in ('archive', 'notice', 'header', 'dll', 'attribution'):
            if key in data:
                check(folder / data[key]['path'], data[key]['sha256'])
        for name, header in data.get('headers', {}).items():
            check(folder / role / name, header)
        if 'source' in data:
            check(upstream / data['source']['url'].split('/')[-1], data['source']['sha256'])
        else:
            from hashlib import sha512
            if not data['origin'].endswith('sha512=' + sha512((upstream / 'webview2.nupkg').read_bytes()).hexdigest()):
                raise ValueError('Changed WebView2 package')
    for name, record in read(TOOLS / 'inputs.json')['distributions'].items():
        check(upstream / ('llvm.exe' if name == 'llvm' else name + '.zip'), record['sha256'])


def jni_hashes(trial):
    targets = ('android-arm64-api33', 'android-x86_64-api33', 'android-x86_64-api35')
    return {target: digest(trial / 'jni' / target / 'libscpp_mobile_smoke.so') for target in targets}


def replay(args):
    for name in ('wslpath', 'mariadb-install-db', 'mariadbd', 'mariadb-admin', 'openssl', '7z'):
        if not shutil.which(name):
            raise FileNotFoundError(name)
    if not __debug__:
        raise RuntimeError('Expected WSL Python with assertions')
    if args.ndk and not args.smoke:
        tools = args.ndk / 'toolchains/llvm/prebuilt/windows-x86_64/bin'
        for path in (args.ndk / 'source.properties', tools / 'clang.exe', tools / 'llvm-ar.exe', tools / 'llvm-readelf.exe'):
            if not path.is_file():
                raise FileNotFoundError(f'Expected an extracted Windows Android NDK at {args.ndk}, missing {path.name}')
    private_inputs(args.wide, args.upstream)
    directories = (args.vc, args.kit / 'ucrt/x64', args.kit / 'um/x64')
    for profile in ('core', 'wide'):
        frozen_libraries(profile, *directories)
    python = [args.python, '-B', '-X', 'utf8']
    host = json.loads(subprocess.check_output([*python, win(Path(__file__)), win(args.notices)]))
    print('Windows build', host['windows'], 'verified host pins and', len(host['labels']), 'independent cases')
    print('Wide manifest SHA-256', digest(args.wide))
    with tempfile.TemporaryDirectory(prefix='mp8-', dir=linux(host['temp'])) as name:
        root = Path(name)
        core_jni = None
        for profile in ('core', 'wide'):
            wide = profile == 'wide'
            print('Staging', profile)
            stage = ROOT / profile
            flags = ['--with-webview-provider'] if wide else []
            subprocess.run(['bash', ROOT / 'runtime_2/stage.sh', stage, '--target=windows-x86_64', *flags], check=True)
            descriptor = read(stage / 'compiler/metadata/installed-target.json')
            if descriptor['webview_provider'] != ('webview2' if wide else None):
                raise ValueError('Unexpected WebView provider')
            work = root / profile
            work.mkdir()
            if len(win(work / 'release/fcgi/service.sock').encode()) >= 108:
                raise ValueError('Use a shorter Windows temporary path for the AF_UNIX fixture')
            # Keep source export and installed artifacts on their respective filesystems.
            archive = shutil.make_archive(str(stage), 'tar', stage)
            subprocess.run([*python, '-c', 'import shutil,sys;shutil.unpack_archive(sys.argv[1], sys.argv[2])',
                            win(Path(archive)), win(work / 'stage')], cwd=work, check=True)
            subprocess.run([linux(host['php']), '-n', '-l', 'stage/install_windows.php'], cwd=work, check=True)
            if args.smoke:
                continue

            def test(script, *argv):
                subprocess.run([*python, win(HERE / script), *argv], cwd=work, check=True)

            option = ['--wide-input=' + win(args.wide)] if wide else []
            subprocess.run([linux(host['php']), '-n', 'stage/install_windows.php', 'installed', *option],
                           cwd=work, check=True)
            test('host_pack.py', 'installed', win(args.notices))
            sdk = work / 'retired'
            print(profile, 'manifest SHA-256', digest(sdk / 'host-tools/manifest.json'))
            subprocess.run([sys.executable, '-B', HERE / 'provenance.py', sdk, '--upstream', args.upstream], check=True)
            test('guest.py', win(sdk), *map(win, directories), 'guest', '--frozen', '--replay')
            test('link_inputs.py', 'guest')
            test('concurrency.py', 'guest')
            if args.ndk:
                test('android.py', '--trial', 'guest', win(args.ndk))
                hashes = jni_hashes(work / 'guest')
                if wide:
                    if hashes != core_jni:
                        raise ValueError(f'Android JNI libraries differ between Core and Wide: {core_jni} vs {hashes}')
                    print('Core and Wide JNI SHA-256 matched', hashes)
                else:
                    core_jni = hashes
            if wide:
                test('provider_isolation.py', win(sdk))
                for mode, flags in [('debug', []), ('release', ['--release'])]:
                    print('Independent labels and service clients', mode)
                    test('parity.py', win(sdk), mode, *host['labels'], 'webview.attach', 'curl', 'fcgi', *flags)
                    subprocess.run([sys.executable, '-B', HERE / 'live_database.py', args.python,
                                    sdk, work / ('db-' + mode), *flags], check=True)
            test('standalone.py', win(sdk), win(root / (profile + ' trial')))
            shutil.rmtree(work)
        if not args.smoke:
            for profile in ('core', 'wide'):
                subprocess.run([linux(host['shell']), '-NoProfile', '-NonInteractive', '-Command',
                                "& ([scriptblock]::Create([IO.File]::ReadAllText((Join-Path $pwd 'standalone.ps1')))) -TrialRoot $pwd"],
                               cwd=root / (profile + ' trial'), check=True)
    print('PASS Windows MP-08 orchestration smoke' if args.smoke else 'PASS Windows MP-08 private native replay')


if __name__ == '__main__':
    if sys.platform == 'win32':
        native(Path(sys.argv[1]))
    else:
        parser = argparse.ArgumentParser(description=__doc__)
        for option in ('python', 'wide', 'notices', 'upstream', 'vc', 'kit'):
            parser.add_argument('--' + option, type=lambda s: Path(s).resolve(strict=True), required=True)
        parser.add_argument('--ndk', type=Path, help='Extracted Windows Android NDK r27c for the full replay')
        parser.add_argument('--smoke', action='store_true')
        replay(parser.parse_args())
