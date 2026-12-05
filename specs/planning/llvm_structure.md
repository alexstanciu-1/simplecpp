# Fresh LLVM structure before ownership

Doc Status: planning

Date: 2026-12-05

## Boundaries

The common [driver](../../compiler/05_backend/llvm_shared/) owns selection, project preparation, cache identity, dependencies and publication. Standalone and project entry points share the selector. llvm_try1 is the default. Fresh selection loads the planning modules before computing the compiler identity. Neither emitter calls the other.

- [Layout](../../compiler/05_backend/llvm/layout.php) describes plain integer structures and records embedded dependencies. A [module-local contract table](../../compiler/05_backend/llvm/abi.php) interns nominal layouts and lowers each prepared function signature once. Definitions, imports and calls share its argument and result transport. No foreign body is imported.
- [Function plan](../../compiler/05_backend/llvm/plan.php) owns local bindings, slots, register numbering and the ordered instructions. [Expressions](../../compiler/05_backend/llvm/expressions.php), [calls](../../compiler/05_backend/llvm/calls.php) and [control flow](../../compiler/05_backend/llvm/control.php) coordinate through this small context. Plans are discarded one function at a time. The bounded register spelling cache holds only immutable scalar operands, with no AST, layout or binding references.
- [Instructions](../../compiler/05_backend/llvm/instructions.php) name the operands of each operation. [Module assembly](../../compiler/05_backend/llvm/module.php) selects declarations and entry glue. [Writing](../../compiler/05_backend/llvm/writer.php) consumes the completed plan and ABI. It cannot choose which source value to snapshot.
- ABI checks are always active. [Whole-plan verification](../../compiler/05_backend/llvm/verify.php) additionally checks instruction kinds, storage, field projections, labels, targets and terminators. Enable it with SCPP_LLVM_VERIFY_PLAN=1 or SCPP_LLVM_DUMP_PLAN=1. Verification mode participates in cache identity. It does not prove SSA dominance or lifetime correctness. The verifier test rejects 13 malformed plans.

No ownership lowering was added. Its next boundary is explicit initialization and cleanup on function-plan edges. See [the joint study](quantity_lowering_synthesis.md) and [record transport proof](llvm_booking_patterns.md).

## Booking comparison

[Evidence](../../tests/on_demand/llvm_patterns/structure/evidence/) compares the pre-refactor checkpoint 2 with the new structure. All 48 pre-optimization and optimized IR files across the three backends matched after normalizing only the run directory. All 60 build requests matched in source units, native object counts and link decisions. Heap request counts and bytes matched. Fresh and Clang had zero measured allocations. Cross-file scalar and record functions retain respectively one and three stack slots with eight direct calls. Same-file versions retain no calls or slots.

Paired timing on dev002 CPU 16 at -O2, 35 shuffled rounds, runtime seeds, 48 cross-file or 450 same-file batches per process. Each batch validates the full checksum for 30,000 cycles. Startup and warmup excluded. Milliseconds per batch.

| Case | Fresh before | Fresh after | Clang |
|---|---:|---:|---:|
| Scalar, split | 0.25592 | 0.25609 | 0.26313 |
| Record, split | 0.34841 | 0.34913 | 0.35351 |
| Scalar, one file | 0.02919 | 0.02916 | 0.02786 |
| Record, one file | 0.02911 | 0.02908 | 0.02831 |

The separate 12-binary benchmark measured llvm_try1 at 8.049 ms and 28.359 ms cross-file, with 120,004 and 974,956 glibc requests. Body edits rebuilt rules alone. Layout edits rebuilt booking and rules in fresh and Clang, rules alone in try1. Main survived. No-op after restart and resident no-op skipped compilation and linking. The C++ fixture uses distinct edit timestamps.

## Lowering and memory

Already-prepared unity fixtures, with or without 1,000 additional distinct scalar or record functions referencing the same helpers. Seven alternating process pairs per workload on CPU 16, each with a warmup and 101 small or 11 large emissions. Medians of process medians in milliseconds. Timed planning, ABI, checking and IR rendering only. Every emission hash matched. Each emission starts with a new module contract table. The diagnostic series has a separate paired baseline in verified.json.

| Workload | Before | Normal | Full verifier | Peak PHP RSS before / normal (MiB) |
|---|---:|---:|---:|---:|
| Scalar bookings | 0.1722 | 0.1775 | 0.2074 | 57.0 / 57.0 |
| Record bookings | 0.2388 | 0.2125 | 0.2506 | 57.0 / 57.0 |
| Scalar + 1,000 functions | 18.451 | 18.395 | 22.647 | 81.62 / 81.75 |
| Record + 1,000 functions | 33.967 | 21.992 | 26.659 | 83.16 / 84.00 |

Process RSS includes preparation. Extra PHP-managed peak above the post-warmup floor rose from 1.30 to 1.79 MiB for the larger scalar input and 1.77 to 2.38 MiB for records. Full verification peaked at 84.25 MiB on the record input. Interning is particularly useful in this deliberately repetitive workload. These results do not establish general project speedups. The small scalar increase is 5.3 microseconds, about 3.1%. Full verification is a diagnostic pass because its additional scalar cost exceeds the target.

## Reproduction

The compressed baseline patch applies to the LLVM files of ab3261f8e and reproduces the uncommitted checkpoint 2 emitter used for comparison. Verified by comparing reconstructed files. Supply a separate baseline checkout with access to the same runtime, SDK and build products. Use unused output directories. Run the booking runner from each checkout with the same fixture and then compare.

```sh
q=tests/on_demand/llvm_patterns
gzip -dc "$q/structure/evidence/baseline.patch.gz" | patch -d "$BASE" -p1
python3 -B "$q/structure/cost.py" "$BASE" /tmp/normal.json 7
SCPP_LLVM_VERIFY_PLAN=1 python3 -B "$q/structure/cost.py" "$BASE" /tmp/verified.json 7
runner="$PWD/$q/02_bookings/run.py"
(cd "$BASE" && python3 -B "$runner" /tmp/book-before)
python3 -B "$runner" /tmp/book-after
python3 -B "$q/structure/compare.py" /tmp/book-before /tmp/book-after /tmp/book-results
```

The extended scalar, record and malformed-plan regressions passed on dev002. The normal booking test also passed with full verification disabled. The default suite passed 1,205 of 1,214 with the same nine failing names as the previous baseline.

## Prepared emission through link

Run python3 -B tests/on_demand/llvm_patterns/structure/emit_link.py /tmp/emit-link.json 9 from the configured dev002 checkout. [Observations](../../tests/on_demand/llvm_patterns/structure/evidence/emit-link.json) include Clang trace intervals. Each row below is the actual run with median total among nine shuffled rounds after warmup. All times in milliseconds. Compile is a subtotal that includes frontend, backend and process overhead. Other includes everything outside emit, frontend, backend and link.

One prepared translation unit, no PCH, Ninja or object reuse, warm PHP and LLVM worker, Clang 18 -O2, prebuilt runtime and the same mold link command. Timing starts in PHP immediately before emission and ends at linker-driver exit. All executables returned the expected 8. Plain is untraced C++ and determines the speed comparison. Trace reports disjoint Frontend and Backend intervals within a full C++ compilation. Fresh backend covers worker request through object completion including IR parsing. Trace overhead is significant for larger inputs. These synthetic cases do not estimate whole-project parallel builds.

| Input | Path | Emit | Clang frontend | LLVM backend | Compile subtotal | Link | Other | Total |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| scalars+0 | fresh | 0.37 | 0.00 | 11.54 | 11.54 | 28.60 | 0.13 | 40.64 |
| scalars+0 | trace | 0.81 | 5.55 | 12.18 | 35.39 | 28.59 | 17.79 | 64.93 |
| scalars+0 | plain | 0.92 | – | – | 39.73 | 26.86 | – | 67.65 |
| records+0 | fresh | 0.48 | 0.00 | 10.51 | 10.51 | 28.82 | 0.16 | 39.97 |
| records+0 | trace | 1.01 | 8.13 | 15.61 | 40.64 | 29.19 | 17.04 | 70.99 |
| records+0 | plain | 1.02 | – | – | 38.65 | 33.61 | – | 73.43 |
| scalars+1000 | fresh | 20.08 | 0.00 | 555.32 | 555.32 | 37.95 | 0.67 | 614.02 |
| scalars+1000 | trace | 48.32 | 125.55 | 613.90 | 765.34 | 32.27 | 26.32 | 846.37 |
| scalars+1000 | plain | 58.83 | – | – | 655.67 | 30.40 | – | 745.45 |
| records+1000 | fresh | 23.81 | 0.00 | 525.01 | 525.01 | 35.88 | 0.93 | 585.62 |
| records+1000 | trace | 85.88 | 314.42 | 1024.37 | 1368.99 | 30.97 | 30.97 | 1486.60 |
| records+1000 | plain | 65.41 | – | – | 1236.73 | 32.66 | – | 1335.54 |
