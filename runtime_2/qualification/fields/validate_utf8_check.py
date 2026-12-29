"""Check the General counted UTF-8 validator on a staged fields archive."""

import argparse
import json
from pathlib import Path
import re
import shutil

from library import archive_info, run, write_json


HERE = Path(__file__).resolve().parent
EXPECTED = b'UTF-8 validation passed\n'
EXPORT = r'fields\validate_utf8'


def qualify(stage, work, preview, prior_fields):
    work.mkdir()
    project = work / 'consumer'
    shutil.copytree(HERE / 'validate_utf8', project)
    names = ['main.phs', 'helpers.cpp', 'helpers.js', 'helpers.py']
    write_json(project / 'module.json', dict(name='utf8_check', general_api=True, sources=names))
    launcher = stage / 'scpp'
    fields = stage / 'runtime_2/fields'
    pin, package, interface = archive_info(fields)
    role = interface['functions'][EXPORT]
    assert (role['result'], role['abi']) == ('bool', 'ordinary-v2'), role
    assert role['parameters'] == [dict(name='input', mode='readonly_reference', type='string')], role
    assert not any('json_document_internal' in name for name in interface['functions'])
    archives = {package / (archive + '.a') for archive in interface['archives']}

    for profile, flags in [('debug', []), ('release', ['--release'])]:
        built = run(launcher, 'build', project, *flags)
        assert not built.stderr, built
        observed = run(built.stdout.decode().strip())
        assert (observed.stdout, observed.stderr) == (EXPECTED, b''), observed

        generated = project / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert archives <= set(map(Path, manifest['link_inputs'])), manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        assert not any(manifest['adapters'].values()), manifest
        for name in names:
            source = (generated / manifest['sources'][f'utf8_check/{name}']).read_text()
            assert 'call { i64, i64 } @' + role['symbol'] + '(ptr ' in source
            assert 'define { i64, i64 } @' + role['symbol'] + '(' not in source
        dynamic = run('readelf', '-d', built.stdout.decode().strip()).stdout
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dynamic) == [b'libc.so.6'], dynamic

    visibility = work / 'visibility'
    visibility.mkdir()
    (visibility / 'main.phs').write_text('return 0;\n')
    for extension in ('cpp', 'js', 'py', 'phs'):
        name = f'probe.{extension}'
        body = 'function probe(string $s): bool { return string_utf8_is_valid($s); }\n'
        if extension != 'phs':
            body = (project / f'helpers.{extension}').read_text()
        (visibility / name).write_text(body)
        write_json(visibility / 'module.json', dict(name='visibility', sources=['main.phs', name]))
        observed = run(launcher, 'check', visibility, code=0 if extension == 'cpp' else 1)
        if extension == 'cpp':
            assert not observed.stderr, observed
        else:
            assert b'Unknown function: string_utf8_is_valid' in observed.stderr, observed

    if prior_fields is not None:
        old_pin, old_package, old_interface = archive_info(prior_fields)
        assert EXPORT not in old_interface['functions']
        assert old_interface['target'] == interface['target']
        shutil.copytree(old_package, fields / old_pin, dirs_exist_ok=True)
        selector = fields / 'module.json'
        original = selector.read_bytes()
        try:
            selector.write_bytes((prior_fields / 'module.json').read_bytes())
            assert not run(launcher, 'check', visibility, code=1).stdout
            old = run(launcher, 'check', project, code=1)
            assert b'Unknown function: string_utf8_is_valid' in old.stderr, old
            (visibility / 'main.phs').write_text('echo str_decrement("b");\n')
            write_json(visibility / 'module.json', dict(name='visibility', sources=['main.phs']))
            assert run(launcher, 'run', visibility).stdout == b'a'
        finally:
            selector.write_bytes(original)
        assert run(launcher, 'run', project).stdout == EXPECTED

    if preview is not None:
        bundle = work / 'native'
        native = work / 'native-utf8'
        layout = preview / 'build/clang/native-layout/facts.json'
        run('php8.5', preview / 'compiler/main.php', 'project', project, layout, bundle, '--native-reference', '--ir-cpp')
        translation_units = json.loads((bundle / 'manifest.json').read_text())['translation_units']
        run('clang++-18', '-std=c++23', '-stdlib=libc++', '-O1', '-isystem', preview / 'runtime/generated/public',
            *(bundle / file for file in translation_units), preview / 'build/clang/libscpp_runtime.a', '-lpthread', '-o', native)
        observed = run(native)
        assert (observed.stdout, observed.stderr) == (EXPECTED, b''), observed

    print(f'Counted UTF-8 passed on fields {pin} in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--preview-root', type=Path)
    parser.add_argument('--prior-fields', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(),
            args.preview_root.resolve() if args.preview_root else None,
            args.prior_fields.resolve() if args.prior_fields else None)
