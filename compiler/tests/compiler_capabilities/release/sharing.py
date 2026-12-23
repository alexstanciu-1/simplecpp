"""Check grouped local algorithms against the installed collection provider on dev002."""
import json
from pathlib import Path
import re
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


def inventory(gen, backend, fixture):
    names = []
    suffix = '*.ll' if backend == 'llvm' else '*.cpp'
    for path in gen.rglob(suffix):
        names.extend(re.findall(DEFINITIONS[backend], path.read_text(), re.M))
    assert len(set(names)) == len(names), names
    shared = sorted(name for name in names if name.startswith('scpp_g_'))
    concrete = sorted(set(names) - set(shared))
    if fixture == 'sharing':
        families = ('write_slot', 'replace_first', 'put_value', 'forward_put', 'diagonal', 'visit',
                    'last_value', 'update_one', 'nested', 'Q_6_Bucket_member_5_first', 'Q_6_Bucket_member_6_change')
    else:
        families = ('row', 'deep', 'by_key', 'by_index', 'both', 'build', 'make_map', 'project', 'grow', 'relay',
                    'Q_5_Entry_member_4_read')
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


if __name__ == '__main__':
    assert __debug__
    work = Path(sys.argv[1]).resolve()
    verify(work)
    verify(work / 'owned', 'owned')
