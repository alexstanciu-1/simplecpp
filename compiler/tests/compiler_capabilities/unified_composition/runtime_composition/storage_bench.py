"""Measure the six checked conversions outside buffer loops using storage_check.sh's two builds."""
from pathlib import Path
import sys
sys.path.insert(0, 'experiments/generic_visibility')
from run import cc, libs, measure, root, run

driver = root/'ranges.cpp'
driver.write_text(r'''
#include <cassert>
#include <chrono>
#include <cstdint>
#include <cstdio>
#ifdef CPP
namespace scpp_scalar { int64_t fn_ranges(int64_t); }
using scpp_scalar::fn_ranges;
#else
extern "C" int64_t fn_ranges(int64_t);
#endif
int main() {
    constexpr int n = 1 << 22;
    int64_t sum = 0;
    auto start = std::chrono::steady_clock::now();
    for (int i = 0; i < n; ++i) sum += fn_ranges(i);
    auto end = std::chrono::steady_clock::now();
    // Two terms per width, with signed offsets subtracted once.
    assert(sum == int64_t(n) * (255 + 65535 + n - 1 - INT64_C(2147516544)));
    std::printf("%.6f\n", std::chrono::duration<double, std::nano>(end-start).count()/n);
}
''')
arms = {}
for name, path in zip(['previous', 'current'], sys.argv[2:4], strict=True):
    for backend in ['cpp', 'llvm']:
        directory = Path(path)/backend
        key = name+'-'+backend
        exe = root/key
        run(cc + (['-DCPP'] if backend == 'cpp' else []) + ['-Icompiler/05_backend/native',
            '-fuse-ld=lld', driver, directory/'ops.o', *directory.glob('*.cpp'), *libs, '-o', exe])
        arms[key] = exe
for arm, values in measure(list(arms), lambda key, i: [float(run(['taskset', '-c', '6', arms[key]]))], 21).items():
    print(arm, *values)
