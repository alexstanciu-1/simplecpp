"""Build pinned static libcurl using Schannel in an isolated VS x64 prompt."""

from hashlib import sha256
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile


RELEASE = 'curl-8.24.0'
URL = f'https://github.com/curl/curl/releases/download/curl-8_24_0/{RELEASE}.tar.xz'
SOURCE_SHA256 = 'fc2186817a3966cc99567da5d7284bcd5ed0538d654a634f666ebeeeebe4b174'


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def build(archive, work):
    if digest(archive) != SOURCE_SHA256:
        raise ValueError(f'Expected the pinned source from {URL}')
    work.mkdir()
    with tarfile.open(archive) as source:
        source.extractall(work, filter='data')
    build = work / 'build'
    flags = ['-G', 'Ninja', '-DCMAKE_BUILD_TYPE=Release', '-DCMAKE_C_COMPILER=clang-cl',
             '-DCMAKE_C_FLAGS=/clang:-march=x86-64-v2', '-DCURL_STATIC_CRT=ON',
             '-DBUILD_SHARED_LIBS=OFF', '-DBUILD_STATIC_LIBS=ON', '-DBUILD_CURL_EXE=OFF',
             '-DBUILD_TESTING=OFF', '-DBUILD_LIBCURL_DOCS=OFF', '-DENABLE_CURL_MANUAL=OFF',
             '-DCURL_USE_SCHANNEL=ON', '-DCURL_USE_OPENSSL=OFF', '-DCURL_DISABLE_LDAP=ON',
             '-DCURL_USE_LIBPSL=OFF', '-DCURL_USE_LIBSSH2=OFF', '-DUSE_NGHTTP2=OFF',
             '-DUSE_LIBIDN2=OFF', '-DUSE_WIN32_IDN=ON', '-DCURL_ZLIB=OFF',
             '-DCURL_BROTLI=OFF', '-DCURL_ZSTD=OFF']
    subprocess.run(['cmake', '-S', work / RELEASE, '-B', build, *flags], check=True)
    subprocess.run(['cmake', '--build', build, '--target', 'libcurl_static', '--parallel', '4'], check=True)
    output = work / 'input'
    output.mkdir()
    library, = (build / 'lib').rglob('*.lib')
    version = subprocess.check_output(['clang-cl', '--version'], text=True).splitlines()[0]
    receipt = {'origin': f'{URL} sha256={SOURCE_SHA256} {version} x86-64-v2 /MT Schannel',
               'source': {'url': URL, 'sha256': SOURCE_SHA256}, 'cmake': flags, 'headers': {}}
    for key, file in [('archive', library), ('notice', work / RELEASE / 'COPYING')]:
        shutil.copyfile(file, output / file.name)
        receipt[key] = {'path': file.name, 'sha256': digest(file)}
    headers = output / 'curl'
    headers.mkdir()
    for header in sorted((work / RELEASE / 'include/curl').glob('*.h')):
        shutil.copyfile(header, headers / header.name)
        receipt['headers'][header.name] = digest(header)
    (output / 'input.json').write_text(json.dumps(receipt, indent=2) + '\n')
    print(json.dumps(receipt))


if __name__ == '__main__':
    if sys.platform != 'win32' or len(sys.argv) != 3:
        raise SystemExit(f'Use native Windows Python with {URL} and a new scratch directory')
    build(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
