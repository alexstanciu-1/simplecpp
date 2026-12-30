"""Bundle a private native macOS toolchain from a trusted ARM64 producer."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import shutil
import subprocess
import sys
import tempfile


def run(*args):
    return subprocess.check_output(args, text=True).strip()


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def write(path, data):
    path.write_text(json.dumps(data, sort_keys=True, indent=2) + '\n')


def loads(source):
    listing = run('/usr/bin/otool', '-arch', 'arm64', '-l', source)
    paths, libraries = [], []
    for command in re.split(r'^Load command \d+\n', listing, flags=re.MULTILINE)[1:]:
        kind = re.search(r'\bcmd (LC_[A-Z_]+)', command)[1]
        if kind == 'LC_RPATH':
            paths.append(re.search(r'\bpath (.+) \(offset ', command)[1])
        elif kind in ('LC_LOAD_DYLIB', 'LC_LOAD_WEAK_DYLIB', 'LC_REEXPORT_DYLIB', 'LC_LOAD_UPWARD_DYLIB'):
            libraries.append(re.search(r'\bname (.+) \(offset ', command)[1])
    return paths, libraries


def system_library(name):
    return name.startswith(('/System/Library/', '/usr/lib/'))


def resolve(name, source, paths):
    if name.startswith('@rpath/'):
        candidates = [name.replace('@rpath', path, 1) for path in paths]
    else:
        candidates = [name]
    for item in candidates:
        file = Path(item.replace('@loader_path', str(source.parent)))
        if file.is_absolute() and file.is_file():
            return file.resolve(strict=True)
    raise SystemExit(f'Unresolved dependency {name} of {source}, searched {candidates}')


class Package:
    def __init__(self, root):
        self.root = root
        self.entries = {}
        self.kegs = {}
        self.cellar = Path(run('brew', '--cellar')).resolve(strict=True)

    def provenance(self, source):
        if not source.is_relative_to(self.cellar):
            raise SystemExit(f'Expected a Homebrew keg for {source}')
        formula, version = source.relative_to(self.cellar).parts[:2]
        keg = self.cellar / formula / version
        key = f'{formula}/{version}'
        if key in self.kegs:
            return key
        dest = self.root / 'notices' / key
        dest.mkdir(parents=True)
        record = self.kegs[key] = {'notices': [], 'metadata': []}
        for path in sorted([*keg.iterdir(), *keg.glob('share/doc/**/*')]):
            if path.name.upper().startswith(('LICENSE', 'LICENCE', 'COPYING', 'NOTICE', 'COPYRIGHT', 'AUTHORS')):
                if path.is_file() and path.resolve(strict=True).is_relative_to(keg):
                    relative = path.relative_to(keg)
                    (dest / relative).parent.mkdir(parents=True, exist_ok=True)
                    shutil.copyfile(path, dest / relative)
                    record['notices'].append(str(relative))
        if not record['notices'] and formula == 'sqlite':
            # SQLite publishes its dedication in the installed public header.
            with (keg / 'include/sqlite3.h').open('rb') as header:
                notice = header.read(4096).lstrip().split(b'*/', 1)[0].split(b'********', 1)[0]
            if notice.startswith(b'/*') and b'disclaims copyright to this source code' in notice.lower():
                (dest / 'sqlite3-header.txt').write_bytes(notice.rstrip() + b'\n*/\n')
                record['notices'].append('sqlite3-header.txt')
                record['notice_source'] = 'include/sqlite3.h'
        if not record['notices'] and key == 'tidy-html5/5.8.0' and os.environ.get('SCPP_TIDY_NOTICE'):
            notice = Path(os.environ['SCPP_TIDY_NOTICE'])
            if digest(notice) != 'e7d0be075bc6f0426e382ae715b0f9d45b16e8bf01e216ee29d14184c3ce4643':
                raise SystemExit('Mismatched Tidy 5.8.0 notice')
            shutil.copyfile(notice, dest / 'LICENSE.md')
            record['notices'].append('LICENSE.md')
            record['notice_source'] = 'https://github.com/htacg/tidy-html5/blob/5.8.0/README/LICENSE.md'
        for file in [keg / 'INSTALL_RECEIPT.json', *keg.glob('.brew/*.rb')]:
            if file.is_file():
                shutil.copyfile(file, dest / file.name)
                record['metadata'].append(file.name)
        return key

    def add(self, source, target, binary=True):
        source = source.resolve(strict=True)
        if target in self.entries:
            if self.entries[target]['origin'] != str(source):
                raise SystemExit(f'Conflicting Mach-O input for {target}')
            return
        dest = self.root / target
        dest.parent.mkdir(parents=True, exist_ok=True)
        record = self.entries[target] = dict(origin=str(source), package=self.provenance(source),
                                             original_sha256=digest(source), edges={}, external=[])
        print('pack', target, source, flush=True)
        shutil.copyfile(source, dest)
        dest.chmod(0o755 if binary else 0o644)
        if not binary:
            record['sha256'] = digest(dest)
            return
        if 'arm64' not in run('/usr/bin/lipo', '-archs', dest).split():
            raise SystemExit(f'Expected ARM64 {source}')
        paths, libraries = loads(source)
        folder = target.split('/')[0]
        edits = []
        if folder != 'bin':
            edits.extend(['-id', '@rpath/' + dest.name])
        for path in dict.fromkeys(paths):
            edits.extend(['-delete_rpath', path])
        for name in libraries:
            if system_library(name):
                record['external'].append(name)
                continue
            dependency = resolve(name, source, paths)
            child = ('runtime/' if folder == 'runtime' else 'lib/') + Path(name).name
            self.add(dependency, child)
            record['edges'][name] = child
            relative = '@loader_path/' + ('../lib/' if folder == 'bin' else '') + Path(name).name
            if relative != name:
                edits.extend(['-change', name, relative])
        if edits:
            run('/usr/bin/install_name_tool', *edits, dest)
        run('/usr/bin/codesign', '--force', '--sign', '-', '--timestamp=none', dest)
        run('/usr/bin/codesign', '--verify', '--strict', dest)
        rpaths, links = loads(dest)
        expected = {self.root / item for item in record['edges'].values()}
        actual = {(dest.parent / link.removeprefix('@loader_path/')).resolve(strict=True)
                  for link in links if link.startswith('@loader_path/')}
        if actual != expected:
            raise SystemExit(f'Changed Mach-O dependency set in {target}: {expected} {actual}')
        if rpaths or any(not system_library(link) and not link.startswith('@loader_path/') for link in links):
            raise SystemExit(f'Unrelocated load command in {target}: {rpaths} {links}')
        record['sha256'] = digest(dest)

    def runtime(self):
        services = {}
        for role, formula, name in [('fcgi-host-v1', 'fcgi', 'libfcgi.0.dylib'),
                                    ('mysqli-connector-companion', 'mariadb-connector-c', 'libmariadb.3.dylib')]:
            source = Path(run('brew', '--prefix', formula)) / 'lib' / name
            self.add(source, 'runtime/' + name)
            selected = []
            pending = ['runtime/' + name]
            while pending:
                item = pending.pop()
                if Path(item).name not in selected:
                    selected.append(Path(item).name)
                    pending.extend(self.entries[item]['edges'].values())
            services[role] = selected
        files = {Path(key).name: value['sha256'] for key, value in self.entries.items() if key.startswith('runtime/')}
        write(self.root / 'runtime/manifest.json', dict(revision=1, files=files, services=services))


def bundle(sdk, root, shared):
    installed = json.loads((sdk / 'compiler/metadata/installed-target.json').read_text())
    if platform.machine() != 'arm64' or platform.system() != 'Darwin' or installed['id'] != 'macos-arm64':
        raise SystemExit('Expected macOS ARM64 producer and native SDK')
    sys.path.insert(0, str(shared))
    from sdk_identity import compiler_identity
    for name in ('target_install.php', 'android.php'):
        shutil.copyfile(shared / name, root / name)
    (sdk / 'targets').mkdir(exist_ok=True)
    package = Package(root)
    llvm = Path(run('brew', '--prefix', 'llvm@18'))
    for name in ('clang', 'llvm-ar'):
        package.add(llvm / 'bin' / name, 'bin/' + name)
    # Clang passes this plugin to the Xcode linker by path. It is not a driver load command.
    package.add(llvm / 'lib/libLTO.dylib', 'lib/libLTO.dylib')
    package.add(Path(run('brew', '--prefix', 'ninja')) / 'bin/ninja', 'bin/ninja')
    package.add(Path(shutil.which('php')), 'bin/php')
    resource = Path(run(llvm / 'bin/clang', '-print-resource-dir'))
    package.add(resource / 'lib/darwin/libclang_rt.osx.a', 'lib/clang/18/lib/darwin/libclang_rt.osx.a', binary=False)
    wide = 'webview' in json.loads((sdk / 'runtime_2/module.json').read_text())['modules']
    if wide:
        package.runtime()
    for name in ('mv', 'rm'):
        (root / 'bin' / name).symlink_to('/bin/' + name)
    php = json.loads(run(root / 'bin/php', '-n', '-r',
                         'echo json_encode(["version"=>PHP_VERSION,"extensions"=>get_loaded_extensions()]);'))
    print('PHP inventory', php, flush=True)
    if not php['version'].startswith('8.5.') or not {'ctype', 'json', 'hash', 'pcre', 'tokenizer'} <= set(php['extensions']):
        raise SystemExit('Expected PHP 8.5 CLI with compiler extensions in -n mode')
    shutil.copyfile(Path(__file__).with_name('launcher.php'), root / 'launcher.php')
    identity = {name: digest(sdk / name) for name in ['compiler/metadata/installed-target.json',
        'compiler/metadata/macos-arm64.json', 'compiler/generated/fundamentals.json', 'compiler/host/developer.php',
        'compiler/metadata/sdk_target.php']}
    identity['scpp-selector.php'] = digest(sdk / 'scpp-selector')
    if wide:
        identity['host-tools/runtime/manifest.json'] = digest(root / 'runtime/manifest.json')
    metadata = dict(format='scpp-macos-host-tools-v1', profile='wide' if wide else 'core', php=php,
                    identity=identity, entries=package.entries, packages=package.kegs, os=run('sw_vers', '-productVersion'),
                    xcode=run('xcodebuild', '-version'), clang=run(root / 'bin/clang', '--version'),
                    ninja=run(root / 'bin/ninja', '--version'), ar=run(root / 'bin/llvm-ar', '--version'))
    metadata['compiler_sha256'] = compiler_identity(sdk, digest)
    metadata['aliases'] = {name: '/bin/' + name for name in ('mv', 'rm')}
    metadata['notices'] = {str(path.relative_to(root)): digest(path)
                           for path in sorted((root / 'notices').rglob('*')) if path.is_file()}
    metadata['review'] = dict(redistribution='pending', source_archives_included=False,
                              missing_notices=sorted(name for name, row in package.kegs.items() if not row['notices']))
    print('Package review', metadata['review'], flush=True)
    write(root / 'manifest.json', metadata)
    root.chmod(0o755)
    root.rename(sdk / 'host-tools')
    (sdk / 'scpp-selector').rename(sdk / 'scpp-selector.php')
    for name in ('scpp', 'scpp-selector', 'host-tools/manage-target'):
        shutil.copyfile(Path(__file__).with_name('scpp'), sdk / name)
        (sdk / name).chmod(0o755)
    paths = sorted(path for path in sdk.rglob('*') if path.is_file() and not path.is_symlink())
    (sdk / 'SHA256SUMS').write_text(''.join(f'{digest(path)}  {path.relative_to(sdk)}\n' for path in paths))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('--shared-tools', type=Path, default=Path(__file__).resolve().parents[2] / 'tools')
    args = parser.parse_args()
    sdk = args.sdk.resolve(strict=True)
    if any((sdk / name).exists() for name in ('host-tools', 'scpp-selector.php', 'SHA256SUMS')) or any(
            (sdk / name).is_symlink() or not (sdk / name).is_file() for name in ('scpp', 'scpp-selector')):
        raise SystemExit('Expected a fresh staged SDK')
    with tempfile.TemporaryDirectory(dir=sdk) as work:
        bundle(sdk, Path(work), args.shared_tools.resolve(strict=True))
