"""From root on dev002, python3 -B experiments/generic_visibility/vectors.py /tmp/new-directory"""
from run import root, src, run, cc, build, measure, execute
from pathlib import Path
import csv
import json
import os
import time
import sys

local_values = '--locals' in sys.argv
integer = '--integer' in sys.argv
compose = '--compose' in sys.argv
transfer = '--transfer' in sys.argv
mutations = local_values or integer or compose or transfer or '--mutations' in sys.argv
app = root / 'split'
app.mkdir(exist_ok=True)
fixtures = Path('compiler/tests/compiler_capabilities/shared_vectors')
manifest = json.loads((fixtures / 'module.json').read_text())
(app / 'module.json').write_text(json.dumps(manifest))
(app / 'ops.phs').write_bytes((fixtures / ('locals.inc' if local_values else 'integer.inc' if integer else 'compose.inc' if compose else 'ops.phs')).read_bytes())
(app / 'main.phs').write_text((src / ('local_vectors.phs' if local_values else 'integer_vectors.phs' if integer else 'compose.phs' if compose else 'transfer.phs' if transfer else 'mutations.phs')).read_text() if mutations else """
function b0(const vector<int> &$a):int {return vcount<int>($a);}
function b1(const vector<int> &$a):int {return vat<int>($a,3);}
function b2(const vector<int> &$a):int {
    $sum=0; $i=0;
    while ($i<4096) {$sum+=vat<int>($a,$i); $i+=1;}
    return $sum;
}
function b3(const vector<int> &$a):int {
    $v vector<int> = []; $v->reserve(4096);
    $i=0; while ($i<4096) {vpush<int>($v,$a[$i]); $i+=1;}
    return $v[4095];
}
function b4(const vector<int> &$a):int {
    $v vector<int> = [];
    $i=0; while ($i<4096) {vpush<int>($v,$a[$i]); $i+=1;}
    return $v[4095];
}
function b5(const vector<string> &$a):int {$s=vat<string>($a,0);return strlen($s);}
function b6(const vector<int> &$a):int {if (vhas<int>($a,3)) {return 1;} return 0;}
function b7(const vector<string> &$a):int {return vcount<string>($a);}
function b8(const vector<string> &$a):int {
    $v vector<string> = []; $v->reserve(32);
    $i=0; while ($i<32) {vpush<string>($v,$a[0]); $i+=1;}
    return count($v);
}
return 0;
""")
keys = []
for b in ('cpp', 'llvm'):
    run(cc + (['-DLOCALS'] if local_values else ['-DINTEGER'] if integer else ['-DCOMPOSE'] if compose else ['-DTRANSFER'] if transfer else []) + (['-DCPP'] if b == 'cpp' else []) + ['-c', src / ('mutations.cpp' if mutations else 'vectors.cpp'), '-o', root / (b + '.o')])
    for m in ['spec', 'shared', 'visible']:
        keys.extend(f'split-{b}-{m}-{l}' for l in ('plain', 'thin'))


def compile_one(key, iteration):
    _, backend, mode, lto = key.split('-')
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
    workloads = ('pick swap sibling duplicate keep string_pick string_swap string_sibling string_keep' if local_values else
                 'read_add sum_at put_add inc_at nested_at push_spare push_grow store_read calculate' if integer else
                 'twice self append_spare append_grow rebuild string_twice string_spare string_grow string_rebuild' if compose else
                 'set self first middle last string_set string_first string_middle string_last' if transfer else
                 'reserve keep clear grow spare string_clear string_grow string_shrink string_reserve' if mutations else
                 'count read scan reserve grow string_read has string_count string_append')
    writer.writerow(('backend mode lto php_ms lowering_emit_ms php_peak_bytes frontend_ms backend_ms optimizer_ms link_ms native_ms total_ms '
                     'emitted_bytes optimized_ir_bytes text_bytes stripped_bytes specializations shared_bodies hot_shared_calls '
                     + workloads).split())
    for key in sorted(keys):
        _, backend, mode, lto = key.split('-')
        symbols = run(['nm', '--defined-only', root / key / 'run'])
        counts = symbols.count('generic_internal_'), symbols.count(' T scpp_g_')
        writer.writerow([backend, mode, lto, *metrics[key], *info[key][:4], *counts,
                         sum(r[0] for r in info[key][-1].values()), *times[key]])
