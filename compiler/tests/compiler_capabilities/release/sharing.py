"""Check grouped local algorithms against installed collection providers."""
import argparse
import json
from pathlib import Path
import re
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from run import FLAGS, ROOT, execute, run

# Count definitions before optimization. Provider declarations and calls are
# excluded, even when a specialized application body uses a shared SDK method.
SYMBOL = r'(scpp_g_\w+|fn_Q_\w+_generic(?:_record)?_\w+)'
DEFINITIONS = {
    'llvm': r'^define [^@\n]*@' + SYMBOL + r'\(',
    'cpp': r'^[^\n();{}]*\b' + SYMBOL + r'\([^;\n]*\) \{',
}


FAMILIES = {
    'sharing': ('write_slot', 'replace_first', 'put_value', 'forward_put', 'diagonal', 'visit',
                'last_value', 'update_one', 'nested', 'Q_6_Bucket_member_5_first', 'Q_6_Bucket_member_6_change'),
    'owned': ('row', 'deep', 'by_key', 'by_index', 'both', 'build', 'make_map', 'project', 'grow', 'relay',
              'Q_5_Entry_member_4_read'),
}


def inventory(gen, backend, fixture):
    names = []
    suffix = '*.ll' if backend == 'llvm' else '*.cpp'
    for path in gen.rglob(suffix):
        names.extend(re.findall(DEFINITIONS[backend], path.read_text(), re.M))
    assert len(set(names)) == len(names), names
    shared = sorted(name for name in names if name.startswith('scpp_g_'))
    concrete = sorted(set(names) - set(shared))
    families = FAMILIES[fixture]
    assert shared == sorted('scpp_g_' + name for name in families) and not concrete, names
    print(backend, len(shared), 'shared,', len(concrete), 'concrete')
    return dict(shared=shared, concrete=concrete)


def verify(work, fixture='sharing'):
    app = work / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    source = (HERE / (fixture + '.phs')).read_text()
    if fixture == 'owned':
        definitions, entry, main = source.partition('function check():void')
        assert entry
        (app / 'ops.phs').write_text(definitions)
        source = entry + main
    (app / 'main.phs').write_text(source)
    config = work / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, jobs=2, cache=str(work / 'cache'))))
    facts = ROOT / 'build/clang/native-layout/facts.json'
    results = {}
    for backend in ('llvm', 'cpp'):
        out = work / backend
        options = [] if backend == 'llvm' else ['--ir-cpp']
        report = run('php', 'compiler/main.php', 'build', app, facts, out / 'gen', out / 'bin', config, *options)
        if backend == 'llvm':
            native = json.loads(report.stdout)
            bundle = json.loads(Path(native['manifest']).read_text())
            assert bundle['format'] == 'scpp-llvm-text-v1' and not native['native']['cpp_objects']
            assert not bundle['bindings'] and not any(bundle['adapters'].values())
        execute(out / 'bin/program', 'passed')
        if fixture == 'owned':
            failed = run(out / 'bin/program', 'bounds', status=1)
            assert (failed.stdout, failed.stderr) == ('', 'sequence_index_out_of_range\n'), failed
        results[backend] = inventory(out / 'gen', backend, fixture)
        (out / 'symbols.json').write_text(json.dumps(results[backend], indent=2) + '\n')
    assert results['cpp'] == results['llvm'], results


def check_runtime_2_inventory(app, mode, fixture):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest_path = generated / 'llvm-manifest.json'
    manifest = json.loads(manifest_path.read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources')), manifest
    assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
    sources = [key for key in manifest['sources'] if key.startswith(f'r03-{fixture}/')]
    assert sorted(sources) == ([f'r03-{fixture}/main.phs', f'r03-{fixture}/ops.phs'] if fixture == 'owned'
                               else [f'r03-{fixture}/main.phs']), sources
    ir = '\n'.join((generated / manifest['sources'][key]).read_text() for key in sources)
    shared = re.findall(r'^define i64 @fn_g\.([^ (]+)\(', ir, re.M)
    concrete = re.findall(r'^define [^@\n]+@fn_Q_\w+_generic(?:_record)?_\w+\(', ir, re.M)
    assert sorted(shared) == sorted(FAMILIES[fixture]) and not concrete, (shared, concrete)
    return manifest_path, {key: (generated / manifest['sources'][key]).read_bytes() for key in sources}


def verify_runtime_2(work, sdk):
    launcher = sdk / 'scpp'
    for fixture in FAMILIES:
        app = work / fixture
        app.mkdir(parents=True)
        source = (HERE / f'{fixture}.phs').read_text()
        sources = ['main.phs']
        if fixture == 'owned':
            definitions, entry, main = source.partition('function check():void')
            assert entry
            (app / 'ops.phs').write_text(definitions)
            sources.append('ops.phs')
            source = entry + main
        entry = app / 'main.phs'
        entry.write_text(source)
        (app / 'module.json').write_text(json.dumps({'name': f'r03-{fixture}', 'general_api': True, 'sources': sources}))
        for mode, flags in (('debug', ()), ('release', ('--release',))):
            program = Path(run(launcher, 'build', app, *flags).stdout.strip())
            execute(program, 'passed')
            check_runtime_2_inventory(app, mode, fixture)
            needed = run('readelf', '-d', program).stdout
            assert re.findall(r'\(NEEDED\).*\[(.*?)\]', needed) == ['libc.so.6'], needed
            if fixture == 'owned':
                bounds = run(program, 'bounds', status=1)
                assert (bounds.stdout, bounds.stderr) == ('', 'sequence_index_out_of_range\n'), bounds
            print(f'{fixture} {mode}: 11 application shared definitions, zero concrete generic definitions.', flush=True)
        if fixture == 'owned':
            verify_runtime_2_recovery(work, launcher, app, entry, source)


def verify_runtime_2_recovery(work, launcher, app, entry, source):
    edited_source = source.replace('echo row<string>($rows,1);', 'echo row<string>($rows,0);')
    assert edited_source != source
    entry.write_text(edited_source)
    edited = Path(run(launcher, 'build', app).stdout.strip())
    changed = run(edited, 'bounds')
    assert changed.stdout == 'a long managed string surviving the intermediate ownerpassed', changed
    manifest, changed_ir = check_runtime_2_inventory(app, 'debug', 'owned')
    warm = {path: path.read_bytes() for path in (edited, manifest)}
    (app / 'ops.phs').rename(work / 'saved-ops.phs')
    rejected = run(launcher, 'build', app, status=1)
    assert 'ops.phs' in rejected.stderr, rejected
    assert all(path.read_bytes() == contents for path, contents in warm.items())
    (work / 'saved-ops.phs').rename(app / 'ops.phs')
    restored = Path(run(launcher, 'build', app).stdout.strip())
    assert run(restored, 'bounds').stdout == changed.stdout
    _, restored_ir = check_runtime_2_inventory(app, 'debug', 'owned')
    fresh = work / 'fresh'
    shutil.copytree(app, fresh, ignore=shutil.ignore_patterns('.scpp', 'build', 'module.sources.json'))
    fresh_program = Path(run(launcher, 'build', fresh).stdout.strip())
    assert run(fresh_program, 'bounds').stdout == changed.stdout
    _, fresh_ir = check_runtime_2_inventory(fresh, 'debug', 'owned')
    assert changed_ir == restored_ir == fresh_ir
    print('Split-file edit, rejected source removal and restored build matched fresh LLVM IR.', flush=True)


if __name__ == '__main__':
    assert __debug__
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--runtime2-stage', type=Path)
    args = parser.parse_args()
    work = args.work.resolve()
    if args.runtime2_stage:
        verify_runtime_2(work, args.runtime2_stage.resolve())
    else:
        verify(work)
        verify(work / 'owned', 'owned')
