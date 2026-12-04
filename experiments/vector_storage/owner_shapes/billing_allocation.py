"""Measure BillingRun allocations and checked owner-vector operations across translation units at -O2."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import random
import statistics
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('work', type=Path)
parser.add_argument('builds', type=Path, nargs='+', help='each contains cpp, native and toolchain.json')
args = parser.parse_args()
args.work.mkdir()
work = args.work.resolve()
observer = work / 'observer.cpp'
observer.write_text('extern "C" bool observe(void* p) { return p != nullptr; }\n')
sources = {}
for build in args.builds:
    build = build.resolve()
    manifest = json.loads((build/'cpp/manifest.json').read_text())
    flags = json.loads((build/'toolchain.json').read_text())['flags']
    app = next(p for s,p in manifest['sources'].items() if s.endswith('/App.phs'))
    app_cpp = build/'cpp'/app
    # Compile a caller with exactly the definitions visible to the real App unit.
    probe = work/(build.name+'.cpp')
    probe.write_text('#include "'+str(app_cpp)+'"\n' + '''
#include <chrono>
#include <cstdio>
extern "C" bool observe(void*);
int main() {
    constexpr int count = 1000000;
    int seen = 0;
    auto start = std::chrono::steady_clock::now();
    for (int i = 0; i < count; ++i) {
        auto run = App::OpenM3::Billing::owner_BillingRun::make();
        seen += observe(run.view);
    }
    auto elapsed = std::chrono::steady_clock::now() - start;
    auto ns = [](auto d) { return static_cast<long long>(std::chrono::duration_cast<std::chrono::nanoseconds>(d).count()); };
    auto held = App::OpenM3::Billing::owner_BillingRun::make();
    int read = 0;
    start = std::chrono::steady_clock::now();
    for (int batch = 0; batch < count / 64; ++batch) {
        App::OpenM3::Billing::vector_BillingRun items;
        for (int i = 0; i < 64; ++i) items.append(held);
        for (int i = 0; i < 64; ++i) read += observe(items.at(i).view);
    }
    std::printf("%d %lld %d %lld\\n", seen, ns(elapsed), read, ns(std::chrono::steady_clock::now() - start));
}
''')
    objs = [build/'native'/('unit-'+hashlib.sha256(str(build/'cpp'/p).encode()).hexdigest()+'.o')
            for p in manifest['translation_units'] if p not in (app, 'entry.cpp')]
    runtime = Path(flags[flags.index('-I')+1]).parents[2]/'build/clang/libscpp_runtime.a'
    exe = work/build.name
    subprocess.run(['clang++',*flags,probe,observer,*objs,runtime,'-o',exe],check=True)
    sources[build.name] = exe
rng = random.Random(37)
samples = {name: {'allocate_ns': [], 'vector_element_ns': []} for name in sources}
core = str(min(os.sched_getaffinity(0)))
for trial in range(16):
    names = list(sources)
    rng.shuffle(names)
    for name in names:
        count, ns, reads, vector_ns = map(int, subprocess.check_output(['taskset','-c',core,sources[name]]).split())
        assert count == reads == 1000000
        if trial:
            samples[name]['allocate_ns'].append(ns/count)
            samples[name]['vector_element_ns'].append(vector_ns/reads)
print({name: {metric: statistics.median(v) for metric,v in metrics.items()} for name,metrics in samples.items()})
(work/'results.json').write_text(json.dumps(samples, indent=2))
