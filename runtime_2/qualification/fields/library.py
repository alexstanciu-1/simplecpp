"""Qualify selected Core fields through a relocated Runtime 2 source and archive library."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[3]
PROVIDER = '''
export function normalize<T>(T $x): T { return $x; }
export function rewrite_fields(const string &$input): string {
    $parts=explode(",",$input);
    return implode("|",$parts);
}
'''
CLIENT = '''
$input=normalize<string>("header,an entry longer than inline storage,,tail");
echo rewrite_fields($input);
'''
EXPECTED = b'header|an entry longer than inline storage||tail'


def run(*command, code=0, cwd=None):
    observed = subprocess.run(command, cwd=cwd, env=os.environ | {'XDEBUG_MODE': 'off'},
                              capture_output=True, timeout=15)
    assert observed.returncode == code, (command, observed)
    return observed


def write_json(path, data):
    path.write_text(json.dumps(data) + '\n')


def archive_info(package):
    pin = json.loads((package / 'module.json').read_text())['publication']
    directory = package / pin
    content = (directory / 'interface.json').read_bytes()
    assert hashlib.sha256(content).hexdigest() == pin
    info = json.loads(content)
    for digest in info['archives']:
        assert hashlib.sha256((directory / (digest + '.a')).read_bytes()).hexdigest() == digest
    return pin, directory, info


def qualify(work):
    preview = json.loads((ROOT / 'runtime/metadata/publication.json').read_text())
    assert preview['modules'] == ['numeric']
    stage = work / 'before relocation'
    run('bash', ROOT / 'runtime_2/stage.sh', stage)
    run('php8.5', stage / 'compiler/metadata/publish.php', stage / 'compiler/generated')
    run('php8.5', stage / 'publish_text.php')
    relocated = work / 'installed Core tools'
    stage.rename(relocated)
    launcher = relocated / 'scpp'
    catalog = relocated / 'runtime_2/module.json'
    assert list(json.loads(catalog.read_text())['modules']) == ['numeric']
    assert not (relocated / 'compiler/05_backend/emit_cpp').exists()
    assert not (relocated / 'compiler/05_backend/emit_llvm/unit.php').exists()

    provider = work / 'source library'
    provider.mkdir()
    write_json(provider / 'module.json', dict(name='core_formats', kind='library', sources=['ops.phs']))
    (provider / 'ops.phs').write_text(PROVIDER)
    app = work / 'detached application'
    app.mkdir()
    (app / 'main.phs').write_text(CLIENT)
    nested = app / 'caller directory'
    nested.mkdir()

    def dependence(path):
        write_json(app / 'module.json', dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'],
                                             dependencies={'core_formats': {'path': '../' + path.name}}))

    def receive(*flags, expected=EXPECTED):
        result = run(launcher, 'run', *flags, cwd=nested)
        assert (result.stdout, result.stderr) == (expected, b''), result

    def reject(message):
        result = run(launcher, 'run', '--diagnostics=json', cwd=nested, code=1)
        assert not result.stdout
        assert message in json.loads(result.stderr)['diagnostics'][0]['message'], result

    dependence(provider)
    reject('Unknown function: explode')
    field_pin = run('php8.5', relocated / 'publish_fields.php').stdout.decode().strip()
    selected = json.loads(catalog.read_text())
    assert selected['modules'] == {'numeric': 'numeric.module.json', 'fields': 'fields'}
    assert selected['defaults'] == ['fields']
    fields = relocated / 'runtime_2/fields'
    verified_pin, _, field_info = archive_info(fields)
    assert verified_pin == field_pin

    run(launcher, 'check', cwd=nested)
    receive()
    receive()
    receive('--release')
    built = run(launcher, 'build', provider)
    installed_package = Path(os.fsdecode(built.stdout.strip()))
    pin, _, info = archive_info(installed_package)
    assert run(launcher, 'build', provider).stdout == built.stdout
    assert archive_info(installed_package)[0] == pin
    assert info['requires'] == {'collections': field_info['requires']['collections'], 'runtime-fields': field_pin}
    assert set(field_info['archives']) < set(info['archives'])

    detached = work / 'independent archive'
    shutil.copytree(installed_package, detached)
    provider.rename(work / 'source unavailable')
    dependence(detached)
    receive()
    receive('--release')
    for profile in ('debug', 'release'):
        manifest = app / f'.scpp/{profile}/compiler/generated/llvm-manifest.json'
        data = json.loads(manifest.read_text())
        assert data['format'] == 'scpp-llvm-text-v1'
        assert not any(data[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        assert not any(data['adapters'].values())
        assert {'private_cooperative_pin', 'runtime_text_archive'}.isdisjoint(data)
        assert set(info['archives']) <= {Path(name).stem for name in data['link_inputs'] if Path(name).is_relative_to(detached)}
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', run('readelf', '-d', app / f'build/{profile}/{app.name}').stdout) == [b'libc.so.6']

    provider_archive, = set(info['archives']) - set(field_info['archives'])
    archive = detached / pin / (provider_archive + '.a')
    original = archive.read_bytes()
    try:
        archive.write_bytes(original + b'corrupt')
        reject('Missing or stale archive for core_formats')
    finally:
        archive.write_bytes(original)
    receive()

    # Publish a valid replacement SDK generation. A detached client must still declare the exact fields it was built against.
    roles = relocated / 'fields/roles.phs'
    metadata = fields / 'module.json'
    source, receipt = roles.read_bytes(), metadata.read_bytes()
    try:
        roles.write_bytes(source + b'\nexport function core_fixture_version(): int {return 2;}\n')
        replacement = run('php8.5', relocated / 'publish_fields.php').stdout.decode().strip()
        assert replacement != field_pin
        reject('Conflicting library generation: runtime-fields')
    finally:
        roles.write_bytes(source)
        metadata.write_bytes(receipt)
    receive()
    assert run('php8.5', relocated / 'publish_fields.php').stdout.decode().strip() == field_pin
    receive()

    # A default fields archive supplies only its Core roles. It does not activate a Wide module.
    selection = work / 'module selection'
    selection.mkdir()
    (selection / 'main.phs').write_text('$value uint16 = 65535; echo $value;\n')
    def module(alias):
        write_json(selection / 'module.json', dict(name='selection', entry='main.phs', general_api=True,
                                                   sources=['main.phs'], dependencies={'runtime': {'modules': [alias]}}))
    module('numeric')
    assert run(launcher, 'run', selection).stdout == b'65535'
    module('filesystem')
    assert b'Unknown submodule: runtime::filesystem' in run(launcher, 'check', selection, code=1).stderr
    print(f'Relocated Core fields source and detached archive passed, fields {field_pin}, client {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.work.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-core-fields-library-') as temporary:
            qualify(Path(temporary))
