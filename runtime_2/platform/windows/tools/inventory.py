"""Cross-check a private desktop package against its installed input receipts."""

from hashlib import file_digest
import json
import re


ROLES = {'regex': 'pcre2', 'curl': 'curl', 'mysqli': 'mariadb', 'webview': 'webview2', 'fcgi': 'fcgi'}


def digest(path):
    with path.open('rb') as stream:
        return file_digest(stream, 'sha256').hexdigest()


def read(path):
    return json.loads(path.read_bytes())


def check(path, expected):
    if path.is_symlink() or digest(path) != expected:
        raise ValueError(f'Changed package input: {path.name}')


def companions(root, files, inputs, install):
    def record(path, pin):
        check(path, pin)
        files[path.relative_to(root).as_posix()] = pin

    receipts = root / 'windows-inputs'
    record(receipts / 'wide.json', install['manifest_sha256'])
    wide = read(receipts / 'wide.json')
    if (wide['format'] != 'runtime-2-windows-wide-v1' or wide['target'] != install['target']
            or wide['inputs'] != install['inputs'] or set(wide['inputs']) != set(ROLES.values())
            or install['webview_provider'] != 'webview2'):
        raise ValueError('Mismatched Wide installation')
    for module, role in ROLES.items():
        path = receipts / f'{role}.json'
        record(path, wide['inputs'][role])
        original = read(path)
        for notice in inputs['wide_notices'].values():
            if role == notice['role'] and original['source'] != notice['source']:
                raise ValueError(f'Wrong notice source for {role}')
        package = root / 'runtime_2' / module
        generation = read(package / 'module.json')['publication']
        if not re.fullmatch('[a-f0-9]{64}', generation):
            raise ValueError(f'Unexpected publication for {module}')
        source = package / generation
        receipt = source / f'{role}-notice.json'
        data = read(receipt)
        archive = original['archive']['sha256']
        if (data['format'] != f'runtime-2-{role}-notice-v1' or not data['origin']
                or data['origin'] != original['origin'] or data['archive_sha256'] != archive
                or data['notice_sha256'] != original['notice']['sha256']
                or not re.fullmatch('[a-f0-9]{64}', archive)
                or read(source / 'interface.json')['archives'][-1] != archive):
            raise ValueError(f'Invalid companion receipt for {module}')
        files[receipt.relative_to(root).as_posix()] = digest(receipt)
        record(source / f'LICENSE.{role}.txt', data['notice_sha256'])
        if role == 'webview2':
            if data['attribution_sha256'] != original['attribution']['sha256']:
                raise ValueError('Mismatched WebView2 attribution')
            record(source / 'NOTICE.webview2.txt', data['attribution_sha256'])
        if role == 'pcre2':
            record(source / 'LICENSE.unicode.txt', inputs['unicode_notice_sha256'])
        if role == 'mariadb':
            dll = {'name': 'libmariadb.dll', 'sha256': original['dll']['sha256']}
            if read(source / 'runtime-dlls.json') != {
                    'format': 'runtime-2-dlls-v1', 'archive_sha256': archive, 'files': [dll]}:
                raise ValueError('Mismatched Connector/C DLL receipt')
            check(source / dll['name'], dll['sha256'])


def native_files(root, inputs, install):
    pins = {'host-tools/bin/' + name: pin for name, pin in inputs['sha256'].items()
            if name.endswith(('.dll', '.exe'))}
    for path in (root / 'runtime_2').glob('*/module.json'):
        generation = read(path)['publication']
        if not re.fullmatch('[a-f0-9]{64}', generation):
            raise ValueError(f'Unexpected publication in {path}')
        folder = path.parent / generation
        interface = read(folder / 'interface.json')
        if interface.get('format') == 'private-runtime-2-sparse-cursor-v1':
            continue
        for archive in interface['archives']:
            if not re.fullmatch('[a-f0-9]{64}', archive):
                raise ValueError(f'Unexpected archive in {folder}')
            pins[(folder / (archive + '.a')).relative_to(root).as_posix()] = archive
        if path.parent.name == 'mysqli' and install['profile'] == 'wide':
            pins[(folder / 'libmariadb.dll').relative_to(root).as_posix()] = read(
                root / 'windows-inputs/mariadb.json')['dll']['sha256']
    adapters = read(root / 'compiler/metadata/windows-x86_64.json')['adapter_objects']
    pins.update({'compiler/metadata/' + name: pin for name, pin in adapters.items()})
    descriptor = read(root / 'compiler/metadata/installed-target.json')
    platform = descriptor['source_services']['runtime-platform']['files']
    pins['runtime_2/platform/observation.a'] = platform['observation.a']
    generated = root / 'compiler/generated'
    text, = generated.glob('text-*.native.json')
    archive = read(text)['sha256']
    pins[f'compiler/generated/text-{archive}.a'] = archive
    cooperative = generated / 'private-cooperative'
    active = (cooperative / 'active').read_text().strip()
    if not re.fullmatch('[a-f0-9]{64}', active):
        raise ValueError('Invalid cooperative publication')
    archive = read(cooperative / active / 'interface.json')['archive']
    pins[f'compiler/generated/private-cooperative/{active}/{archive}.a'] = archive
    actual = {p.relative_to(root).as_posix() for p in root.rglob('*')
              if p.suffix.lower() in {'.a', '.exe', '.dll', '.lib', '.obj', '.o', '.so', '.dylib'}
              and p.relative_to(root).parts[0] != 'targets' and p.is_file()}
    if actual != pins.keys():
        raise ValueError(f'Unexpected native inventory: {actual ^ pins.keys()}')
    for name, pin in pins.items():
        check(root / name, pin)
    return dict(sorted(pins.items()))
