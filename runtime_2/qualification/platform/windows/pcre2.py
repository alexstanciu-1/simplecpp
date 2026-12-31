"""Build the pinned PCRE2-8 archive in a private directory from a VS x64 prompt."""

from hashlib import sha256
import json
from pathlib import Path
import shutil
import subprocess
import sys
import zipfile


RELEASE = 'pcre2-10.50'
URL = f'https://github.com/PCRE2Project/pcre2/releases/download/{RELEASE}/{RELEASE}.zip'
SOURCE_SHA256 = '01d18a10d51559709ba14d2a295c87aa51092b35bfa2be797f038aa545718815'


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def build(archive, work):
    if digest(archive) != SOURCE_SHA256:
        raise ValueError(f'Expected the pinned source from {URL}')
    work.mkdir()
    with zipfile.ZipFile(archive) as source:
        source.extractall(work)
    build = work / 'build'
    flags = ['-G', 'Ninja', '-DCMAKE_BUILD_TYPE=Release', '-DCMAKE_C_COMPILER=clang-cl',
             '-DCMAKE_C_FLAGS=/clang:-march=x86-64-v2', '-DCMAKE_MSVC_RUNTIME_LIBRARY=MultiThreaded',
             '-DBUILD_SHARED_LIBS=OFF', '-DBUILD_STATIC_LIBS=ON', '-DPCRE2_SUPPORT_JIT=ON',
             '-DPCRE2_BUILD_TESTS=OFF', '-DPCRE2_BUILD_PCRE2GREP=OFF']
    subprocess.run(['cmake', '-S', work / RELEASE, '-B', build, *flags], check=True)
    subprocess.run(['cmake', '--build', build, '--target', 'pcre2-8-static', '--parallel', '4'], check=True)
    output = work / 'input'
    output.mkdir()
    library, = build.rglob('pcre2-8-static.lib')
    version = subprocess.check_output(['clang-cl', '--version'], text=True).splitlines()[0]
    receipt = {'origin': f'{URL} sha256={SOURCE_SHA256} {version} x86-64-v2 /MT JIT',
               'source': {'url': URL, 'sha256': SOURCE_SHA256}, 'cmake': flags}
    for key, file in [('archive', library), ('header', build / 'interface/pcre2.h'), ('notice', work / RELEASE / 'LICENCE.md')]:
        shutil.copyfile(file, output / file.name)
        receipt[key] = {'path': file.name, 'sha256': digest(file)}
    (output / 'input.json').write_text(json.dumps(receipt, indent=2) + '\n')
    print(json.dumps(receipt))


if __name__ == '__main__':
    if sys.platform != 'win32' or len(sys.argv) != 3:
        raise SystemExit(f'Use native Windows Python with {URL} and a new scratch directory')
    build(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
