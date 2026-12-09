"""Execute incremental and independently rebuilt cross-file async applications."""
import argparse
import hashlib
import json
import subprocess
import tempfile
import time
from pathlib import Path

from strings_native import ROOT, run, success, write_build
from native_build import qualified_ninja
from collection_goal_native import revisions


def build(directory, fixture):
    directory.mkdir(parents=True, exist_ok=True)
    # Mirror publication retirement in the native fixture's incremental build directory.
    for old in (directory / 'units').rglob('*'):
        if old.suffix in {'.cpp', '.hpp'} and old.relative_to(directory).as_posix() not in fixture['files']:
            old.unlink()
    group = directory / 'units' / 'async_methods.cpp'
    group_obj = directory / ('unit-' + hashlib.sha256(str(group.resolve()).encode()).hexdigest() + '.o')
    prior_stamp = group_obj.stat().st_mtime_ns if group_obj.exists() else None
    units = []
    for name, text in fixture['files'].items():
        path = directory / name
        path.parent.mkdir(parents=True, exist_ok=True)
        if not path.exists() or path.read_text() != text:
            path.write_text(text)
        if path.suffix == '.cpp':
            units.append(path)
    cmd = write_build(directory, units)
    cmd[2] = '8'
    graph = directory / 'build.ninja'
    graph.write_text(graph.read_text().replace(' -MD ', ' -ftime-trace -MD '))
    start = time.perf_counter()
    with qualified_ninja(cmd, directory) as invocation:
        success(run(invocation, directory))
    wall = (time.perf_counter() - start) * 1000
    result = subprocess.run([directory / 'program'], capture_output=True)
    assert (result.returncode, result.stdout.hex(), result.stderr) == (fixture['exit'], fixture['stdout_hex'], fixture['stderr'].encode()), result
    totals = {'Frontend': 0, 'Backend': 0}
    compiled = []
    for src in units:
        obj = 'unit-' + hashlib.sha256(str(src.resolve()).encode()).hexdigest()
        trace = directory / (obj + '.json')
        if trace.exists():
            compiled.append(src.name)
            for event in json.loads(trace.read_text())['traceEvents']:
                name = event['name'].removeprefix('Total ')
                if event['name'].startswith('Total ') and name in totals:
                    totals[name] += event['dur'] / 1000
            trace.unlink()
        deps = success(run(['ninja', '-t', 'deps', obj + '.o'], directory)).stdout
        headers = {Path(line.strip()).name for line in deps.splitlines()[1:]}
        assert not headers.intersection({'async_core.hpp', 'thread', 'condition_variable', 'queue', 'mutex'})
        body = src.read_text()
        assert ('async_timer.hpp' in headers) == ('::delay_ms(' in body)
        assert not any(h.startswith('wait_') and h.endswith('.hpp') for h in headers)
        needs_frame = 'co_return' in body or 'std::coroutine_handle<' in body
        if not needs_frame and src != group:
            assert 'coroutine' not in headers, src
    links = [line.split('\t') for line in (directory / '.ninja_log').read_text().splitlines()[1:]
             if line.split('\t')[3] == 'program']
    link = links[-1]
    return dict(group_reused=group in units and prior_stamp == group_obj.stat().st_mtime_ns,
                compiler_ms=fixture['compiler_ms'], native_ms=wall, objects=len(compiled),
                frontend_ms=totals['Frontend'], llvm_ms=totals['Backend'], link_ms=int(link[1])-int(link[0]))


def prove_callback_and_alias(work):
    work.mkdir(exist_ok=True)
    leaf = 'async function leaf():int { await async_sleep_ms(1); echo "L"; return 2; }'
    parent = """
        function apply(callback<int,int> $op):int { return $op(3); }
        function &choose(int &$slot, int $n):int { echo "S"; $slot += $n; return $slot; }
        async function parentValue():int {
            $value int = (await leaf() + 1) + apply(function(int $x):int { echo "C"; return $x; });
            $alias =& choose($value, await leaf() + 1);
            $alias += 1;
            return $value;
        }
    """
    revisions(work, 'php', dict(main='echo await parentValue(); return 8;', parent=parent, leaf=leaf), [
        (None, None, b'LCLS10'),
        (None, None, b'LCLS10'),
        ('leaf', leaf.replace('return 2;', 'return 4;'), b'LCLS14'),
    ])


def prove(work, legacy=False, cases=()):
    work.mkdir(parents=True, exist_ok=True)
    prove_callback_and_alias(work / 'callback-and-alias')
    path = work / 'fixtures.json'
    flags = ['--legacy-cpp'] if legacy else []
    success(run(['php', ROOT / 'compiler/tests/async.php', path, *flags]))
    fixtures = json.loads(path.read_text())
    if cases:
        assert not legacy, 'The legacy rebuild counts require the complete fixture sequence'
        assert set(cases) <= fixtures.keys(), set(cases) - fixtures.keys()
    report = {}
    previous = {}
    for key, fixture in fixtures.items():
        if cases and key not in cases:
            continue
        flavor, step = key.split('_')
        report[key] = build(work / flavor, fixture)
        if legacy:
            assert report[key]['objects'] == fixture['objects'], (key, report[key])
        elif previous.get(flavor) == fixture['files']:
            assert report[key]['objects'] == 0, (key, report[key])
        previous[flavor] = fixture['files']
        if legacy and flavor.endswith('params') and int(step) in (83, 89):
            assert report[key]['group_reused'], (key, 'expected grouped object reuse')
        if legacy and flavor.endswith('params') and int(step) == 90:
            symbols = success(run(['nm', '-C', work / flavor / 'program'])).stdout
            assert 'scpp_async_task_' not in symbols
        build(work / ('fresh-' + key), {**fixture, 'files': fixture['fresh_files']})
    (work / 'timings.json').write_text(json.dumps(report, indent=2))
    print(json.dumps(report, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path)
    parser.add_argument('--legacy-cpp', action='store_true', help='replay the historical task-publication baseline')
    parser.add_argument('--cases', nargs='+', default=(), help='execute selected replay fixtures')
    parser.add_argument('--quick', action='store_true', help='check callback, alias and edit recovery')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-async-native-') as temporary:
        work = args.output.resolve() if args.output else Path(temporary)
        if args.quick:
            prove_callback_and_alias(work)
        else:
            prove(work, args.legacy_cpp, args.cases)
