# Build-scoped LLVM workers · three-way comparison

Doc Status: planning

2026-12-17 · dev002 · baseline `1e71164b2` · [B1.1](physical_descriptor_b11.md) · [Reproduction](../../../experiments/llvm_helper_imports/README.md#build-scoped-worker-comparison)

**Recommendation for discussion.** Prefer one native batch executable with a bounded internal thread pool for a first integration pilot. Its main advantage over multiple workers is lower memory. Throughput on uneven inputs was comparable. Retain the Clang driver as a reference and fallback for unsupported configurations. Keep helper imports and cross-build residency separate decisions.

## Method

The [harness](../../../experiments/llvm_helper_imports/batch.py) emitted two 256-source PHS modules with the existing PHP LLVM backend. Each trial compiled a prefix of independent units. Even units each contain one small scalar function (169–173 bytes of IR). In mixed runs every eighth unit starting at zero instead contains eight shared allocation, weak lock and field access functions (about 20 KiB of IR). The mixed single-unit case therefore measures a heavy input. Both shapes are synthetic. A C++ checker called every primary function on negative and positive arguments after each batch.

* Clang 18.1.3 ran once per unit under a bounded Python executor.
* Process workers used one fresh executable per lane with a shared Python job queue, one request and response per object. Plain mode reported zero imports.
* The [threaded executable](../../../experiments/llvm_helper_imports/worker.cpp) read one batch, initialized LLVM once and used the main thread plus up to seven more lanes in the primary runs. An atomic index distributed work. Each lane owned a target machine. Every unit owned a fresh context, module and pass managers. Both worker arms used the same optimization and code generation function. Neither opened a helper bundle. All arms kept the baseline B1 bodies already in the IR.

Ryzen 9 5950X, Linux x86-64, LLVM 18, O3, function/data sections. The primary runs used cores 0–7 with at most one lane per dirty unit. New processes for every build, warm filesystem. Timers include worker startup, dispatch, compilation, shutdown and renaming staged objects. They exclude source generation, PHP emission, linking and execution. This compares the complete dispatch approaches including their different coordination costs. It does not isolate native threading overhead. No production build or cache was changed.

## Forced object builds

Median milliseconds. One warmup then all six permutations of the three arms per row, 210 batches including warmups. All linked and passed. Every build started fresh, including single-unit runs.

| Shape | Units | Clang per unit | Processes | Threads |
|---|---:|---:|---:|---:|
| Even | 1 | 19.12 | 14.21 | 13.12 |
| Even | 4 | 21.35 | 14.82 | 13.46 |
| Even | 16 | 47.98 | 18.78 | 16.00 |
| Even | 64 | 192.31 | 27.65 | 25.05 |
| Even | 256 | 770.76 | 62.76 | 60.67 |
| Mixed | 1 | 44.01 | 37.27 | 36.86 |
| Mixed | 4 | 45.47 | 38.74 | 37.54 |
| Mixed | 16 | 71.26 | 41.77 | 40.26 |
| Mixed | 64 | 211.57 | 62.87 | 60.82 |
| Mixed | 256 | 852.28 | 170.53 | 173.56 |

At 256 mixed units the full measured ranges were 840.7–869.3, 167.2–195.3 and 163.9–184.7 ms respectively. The 3 ms difference between the two reusable designs is too small to establish a winner. Even units emphasize process startup. The 12.7× gain there should not be extrapolated to a complete build.

Additional 256 mixed-unit lane checks used CPUs 0–15, three measured runs per arm after warmup, grouped by arm. The eight-lane row above used a smaller affinity set and interleaving.

| Lanes | Clang per unit | Processes | Threads |
|---|---:|---:|---:|
| 4 | 1541.42 | 287.25 | 292.10 |
| 16 | 563.15 | 123.19 | 122.27 |

## Memory

Separate 256 mixed-unit builds, eight lanes. Median of three sampled peaks, MiB. The monitor summed backend child smaps_rollup values at roughly 5 ms intervals, excluding the common Python coordinator. Peaks can be missed. Proportional set size (PSS) shares the cost of common library pages across processes. RSS sums double-count those pages.

| Backend | Compiler processes concurrently | Sum RSS | Sum PSS |
|---|---:|---:|---:|
| Clang | 8 | 521.4 | 178.8 |
| Reusable processes | 8 | 468.0 | 111.9 |
| Internal threads | 1 | 73.2 | 68.8 |

The threaded process used about 38% less sampled proportional memory than the process pool. The comparison excludes frontend and linker memory.

## Incremental behavior and failure

[Incremental checks](../../../experiments/llvm_helper_imports/batch_checks.py) hashed 256 emitted mixed units in Python. Changing one scalar PHS body and emitting again altered only part7.ll. Six repetitions against the same prior key snapshot produced these median times including hashing, excluding emission, link and execution.

| Dirty units | Clang | Processes | Threads |
|---|---:|---:|---:|
| 0 | 2.41 ms | 2.44 ms | 2.35 ms |
| 1 | 22.08 ms | 16.30 ms | 15.90 ms |

Zero changes started no backend. Each changed build linked one rebuilt object with 255 reused objects and checked the new result. This models dirty selection, without exercising the production host's dependency graph.

Each arm received malformed IR in one full batch and lost one backend child to SIGKILL in another. All six failed builds preserved the previous object hashes. Each retry rebuilt all 256 units, matched the edited build byte for byte and passed execution. The harness stages files until all workers succeed. Renaming files one at a time after the join leaves publication failures outside the tested guarantee. A crash in the threaded executable loses all lanes. The process pool could isolate a crash but this harness discards the batch in both cases.

## Before integration

1. Decide who owns dirty selection and generation publication alongside the existing C++ Ninja path. Avoid one client launch per LLVM unit. Keep distinct object keys and successful-generation reader reservations.
2. Bound jobs by dirty count, available native job slots and memory. Avoid oversubscription with concurrent native compilation. Test larger, less uniform application modules before choosing defaults.
3. Require unique output destinations, per-unit diagnostics, cancellation, checked temporary outputs and recoverable publication. Distinguish invalid IR from toolchain incompatibility. Never mask a compiler error with an automatic successful fallback.
4. Qualify target, ABI, flags, debug information and LLVM version. The prototype is fixed to x86-64 Linux, PIC and O3. Test whole-build timings, linker interaction and recovery on real projects before choosing a default. No helper import, daemon, compiler integration or source change is part of these measurements.
