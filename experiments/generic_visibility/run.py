"""Run from the repository root with Clang 18, LLD and the built runtime."""
import json
import os
from pathlib import Path
import random
import re
import statistics
import subprocess as sp
import sys
import time
from variants import transform, NAMES

src = Path(__file__).parent
root = Path(sys.argv[1]).absolute()
root.mkdir(parents=True, exist_ok=True)
cc = ['clang++', '-O2', '-g0', '-w', '-stdlib=libc++', '-std=c++23', '-Iruntime/generated/public']
libs = ['build/clang/libscpp_' + k + '.a' for k in ('llvm_support', 'json', 'runtime')]
modes = ['spec', 'shared', 'force', 'fixed', 'both']


def run(cmd, **kwargs):
    return sp.check_output(cmd, text=True, **kwargs)


def source_manifest(app, mode):
    """Prepare a separate marked control before timing the compiler."""
    if mode == 'spec':
        control = app.with_name(app.name + '-specialized')
        run(['php', 'compiler/tests/compiler_capabilities/specialize.php', app, control])
        app = control
    return app / 'module.json'


def generate(b, layout):
    inp = root / layout
    inp.mkdir(exist_ok=True)
    inputs = {n: (src / n).read_text() for n in ('leaf.phs', 'mid.phs', 'main.phs')}
    if layout == 'one':
        inputs = {'main.phs': '\n'.join(inputs.values())}
    for n, s in inputs.items():
        (inp / n).write_text(s)
    manifest = inp / 'module.json'
    manifest.write_text(json.dumps(dict(entry='main.phs', sources=list(inputs), general_api=True,
                                        dependencies={'runtime': {'modules': ['numeric']}})))
    for mode in ('spec', 'shared'):
        dest = root / (layout + b + mode)
        selected = source_manifest(inp, mode)
        start = time.perf_counter()
        metrics = json.loads(run(['php', 'compiler/tools/lowered_ir.php', b, selected, dest]))
        metrics['wall'] = (time.perf_counter() - start) * 1000
        (dest / 'metrics.json').write_text(json.dumps(metrics))
        if mode == 'spec':
            continue
        for variant in modes[2:]:
            directory = root / (layout + b + variant)
            directory.mkdir(exist_ok=True)
            count = 0
            for f in sources(dest):
                text = transform(f.read_text(), f.suffix == '.ll', variant)
                count += text.count('alwaysinline') + text.count('always_inline)) void scpp_g_')
                target = directory / f.relative_to(dest)
                target.parent.mkdir(exist_ok=True)
                target.write_text(text)
            if variant in ('force', 'both'):
                assert count == len(NAMES), (directory, count)
            if variant in ('fixed', 'both'):
                assert sum(f.read_text().count('_slow(') for f in sources(directory)) == 10


def sources(folder):
    return sorted([*folder.rglob('*.cpp'), *folder.rglob('*.ll')])


def build(key, inspect=False):
    layout, b, mode, lto = key.split('-')
    files = sources(root / (layout + b + mode))
    d = root / key
    d.mkdir(exist_ok=True)
    thin = ['-flto=thin'] if lto == 'thin' else []
    flags = cc + thin
    objects = []
    times = [0, 0, 0]
    start = time.perf_counter()
    for f in files:
        obj = d / (f.name + '.o')
        run(flags + ['-Dmain=scpp_unused_main', '-ftime-trace', '-ftime-trace-granularity=50', '-c', f, '-o', obj])
        objects.append(obj)
    linked = time.perf_counter()
    link = ['-Wl,--save-temps'] if inspect and thin else []
    run(flags + ['-fuse-ld=lld', '-Wl,--thinlto-jobs=1', '-Wl,--threads=1', *link,
                 root / (b + '.o'), *objects, *libs, '-o', d / 'run'])
    end = time.perf_counter()
    for f in files:
        events = json.loads((d / (f.name + '.json')).read_text())['traceEvents']
        trace = {e['name']: e.get('dur', 0) / 1000 for e in events}
        for i, stage in enumerate(('Frontend', 'Backend', 'Optimizer')):
            times[i] += trace.get('Total ' + stage, 0)
    if not inspect:
        return times + [(end - linked)*1000, (end - start)*1000]
    total = 0
    results = {}
    for f, obj in zip(files, objects):
        cmd = ['-Xclang', '-disable-llvm-passes', str(obj)+'.4.opt.bc'] if thin else ['-Dmain=scpp_unused_main', f]
        text = run(cc + ['-S', '-emit-llvm', *cmd, '-o', '-'])
        total += len(text)
        (d / (f.name + '.opt')).write_text(text)
        for name, body in re.findall(r'^define [^\n]*?fn_b(\w+?)\([^\n]*\n(.*?)^\}', text, re.S | re.M):
            results[name] = [body.count('@scpp_g_'), len(re.findall(r'(?:call|invoke) [^\n]*? %[^\s(]+\(', body)),
                             body.count('alloca i8, i64'), body.strip().startswith('ret i64')]
    assert len(results) == 9, results
    run(['strip', '-o', d / 'stripped', d / 'run'])
    size = int(next(l.split()[1] for l in run(['size', '-A', d / 'stripped']).splitlines() if l.startswith('.text ')))
    return [sum(f.stat().st_size for f in files), total, size, (d / 'stripped').stat().st_size, results]


def execute(key, seed):
    return list(map(float, run(['taskset', '-c', '6', root / key / 'run', str(seed)]).split()))


def measure(keys, action, n):
    samples = {k: [] for k in keys}
    rng = random.Random(17)
    for i in range(n):
        rng.shuffle(keys)
        for k in keys:
            samples[k].append(action(k, i))
    return {k: [round(statistics.median(col), 3) for col in zip(*v)] for k, v in samples.items()}


if __name__ == '__main__':
    keys = []
    for b in ('cpp', 'llvm'):
        run(cc + (['-DCPP'] if b == 'cpp' else []) + ['-c', src / 'driver.cpp', '-o', root / (b + '.o')])
        for layout in ('one', 'split'):
            generate(b, layout)
            keys.extend('-'.join([layout, b, m, l]) for l in ('plain', 'thin') for m in modes)
    info = {}
    for key in keys:
        info[key] = build(key, True)
        execute(key, -10000)
        print(key, info[key][:4], flush=True)
    (root / 'info.json').write_text(json.dumps(info))
    (root / 'build.json').write_text(json.dumps(measure(keys, lambda k, i: build(k), 5)))
    (root / 'time.json').write_text(json.dumps(measure(keys, lambda k, i: execute(k, i*37-125000), 15)))
