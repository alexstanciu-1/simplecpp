"""Run from the root on dev002 with OUT [--thin] [--reference ROOT].
Reference needs compiler/ and the corresponding built archives under libs/.
"""
import csv
import json
import sys
import time
from pathlib import Path
sys.path.insert(0, 'experiments/generic_visibility')
from run import cc, libs, measure, root, run

qa = Path(__file__).parent
app = root/'app'
app.mkdir()
(app/'module.json').write_bytes((qa/'compact/module.json').read_bytes())
(app/'main.phs').write_text('return 0;')
(app/'ops.phs').write_text(''.join((qa/(s+'_bench.phs')).read_text() for s in ['inline','append']))
flags = cc + ['-Icompiler/05_backend/native']
keys = []
checkouts = {'current': Path('.')}
if '--reference' in sys.argv:
    checkouts['before'] = Path(sys.argv[sys.argv.index('--reference')+1])
for label,checkout in checkouts.items():
    if '--thin' in sys.argv:
        run(flags+['-flto=thin','-c',checkout/'compiler/05_backend/emit_llvm/native/inline_buffer.cpp',
                   '-o',root/(label+'.bc.o')])
for backend in ['cpp','llvm']:
    for label in checkouts:
        allocations = 2 if label == 'before' else 1
        run(cc+['-DFILL_ALLOCS='+str(allocations),'-I'+str(checkouts[label]/'compiler/05_backend/native')] + (['-DCPP'] if backend=='cpp' else [])
            + ['-c',qa/'append_bench.cpp','-o',root/(label+'-'+backend+'.o')])
        keys.append(label+'-'+backend)
        if '--thin' in sys.argv:
            keys.append(label+'-'+backend+'-thin')

def build(key, i):
    label,backend = key.split('-')[:2]
    checkout = checkouts[label]
    archives = libs if label=='current' else [checkout/'libs'/Path(x).name for x in libs]
    includes = cc+['-I'+str(checkout/'compiler/05_backend/native')]
    dest = root/key
    dest.mkdir(exist_ok=True)
    thin = key.endswith('-thin')
    start = time.perf_counter()
    info = json.loads(run(['php',checkout/'compiler/tools/lowered_ir.php',backend,app/'module.json',dest/'out']))
    file = next((dest/'out').glob('*/ops.'+('cpp' if backend=='cpp' else 'll')))
    emitted = time.perf_counter()
    extra = ['-flto=thin','-Wl,--thinlto-jobs=1'] if thin else []
    if thin and backend=='llvm':
        extra.append(root/(label+'.bc.o'))
    run(includes+extra+['-fuse-ld=lld','-Wl,--threads=1','-Wl,--wrap=_Znwm',root/(label+'-'+backend+'.o'),file,
                    *list((dest/'out').glob('*.cpp')),*archives,'-o',dest/'run'])
    end = time.perf_counter()
    if i == 0:
        run(includes+['-S','-emit-llvm',file,'-o',dest/'opt.ll'])
        run(includes+['-fstack-usage','-c',file,'-o',dest/'stack.o'])
        run(['strip','-o',dest/'stripped',dest/'run'])
        (dest/'asm').write_text(run(['objdump','-Cd',dest/'run']))
    return [(emitted-start)*1000,info['total_ns']/1e6,(end-emitted)*1000,file.stat().st_size,
            (dest/'opt.ll').stat().st_size,(dest/'stripped').stat().st_size]

builds = measure(keys,build,3)
times = measure(keys,lambda key,i:list(map(float,run(['taskset','-c','6',root/key/'run']).split())),15)
with (root/'results.csv').open('w') as stream:
    writer = csv.writer(stream,lineterminator='\n')
    columns = [f'{n}_{metric}' for n in (0,1,21,22,23,24,256,4096)
               for metric in ('fill','scan','terminated','fit','fresh','shift','round_trip')]
    writer.writerow('case php_ms backend_ms native_ms emitted prelink_ir stripped small'.split()+columns)
    for key in keys:
        writer.writerow([key,*builds[key],*times[key]])
