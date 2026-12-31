"""Publish and link each Android smoke library on its actual desktop build host."""
import hashlib
import json
import os
from pathlib import Path
import platform
import subprocess
import sys

HERE = Path(__file__).resolve().parent


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(ndk, output):
    host = {'Darwin': 'darwin', 'Windows': 'windows', 'Linux': 'linux'}[platform.system()]
    tools = ndk / 'toolchains/llvm/prebuilt' / (host + '-x86_64') / 'bin'
    suffix = '.exe' if host == 'windows' else ''
    clang = tools / ('clang' + suffix)
    ar = tools / ('llvm-ar' + suffix)
    readelf = tools / ('llvm-readelf' + suffix)
    subprocess.run([clang, '--version'], check=True)
    output.mkdir()
    for arch, api, machine in [('arm64', 33, 'AArch64'), ('x86_64', 33, 'X86-64'), ('x86_64', 35, 'X86-64')]:
        target = f'android-{arch}-api{api}'
        sdk = output / target
        subprocess.run([sys.executable, '-B', HERE.parent / 'publish.py', target, sdk], check=True,
                       env=dict(os.environ, SCPP_MOBILE_CLANG=str(clang), SCPP_MOBILE_AR=str(ar)))
        manifest = json.loads((sdk / 'manifest.json').read_bytes())
        archive = sdk / 'libscpp_embedded_smoke_v1.a'
        if manifest['target'] != target or manifest['sha256'] != digest(archive):
            raise SystemExit('Mismatched Android archive')
        library = sdk / 'libscpp_mobile_smoke.so'
        subprocess.run([clang, '--target=' + manifest['triple'], '-std=c17', '-Wall', '-Wextra', '-Werror',
                        '-fPIC', '-fvisibility=hidden', '-shared', '-I', sdk, HERE / 'app/host.c', archive,
                        '-Wl,--no-undefined', '-Wl,--exclude-libs,ALL', '-Wl,-Map,host.map', '-o', library],
                       cwd=sdk, check=True)
        if archive.name + '(' not in (sdk / 'host.map').read_text(encoding='utf-8'):
            raise SystemExit('The app did not consume the embedded archive')
        elf = subprocess.check_output([readelf, '--file-header', '--dynamic', '--dyn-syms', '--wide', library], text=True)
        (sdk / 'elf.txt').write_text(elf)
        if (not any('Machine:' in line and machine in line for line in elf.splitlines())
                or 'Java_dev_simplecpp_smoke_ScppMobileSmokeActivity_nativeObserve' not in elf
                or any('NEEDED' in line and '++' in line for line in elf.splitlines())):
            raise SystemExit('Unexpected Android host ABI')
        receipt = dict(host=host, revision=os.environ.get('GITHUB_SHA'), target=target,
                       archive_sha256=digest(archive), library_sha256=digest(library))
        (sdk / 'linked.json').write_text(json.dumps(receipt, indent=2))
        print(json.dumps(receipt), flush=True)


if __name__ == '__main__':
    build(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
