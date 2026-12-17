# Goal III · Build-scoped threaded LLVM executor

Doc Status: planning

2026-12-17 · dev002 · baseline `0aa9efa1d` · [Reference graph](native_llvm_build.md) · [Prototype](llvm_build_workers.md) · [Usage](../../../compiler/docs/native_build.md#build-scoped-llvm-executor)

**Recommendation.** Keep the opt-in executor available for large builds. Keep ordinary Clang as the default and reference pending broader application and target qualification. The large gains came from compiling many dirty units. No-op verification, linking and C++ companion compilation remain separate costs.

## Eight slices

1. [Native library](../../../compiler/06_native/llvm/batch.cpp) and [thin executable](../../../compiler/06_native/llvm/main.cpp). CMake builds the optional SDK target using the LLVM 18 shared library. LLVM initialization occurs once per batch. No import or daemon code was ported.
2. Versioned JSON batch over file-backed stdin and stdout. Check options, file identities and empty staging destinations before execution. Return ordered statuses, diagnostics and cumulative phase inputs. Discard incomplete responses.
3. [Qualification](../../../compiler/host/llvm_threaded.php) checks target, SDK version and the same LLVM library as the qualified Clang installation. Different binaries, pipelines and settings have distinct compilation identities. Concurrency is independent.
4. [Object planner](../../../compiler/host/llvm_objects.php) selects dirty inputs once. Both executors use the same validated store. C++ work and linking retain their existing owners.
5. The calling thread participates. An atomic index assigns units to at most min(jobs, units, 256) lanes. Each lane owns its target machine. Each unit owns its LLVM context, module and pass managers.
6. Ordinary unit errors stop new work and join active lanes. Complete verified siblings may be retained. Worker loss discards unacknowledged files. The killed-worker test exposed a retry deadlock when PHP retained the writer lock through an exception trace. The coordinator now explicitly closes the handle in its finally block.
7. Clean executable equivalence, execution and disassembly comparisons below.
8. End-to-end compilation, memory, sizes and incremental measurements below.

The dispatch is intentionally small.

```php
if (!$this->dirty) return [];
if ($tools->threaded !== null) return $tools->threaded->batch($store, $this->dirty, $jobs);
llvm_compile_job::batch($store, $tools, $jobs, $this->dirty);
```

## Verification

Both executors passed all 18 clean comparisons each across PHP, C++ and JavaScript. Within each executor 15 successful checkpoints matched IR digests, executable bytes and expected stdout. Three invalid calls failed in both fresh and retained builds while preserving the previous executable. A generated C++ conversion companion also matched its clean build. The suite exercised missing and damaged outputs, ABI rejection, header and archive changes, link failure, interrupted link, reader exclusion, retirement and retry.

Additional checks covered malformed requests, duplicate destinations, incompatible targets, ordered cancellation, rejected flags, O0–O3 with PIC and sectioning, executor switching, lane-count reuse and SIGKILL during an active 64-unit mixed batch. A retry in the same PHP process rebuilt the lost work and matched a clean executable. A traced mixed build launched one worker. Its warm repeat launched only PHP and Ninja. No hidden fallback.

## Forced compilation

Ryzen 9 5950X, Linux x86-64, Clang and LLVM 18.1.3, O2/g0, libc++, LLD with section GC, warm shared qualification, prebuilt runtime and support, no PCH, external object cache, helper imports or LTO. CPUs 0–15. Median of three builds per arm with alternating order. Each used a new retained session and empty project object store. Times in ms through publication exclude PHP startup and the subsequent checked execution. Every program called every primary function and checked the sum. Mixed workloads replace every eighth scalar unit with eight shared allocation, weak lock and field access functions. The entry also lives in the first unit.

| Shape | Units | Clang total | Threaded total | Clang native | Threaded native | Clang objects | Threaded objects |
|---|---:|---:|---:|---:|---:|---:|---:|
| Scalar | 1 | 89.94 | 85.11 | 86.58 | 81.81 | 27.88 | 20.01 |
| Scalar | 4 | 87.15 | 82.51 | 82.65 | 77.83 | 23.08 | 16.48 |
| Scalar | 16 | 118.31 | 96.06 | 109.31 | 87.08 | 52.36 | 23.43 |
| Scalar | 64 | 299.52 | 126.54 | 272.57 | 99.40 | 213.57 | 37.97 |
| Scalar | 256 | 1001.87 | 272.41 | 902.20 | 172.96 | 831.31 | 97.89 |
| Mixed | 1 | 111.02 | 109.81 | 103.46 | 102.45 | 45.17 | 46.81 |
| Mixed | 4 | 119.25 | 117.14 | 110.44 | 107.82 | 47.22 | 47.02 |
| Mixed | 16 | 182.22 | 130.42 | 164.82 | 113.73 | 98.30 | 54.31 |
| Mixed | 64 | 518.04 | 191.59 | 460.71 | 134.10 | 394.79 | 75.97 |
| Mixed | 256 | 1777.34 | 508.27 | 1544.99 | 281.84 | 1466.92 | 206.54 |

Eight jobs above. At 256 mixed units the Clang / threaded total ms at 1, 4, 8 and 16 jobs were 7372.52 / 1334.34, 2492.88 / 646.51, 1777.34 / 508.27 and 1259.29 / 475.87. The comparison includes scheduling. Clang drains bounded groups, so a heavy unit can hold up the next group. The pool dynamically schedules work. A rolling Clang queue would help isolate that effect.

For 256 mixed units at eight jobs the threaded parse/verify, optimization and code generation sums were 33.79, 440.21 and 563.12 ms. Link and publication elapsed time was 58.29 ms Clang and 60.83 ms threaded. A separate serial Clang trace replay of the 64-unit incremental fixture recorded 0 ms C++ frontend for pure IR, 94.50 ms optimizer and 67.95 ms code generation passes, 1839.25 ms native wall including 52.85 ms linking. Cumulative nested timers and wall measurements have different scopes.

## Incremental and memory

Separate 64-unit scalar fixture, eight retained sessions per arm, eight jobs. Median total ms with native ms in parentheses. Runs grouped by arm. Both executors planned identical counts. Differences on zero-work rows measure host and system variation.

| Change | IR compiled | Link | Clang | Threaded |
|---|---:|---|---:|---:|
| Initial | 64 | yes | 293.83 (274.70) | 123.41 (104.04) |
| Unchanged | 0 | no | 25.83 (22.21) | 16.94 (14.33) |
| One body | 1 | yes | 116.28 (109.60) | 93.98 (90.12) |
| Restore | 0 | yes | 88.82 (83.00) | 87.35 (81.71) |
| Link option | 0 | yes | 89.35 (85.86) | 86.14 (82.29) |

Six warm CLI invocations including startup measured 131.21 ms Clang and 127.36 ms threaded. Neither arm compiled an object.

Separate 256-unit mixed builds at eight jobs, median of three sampled peaks, MiB. Sum direct object compiler children via smaps_rollup approximately every 5 ms, excluding PHP and linking. Sampling can miss peaks. RSS sums double-count shared pages. PSS apportions them.

| Executor | RSS | PSS | Object bytes | Executable bytes |
|---|---:|---:|---:|---:|
| Clang | 489.52 | 145.45 | 383720 | 1115000 |
| Threaded | 75.66 | 71.27 | 363920 | 1115000 |

## Execution

Median ms including launch and output capture. Two warmups and twelve measured samples per arm, alternating order. The disassembly text from llvm-objdump-18 without raw bytes matched across executors for the scalar and owner probes. Both executables had the same size in each row. These samples do not establish a general runtime speedup.

| Workload | Clang | Threaded | Executable bytes |
|---|---:|---:|---:|
| 10 million cross-unit checked arithmetic calls | 18.24 | 18.35 | 976592 |
| 1 million shared allocation, weak lock and field reads | 32.18 | 32.55 | 982152 |
| Queue report over 10,000 copies of the example snapshot | 33.13 | 32.25 | 1071248 |

The unmodified queue example failed under both executors because the current result contract rejects `isset($source)`. The test substitutes `is_success($source)` only in scratch and uses an isolated filesystem-enabled SDK. The repository example remains unchanged. Both passed the original expected output and expanded counts. This workload includes a generated C++ companion and file I/O.

## Reproduction

Build the [optional SDK target](../../../compiler/docs/native_build.md#build-scoped-llvm-executor). From the repository root on dev002 use `CXX=clang++-18` and PHP 8.5 with Xdebug off. Run [llvm_executor.py](../../../compiler/tests/retention/llvm_executor.py) with Python 3 and `-B` under `taskset -c 0-15` with no arguments, then separately with `--measure`, `--execute` and, in the filesystem-enabled checkout, `--queue`. Run [llvm_native.py](../../../compiler/tests/retention/llvm_native.py) with `--full` once per arm, setting `SCPP_TEST_THREADED=1` for the worker. All generated applications and binaries stay in scratch.

## Regression status

The default preset on dev002 with 24 jobs passed 954 of 979 tests in 88.11 seconds. The same 25 names failed as in Goal II. The native regression passed in 2.31 seconds. The emission test took 5.20 seconds under load and 2.34 seconds in isolation. The threaded tests are on demand because they require the optional SDK. Local PHP syntax and whitespace checks passed. The touched files retain 13 existing style findings with no additions.
