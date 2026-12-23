"""From the repo root, pass a fresh output directory on dev002."""
import csv
import json
import os
from pathlib import Path
import shutil
import sys
import time
sys.path.insert(0, 'experiments/generic_visibility')
from run import cc, libs, measure, root, run

here = Path(__file__).parent
app = root/'byte_text'
shutil.copytree(here/'byte_text', app)
os.environ['SCPP_COMPACT_BUFFER'] = '1'
flags = cc + ['-Icompiler/05_backend/native']
keys = ['cpp', 'llvm', 'hand', 'published']
for variant in keys:
    for driver in ['run', 'counts']:
        run(flags + ['-D'+variant.upper()] + (['-DCOUNTS'] if driver == 'counts' else [])
            + ['-c', here/'byte_text_driver.cpp', '-o', root/(variant+driver+'.o')])

def build(key, i):
    dest = root/key
    dest.mkdir(exist_ok=True)
    opt = flags + (['-DPUBLISHED'] if key == 'published' else [])
    begin = time.perf_counter()
    info = {}
    source = here/'byte_text_control.cpp'
    if key in ['cpp','llvm']:
        info = json.loads(run(['php','compiler/tools/lowered_ir.php',key,app/'module.json',dest/'out']))
        source = dest/'out/byte_text'/('ops.cpp' if key == 'cpp' else 'ops.ll')
    emitted = time.perf_counter()
    run(opt+['-fstack-usage','-c',source,'-o',dest/'ops.o'])
    def link(driver):
        obj = root/(key+driver+'.o')
        run(opt+['-fuse-ld=lld','-Wl,--threads=1',obj,dest/'ops.o',*libs,'-o',dest/driver])
    link('run')
    end = time.perf_counter()
    if not i:
        link('counts')
        run(opt+['-S','-emit-llvm',source,'-o',dest/'opt.ll'])
        run(['strip','-o',dest/'stripped',dest/'run'])
        (dest/'asm').write_text(run(['objdump','-drC',dest/'ops.o']))
    return [(emitted-begin)*1000,info.get('total_ns',0)/1e6,(end-emitted)*1000,
            info.get('process_peak_bytes',0),source.stat().st_size + (0 if info else (here/'byte_text_control.hpp').stat().st_size),(dest/'opt.ll').stat().st_size,
            (dest/'stripped').stat().st_size]

builds = measure(keys.copy(),build,5)
with (root/'build.csv').open('w') as f:
    writer = csv.writer(f,lineterminator='\n')
    writer.writerow('arm frontend_wall_ms lower_emit_ms native_link_ms peak_bytes source_bytes optimized_bytes stripped_bytes'.split())
    for key in keys:
        writer.writerow([key,*builds[key]])
counts = {k: run([root/k/'counts']).splitlines() for k in keys}
times = measure(keys.copy(), lambda key,i: list(map(float,run(['taskset','-c','6',root/key/'run']).split())), 21)
with (root/'results.csv').open('w') as f:
    writer = csv.writer(f,lineterminator='\n')
    writer.writerow('arm length workload passes allocs frees requested_bytes ns_per_pass'.split())
    for key in keys:
        assert len(counts[key]) == len(times[key]) == 72
        for line,ns in zip(counts[key],times[key]):
            n,m,passes,calls,drops,size = map(int,line.split())
            mode = ['push','reserved','append','copy','copy_self','scan'][m]
            if key == 'published' and mode == 'reserved':
                continue
            writer.writerow([key,n,mode,passes,calls,drops,size,ns])
