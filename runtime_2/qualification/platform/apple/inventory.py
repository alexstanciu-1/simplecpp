"""Record SDK stubs and already installed third-party development inputs."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys


def command(*args):
    result = subprocess.run(args, text=True, capture_output=True, timeout=30)
    return result.stdout.strip() if result.returncode == 0 else None


def describe(path):
    if not path.is_file():
        return None
    return dict(path=str(path.resolve()), sha256=hashlib.sha256(path.read_bytes()).hexdigest())


def inventory():
    sdk = Path(command('xcrun', '--sdk', 'macosx', '--show-sdk-path'))
    records = {'sdk': str(sdk)}
    for library in ('libSystem.tbd', 'libcurl.tbd', 'libcurl.4.tbd'):
        records[library] = describe(sdk / 'usr/lib' / library)
    for formula in ('fcgi', 'mariadb-connector-c', 'mariadb', 'pcre2'):
        version = command('brew', 'list', '--versions', formula)
        data = records[formula] = dict(version=version)
        if not version:
            continue
        root = Path(command('brew', '--prefix', formula)).resolve()
        data['root'] = str(root)
        data['files'] = {}
        for glob in ('include/**/fcgiapp.h', 'include/**/mysql.h', 'include/**/errmsg.h', 'include/**/pcre2.h',
                     'lib/**/libfcgi.*', 'lib/**/libmariadb.*', 'lib/**/libpcre2-8.a', 'COPYING*', 'LICENSE*', 'LICENCE*'):
            for path in root.glob(glob):
                info = describe(path)
                if info and path.suffix in ('.a', '.dylib'):
                    info['arch'] = command('xcrun', 'lipo', '-archs', path)
                    if path.suffix == '.dylib':
                        info['libraries'] = command('xcrun', 'otool', '-L', path)
                data['files'][str(path.relative_to(root))] = info
    return records


if __name__ == '__main__':
    text = json.dumps(inventory(), indent=2)
    print(text)
    Path(sys.argv[1]).write_text(text + '\n')
