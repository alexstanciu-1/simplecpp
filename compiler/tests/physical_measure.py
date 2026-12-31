"""Run on dev002 with two published reference checkouts, then an unused output path."""
import json
import os
from pathlib import Path
import re
import shutil
import statistics
import subprocess
import sys
import time

here = Path(__file__).resolve().parent
base, final, work = map(lambda value: Path(value).resolve(), sys.argv[1:])
work.mkdir()
app = work / 'input'
app.mkdir()
fixture = here / 'compiler_capabilities/unified_composition'
for source in ['module.json', 'ops.phs']:
    shutil.copy(fixture / source, app)
shutil.copy(fixture / 'workload.inc', app / 'main.phs')
driver = here.parents[1] / 'experiments/generic_visibility/driver.cpp'
env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
flags = ['clang++', '-std=c++23', '-stdlib=libc++', '-O2', '-g0', '-Iruntime/generated/public']


def run(cmd, root):
    return subprocess.check_output(cmd, cwd=root, env=env, text=True)


def sample(root, backend, dest):
    dest.mkdir()
    start = time.perf_counter_ns()
    row = json.loads(run(['php', here / 'physical_measure.php', root, backend, app, dest], root))
    emitted = time.perf_counter_ns()
    sources = sorted(dest.iterdir())
    objects = []
    for path in [driver, *sources]:
        obj = dest / (path.stem + '.o')
        args = (['-DCPP'] if backend == 'cpp' else []) if path == driver else ['-Dmain=scpp_unused_main']
        run(flags + args + ['-ftime-trace', '-c', path, '-o', obj], root)
        objects.append(obj)
    linked = time.perf_counter_ns()
    libs = ['build/clang/libscpp_llvm_support.a', 'build/clang/libscpp_runtime.a']
    if (root / 'build/clang/libscpp_json.a').is_file():
        libs.insert(1, 'build/clang/libscpp_json.a')
    run(flags + ['-fuse-ld=lld', '-Wl,--threads=1', *objects, *libs, '-o', dest / 'run'], root)
    end = time.perf_counter_ns()
    row.update(compiler_ms=(emitted-start)/1e6, native_ms=(end-emitted)/1e6,
               link_ms=(end-linked)/1e6, overall_ms=(end-start)/1e6)
    for obj in objects:
        events = json.loads(obj.with_suffix('.json').read_bytes())['traceEvents']
        for field in ('Frontend', 'Backend', 'Optimizer', 'CodeGenPasses'):
            row[field] = row.get(field, 0) + sum(e.get('dur', 0) for e in events if e['name'] == 'Total ' + field) / 1000
    data = b''.join(path.read_bytes() for path in sources)
    row['source_bytes'] = len(data)
    declaration = rb'^static constexpr scpp_generic::\w*descriptor g_' if backend == 'cpp' else rb'^@g_\w+ = private constant .*%g\.desc'
    row['descriptors'] = len(re.findall(declaration, data, re.M))
    assert row['descriptors'] > 0
    durations = []
    for seed in range(1, 8):
        times = list(map(float, run([dest / 'run', str(seed)], root).split()))
        assert len(times) == 9
        durations.append(sum(times) * 250000 / 1e6)
    row['execution_ms'] = statistics.median(durations)
    return row


samples = {}
for i in range(6):
    for backend in ['cpp', 'llvm']:
        for name, root in [('baseline', base), ('candidate', final)][::1 if i % 2 else -1]:
            key = backend + '-' + name
            result = sample(root, backend, work / f'{key}-{i}')
            if i:
                samples.setdefault(key, []).append(result)
            print(key, i, result, flush=True)
(work / 'samples.json').write_text(json.dumps(samples, indent=2))
summary = {k: {field: statistics.median(r[field] for r in rows) for field in rows[0]} for k, rows in samples.items()}
for backend in ['cpp', 'llvm']:
    for field in ['bodies', 'descriptors']:
        assert summary[backend + '-baseline'][field] == summary[backend + '-candidate'][field]
(work / 'medians.json').write_text(json.dumps(summary, indent=2))
