"""Check General counted UTF-8 operations on a staged fields archive."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil
import sys

from library import archive_info, run, write_json


HERE = Path(__file__).resolve().parent
EXPECTED = b'UTF-8 validation and codepoints passed\n'
EXPORTS = {
    'validate_utf8': ('bool', 'ordinary-v2', []),
    'count_codepoints': ('int64', 'managed-v1', []),
    'codepoint_at': ('int64', 'managed-v1', ['index']),
    'slice_codepoints': ('string', 'managed-v1', ['start', 'length']),
}


def check_slice_rollback(stage, work, launcher, archive, profile, flags):
    sys.path.insert(0, str(HERE.parent))
    from rollback import compile_probe, run as inject

    project = work / f'rollback-{profile}'
    project.mkdir()
    write_json(project / 'module.json', dict(name='utf8_slice_rollback', general_api=True, sources=['main.phs']))
    (project / 'main.phs').write_text(r'''$prior string = "prior";
try {
    $prior = string_utf8_slice_codepoints("é past the inline text storage capacity\0😀", 1, 200);
} finally {
    echo $prior;
}
''')
    built = run(launcher, 'build', project, *flags)
    probe = work / f'probe-{profile}'
    probe.mkdir()
    (probe / 'gen').symlink_to(project / f'.scpp/{profile}/compiler/generated', target_is_directory=True)
    artifact_names = run('ar', 't', archive).stdout.decode().splitlines()
    members = [stage / 'fields-build/library-llvm' / Path(name).with_suffix('.ll') for name in artifact_names]
    assert all(member.is_file() for member in members), archive
    executable = compile_probe(probe, probe, True, provider_units=members)
    environment = os.environ | {'ASAN_OPTIONS': 'halt_on_error=1:detect_leaks=0'}
    total, normal = inject(executable, 0, environment)
    assert total > 0 and normal == run(built.stdout.decode().strip()).stdout
    assert normal == " past the inline text storage capacity\0😀".encode()
    for attempt in range(1, total + 1):
        assert inject(executable, attempt, environment)[1] == b'prior', attempt
    print(f'{profile}: {total} slice allocation denials preserved the prior destination with zero live allocations.')


def qualify(stage, work, preview, prior_fields):
    work.mkdir()
    project = work / 'consumer'
    shutil.copytree(HERE / 'validate_utf8', project)
    names = ['main.phs', 'helpers.cpp', 'helpers.js', 'helpers.py']
    write_json(project / 'module.json', dict(name='utf8_check', general_api=True, sources=names))
    launcher = stage / 'scpp'
    fields = stage / 'runtime_2/fields'
    pin, package, interface = archive_info(fields)
    roles = {name: interface['functions']['fields\\' + name] for name in EXPORTS}
    for name, role in roles.items():
        result, abi, bounds = EXPORTS[name]
        assert (role['result'], role['abi']) == (result, abi), role
        assert role['parameters'] == [dict(name='input', mode='readonly_reference', type='string'),
                                       *(dict(name=bound, mode='value', type='int64') for bound in bounds)], role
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
        for name, required in zip(names, (list(roles), ['validate_utf8', 'count_codepoints'],
                                         ['validate_utf8', 'codepoint_at'], ['validate_utf8', 'slice_codepoints']), strict=True):
            source = (generated / manifest['sources'][f'utf8_check/{name}']).read_text()
            for operation in required:
                role = roles[operation]
                abi_result = 'i64' if role['result'] == 'string' else '{ i64, i64 }'
                assert f'call {abi_result} @{role["symbol"]}(ptr ' in source
                assert f'define {abi_result} @{role["symbol"]}(' not in source
        dynamic = run('readelf', '-d', built.stdout.decode().strip()).stdout
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dynamic) == [b'libc.so.6'], dynamic
        archive, = archives
        check_slice_rollback(stage, work, launcher, archive, profile, flags)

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

    (visibility / 'main.phs').write_text('echo string_utf8_slice_codepoints("x", 0);\n')
    write_json(visibility / 'module.json', dict(name='visibility', general_api=True, sources=['main.phs']))
    denial = run(launcher, 'check', visibility, code=1)
    assert b'Argument count mismatch for function: string_utf8_slice_codepoints' in denial.stderr, denial

    if prior_fields is not None:
        old_pin, old_package, old_interface = archive_info(prior_fields)
        assert r'fields\slice_codepoints' not in old_interface['functions']
        assert old_interface['target'] == interface['target']
        shutil.copytree(old_package, fields / old_pin, dirs_exist_ok=True)
        selector = fields / 'module.json'
        original = selector.read_bytes()
        try:
            selector.write_bytes((prior_fields / 'module.json').read_bytes())
            old = run(launcher, 'check', project, code=1)
            assert b'Unknown function: string_utf8_codepoint_count' in old.stderr, old
            (visibility / 'main.phs').write_text('echo str_decrement("b");\n')
            write_json(visibility / 'module.json', dict(name='visibility', sources=['main.phs']))
            assert run(launcher, 'run', visibility).stdout == b'a'
            if r'fields\validate_utf8' in old_interface['functions']:
                (visibility / 'main.phs').write_text('echo string_utf8_is_valid("é") ? "yes" : "no";\n')
                write_json(visibility / 'module.json', dict(name='visibility', general_api=True, sources=['main.phs']))
                assert run(launcher, 'run', visibility).stdout == b'yes'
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
