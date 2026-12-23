"""Split Integer benchmark. Usage from root: python3 -B experiments/generic_visibility/integer.py /tmp/new-directory"""
from run import root, src, run, cc, build, measure, execute
import csv
import json
import os
import time

app = root / 'split'
app.mkdir(exist_ok=True)
(app / 'leaf.phs').write_text("""
function promoted<T>(T $x):int where T: Integer { return $x + 10; }
function checked<T>(T $x):T where T: Integer { return $x + 10; }
function compound<T>(T $x):T where T: Integer { $x += 10; return $x; }
function typed<T>(T $x):T where T: Integer { return $x + (T)10; }
""")
(app / 'mid.phs').write_text('function relay<T>(T $x):T where T: Integer {return checked<T>($x);}')
drivers = [('ordinary', 'int'), ('promoted', 'int'), ('checked', 'int'), ('typed', 'int'),
           ('promoted', 'byte'), ('checked', 'byte'), ('compound', 'byte'), ('typed', 'byte'), ('relay', 'byte')]
main = ''
for i, (name, t) in enumerate(drivers):
    body = '$x + 10' if i == 0 else f'{name}<{t}>($x)'
    main += f'function b{i}({t} $x):int {{return {body};}}\n'
for i, t in enumerate(['int8', 'int16', 'int32', 'uint16', 'uint32']):
    for name in ['promoted', 'checked', 'typed', 'compound', 'relay']:
        main += f'function use_{name}_{i}({t} $x):int {{return {name}<{t}>($x);}}\n'
main += 'function use_more(int $x):int {return compound<int>($x) + relay<int>($x);}\nreturn 0;'
(app / 'main.phs').write_text(main)
manifest = app / 'module.json'
manifest.write_text(json.dumps(dict(entry='main.phs', sources=['main.phs', 'leaf.phs', 'mid.phs'],
                                    general_api=True, dependencies={'runtime': {'modules': ['numeric']}})))
keys = []
for b in ('cpp', 'llvm'):
    run(cc + (['-DCPP'] if b == 'cpp' else []) + ['-c', src / 'integer.cpp', '-o', root / (b + '.o')])
    for m in ['spec', 'shared', 'visible', 'inline']:
        keys.append(f'split-{b}-{m}-plain')


def emit(key, _):
    _, backend, mode, _ = key.split('-')
    dest = root / ('split' + backend + mode)
    start = time.perf_counter()
    report = json.loads(run(['php', 'compiler/tools/lowered_ir.php', backend, manifest, dest],
                            env=dict(os.environ, SCPP_SHARED_GENERICS=str(int(mode != 'spec')),
                                     SCPP_GENERIC_VISIBILITY=mode)))
    return [(time.perf_counter() - start)*1000, report['total_ns']/1e6, report['process_peak_bytes']]


metrics = measure(keys, emit, 7)
for key in keys:
    info = build(key, True)
    execute(key, 0)
    print(key, metrics[key], info[:4], flush=True)
    metrics[key] += info
(root / 'info.json').write_text(json.dumps(metrics))
(root / 'build.json').write_text(json.dumps(measure(keys, lambda k, i: build(k), 5)))
(root / 'time.json').write_text(json.dumps(measure(keys, lambda k, i: execute(k, i*37), 15)))

# Count canonical linked definitions separately from optimizer-visible copies.
with (root / 'results.csv').open('w', newline='') as stream:
    writer = csv.writer(stream, lineterminator='\n')
    writer.writerow(('backend mode php_wall_ms lowering_emit_ms php_peak_bytes native_ms emitted_bytes '
                     'optimized_ir_bytes text_bytes stripped_bytes specializations shared_bodies hot_shared_calls '
                     'ordinary_int promoted_int checked_int typed_int promoted_byte checked_byte compound_byte '
                     'typed_byte forwarded_byte').split())
    builds = json.loads((root / 'build.json').read_text())
    times = json.loads((root / 'time.json').read_text())
    for key in sorted(keys):
        _, backend, mode, _ = key.split('-')
        symbols = run(['nm', '--defined-only', root / key / 'run'])
        counts = symbols.count('generic_internal_'), symbols.count(' T scpp_g_')
        assert counts == ((35, 0) if mode == 'spec' else (0, 5)), (key, counts)
        row = metrics[key]
        writer.writerow([backend, mode, *row[:3], builds[key][-1], *row[3:7], *counts,
                         sum(r[0] for r in row[-1].values()), *times[key]])
