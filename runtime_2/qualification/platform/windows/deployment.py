"""Audit host pack and consumer PE imports against the pinned Windows 10 x64 Kit."""

from collections import defaultdict
from hashlib import sha256
from pathlib import Path
import json
import re
import struct
import subprocess
import sys
import zipfile


SDK_PIN = 'ee8b7bc43ed58d17be795c8062ad32e355847aadad7dc8096cc04ccd1f2fdc2e'


def sdk_exports(package):
    """Read x64 COFF short import objects, retaining DLL and ordinal identity."""
    assert sha256(package.read_bytes()).hexdigest() == SDK_PIN
    exports = defaultdict(set)
    symbols = set()
    with zipfile.ZipFile(package) as sdk:
        for path in sdk.namelist():
            if not path.lower().endswith('.lib'):
                continue
            archive = sdk.read(path)
            assert archive.startswith(b'!<arch>\n'), path
            pos = 8
            while pos < len(archive):
                size = int(archive[pos + 48:pos + 58])
                start = pos + 60
                pos = start + size + size % 2
                if archive[start:start + 4] != b'\0\0\xff\xff':
                    continue
                version, machine, _, length, ordinal, flags = struct.unpack_from('<HHIIHH', archive, start + 4)
                if version or machine != 0x8664:
                    continue
                assert size == length + 20
                name, dll, *aliases = archive[start + 20:start + size].decode('ascii').split('\0')
                symbols.add(name)
                kind = (flags >> 2) & 7
                if kind == 0:
                    name = f'#{ordinal}'
                elif kind in (2, 3):
                    name = re.sub(r'^[?@_]', '', name)
                    if kind == 3:
                        name = name.split('@')[0]
                elif kind == 4:
                    name = aliases[0]
                else:
                    assert kind == 1
                exports[dll.lower()].add(name)
    return exports, symbols


def inspect(readobj, path):
    raw = subprocess.check_output([readobj, '--file-headers', '--coff-imports', '--coff-exports', path]).decode()
    assert 'IMAGE_FILE_MACHINE_AMD64' in raw and 'Magic: 0x20B' in raw
    versions = []
    for key in ('OperatingSystem', 'Subsystem'):
        version = tuple(int(re.search(rf'  {part}{key}Version: (\d+)', raw)[1]) for part in ('Major', 'Minor'))
        assert version <= (10, 0), (path, key, version)
        versions.append('.'.join(map(str, version)))
    imports, exports = set(), set()
    for entry in re.finditer(r'^(Import|DelayImport|Export) \{\n(.*?)^\}', raw, re.M | re.S):
        kind, data = entry.groups()
        name = re.search(r'^  Name: (.*)$', data, re.M)[1]
        if kind == 'Export':
            exports.add(name)
            exports.add('#' + re.search(r'^  Ordinal: (\d+)', data, re.M)[1])
        else:
            symbols = re.findall(r'^ +Symbol: (.*?) \((\d+)\)$', data, re.M)
            assert symbols and len(symbols) == data.count('Symbol: '), (path, name)
            imports.update((name.lower(), symbol or '#' + index, kind) for symbol, index in symbols)
    assert imports and len(imports) == raw.count('Symbol: '), path
    print(path.name, *versions, len(imports), 'imports including', sum(i[2] == 'DelayImport' for i in imports), 'delayed')
    return imports, exports


def archives(nm, sdk, symbols):
    # The linker can discard providers unused by a particular application.
    libraries = sorted((sdk / 'runtime_2').rglob('*.a'))
    assert libraries
    raw = subprocess.check_output([nm, '--undefined-only', '--format=posix', *libraries]).decode()
    names = set(re.findall(r'^__imp_(\S+) ', raw, re.M))
    assert names and not names - symbols, names - symbols
    print(len(libraries), 'archives with', len(names), 'distinct SDK import references')


def audit(readobj, sdk, consumers, reference):
    tools = sdk / 'host-tools/bin'
    manifest = json.loads((sdk / 'host-tools/manifest.json').read_bytes())
    images = [sdk / name for name in manifest['files'] if name.lower().endswith(('.exe', '.dll'))]
    assert len(images) == 7 and all(path.parent == tools for path in images)
    for path in images:
        assert sha256(path.read_bytes()).hexdigest() == manifest['files'][path.relative_to(sdk).as_posix()]
    wide = manifest['profile'] == 'wide'
    for mode in ('debug', 'release'):
        if wide:
            for name in ('original', 'boxed'):
                program, = (consumers / 'clients' / name / 'build' / mode / name).glob('*/program.exe')
                images.extend([program, program.parent / 'libmariadb.dll'])
        else:
            images.append(consumers / 'core/build' / mode / 'core.exe')
    local, imports, unresolved = {}, {}, set()
    for path in images:
        if path.parent != tools and path.suffix == '.exe':
            raw = path.read_bytes()
            assert b'{8e0f7a12-bfb3-4fe8-b9a5-48fd50a15a9a}' in raw and b'>UTF-8</activeCodePage>' in raw
        imports[path], exports = inspect(readobj, path)
        if path.suffix.lower() == '.dll':
            local[path.parent, path.name.lower()] = exports
    for path, entries in imports.items():
        for dll, name, kind in entries:
            available = local.get((path.parent, dll), reference.get(dll, set()))
            if name not in available:
                unresolved.add((path.name, dll, name, kind))
    for row in sorted(unresolved):
        print(*row)
    assert not unresolved, len(unresolved)


if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('Assertions required')
    readobj, nm, package, sdk, consumers = sys.argv[1:]
    reference, symbols = sdk_exports(Path(package))
    archives(nm, Path(sdk), symbols)
    audit(readobj, Path(sdk), Path(consumers), reference)
