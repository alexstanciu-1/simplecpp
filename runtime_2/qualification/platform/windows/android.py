"""Offline Windows host check for the packaged embedded Android ABI."""

from hashlib import sha256
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def check(sdk, packages, ndk, work, environment=None):
    work.mkdir()
    desktop = sdk / 'scpp.cmd'
    manager = [sdk / 'host-tools/manage-target.cmd', 'android']
    env = dict(os.environ if environment is None else environment)
    env['PATH'] = str(Path(env['SystemRoot']) / 'System32')
    env.pop('ANDROID_NDK_HOME', None)

    def run(*command, error=None, home=None):
        settings = env if home is None else dict(env, ANDROID_NDK_HOME=str(home))
        trial = subprocess.run(command, cwd=work, env=settings, capture_output=True, timeout=90)
        if error is not None:
            assert trial.returncode != 0 and error in trial.stderr, trial
        else:
            assert trial.returncode == 0 and not trial.stderr, trial
        return trial.stdout

    run(desktop, 'new', 'starter')
    program = Path(os.fsdecode(run(desktop, 'build', 'starter', '--release').strip()))
    pins = {file: digest(file) for file in [program, sdk / 'windows-install.json', sdk / 'host-tools/manifest.json',
                                           sdk / 'compiler/metadata/installed-target.json', sdk / 'runtime_2/module.json']}
    original = run(desktop, 'targets')
    assert original.startswith(b'windows-x86_64 ') and b'android-' not in original
    run(*manager, 'add', packages / 'baseline')
    baseline = run(desktop, 'targets')
    selection = sdk / 'targets/android/selection.json'
    first = selection.read_bytes()
    run(*manager, 'add', packages / 'baseline')
    assert selection.read_bytes() == first
    doctor = [desktop, 'doctor', '--target=android-arm64-api33']
    run(*doctor, error=b'Set ANDROID_NDK_HOME')
    (work / 'source.properties').write_text('Pkg.Revision = 26.0.0\n')
    run(*doctor, home=work, error=b'Set ANDROID_NDK_HOME')
    damaged = work / 'bad payload'
    shutil.copytree(packages / 'expanded', damaged)
    archive = 'libscpp_embedded_smoke_v1.a'
    broken = damaged / 'android-x86_64-api35' / archive
    content = broken.read_bytes()
    broken.write_bytes(content + b'stale')
    run(*manager, 'add', damaged, error=b'Android target file checksum mismatch')
    broken.write_bytes(content)
    receipt = json.loads((damaged / 'target.json').read_bytes())
    wrong = dict(receipt, compiler_sha256='0' * 64)
    (damaged / 'target.json').write_text(json.dumps(wrong))
    run(*manager, 'add', damaged, error=b'Incompatible Android target set or SDK compiler')
    receipt['targets']['android-x86_64-api35'] = receipt['targets']['android-x86_64-api33']
    (damaged / 'target.json').write_text(json.dumps(receipt))
    run(*manager, 'add', damaged, error=b'Incompatible Android publication')
    assert selection.read_bytes() == first
    run(*manager, 'add', packages / 'expanded')
    expanded = run(desktop, 'targets')
    assert baseline.startswith(original) and expanded.startswith(baseline)
    assert baseline.count(b'android-') == 2 and b'api35' not in baseline and expanded.count(b'android-') == 3
    tools = ndk / 'toolchains/llvm/prebuilt/windows-x86_64/bin'
    exports = {}
    for target, triple in (('android-arm64-api33', 'aarch64-unknown-linux-android33'),
                           ('android-x86_64-api33', 'x86_64-unknown-linux-android33'),
                           ('android-x86_64-api35', 'x86_64-unknown-linux-android35')):
        option = '--target=' + target
        expected = f'{target} {triple}'.encode()
        assert expected in expanded and expected in run(desktop, 'doctor', option, home=ndk)
        run(desktop, 'run', 'starter', option, error=b'Embedded Android targets use manage-target android export')
        out = work / target
        run(*manager, 'export', target, out)
        run(*manager, 'export', target, out, error=b'new export directory')
        for name in ('manifest.json', archive, 'embedded_smoke.h'):
            assert digest(out / name) == digest(packages / 'expanded' / target / name)
        assert digest(out / 'host.c') == digest(packages / 'expanded/host.c')
        so = out / 'libscpp_mobile_smoke.so'
        run(tools / 'clang.exe', '--target=' + triple, '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC',
            '-fvisibility=hidden', '-shared', out / 'host.c', out / archive, '-Wl,--no-undefined',
            '-Wl,--exclude-libs,ALL', '-Wl,-Map,' + str(out / 'link.map'), '-o', so)
        assert archive + '(' in (out / 'link.map').read_text()
        elf = run(tools / 'llvm-readelf.exe', '--file-header', '--dynamic', '--dyn-syms', '--wide', so)
        machine = b'AArch64' if target.startswith('android-arm64') else b'X86-64'
        assert re.search(rb'Machine:.*' + machine, elf) and not re.search(rb'NEEDED.*\+\+', elf)
        assert re.search(rb'Java_dev_simplecpp_smoke_ScppMobileSmokeActivity_nativeObserve\r?$', elf, re.M)
        exports[so] = digest(so)
        print(target, exports[so], flush=True)
    assert run(desktop, 'run', 'starter', '--release', '--', option) == b'Hello, world!\n'
    run(*manager, 'rollback')
    assert run(desktop, 'targets') == baseline
    run(*manager, 'export', 'android-x86_64-api35', 'absent', error=b'Expected an installed Android target')
    assert not (work / 'absent').exists()
    run(*manager, 'remove')
    assert run(desktop, 'targets') == original and list(selection.parent.iterdir()) == [selection]
    run(*doctor, home=ndk, error=b'Expected an installed Android SDK target')
    run(desktop, 'doctor')
    assert run(desktop, 'run', 'starter', '--release') == b'Hello, world!\n'
    assert all(digest(file) == pin for file, pin in (pins | exports).items())
    print('Android package lifecycle preserved native Windows and exported JNI libraries')


def trial(root, ndk):
    """Publish and exercise both target sets inside a disposable guest.py rehearsal."""
    from link_inputs import trial_environment, verified_trial

    inputs, _, manifest = verified_trial(root)
    sdk = inputs / 'SDK'
    packages = root / 'packages'
    env = trial_environment(inputs, root)
    publisher = Path(__file__).resolve().parents[3] / 'platform/tools/android_package.py'
    print(manifest['profile'], 'publishing offline Android targets with packaged PHP', flush=True)
    subprocess.run([sys.executable, '-B', '-X', 'utf8', publisher, ndk, sdk, packages],
                   env=dict(env, SCPP_PHP_EXECUTABLE=str(sdk / 'host-tools/bin/php.exe')),
                   cwd=root, check=True)
    check(sdk, packages, ndk, root / 'jni', env)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    if sys.argv[1:2] == ['--trial']:
        trial(*(Path(arg).resolve(strict=True) for arg in sys.argv[2:]))
    else:
        check(*(Path(arg).resolve() for arg in sys.argv[1:]))
