"""X1–X6. Use actual compiler output with the V1–V3 native runner and no transformations."""
from run import source_manifest, build, cc, execute, json, measure, os, root, run, src, time


def compile_program(key, iteration):
    layout, backend, mode, _ = key.split('-')
    dest = root / (layout + backend + mode)
    env = dict(os.environ, SCPP_GENERIC_VISIBILITY=mode)
    selected = source_manifest(root / layout, mode)
    start = time.perf_counter()
    report = json.loads(run(['php', 'compiler/tools/lowered_ir.php', backend,
                             selected, dest], env=env))
    emitted = time.perf_counter()
    native = build(key, iteration is None)
    end = time.perf_counter()
    execute(key, -10000)
    if iteration is None:
        return native
    return [report['total_ns']/1e6, report['process_peak_bytes'], (emitted-start)*1000, (end-start)*1000, *native]


keys = []
for b in ('cpp', 'llvm'):
    run(cc + (['-DCPP'] if b == 'cpp' else []) + ['-c', src / 'driver.cpp', '-o', root / (b + '.o')])
    for layout in ('one', 'split'):
        inp = root / layout
        inp.mkdir(exist_ok=True)
        inputs = {n: (src / n).read_text() for n in ('leaf.phs', 'mid.phs', 'main.phs')}
        if layout == 'one':
            inputs = {'main.phs': '\n'.join(inputs.values())}
        for n, s in inputs.items():
            (inp / n).write_text(s)
        (inp / 'module.json').write_text(json.dumps(dict(entry='main.phs', sources=list(inputs),
            general_api=True, dependencies={'runtime': {'modules': ['numeric']}})))
        keys.extend('-'.join([layout, b, m, l]) for l in ('plain', 'thin')
                    for m in ('spec', 'shared', 'visible', 'inline'))

info = {}
for k in keys:
    info[k] = compile_program(k, None)
    print(k, info[k][:4], flush=True)
(root / 'info.json').write_text(json.dumps(info))
(root / 'build.json').write_text(json.dumps(measure(keys, compile_program, 5)))
(root / 'time.json').write_text(json.dumps(measure(keys, lambda k, i: execute(k, i*37-125000), 15)))
