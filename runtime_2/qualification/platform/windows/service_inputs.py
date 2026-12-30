"""Build the pinned FastCGI protocol archive or Connector/C DLL in a private VS x64 prompt."""

from hashlib import sha256
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile
import zipfile


FCGI = 'fcgi-2.4.11'
MARIA = 'mariadb-connector-c-3.4.11-src'
RELEASES = {
    'fcgi': (f'https://github.com/FastCGI-Archives/fcgi2/releases/download/2.4.11/{FCGI}.tar.gz',
             '645352e1831d59e89fae3a7b08122e3c99c2caa49a81732f12bfa600b52ff154'),
    'mariadb': (f'https://archive.mariadb.org/connector-c-3.4.11/{MARIA}.zip',
                '1584f90dce93fa74030d262ed5e2394afa78daa2e456c85fb02e622ec9ce5b88'),
}


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def fcgi(source, work):
    with tarfile.open(source) as archive:
        archive.extractall(work, filter='data')
    src = work / FCGI
    inc = src / 'include'
    shutil.copyfile(inc / 'fcgi_config_x86.h', inc / 'fcgi_config.h')
    flags = ['--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2', '-std=c17',
             '-O2', '-DDLLAPI=', '-D_CRT_SECURE_NO_WARNINGS', '-D_CRT_NONSTDC_NO_WARNINGS']
    obj = work / 'fcgiapp.obj'
    lib = work / 'fcgiapp.lib'
    subprocess.run(['clang', *flags, '-I', inc, '-c', src / 'libfcgi/fcgiapp.c', '-o', obj], check=True)
    subprocess.run(['llvm-ar', 'rcs', lib, obj], check=True)
    return flags, {'archive': lib, 'notice': src / 'LICENSE.md'}, [inc / 'fcgiapp.h']


def mariadb(source, work):
    with zipfile.ZipFile(source) as archive:
        archive.extractall(work)
    src = work / MARIA
    build = work / 'build'
    flags = ['-G', 'Ninja', '-DCMAKE_BUILD_TYPE=Release', '-DCMAKE_C_COMPILER=clang-cl',
             '-DCMAKE_CXX_COMPILER=clang-cl', '-DCMAKE_C_FLAGS=/clang:-march=x86-64-v2',
             '-DCMAKE_MSVC_RUNTIME_LIBRARY=MultiThreaded', '-DCMAKE_POLICY_VERSION_MINIMUM=3.5',
             '-DWITH_UNIT_TESTS=OFF', '-DWITH_CURL=OFF', '-DWITH_SSL=SCHANNEL',
             '-DWITH_MSI=OFF', '-DWITH_SIGNCODE=OFF', '-DWITH_EXTERNAL_ZLIB=OFF']
    subprocess.run(['cmake', '-S', src, '-B', build, *flags], check=True)
    subprocess.run(['cmake', '--build', build, '--target', 'libmariadb', '--parallel', '4'], check=True)
    dll, = build.rglob('libmariadb.dll')
    lib, = build.rglob('libmariadb.lib')
    headers = [src / 'include' / name for name in ['mysql.h', 'mariadb_com.h', 'mariadb_stmt.h',
               'ma_pvio.h', 'ma_tls.h', 'ma_list.h', 'errmsg.h', 'mariadb_dyncol.h',
               'mariadb_ctype.h', 'mariadb_rpl.h', 'mysqld_error.h']]
    headers.append(build / 'include/mariadb_version.h')
    return flags, {'archive': lib, 'dll': dll, 'notice': src / 'COPYING.LIB'}, headers


def build(name, archive, work):
    url, pin = RELEASES[name]
    if digest(archive) != pin:
        raise ValueError(f'Expected the pinned source from {url}')
    work.mkdir()
    flags, files, headers = (fcgi if name == 'fcgi' else mariadb)(archive, work)
    output = work / 'input'
    (output / name).mkdir(parents=True)
    version = subprocess.check_output(['clang', '--version'], text=True).splitlines()[0]
    receipt = {'origin': f'{url} sha256={pin} {version} x86-64-v2',
               'source': {'url': url, 'sha256': pin}, 'flags': flags, 'headers': {}}
    for key, file in files.items():
        shutil.copyfile(file, output / file.name)
        receipt[key] = {'path': file.name, 'sha256': digest(file)}
    for header in sorted(headers):
        shutil.copyfile(header, output / name / header.name)
        receipt['headers'][header.name] = digest(header)
    (output / 'input.json').write_text(json.dumps(receipt, indent=2) + '\n')
    print(receipt['origin'])


if __name__ == '__main__':
    if sys.platform != 'win32' or len(sys.argv) != 4 or sys.argv[1] not in RELEASES:
        raise SystemExit('Use Windows Python with fcgi or mariadb, the pinned source and a new scratch directory')
    build(sys.argv[1], Path(sys.argv[2]).resolve(), Path(sys.argv[3]).resolve())
