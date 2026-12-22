"""Measure identical Goal B and compact programs from the project root on dev002."""
import csv
import json
import os
from pathlib import Path
import sys
import time
sys.path.insert(0, 'experiments/generic_visibility')
from run import cc, libs, measure, root, run

previous = '--baseline-compact' in sys.argv
reference = Path(sys.argv[2])
baseline = 'previous' if previous else 'retained'
app = root/'app'
app.mkdir()
(app/'module.json').write_text((Path(__file__).parent/'compact/module.json').read_text())
(app/'main.phs').write_text('return 0;')
(app/'ops.phs').write_text('''
function words(int $n):int {
    $b buffer<int>;
    $b->grow_to($n);
    for ($i=0; $i<$n; ++$i) { $b->construct_next($i); }
    $s=0;
    for ($i=0; $i<$n; ++$i) { $s+=$b->read_initialized($i); }
    return $s;
}
function bytes(int $n):int {
    $b buffer<byte>;
    $b->grow_to($n);
    for ($i=0; $i<$n; ++$i) { $b->construct_next((byte)($i & 255)); }
    $s=0;
    for ($i=0; $i<$n; ++$i) { $s+=(int)$b->read_initialized($i); }
    return $s;
}
function ready(int $n):int {
    $b buffer<byte>;
    $b->grow_to($n);
    $x = (byte)199;
    for ($i=0; $i<$n; ++$i) { $b->construct_next($x); }
    $s=0;
    for ($i=0; $i<$n; ++$i) { $s+=(int)$b->read_initialized($i); }
    return $s;
}
function texts(int $n):int {
    $b buffer<string>;
    $b->grow_to($n);
    $x="payload outside the inline string";
    for ($i=0; $i<$n; ++$i) { $b->construct_next($x); }
    $c=$b;
    $b->clear();
    $s=0;
    for ($i=0; $i<$n; ++$i) { $s+=strlen($c->read_initialized($i)); }
    return $s;
}
''')
reuse = '--reuse' in sys.argv
if reuse:
    source = app/'ops.phs'
    scalar, texts = source.read_text().split('function texts')
    scalar = scalar.replace('$b->grow_to($n);', '$b->grow_to($n); $total=0; for ($pass=0; $pass<8; ++$pass) {', 3)
    assert scalar.count('return $s;') == 3
    for reset in ['clear()', 'clear()', 'truncate(0)']:
        scalar = scalar.replace('return $s;', '$total+=$s; $b->'+reset+'; } return $total;', 1)
    source.write_text(scalar+'function texts'+texts)
driver = root/'driver.cpp'
driver.write_text(r'''
#include <chrono>
#include <cstdio>
#include <cstdint>
#include <cassert>
#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
int64_t fn_words(int64_t);
int64_t fn_bytes(int64_t);
int64_t fn_ready(int64_t);
int64_t fn_texts(int64_t);
}
#ifdef CPP
using namespace scpp_scalar;
#endif
constexpr int n=4096;
void test(int64_t (*fn)(int64_t), int rounds, int64_t expected, int passes=1) {
    rounds/=passes;
    expected*=passes;
    for (int i=0;i<5;++i) assert(fn(n)==expected);
    int64_t sum=0;
    auto start=std::chrono::steady_clock::now();
    for (int i=0;i<rounds;++i) sum+=fn(n);
    auto elapsed=std::chrono::steady_clock::now()-start;
    assert(sum==expected*rounds);
    printf("%.6f ",std::chrono::duration<double,std::nano>(elapsed).count()/(n*rounds*passes));
}
int main() {
    constexpr int passes=PASSES;
    test(fn_words,1024,n*(n-1)/2,passes);
    test(fn_bytes,1024,n*255/2,passes);
    test(fn_ready,1024,n*199,passes);
    test(fn_texts,32,n*(sizeof("payload outside the inline string")-1));
}
'''.replace('PASSES', '8' if reuse else '1'))
inline = '--inline' in sys.argv
if inline:
    driver.write_text(Path(__file__).with_name('inline_bench.cpp').read_text())
    (app/'ops.phs').write_text(Path(__file__).with_name('inline_bench.phs').read_text())
original = (app/'ops.phs').read_text()
keys = []
for backend in ['cpp','llvm']:
    run(cc + (['-DCPP'] if backend=='cpp' else []) + ['-c',driver,'-o',root/(backend+'.o')])
    for name in [baseline,'compact']:
        keys.append(name+'-'+backend)

def compile_one(key, iteration):
    name,backend = key.split('-')
    dest = root/key
    dest.mkdir(exist_ok=True)
    checkout = reference if name == baseline else Path('.')
    if inline:
        (app/'ops.phs').write_text(original.replace(',23,64>', ',0,64>') if name == baseline else original)
    elif '--wide' in sys.argv:
        source = original if name == baseline else original.replace('>;', ',0,64>;')
        (app/'ops.phs').write_text(source)
    compiler = checkout/'compiler/tools/lowered_ir.php'
    flags = cc + ['-I'+str(checkout/'compiler/05_backend/native')]
    if inline:
        flags.append('-Wl,--wrap=_Znwm')
    archives = [checkout/'libs'/Path(x).name for x in libs] if previous and name == baseline else libs
    env = dict(os.environ,SCPP_COMPACT_BUFFER=str(int(previous or name=='compact')))
    start = time.perf_counter()
    info = json.loads(run(['php',compiler,backend,app/'module.json',dest/'out'],env=env))
    file = next((dest/'out').glob('*/ops.'+('cpp' if backend=='cpp' else 'll')))
    emitted = time.perf_counter()
    run(flags+['-fuse-ld=lld','-Wl,--threads=1',root/(backend+'.o'),file,*list((dest/'out').glob('*.cpp')),*archives,'-o',dest/'run'])
    end = time.perf_counter()
    if iteration == 0:
        run(flags+['-S','-emit-llvm',file,'-o',dest/'opt.ll'])
        run(flags+['-fstack-usage','-c',file,'-o',dest/'stack.o'])
        run(['strip','-o',dest/'stripped',dest/'run'])
    return [(emitted-start)*1000,info['total_ns']/1e6,(end-emitted)*1000,info['process_peak_bytes'],
            file.stat().st_size,(dest/'opt.ll').stat().st_size,(dest/'stripped').stat().st_size]

build = measure(keys,compile_one,5)
times = measure(keys,lambda key,i:list(map(float,run(['taskset','-c','6',root/key/'run']).split())),21)
with (root/'results.csv').open('w') as stream:
    writer = csv.writer(stream,lineterminator='\n')
    columns = [f'{n}_{metric}' for n in ('small',0,1,21,22,23,24,256) for metric in ('ns','allocs')] if inline else 'words_ns bytes_ns ready_ns texts_ns'.split()
    writer.writerow('case php_wall_ms lower_emit_ms native_link_ms php_peak emitted optimized_ir stripped'.split()+columns)
    for key in sorted(keys):
        writer.writerow([key,*build[key],*times[key]])
