"""Qualify Core hexadecimal and numeric unsigned stable string fingerprints."""

import argparse
import json
from pathlib import Path
import shutil

from library import archive_info, run, write_json


HERE = Path(__file__).resolve().parent
HEX = (
    b'cbf29ce484222325|e71fa2190541574b|07f89207b4ba08a4|fb029919a1274bf2|'
    b'a87dfbefd9dc66f1|4242dc5249c33625|73816d8941dc7560\n'
)
WORD = (
    b'14695981039346656037|16654208175385433931|574369514284255396|18087187388830272498|'
    b'12141137178031580913|4774620800949106213|8323054022640301408\n'
)
EXPORT = r'fields\fingerprint_hex'
GATES = {
    'phs': 'function sample(): string { return hash_string("abc"); }\n',
    'cpp': 'string sample() { return hash_string("abc"); }\n',
    'js': 'function sample(): string { return hash_string("abc"); }\n',
    'py': 'def sample() -> string:\n    return hash_string("abc")\n',
}


def native_result(preview, project, work):
    bundle = work / 'preview'
    executable = work / 'preview-hash'
    layout = preview / 'build/clang/native-layout/facts.json'
    run('php8.5', preview / 'compiler/main.php', 'project', project, layout, bundle, '--native-reference', '--ir-cpp')
    units = json.loads((bundle / 'manifest.json').read_text())['translation_units']
    run('clang++-18', '-std=c++23', '-stdlib=libc++', '-O1', '-isystem', preview / 'runtime/generated/public',
        *(bundle / file for file in units), preview / 'build/clang/libscpp_runtime.a', '-lpthread', '-o', executable)
    return run(executable)


def qualify(stage, work, preview, prior_fields):
    work.mkdir()
    launcher = stage / 'scpp'
    fields = stage / 'runtime_2/fields'
    pin, package, interface = archive_info(fields)
    role = interface['functions'][EXPORT]
    assert (role['result'], role['abi']) == ('string', 'managed-v1'), role
    assert role['parameters'] == [dict(name='input', mode='readonly_reference', type='string')], role
    archives = {package / (archive + '.a') for archive in interface['archives']}

    for numeric in (False, True):
        name = 'stable_word' if numeric else 'stable_hex'
        project = work / name
        shutil.copytree(HERE / 'stable_hash', project)
        config = dict(name=name, general_api=True, sources=['main.phs'])
        expected = HEX
        if numeric:
            config['sources'].append('word.phs')
            config['dependencies'] = {'runtime': {'modules': ['numeric']}}
            with (project / 'main.phs').open('a') as main:
                main.write('report_hash_words();\n')
            expected += WORD
        write_json(project / 'module.json', config)

        for profile, flags in [('debug', []), ('release', ['--release'])]:
            built = run(launcher, 'build', project, *flags)
            assert not built.stderr, built
            observed = run(built.stdout.decode().strip())
            assert (observed.stdout, observed.stderr) == (expected, b''), observed

            generated = project / f'.scpp/{profile}/compiler/generated'
            manifest = json.loads((generated / 'llvm-manifest.json').read_text())
            assert manifest['format'] == 'scpp-llvm-text-v1', manifest
            assert archives <= set(map(Path, manifest['link_inputs'])), manifest
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            assert not any(manifest['adapters'].values()), manifest
            source = (generated / manifest['sources'][f'{name}/main.phs']).read_text()
            assert f'call i64 @{role["symbol"]}(ptr ' in source
            if numeric:
                word = (generated / manifest['sources'][f'{name}/word.phs']).read_text()
                assert 'call i64 @physical.text.word_fingerprint(ptr ' in word

        if numeric and preview is not None:
            observed = native_result(preview, project, work)
            assert (observed.stdout, observed.stderr) == (expected, b''), observed

    visibility = work / 'visibility'
    visibility.mkdir()
    for extension, body in GATES.items():
        name = f'probe.{extension}'
        (visibility / 'main.phs').write_text('return 0;\n')
        (visibility / name).write_text(body)
        write_json(visibility / 'module.json', dict(name='visibility', sources=['main.phs', name]))
        observed = run(launcher, 'check', visibility, code=0 if extension == 'cpp' else 1)
        if extension == 'cpp':
            assert not observed.stderr, observed
        else:
            assert b'Unknown function: hash_string' in observed.stderr, observed
    write_json(visibility / 'module.json', dict(name='visibility', general_api=True, sources=['main.phs']))
    (visibility / 'main.phs').write_text('echo stable_hash_string_u64("abc");\n')
    denial = run(launcher, 'check', visibility, code=1)
    assert b'Function stable_hash_string_u64 requires module runtime-numeric' in denial.stderr, denial

    if prior_fields is not None:
        old_pin, old_package, old_interface = archive_info(prior_fields)
        assert EXPORT not in old_interface['functions']
        assert old_interface['target'] == interface['target']
        shutil.copytree(old_package, fields / old_pin, dirs_exist_ok=True)
        selector = fields / 'module.json'
        original = selector.read_bytes()
        try:
            selector.write_bytes((prior_fields / 'module.json').read_bytes())
            denial = run(launcher, 'check', work / 'stable_hex', code=1)
            assert b'Unknown function: hash_string' in denial.stderr, denial
            (visibility / 'main.phs').write_text('echo string_utf8_codepoint_at("é", 0);\n')
            assert run(launcher, 'run', visibility).stdout == b'233'
        finally:
            selector.write_bytes(original)
        assert run(launcher, 'run', work / 'stable_hex').stdout == HEX

    print(f'Stable string fingerprints passed on fields {pin} in Debug and Release.')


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
