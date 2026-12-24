"""On-demand LLVM ownership visibility comparison after the default build.

Run on dev002, pinned to one CPU. Compile identical checked loops against the
generated optimizer bodies and the ABI-only declarations. No LTO is used.
"""
from pathlib import Path
import json
import random
import statistics
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[4]
BUILD = ROOT / 'build/clang'
INDEX = json.loads((ROOT / 'compiler/05_backend/emit_llvm/owner_fast_paths.json').read_text())
DRIVER = r"""
#include <scpp/owner_access.hpp>
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include "owner_support.hpp"
#include "exact_owner.hpp"
#ifdef EXACT
using control = scpp_ir::exact::header;
#else
using control = scpp::application_control;
#endif
extern "C" void cycle(control**, control**, long);
int main() {
#ifdef EXACT
    control a{}, b{};
#else
    static constexpr control::lifecycle unexpected{
        [](control*) noexcept { std::abort(); }, [](control*) noexcept { std::abort(); }
    };
    control a(unexpected), b(unexpected);
#endif
    constexpr long n = 4096;
    control* input[n];
    control* output[n]{};
    for (long i = 0; i < n; ++i) input[i] = i % 17 ? (i % 3 ? &a : &b) : nullptr;
    auto start = std::chrono::steady_clock::now();
    for (long r = 0; r < 1000; ++r) cycle(input, output, n);
    auto end = std::chrono::steady_clock::now();
    if (a.count != 1 || b.count != 1 || a.weak_count != 1 || b.weak_count != 1) return 1;
    printf("%.4f\n", std::chrono::duration<double, std::nano>(end - start).count() / (n * 1000));
}
"""


def loop(operation, visible):
    kind = 'weak' if operation.endswith('retain_weak') else 'shared'
    exact = operation.startswith('exact_')
    extra = ', i64 8, ptr null' if exact and kind == 'shared' else ''
    acquire = 'scpp_owner_' + operation
    drop = ('scpp_owner_exact_drop_' if exact else 'scpp_owner_drop_') + kind
    selected = {acquire, drop}
    deps = {d for name in selected for d in INDEX[name].get('needs', [])} if visible else set()
    declarations = ''.join(v['body' if visible and k in selected else 'abi']
                           for k, v in INDEX.items() if k in selected | deps)
    return declarations + f"""
define void @cycle(ptr %input, ptr %output, i64 %n) {{
entry:
  br label %acquire
acquire:
  %i = phi i64 [0, %entry], [%next, %acquire]
  %src = getelementptr ptr, ptr %input, i64 %i
  %c = load ptr, ptr %src
  %held = call ptr @{acquire}(ptr %c)
  %dst = getelementptr ptr, ptr %output, i64 %i
  store ptr %held, ptr %dst
  %next = add nuw i64 %i, 1
  %done = icmp eq i64 %next, %n
  br i1 %done, label %release, label %acquire
release:
  %left = phi i64 [%n, %acquire], [%j, %release]
  %j = sub nuw i64 %left, 1
  %slot = getelementptr ptr, ptr %output, i64 %j
  call void @{drop}(ptr %slot{extra})
  %last = icmp eq i64 %j, 0
  br i1 %last, label %exit, label %release
exit:
  ret void
}}
"""


def measure(work):
    def run(*cmd):
        return subprocess.check_output(cmd, text=True, cwd=work).strip()

    (work / 'driver.cpp').write_text(DRIVER)
    times = {}
    ops = ['retain_shared', 'retain_weak', 'lock']
    for operation in ops + ['exact_' + op for op in ops]:
        flags = ['-DEXACT'] if operation.startswith('exact_') else []
        run('clang++', '-std=c++23', '-stdlib=libc++', '-O2', '-I', ROOT / 'runtime/generated/public',
            '-I', ROOT / 'compiler/05_backend/native', *flags, '-c', 'driver.cpp')
        for visible in (False, True):
            name = operation + ('-visible' if visible else '-abi')
            times[name] = []
            (work / 'loop.ll').write_text(loop(operation, visible))
            run('clang', '-O2', '-Wno-override-module', '-c', 'loop.ll', '-o', 'loop.o')
            calls = run('nm', '-u', 'loop.o').count('scpp_owner_')
            print(name, 'external ownership symbols', calls, 'text', run('size', 'loop.o').splitlines()[1].split()[0])
            run('clang++', '-stdlib=libc++', 'driver.o', 'loop.o', BUILD / 'libscpp_llvm_support.a',
                BUILD / 'libscpp_runtime.a', '-o', name)
    rng = random.Random(42)
    names = list(times)
    for r in range(16):
        rng.shuffle(names)
        for name in names:
            ns = float(run('./' + name))
            if r:
                times[name].append(ns)
    for key, values in times.items():
        print(key, statistics.median(values), 'ns/pair')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        measure(Path(tmp))
