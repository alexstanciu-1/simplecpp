"""Verify installed compact text requirements across source and detached library builds."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess


SERVICE = 'compact-inline-nullable-text-v1'
PACK = 'compact_buffer_text_pack'
UNPACK = 'compact_buffer_text_unpack'
VARIANTS = {'debug': (), 'release': ('--release',)}
TEXT = b'counted\0 text large enough for a heap allocation'
SOURCE = '''
export function compact_echo(const string &$input):string {
    $items buffer<?string,128>;
    $value ?string = $input;
    $items->construct_next($value);
    $read = $items->read_initialized(0);
    if ($read === null) return "";
    return $read;
}
'''


def launch(sdk, action, app, flags=()):
    return subprocess.run([sdk / 'scpp', action, app, *flags], capture_output=True, timeout=30,
                          env=dict(os.environ, XDEBUG_MODE='off'))


def app(path, source, *, library=False, dependencies=None):
    path.mkdir()
    module = dict(name=path.name, sources=['main.phs'])
    if library:
        module['kind'] = 'library'
    else:
        module['entry'] = 'main.phs'
    if dependencies:
        module['dependencies'] = dependencies
    (path / 'main.phs').write_text(source)
    (path / 'module.json').write_text(json.dumps(module))
    return path


def select(app, name, dependency):
    path = app / 'module.json'
    module = json.loads(path.read_bytes())
    module['dependencies'] = {name: {'path': str(dependency)}}
    path.write_text(json.dumps(module))


def detach(sdk, provider, work):
    result = launch(sdk, 'build', provider)
    assert result.returncode == 0 and not result.stderr, result
    package = work / (provider.name + '-receipt')
    shutil.copytree(Path(os.fsdecode(result.stdout.strip())), package)
    provider.rename(work / (provider.name + '-source-offline'))
    publication = json.loads((package / 'module.json').read_bytes())['publication']
    interface = package / publication / 'interface.json'
    content = interface.read_bytes()
    assert hashlib.sha256(content).hexdigest() == publication
    metadata = json.loads(content)
    archive = interface.with_name(metadata['archives'][0] + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return package, metadata, archive


def successful(sdk, consumer, flags, expected):
    result = launch(sdk, 'run', consumer, flags)
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result


def artifacts(consumer, profile, archive):
    root = consumer / '.scpp' / profile / 'compiler'
    manifest = root / 'generated/llvm-manifest.json'
    meta = json.loads(manifest.read_bytes())
    assert meta['format'] == 'scpp-llvm-text-v1' and str(archive) in meta['link_inputs'], meta
    assert not any(meta[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
    assert not any(meta['adapters'].values()) and not list(root.rglob('*.cpp'))
    return [(path.read_bytes(), path.stat().st_mtime_ns) for path in (manifest, root / 'native/program')]


def denied(sdk, consumer, flags):
    result = launch(sdk, 'build', consumer, flags)
    assert (result.returncode, result.stdout) == (1, b''), result
    assert f'Unavailable in runtime_2: {SERVICE} in library compact_leaf'.encode() in result.stderr, result


def provider_mutations(sdk, consumer, archive, warm):
    text = sdk / 'compiler/generated/text.json'
    check = text.with_suffix('.json.sha256')
    original, seal = text.read_bytes(), check.read_bytes()
    try:
        for failure in ('seal', 'pack', 'unpack', 'signature', 'definition'):
            receipt = json.loads(original)
            if failure == 'pack':
                del receipt['roles'][PACK]
            elif failure == 'unpack':
                del receipt['roles'][UNPACK]
            elif failure == 'signature':
                receipt['roles'][PACK]['inputs'] = ['view', 'view']
            elif failure == 'definition':
                symbol = receipt['roles'][UNPACK]['name']
                definition = f'define i64 @{symbol}(ptr %p0, ptr %p1) {{'
                receipt['ir'] = receipt['ir'].replace(definition, '; ' + definition + '\n'
                                                     + definition.replace(symbol, symbol + '.wrong'), 1)
            updated = json.dumps(receipt).encode()
            text.write_bytes(updated)
            if failure != 'seal':
                check.write_text(hashlib.sha256(updated).hexdigest())
            denied(sdk, consumer, ())
            assert artifacts(consumer, 'debug', archive) == warm, failure
    finally:
        text.write_bytes(original)
        check.write_bytes(seal)


def qualify(candidate, older, work):
    work.mkdir()
    sdk = work / 'relocated candidate SDK'
    shutil.copytree(candidate, sdk)
    provider = app(work / 'compact_leaf', SOURCE, library=True)
    consumer = app(work / 'reader', '$text string="counted\\0 text large enough for a heap allocation"; echo compact_echo($text);',
                   dependencies={provider.name: {'path': str(provider)}})
    for flags in VARIANTS.values():
        successful(sdk, consumer, flags, TEXT)
    package, interface, archive = detach(sdk, provider, work)
    assert SERVICE in interface['services'], interface
    select(consumer, provider.name, package)
    warm = {}
    for profile, flags in VARIANTS.items():
        successful(sdk, consumer, flags, TEXT)
        warm[profile] = artifacts(consumer, profile, archive)
        denied(older, consumer, flags)
        assert artifacts(consumer, profile, archive) == warm[profile]
    provider_mutations(sdk, consumer, archive, warm['debug'])
    for profile, flags in VARIANTS.items():
        successful(sdk, consumer, flags, TEXT)
        assert artifacts(consumer, profile, archive) == warm[profile]

    # The same element type needs no new provider role when only its capacity is observed.
    capacity = app(work / 'capacity_leaf', 'export function cap():int {$items buffer<?string,128>; return $items->capacity();}',
                   library=True)
    package, capacity_meta, _ = detach(sdk, capacity, work)
    assert capacity_meta['value_abis'] == interface['value_abis'] and SERVICE not in capacity_meta['services']
    same_target = app(work / 'capacity_reader', 'echo cap();', dependencies={capacity.name: {'path': str(package)}})

    old_provider = app(work / 'old_leaf', 'export function duplicate<T>(T $input):T where T:Element {return $input;}',
                       library=True)
    package, old_meta, _ = detach(older, old_provider, work)
    assert old_meta['value_abis'] == interface['value_abis'] and SERVICE not in old_meta['services']
    old_reader = app(work / 'old_reader', 'echo duplicate<int>(17), "|", duplicate<string>("old archive text");',
                     dependencies={old_provider.name: {'path': str(package)}})
    for selection in (sdk, older):
        for flags in VARIANTS.values():
            successful(selection, same_target, flags, b'128')
            successful(selection, old_reader, flags, b'17|old archive text')

    print('Source and detached compact text matched both modes. Older and damaged providers denied with warm recovery.')
    print('Capacity-only and previous generic receipts remained compatible in both modes and SDKs.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('older', type=Path, help='same target ABI with the previous sealed text provider')
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.older.resolve(), args.work.resolve())
