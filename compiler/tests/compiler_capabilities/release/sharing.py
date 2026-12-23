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


def inventory(gen, backend):
    names = []
    suffix = '*.ll' if backend == 'llvm' else '*.cpp'
    for path in gen.rglob(suffix):
        names.extend(re.findall(DEFINITIONS[backend], path.read_text(), re.M))
    assert len(set(names)) == len(names), names
    shared = sorted(name for name in names if name.startswith('scpp_g_'))
    concrete = sorted(set(names) - set(shared))
    assert 'scpp_g_write_slot' in shared, names
    for family in ('replace_first', 'put_value', 'forward_put', 'diagonal', 'visit',
                   'last_value', 'update_one', 'nested'):
        prefix = f'fn_Q_0__internal_7_generic_internal_{len(family)}_{family}_internal_'
        assert 'scpp_g_' + family in shared or any(name.startswith(prefix) for name in concrete), (family, names)
    for member in ('first', 'change'):
        suffix = f'_member_{len(member)}_{member}'
        assert any('_Bucket_' in name and name.endswith(suffix) for name in names), (member, names)
    print(backend, len(shared), 'shared,', len(concrete), 'concrete')
    return dict(shared=shared, concrete=concrete)


def verify(work):
    app = work / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text('{"entry":"main.phs"}')
    (app / 'main.phs').write_bytes((HERE / 'sharing.phs').read_bytes())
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
        results[backend] = inventory(out / 'gen', backend)
        (out / 'symbols.json').write_text(json.dumps(results[backend], indent=2) + '\n')
    assert results['cpp'] == results['llvm'], results


if __name__ == '__main__':
    assert __debug__
    verify(Path(sys.argv[1]).resolve())
