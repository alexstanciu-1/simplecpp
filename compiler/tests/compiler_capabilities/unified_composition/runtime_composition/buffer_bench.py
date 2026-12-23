"""From root on dev002 with a fresh output directory and the Goal A checkout."""
from pathlib import Path
import csv
import json
import sys
import time
sys.path.insert(0, 'experiments/generic_visibility')
from run import cc, libs, measure, root, run

cc += ['-Icompiler/05_backend/native']
driver = root / 'driver.cpp'
driver.write_text(r'''
#include <chrono>
#include <cstdio>
#include <cstdint>
#include <cassert>
#ifdef CPP
namespace scpp_scalar { int64_t fn_fill(int64_t); }
using scpp_scalar::fn_fill;
#else
extern "C" int64_t fn_fill(int64_t);
#endif
int main() {
    constexpr int n = 4096, rounds = 1024;
    int64_t sum = 0;
    for (int i=0; i<10; ++i) assert(fn_fill(n) == n*(n-1)/2);
    auto start = std::chrono::steady_clock::now();
    for (int i=0; i<rounds; ++i) sum += fn_fill(n);
    auto elapsed = std::chrono::steady_clock::now()-start;
    assert(sum == int64_t(n)*(n-1)/2*rounds);
    printf("%.6f", std::chrono::duration<double,std::nano>(elapsed).count()/(n*rounds));
}
''')
native = root / 'native.cpp'
native.write_text(r'''
#include "sequence.hpp"
extern "C" int64_t fn_fill(int64_t n) {
    scpp_ir::sequence b(scpp::detail::vector_element_layout<int64_t>);
    if (uint64_t(n)>UINT32_MAX) scpp_ir::buffer_failure(3);
    b.checked_reserve(n);
    for (int64_t i=0; i<n; ++i) {
        if (b.size()>=b.capacity()) scpp_ir::buffer_failure(0);
        scpp_ir::append_sequence(b,i);
    }
    int64_t s=0;
    for (int64_t i=0; i<n; ++i) {
        if (uint64_t(i)>=b.size()) scpp_ir::buffer_failure(1);
        s+=scpp_ir::sequence_slot<int64_t>(b,i);
    }
    return s;
}
''')
body = '''function fill(int $n):int {
    $b buffer<int>;
    $b->grow_to($n);
    for ($i=0; $i<$n; ++$i) { $b->construct_next($i); }
    $s=0;
    for ($i=0; $i<$n; ++$i) { $s+=$b->read_initialized($i); }
    return $s;
}'''
vector = body.replace('buffer<int>;', 'vector<int> = [];').replace('grow_to', 'reserve').replace(
    '$b->construct_next($i)', '$b[]=$i').replace('$b->read_initialized($i)', '$b[$i]')
keys = ['native-llvm']
for backend in ['cpp','llvm']:
    run(cc + (['-DCPP'] if backend == 'cpp' else []) + ['-c',driver,'-o',root/(backend+'.o')])
    for name in ['baseline','buffer']:
        key = name+'-'+backend
        keys.append(key)
        app = root/key/'app'
        app.mkdir(parents=True)
        (app/'main.phs').write_text('return 0;')
        (app/'ops.phs').write_text(body if name=='buffer' else vector)
        (app/'module.json').write_text((Path(__file__).parent/'buffer/module.json').read_text())

def compile_one(key, iteration):
    name,backend = key.split('-')
    dest = root/key
    dest.mkdir(exist_ok=True)
    file = native
    start = time.perf_counter()
    info = {}
    if name != 'native':
        compiler = Path(sys.argv[2] if name=='baseline' else '.')/'compiler/tools/lowered_ir.php'
        info = json.loads(run(['php',compiler,backend,dest/'app/module.json',dest/'out']))
        file = next((dest/'out').glob('*/ops.'+('cpp' if backend=='cpp' else 'll')))
    emitted = time.perf_counter()
    run(cc+['-fuse-ld=lld','-Wl,--threads=1',root/(backend+'.o'),file,*list((dest/'out').glob('*.cpp')),*libs,'-o',dest/'run'])
    end = time.perf_counter()
    if iteration == 0:
        run(cc+['-S','-emit-llvm',file,'-o',dest/'opt.ll'])
        run(['strip','-o',dest/'stripped',dest/'run'])
        print(key, file.stat().st_size,(dest/'opt.ll').stat().st_size,(dest/'stripped').stat().st_size,flush=True)
    return [(emitted-start)*1000, info.get('total_ns',0)/1e6, (end-emitted)*1000, info.get('process_peak_bytes',0)]

build = measure(keys,compile_one,5)
times = measure(keys,lambda key,i:[float(run(['taskset','-c','6',root/key/'run']))],21)
with (root/'results.csv').open('w') as stream:
    writer = csv.writer(stream,lineterminator='\n')
    writer.writerow(['case','php_wall_ms','lower_emit_ms','native_link_ms','php_peak','ns_per_element'])
    for key in sorted(keys):
        writer.writerow(['native' if key.startswith('native') else key,*build[key],*times[key]])
