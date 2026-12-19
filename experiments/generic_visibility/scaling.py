"""Measure resident source selection and reuse identical objects across a leaf edit."""
from run import cc, json, libs, root, run, sp, src, time
from itertools import product

print('backend,mode,units,tuples,value,resident_ms,imports,emitted,prepared,objects,bytes,frontend_ms,backend_ms,opt_ms,link_ms,native_ms,combined_ms', flush=True)
for b, mode, n, t in product(('cpp', 'llvm'), ('shared', 'inline'), (1, 4, 16), (1, 3)):
    d = root / f'{b}-{mode}-{n}-{t}'
    reports = run(['php', src/'edits.php', d, b, mode, str(n), str(t)]).splitlines()
    previous = {}
    for value, report in enumerate(reports, 1):
        inputs = sorted((d/str(value)).iterdir())
        start = time.perf_counter()
        objects = []
        compiled = []
        for f in inputs:
            obj = d/(f.name+'.o')
            objects.append(obj)
            data = f.read_bytes()
            if previous.get(f.name) != data:
                run(cc + ['-ftime-trace', '-ftime-trace-granularity=50', '-c', f, '-o', obj])
                previous[f.name] = data
                compiled.append(f)
        link = time.perf_counter()
        run(cc + ['-fuse-ld=lld', '-Wl,--threads=1', *objects, *libs, '-o', d/'test'])
        end = time.perf_counter()
        assert sp.run([d/'test']).returncode == n*3*value
        numbers = json.loads(report)
        if value == 2:
            assert len(compiled) == numbers[2]
        times = [0, 0, 0]
        for f in compiled:
            events = json.loads((d/(f.name+'.json')).read_text())['traceEvents']
            trace = {e['name']: e.get('dur', 0)/1000 for e in events}
            for i, stage in enumerate(('Frontend', 'Backend', 'Optimizer')):
                times[i] += trace.get('Total '+stage, 0)
        native = (end-start)*1000
        print(b, mode, n, t, value, *numbers, len(compiled), sum(map(len, previous.values())),
              *[round(x, 3) for x in [*times, (end-link)*1000, native, native+numbers[0]]], sep=',', flush=True)
