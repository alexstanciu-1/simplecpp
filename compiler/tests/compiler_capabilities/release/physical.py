"""Run from the checkout root with a published standard SDK.

    python3 -B compiler/tests/compiler_capabilities/release/physical.py WORK [--sanitize] [--libcxxabi-workaround]

Compile the provider before any consumer exists. Both emitters must use its
installed symbols for types whose size and ownership the provider cannot know.
"""
import argparse
import json
from pathlib import Path
import re
import shutil
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from library_clients import build
from run import CHECK, FLAGS, Client, ROOT, run

LIBRARY = """
export function copy_ref<T>(const T &$x):T {return $x;}
export function plus_ten<T>(T $x):T where T:Integer {return $x+10;}
export function keep<T>(T $x):T {return $x;}
export function deep_copy<T>(T $x):T { $a T=$x; $b T=$a; return keep<T>($b); }
export function select_middle<A,B,C>(A $a,B $b,C $c):B {return $b;}
"""
CASES = {
    'physical': ('wide|fail|caught|drop7|end', ('keep', 'select_middle'), ('forward', 'relay')),
    'physical_checked': ('borrowed name longer than inline storage|255|drop',
                         ('copy_ref', 'plus_ten', 'select_middle'), ()),
    'physical_replace': ('original row retained after replacement|new row retained after clear|'
                         'original map|new map|left|right', ('keep',), ('exchange',)),
    'physical_budget': ('first managed string longer than inline', ('keep', 'deep_copy'), ('relay',)),
    'physical_large': ('left managed payload that outlives the source|right between the two large inline arrays|'
                       'right managed payload that outlives the source', ('keep', 'deep_copy'), ('relay',)),
}


def observe(program, expected, failure):
    result = run(program, cwd=program.parent, status=1 if failure else 0)
    assert result.stdout == expected and result.stderr == ('integer_cast_out_of_range\n' if failure else ''), result


def instrument(out, provider, links, package, mode):
    # Recompile the same IR with address checks. The already-built SDK is
    # uninstrumented. UBSan additionally observes the C++ application units.
    staging = out / 'instrument'
    staging.mkdir()
    sources = list((out / 'gen').rglob('*.cpp'))
    for i, unit in enumerate([*provider, *(out / 'gen').glob('*.ll')]):
        checked = staging / f'{i}.ll'
        checked.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2',
                                  unit.read_text(), flags=re.M))
        sources.append(checked)
    if mode == 'llvm':
        links.extend([package / 'independent.a', package / 'libscpp_llvm_support.a'])
    program = staging / 'program'
    run('clang++', *FLAGS, *CHECK, '-Wno-override-module', '-I', package, '-I', out / 'gen', *sources,
        '-Wl,--start-group', *dict.fromkeys(links), '-Wl,--end-group', '-o', program)
    return program


def check(work, sanitize, workaround):
    sdk = ROOT / 'build/clang/standard-sdk'
    package = sdk / json.loads((sdk / 'selection.json').read_text())['sha256']
    support = work / 'support'
    support.mkdir()
    (support / 'module.json').write_text(json.dumps(dict(name='support', kind='library', sources=['ops.phs'])))
    (support / 'ops.phs').write_text(LIBRARY)
    client = Client(work, ROOT, package, 'llvm')
    published = work / 'published'
    build(client, support, published, None)
    shutil.rmtree(support)
    shutil.move(published / 'bin', support)
    interface = json.loads(next(support.glob('*/interface.json')).read_text())
    symbols = {name: fn['abi']['symbol'] for name, fn in interface['functions'].items()}
    assert set(symbols) == {'keep', 'select_middle', 'deep_copy', 'copy_ref', 'plus_ten'}
    provider = list((published / 'gen/library-llvm').glob('*.ll'))
    definitions = re.findall(r'^define void @(scpp_g_\w+)\(', '\n'.join(p.read_text() for p in provider), re.M)
    assert sorted(definitions) == sorted(symbols.values()), definitions
    for name, (expected, imports, locals_) in CASES.items():
        app = work / name
        app.mkdir()
        (app / 'main.phs').write_text((HERE / (name + '.phs')).read_text())
        dependency = dict(support=dict(path='../support'))
        (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'],
                                                         dependencies=dependency)))
        for backend in [None, 'cpp']:
            mode = backend or 'llvm'
            out = work / (name + '-' + mode)
            report = build(client, app, out, backend)
            program = out / 'bin/program'
            observe(program, expected, name == 'physical_checked')
            manifest = json.loads(Path(report['manifest']).read_text())
            links = [Path(p).resolve() for p in manifest['link_inputs']]
            assert any(p.is_relative_to(support) for p in links)
            assert all(p.is_relative_to(support) or p.is_relative_to(package) for p in links)
            found = run('nm', '--defined-only', program).stdout.split()
            assert all(found.count(symbols[s]) == 1 for s in imports)
            if mode == 'llvm':
                assert not any(manifest['adapters'].values()) and not manifest['bindings']
                ir = '\n'.join(p.read_text() for p in (out / 'gen').glob('*.ll'))
                for algorithm in locals_:
                    assert ir.count(f'define void @scpp_g_{algorithm}(') == 1, algorithm
                concrete = re.findall(r'^define .*@fn_Q_\w*generic_internal_\d+_(\w+?)_internal_', ir, re.M)
                # The saved Block and the staged replacement each need over half a shared frame.
                assert concrete == (['exchange'] if name == 'physical_replace' else []), concrete
            if sanitize:
                checked = instrument(out, provider, links, package, mode)
                if workaround and name == 'physical_checked':
                    from fixture_sanitizers import exception_retry
                    checked = exception_retry(checked)
                observe(checked, expected, name == 'physical_checked')
                if checked.with_name('retries').exists():
                    print(name, mode, 'retried libc++abi exception destructor mismatch', flush=True)
            print(name, mode, 'passed', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--libcxxabi-workaround', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(dir=args.work) as trial:
        check(Path(trial).resolve(), args.sanitize, args.libcxxabi_workaround)
