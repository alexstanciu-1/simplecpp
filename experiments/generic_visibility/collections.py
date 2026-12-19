"""From root on dev002, python3 -B experiments/generic_visibility/collections.py /tmp/new-directory"""
from run import root, src, run, cc, build, measure, execute
from pathlib import Path
import csv
import json
import os
import time

app = root / 'split'
app.mkdir(exist_ok=True)
fixtures = Path('compiler/tests/compiler_capabilities/composed_generics')
manifest = json.loads((fixtures / 'module.json').read_text())
manifest['sources'].remove('remote.phs')
(app / 'module.json').write_text(json.dumps(manifest))
for f in ('leaf.phs', 'forward.phs'):
    (app / f).write_bytes((fixtures / f).read_bytes())
(app / 'main.phs').write_text("""
function b0(const vector<int> &$a):int {return ignore<vector<int>>($a);}
function b1(const vector<int> &$a):int {$x vector<int> = duplicate<vector<int>>($a); return $x[0];}
function b2(const vector<int> &$a):int {$x vector<int> = copy_row<int>($a); return $x[0];}
function b3(const vector<string> &$a):int {return ignore<vector<string>>($a);}
function b4(const vector<string> &$a):int {$x vector<string> = copy_row<string>($a); return count($x);}
function b5(const hash<int,int> &$a):int {return read_only<int,int>($a);}
function b6(const hash<int,int> &$a):int {$x hash<int,int> = relay<int,int>($a); return $x[0];}
function b7(const hash<int,string> &$a):int {return read_only<int,string>($a);}
function b8(const hash<int,string> &$a):int {$x hash<int,string> = relay<int,string>($a); return $x["key"];}
return 0;
""")
keys = []
for b in ('cpp', 'llvm'):
    run(cc + (['-DCPP'] if b == 'cpp' else []) + ['-c', src / 'collections.cpp', '-o', root / (b + '.o')])
    for m in ['spec', 'shared', 'visible', 'inline']:
        keys.append(f'split-{b}-{m}-plain')


def compile_one(key, iteration):
    _, backend, mode, _ = key.split('-')
    dest = root / ('split' + backend + mode)
    start = time.perf_counter()
    report = json.loads(run(['php', 'compiler/tools/lowered_ir.php', backend, app / 'module.json', dest],
                            env=dict(os.environ, SCPP_SHARED_GENERICS=str(int(mode != 'spec')),
                                     SCPP_GENERIC_VISIBILITY=mode)))
    elapsed = (time.perf_counter() - start) * 1000
    trace = build(key)
    end = time.perf_counter()
    execute(key, iteration + 1)
    return [elapsed, report['total_ns']/1e6, report['process_peak_bytes'], *trace, (end - start)*1000]


info = {}
for key in keys:
    compile_one(key, 0)
    info[key] = build(key, True)
    print(key, info[key][:4], flush=True)
metrics = measure(keys, compile_one, 3)
times = measure(keys, execute, 11)
with (root / 'results.csv').open('w', newline='') as stream:
    writer = csv.writer(stream, lineterminator='\n')
    writer.writerow(('backend mode php_ms lowering_emit_ms php_peak_bytes frontend_ms backend_ms optimizer_ms link_ms native_ms total_ms '
                     'emitted_bytes optimized_ir_bytes text_bytes stripped_bytes specializations shared_bodies hot_shared_calls '
                     'borrow_int direct_int relay_int borrow_string relay_string borrow_hash_int relay_hash_int '
                     'borrow_hash_text relay_hash_text').split())
    for key in sorted(keys):
        _, backend, mode, _ = key.split('-')
        symbols = run(['nm', '--defined-only', root / key / 'run'])
        counts = symbols.count('generic_internal_'), symbols.count(' T scpp_g_')
        writer.writerow([backend, mode, *metrics[key], *info[key][:4], *counts,
                         sum(r[0] for r in info[key][-1].values()), *times[key]])
