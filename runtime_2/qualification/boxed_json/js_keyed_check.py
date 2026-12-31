"""Qualify packed JavaScript literal-key tables against native preview."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil

import check


HERE = Path(__file__).resolve().parent
EXPECTED = {
    'ok': (0, b'12345|S6c656674:31|I30:32|S410042:'
           + b'heap-backed text with\0a counted byte'.hex().encode()
           + b'|S6c656674:3|I30:4|S6f74686572:5|1:41', b''),
    'duplicate-mixed': (1, b'123|73:91:91', b'duplicate_initializer_key\n'),
    'duplicate-dynamic': (1, b'123|73:91:91', b'duplicate_initializer_key\n'),
    'range': (1, b'12|73:91:91', b'packed_integer_key_limit\n'),
    'value-failure': (0, b'1F|caught:value failed|73:91:91', b''),
}
ROLLBACK = '''
$prior mixed = 73;
echo "A";
try { $prior = keyed_mixed(0); }
finally {
    if (is_int($prior)) echo "|", (int)$prior;
    else echo "|", (int)$prior["left"];
}
'''


def source(work, name, main=None):
    project = work / name
    shutil.copytree(HERE / 'js_keyed', project)
    if main is not None:
        (project / 'main.phs').write_text(main)
    (project / 'module.json').write_text(json.dumps(dict(
        name='js_keyed', general_api=True, sources=['main.phs', 'provider.js'],
    )))
    return project


def observe(executable):
    for mode, expected in EXPECTED.items():
        seen = check.run([executable, mode], check=False)
        assert (seen.returncode, seen.stdout, seen.stderr) == expected, (executable, mode, seen)


def verify_bundle(stage, generated, executable):
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert manifest['sources']['js_keyed/provider.js'].endswith('.ll'), manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert not any(manifest['adapters'].values()), manifest
    fields = stage / 'runtime_2/fields'
    pin = json.loads((fields / 'module.json').read_bytes())['publication']
    generation = fields / pin
    serialized = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(serialized).hexdigest() == pin
    archives = {generation / (digest + '.a') for digest in json.loads(serialized)['archives']}
    for archive in map(Path, manifest['link_inputs']):
        assert archive in archives and hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem, archive
    dependencies = check.run(['readelf', '-d', executable]).stdout
    assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies


def computed_keys(stage, work):
    project = source(work, 'computed-key', """
$a=computed();
echo (int)$a["q"],(int)$a[7],":",(string)$a["first"];
""")
    provider = project / 'provider.js'
    provider.write_text(provider.read_text() + """
function string_key(): string { echo "S"; return "q"; }
function computed(): mixed {
    let name = "first";
    return [string_key() => mark(3), mark(7) => 5, name => (name = "other")];
}
""")
    result = check.run([stage / 'scpp', 'run', project])
    assert (result.stdout, result.stderr) == (b'S3735:other', b''), result


def qualify(stage, work, references, allocations):
    work.mkdir()
    computed_keys(stage, work)
    project = source(work, 'consumer')
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        command = [stage / 'scpp', 'build', project, *flags]
        built = check.run(command)
        executable = Path(built.stdout.decode().strip())
        generated = project / f'.scpp/{profile}/compiler/generated'
        verify_bundle(stage, generated, executable)
        observe(executable)

        provider = project / 'provider.js'
        original = provider.read_bytes()
        binary = executable.read_bytes()
        try:
            provider.write_bytes(original.replace(b'"left" => mark(1)', b'(mark(0) === 0) => mark(1)'))
            denied = check.run(command, check=False)
            assert denied.returncode == 1 and not denied.stdout, denied
            assert b'Boxed container key requires int or string' in denied.stderr, denied
            assert executable.read_bytes() == binary
        finally:
            provider.write_bytes(original)
        assert check.run(command).stdout == built.stdout
        observe(executable)
    for executable in references:
        observe(executable)

    if allocations:
        project = source(work, 'rollback', ROLLBACK)
        for profile, flags in [('debug', ()), ('release', ('--release',))]:
            check.run([stage / 'scpp', 'build', project, *flags])
            audit = work / ('audit-' + profile)
            audit.mkdir()
            (audit / 'gen').symlink_to(project / f'.scpp/{profile}/compiler/generated')
            executable = check.rollback.compile_probe(audit, audit, False)
            count, output = check.rollback.run(executable, 0)
            assert count > 0 and output == b'A12|1', (count, output)
            for allocation in range(1, count + 1):
                _, output = check.rollback.run(executable, allocation)
                assert output in (b'A|73', b'A12|73'), (profile, allocation, output)
            print(f'{profile} preserved the prior value across all {count} allocation denials.')
    print('Packed JavaScript keyed tables passed in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('reference', nargs='*', type=Path)
    parser.add_argument('--check-allocations', action='store_true')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), [p.resolve() for p in args.reference], args.check_allocations)
