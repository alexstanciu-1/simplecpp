# LLVM frame cleanup on dev002

Doc Status: planning

Date: 2026-12-05

## Safety boundary

The [runtime contract](../../runtime/src/output/string_frame.cpp) makes mark a read of the frame's current size. A successful ordinary release pops values in reverse order until the size is at most the requested depth. The first release may run destructors. A second ordinary release to that depth is empty if no frame mutation intervenes. Keep-last releases have a different contract and are never elided. The frame destructor remains responsible for unwinding.

[LLVM emission](../../compiler/05_backend/llvm_try1/string_body.php) applies two bounded rules. The empty mode describes the exact mark helper as nounwind, willreturn and reading argument memory only, allowing LLVM to discard dead reads and combine identical reads. It skips an empty release at a fresh mark and avoids releasing after a simple integer loop test. Body exits and continue restore the loop depth. For loops retain their condition cleanup because updates and multiple conditions may acquire temporaries. Narrowed carriers and conversions are excluded from the plain integer test.

Both mode also reuses a prior mark and skips repeated ordinary releases. The emitter inspects at most 384 trailing bytes of one block. Unknown instructions, control-flow boundaries, pending argument markers, other calls and keep-last are barriers. Scalar loads, arithmetic, comparisons and writes to compiler-owned integer allocas can intervene. Larger spans keep the original calls. A release establishes an upper bound and cannot substitute for a later mark. Cleanup never moves past an observable effect. No runtime, ABI, layout, C++ or source language change.

## Verification

[Permanent regression](../../compiler/tests/llvm_cleanup_loop.py) compares exact stdout, stderr and exit status on success, failure in a later call and failure while the temporary argument is still live. The trace checks destruction before the next call, then reverse construction order on continue, break and exceptional exit. It checks provider-only edits, restarted recovery and a no-op. The scalar regression also checks nested loops, references and lazy evaluation.

## Reproduction

Use the configured dev002 lean checkout and matching generated Stage 4 C++ execution fixture. Choose an unused output directory.

```sh
export CPP_EXECUTION_BUILD=/path/to/stage4/execution/cpp
q=tests/on_demand/llvm_quantity_plan
for mode in off empty both; do
    SCPP_LLVM_CLEANUP=$mode ctest --preset default -R '^compiler_llvm_(cleanup|scalar)_loop$'
done
python3 -B "$q/run.py" /tmp/cleanup-trial 3 cleanup
python3 -B "$q/loop.py" /tmp/cleanup-trial "$CPP_EXECUTION_BUILD"
python3 -B "$q/scalar_report.py" /tmp/cleanup-trial
```

All three modes enable the existing scalar optimizations and disable the invoice-specific plan and private layout. Cleanup defaults to off. The permanent cleanup regression defaults to both. The mode participates in the compiler publication identity. The earlier benchmark modes pin cleanup off for reproducibility. Clang uses the saved executable and freshly optimized caller IR from identical application sources.

## Measurements

[Raw observations and IR](../../tests/on_demand/llvm_quantity_plan/evidence/cleanup/) include three rotating fresh build rounds per mode at -O2 with eight resident LLVM workers and a prebuilt runtime. OS caches were warm. Executable times include startup, with 31 shuffled rounds after warmup. Cycles covers 30,000 bookings and audit verifies 937 supplier rows. Times are milliseconds. Process peak RSS is in MiB, without summing concurrent workers. Static call counts exclude intrinsics, callees and unwind-only blocks.

## Execution and optimized booking loop

| Mode | Cycles | Audit | Startup | i64 phis | Call sites | Integer slots | Marks | Releases |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| off | 88.51 | 13.0 | 1.49 | 2 | 72 | 3 | 18 | 20 |
| empty | 87.79 | 14.08 | 1.48 | 2 | 64 | 3 | 11 | 19 |
| both | 86.9 | 12.74 | 1.48 | 2 | 58 | 3 | 11 | 13 |
| clang | 12.93 | 2.21 | 1.41 | 2 | 29 | 0 | 0 | 0 |

## Build phase medians

| Build | Mode | Frontend | Prepare | Emit | Objects | Link | Total |
| --- | --- | --- | --- | --- | --- | --- | --- |
| cold | off | 6880.2 | 1721.5 | 757.5 | 1856.8 | 225.1 | 11989.4 |
| cold | empty | 6871.0 | 1731.3 | 831.3 | 1811.0 | 219.4 | 11998.6 |
| cold | both | 6804.6 | 1723.9 | 843.9 | 1808.1 | 223.5 | 11924.3 |
| caller | off | 30.0 | 106.1 | 1.6 | 22.8 | 228.6 | 530.1 |
| caller | empty | 29.4 | 106.0 | 1.8 | 21.6 | 222.6 | 512.4 |
| caller | both | 29.2 | 106.1 | 1.8 | 21.4 | 225.3 | 513.5 |
| body | off | 49.9 | 181.0 | 2.1 | 7.6 | 224.2 | 608.8 |
| body | empty | 48.3 | 184.3 | 2.4 | 7.7 | 225.6 | 596.6 |
| body | both | 47.8 | 180.2 | 2.3 | 7.8 | 223.4 | 572.2 |
| layout | off | 28.5 | 181.6 | 2.2 | 8.4 | 220.0 | 583.2 |
| layout | empty | 27.9 | 182.1 | 2.4 | 8.1 | 215.5 | 572.2 |
| layout | both | 27.6 | 179.9 | 2.4 | 8.1 | 219.0 | 570.4 |
| restart | off | 281.1 | 19.3 | 0.6 | 25.4 | 222.7 | 925.5 |
| restart | empty | 289.5 | 19.1 | 0.7 | 26.1 | 219.6 | 950.4 |
| restart | both | 281.8 | 19.3 | 0.7 | 25.8 | 217.8 | 945.3 |
| noop | off | 48.0 | 0 | 0 | 0 | 0 | 151.6 |
| noop | empty | 47.9 | 0 | 0 | 0 | 0 | 141.2 |
| noop | both | 48.3 | 0 | 0 | 0 | 0 | 140.6 |

## Memory and cold build ranges

| Mode | PHP | Largest worker | Booking process | Cold range (ms) |
| --- | --- | --- | --- | --- |
| off | 319.4 | 63.0 | 4.0 | 11973–12033 |
| empty | 319.7 | 63.0 | 4.0 | 11992–12079 |
| both | 319.7 | 61.8 | 4.0 | 11881–12104 |
| clang | – | – | 3.5 | – |

## Replication and decision

[Repeat measurements](../../tests/on_demand/llvm_quantity_plan/evidence/cleanup_repeat/) used one further cold and edit sequence per mode after tightening the guard against narrowed carriers. All three caller IR inputs matched the first series byte for byte. Off also matched the previous scalar experiment's both mode. A supplementary experiment pinned the same binaries to logical CPU 16 for 81 shuffled rounds after warmup. Reproduce it with python3 -B "$q/cleanup_pinned.py" /tmp/cleanup-trial "$CPP_EXECUTION_BUILD".

| Median elapsed ms | Off | Empty | Both | Clang |
|---|---:|---:|---:|---:|
| Repeat bookings | 87.07 | 86.00 | 88.90 | 13.07 |
| Repeat audit | 12.32 | 12.74 | 11.34 | 1.85 |
| Pinned bookings | 78.48 | 78.53 | 79.22 | 8.58 |
| Pinned audit | 8.12 | 8.28 | 7.90 | 1.36 |

The first two series disagree on booking speed. On one pinned CPU, the median paired change was 0.96% slower for bookings and 2.62% faster for audit. Within-series 95% percentile bootstrap intervals were 0.32–1.47% slower and 2.26–2.87% faster respectively (5,000 resamples of paired rounds, seed 314). This is one host and one code layout. Cold emission cost about 86 ms more in the initial series and 82 ms more in the repeat. Keep cleanup opt-in, preserve the scalar defaults and profile record copying, allocation and staging before expanding the cleanup rules.

The optimized booking loop retains two scalar phis and one release immediately after the quantity call (lines 245–247), and one at the loop backedge (lines 272–275). Fourteen fewer calls per iteration do not establish a booking speedup.

All twelve build sequences compiled 988 objects cold at peak concurrency eight. Loop-bound edits and reversals prepared one body and rebuilt main. Provider body and layout edits and reversals prepared three bodies and rebuilt invoice_write alone. Restarted body edits prepared one body and rebuilt invoice_write. Each linked once. No-op prepared zero bodies and skipped object compilation and linking.

The expanded cleanup and scalar regressions passed in all three modes. The full default test preset with the experimental optimization enabled passed 1,202/1,211 in 97.33 s. All nine failing names matched the previous baseline. After selecting off as the default, both focused tests passed again. The cleanup regression explicitly enables both unless the environment overrides it.
