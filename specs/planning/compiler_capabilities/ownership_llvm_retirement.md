# Goal V · Ownership LLVM retirement

Doc Status: planning

2026-12-17 · dev002 · Reference `899fbb638` · [Goal IV](selective_llvm_imports.md) · [Build guide](../../../compiler/docs/native_build.md#ownership-visibility-and-the-archive-fallback)

## Decision for review

Retire all eleven handwritten LLVM implementations. Keep ordinary Clang as the default. Ship the generated optimization bodies so ordinary builds and threaded builds without imports retain visibility. Keep the optional profiles compatible. For the tested ownership workloads, `owners4` now achieves almost the same execution performance as replacing the already generated bodies. The main cost is ordinary Clang compilation time.

## Slices

1. **Inventory.** Shared and weak retain, release and replacement, lock, take, require, require-callable and method lookup all have native archive definitions. The old fragment also contained four layout types, overflow traps and edges to last-owner destruction and three throw helpers. Owner-using units embed it before executor selection. The project input digest already includes the fragment. The compiler host, native graph, object and link protocols need no new dependency.
2. **Declarations-only control.** The same tool emits an ABI-only file. The experiment substitutes it for the complete optimization fragment in scratch units. Native linkage remains available in all arms. The control file is never required to compile an ordinary user program.
3. **Correctness.** Six grouped fixtures exercise formation, capture and lifetime, construction rollback, managed field writes, generalized results and record references with C++ controls. Three fallback modes and three import modes passed all 36 runs. The dedicated lifecycle bridge checks separate destruction and disposal, self-replacement, destination publication, expired and unpublished locks, take and both saturated counts. Both optimized and ABI-only bridges passed, including expected exit 86 twice. Sharing native objects reduced the isolated test from 3.39 to 2.78 seconds.
4. **Fallback gate.** Bare Clang lost 14.8% on shared copy, 18.9% on live lock and 25.6% on shared result. The threaded measurements confirmed the regression. This triggered V6.
5. **Imports.** Removing bodies before native replacement still selected eleven helpers in the carrier unit, including ordinary helpers. The generated last strong release already invokes the lifecycle callbacks and releases the implicit weak hold. The previous last-owner helper remains exported. The three and four candidate profiles now import two and three bodies on this fixture. Across 32 owner units their counts changed from 96/128 to 64/96. Full replacement remained at 288.
6. **Publication.** The [maintainer tool](../../../compiler/06_native/llvm/visibility.cpp) clones selected native bodies through LLVM 18 using the SDK replacement inventory. It removes target-specific attributes and metadata, checks the pointer ABI, rejects retained global storage and verifies both modules. The existing native callable failure entry keeps libc++ exception state outside the fragment. The parity target regenerated both files byte for byte. It is an explicit maintainer check. Native layout assertions remain active without LLVM development tools.
7. **Retirement.** All eleven optimization bodies come from C++. The 43 external symbol names and kinds in the native owner object matched. The generated file keeps its old path and cache dependency. There is no new application compilation process. The archive is always linked. Missing optional imports are harmless when disabled. Explicit requests with missing, corrupt or incompatible bundles fail before publication.
8. **Equivalence.** The isolated SDK supplied only layout and archive for Clang and added the executor and its identity for threading. Both passed O0/O2/O3, fresh comparisons and no-ops. The requested missing bundle failed, then disabling it reused the previous output. All profiles passed fresh, edited and unchanged builds. Changing the digest recompiled the same four consumers out of 32. The 28 unrelated units were reused. The O0–O3 switching, interruption, cancellation and retry suite passed.

## Execution

Median ns per call, 20 rotated samples per arm, 192 driver repetitions per sample, CPU 7. The driver validates results. The C++ caller and native support are held constant across LLVM arms. Old denotes the previous emitted IR. Bare uses only declarations. Plain means threaded with imports disabled.

| Workload | C++ | Old Clang | Bare Clang | Clang | Old plain | Bare plain | Plain | owners4 | owners-native |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Shared copy | 21.00 | 26.71 | 30.66 | 25.94 | 26.79 | 30.70 | 25.96 | 21.03 | 21.23 |
| Shared class | 21.12 | 26.60 | 30.67 | 25.99 | 26.58 | 30.71 | 25.93 | 21.03 | 21.05 |
| Live lock | 21.18 | 27.28 | 32.42 | 26.20 | 27.23 | 32.44 | 26.19 | 21.18 | 21.21 |
| Expired lock | 21.56 | 27.28 | 33.10 | 26.20 | 27.22 | 33.05 | 26.19 | 21.12 | 21.24 |
| Unique move | 1.98 | 26.57 | 29.85 | 26.62 | 26.58 | 29.75 | 26.60 | 1.98 | 1.99 |
| Unique result | 24.08 | 33.60 | 37.69 | 33.90 | 33.58 | 37.52 | 33.88 | 26.43 | 26.32 |
| Shared result | 24.83 | 30.38 | 38.17 | 30.03 | 30.39 | 38.16 | 30.00 | 25.95 | 25.72 |

No ownership workload exceeded the 5% regression threshold with generated visibility. Some small unrelated kernels remain sensitive to imports. For instance optional record rose from 2.73 ns plain to 3.03 ns with four candidates. The isolated carrier object had 52 ownership symbol relocations with old Clang, 89 bare, 43 generated and nine with either four candidates or native replacement. These are static references, not dynamic invocation counts.

## Compilation and memory

One O3 carrier unit grew from 47,077 to 50,988 IR bytes (42,086 bare). Six timed object builds after warmup took 53.07 → 58.24 ms for Clang and 47.86 → 52.67 ms for plain. Stripped executable sizes changed from 630,552 to 631,208 bytes. Bare used 631,080 bytes and four candidates used 630,312 bytes.

The 256-unit O2 build has 32 ownership units, 8 lanes, CPUs 0–15, Clang 18, libc++, LLD, cached qualification and a separate native output per cold build. Six paired rounds reversed checkout order on alternating rounds. The baseline uses the old fragment with the same SDK and harness. Each row gives the median in ms. Sampled peak object-worker RSS/PSS in MiB uses three separate builds per arm at 5 ms intervals, excluding PHP and linking. Clang RSS sums shared pages across processes.

| Mode | Total before → after | Native | Objects | Link and publish | First no-op | RSS | PSS |
|---|---:|---:|---:|---:|---:|---:|---:|
| Clang | 1797.74 → 1915.05 | 1563.01 → 1677.96 | 1488.45 → 1599.63 | 59.11 → 65.55 | 33.15 → 41.94 | 500.43 → 456.93 | 157.95 → 140.94 |
| Plain | 531.18 → 543.90 | 293.06 → 311.77 | 214.59 → 233.83 | 63.47 → 63.64 | 32.83 → 33.34 | 75.88 → 76.02 | 72.03 → 72.22 |
| owners4 | 539.74 → 534.41 | 302.31 → 298.96 | 221.78 → 219.75 | 64.24 → 62.98 | 36.44 → 37.14 | 77.86 → 77.75 | 74.05 → 73.93 |

The Clang build regression reproduced across both runs. Threaded memory stayed within 0.2 MiB. Process overlap makes the Clang memory deltas difficult to interpret. Full replacement measured 542.55 ms and 77.79/74.00 MiB in the separate profile sweep. The plain executable grew by 22,432 bytes across the 32 owner units. Four candidates kept the executable at 1,104,064 bytes.

A separate Clang no-op check ran 21 consecutive no-change builds in each of four sessions in old/new/new/old order. Median times were 30.27, 29.94, 29.85 and 30.29 ms. None compiled an object or relinked. The slower first no-op did not persist.

The final default dev002 run (`ctest --preset default -j24`) passed 954/979 in 89.20 seconds. The 25 failing names matched the Goal IV run, including style, initialization, indexed updates, provider and generator checks. This is not a green full suite. Local Python syntax, LLVM verification and whitespace checks passed.

## Code accounting

The old 195-line handwritten fragment is completely replaced. Native entry points and callable support added 10 lines and removed six. The publisher adds 96 handwritten C++ lines and CMake adds 14 and removes one. Net reduction including publication and build wiring is **82 handwritten lines**. The generated optimization file has 291 lines, plus 33 generated control lines used by tests. Raw production and publication source size therefore grows. Tests and experiment changes are separate.

## Reproduction

Use the [build guide](../../../compiler/docs/native_build.md#ownership-visibility-and-the-archive-fallback), build the worker and helper SDK, and run `compiler/tests/retention/llvm_imports.py` normally and with `--measure`. Repeat its `sample` for Clang, plain and owners4 against separate scratch copies differing only in the optimization fragment, adjusting expected import counts for the old copy. Use the same support archive. Save the original carrier LLVM unit from Goal IV as `old.ll`. In an empty scratch directory with the checkout exported as `root` run

```sh
python3 -Bu "$root/experiments/llvm_helper_imports/benchmark.py" emit
taskset -c 7 python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" retirement /path/to/old.ll
python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" fixtures
python3 -Bu "$root/experiments/llvm_helper_imports/integrated.py" fallback
```
