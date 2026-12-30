"""R03 H01–H04. Run horizontal.py WORK from a wide SDK checkout on dev002.

Each installed consumer uses the standard provider. Select LLVM by omission,
and C++ explicitly. Pass a new directory outside the checkout for evidence.
"""
import json
from pathlib import Path
import re
import runpy
import subprocess
import sys

TESTS = Path('compiler/tests/compiler_capabilities')
FIXTURES = runpy.run_path(TESTS / 'run.py')
SDK = runpy.run_path(TESTS / 'standard_collections/run.py')
run = SDK['run']


def compile_app(app, out, target, rejection=None):
    cmd = ['php', 'compiler/main.php', 'build', app, 'build/clang/native-layout/facts.json',
           out / 'gen', out / 'bin', out.parent / 'toolchain.json']
    if target == 'cpp':
        cmd.append('--ir-cpp')
    result = run(*cmd, status=1 if rejection else 0)
    if rejection:
        assert re.search(r'main\.phs:1:\d+:', result.stderr) and rejection in result.stderr, result.stderr
        assert 'Fatal error' not in result.stderr and not (out / 'bin/program').exists(), result.stderr
        return
    report = json.loads(result.stdout)
    manifest = json.loads(Path(report['manifest']).read_text())
    if target == 'llvm':
        assert manifest['format'] == 'scpp-llvm-text-v1' and not report['native']['cpp_objects']
        assert not manifest['bindings'] and not any(manifest['adapters'].values())
        assert not manifest['native_sources'] and not manifest['support_sources']
    else:
        assert manifest['translation_units']
    return out / 'bin/program'


def observe(program, count, label, stdout, stderr):
    actual = subprocess.run([program, *(['arg'] * count)], capture_output=True, timeout=10)
    expected = (1 if stderr else 0, stdout, stderr)
    assert (actual.returncode, actual.stdout, actual.stderr) == expected, (label, actual, expected)


def replay(work):
    work.mkdir()
    (work / 'toolchain.json').write_text(json.dumps(dict(cxx='clang++', flags=SDK['FLAGS'],
                                                        jobs=3, cache=str(work / 'cache'))))
    batch = work / 'writes'
    batch.mkdir()
    cases, rejects = json.loads(run('php', Path(__file__).with_suffix('.php'), batch).stdout)
    families = {
        'H01': 'integer_enums floating_boolean null_presence scalar_local_writes scalar_payload_enums '
               'owned_strings numeric_payloads nullable_results generalized_results',
        'H02': 'global_writes record_references inline_structs value_storage value_construction value_copy '
               'value_move record_field_reads scalar_field_writes managed_field_writes carrier_value_arguments '
               'owner_construction owner_formation owner_collection_storage owner_capture_lifetime required_owner_initialization',
        'H03': 'integer_control void_never generator_finally async_delivery',
    }
    fixtures = [(rule, name) for rule, names in families.items() for name in names.split()]
    assert sorted(name for _, name in fixtures) == sorted(FIXTURES['FIXTURE_NAMES'])
    failures = []
    for _, name in fixtures:
        (work / name).mkdir()
        FIXTURES['stage_fixture'](name, work / name)
    peers = work / 'peers'
    peers.mkdir()
    (peers / 'module.json').write_text('{"entry":"main.phs"}')
    (peers / 'main.phs').write_bytes(Path(__file__).with_name('horizontal_peers.phs').read_bytes())
    for target in ('llvm', 'cpp'):
        program = compile_app(peers, work / ('peers-' + target), target)
        observe(program, 0, 'peer evaluation and active alternatives', b'Rok', b'')
        for rule, name in fixtures:
            try:
                program = compile_app(work / name, work / (name + '-' + target), target)
                observe(program, 0, name, FIXTURES['SUCCESS_OUTPUT'].get(name, b''), b'')
                for n, stdout, stderr in FIXTURES['RUNTIME_FAILURES'].get(name, []):
                    observe(program, n, name, stdout, stderr)
                print(target, rule, name, 'passed', flush=True)
            except (AssertionError, RuntimeError) as error:
                print(target, rule, name, 'failed', error, flush=True)
                failures.append((target, rule, name))
        for i, (name, case) in enumerate(rejects.items()):
            app = work / f'denied-{target}-{i}'
            app.mkdir()
            (app / 'main.phs').write_text(case['source'])
            (app / 'module.json').write_text('{"entry":"main.phs"}')
            compile_app(app, work / f'reject-{target}-{i}', target, case['reject'])
        print(target, 'H04', len(rejects), 'diagnostics passed', flush=True)
        program = compile_app(batch, work / ('writes-' + target), target)
        for i, (label, case) in enumerate(cases.items()):
            error = (case['error'] + '\n').encode() if case['error'] else b''
            observe(program, i, label, case['output'].encode(), error)
        print(target, 'H01/H02', len(cases), 'state and alias checks passed', flush=True)

    assert not failures, failures


if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('Assertions required')
    replay(Path(sys.argv[1]).resolve())
