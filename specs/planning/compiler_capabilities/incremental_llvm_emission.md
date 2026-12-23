# Goal I · Incremental LLVM emission

Doc Status: planning

2026-12-17 · dev002 · baseline `d7d8a4467` · [Graph audit](native_build_graph_plan.md) · [Usage and verification](../../../compiler/docs/incremental_executable.md#llvm-text-bundles)

**Review checkpoint.** Slices 1–3 are implemented. The C++ default, native build command and experimental worker are unchanged in behavior. Goal II owns native objects and link planning. No production worker or helper imports were enabled.

1. The project CLI accepts `--ir-llvm` and verifies the existing 31-value-bit entry contract. It rejects conflicting backends, native model exports and incompatible entry widths. One-shot reuse checks the project snapshot, source and embedded support inputs, manifest integrity and emitted bytes. The SDK and code generation flags still need qualification in Goal II.
2. The LLVM text inventory owns stable source paths, artifact digests, the optional C++ companion and native inputs. It uses the same locking and staged rollback operation as C++. All nine current native support sources form a conservative archive inventory. A per-operation archive selection policy was unnecessary for this experiment.
3. The retained API accepts `llvm: true`. Preparation selects sources, lowering publishes shared contracts and finishes the selected units. Retained adapters contain text and helper requirements. The live union keeps a shared adapter until the final user disappears. Entry or file-once mapping changes conservatively invalidate all units. File membership, emission and publication retries preserve the existing preparation work protocol.

Two implementation details worth reviewing from [program.php](../../../compiler/05_backend/emit_llvm/program.php) are the conditional lowering call and the reuse of previous units.

```php
$units = $selected ? (new Lowering_Publication($program, $plans))->finish($selected) : [];
$this->emitted_sources = array_keys($units);
```

```php
$this->sources[$path] = isset($units[$path]) ? new llvm_source_output($units[$path]) : $previous->sources[$path];
```

## Equivalence

The [retention harness](../../../compiler/tests/retention/equivalence.py) ran five 20-step cycles per flavor with `--llvm`. Each flavor had 60 successful invocations and 40 deliberately invalid ones. The first cycle and subsequent cycle ends were compared with fresh processes. All 48 successful and 24 diagnostic checkpoints matched. Each flavor finished with one session, four active AST roots, zero retired roots and no pending bodies or emission sources.

| Flavor | Runs | Prepared / reused bodies on success | Units emitted | Successful runs emitting zero | Median retained / fresh successful checkpoint, ms |
|---|---:|---:|---:|---:|---:|
| C++ | 100 | 69 / 171 | 69 | 14 | 1.622 / 2.681 |
| PHP | 100 | 69 / 171 | 69 | 14 | 1.553 / 2.688 |
| JavaScript | 100 | 69 / 171 | 69 | 14 | 1.465 / 2.763 |

The [focused proof](../../../compiler/tests/retention/llvm_emission.py) compared 13 successful generations with full tool emission, including shared adapter retirement, signature changes, slot reorder, removal and entry replacement. It verified retry after parse, preparation and publication failures, writer exclusion under a reader, CLI reuse and forced regeneration, artifact repair and manifest damage rejection. Clang linked and ran the selected checkpoints against independent expected output. A separate differential run used the 26 existing capability fixture inventories with a pre-change compiler copy and the new CLI. All 57 LLVM units and 20 binding companions matched byte for byte.

A same-size reorder within one timestamp second reproduced stale AST reuse. Retained executable builds now compare bytes for ambiguous prior timestamps. A frontend-only test caught an initial extra read. The final implementation keeps the frontend-only no-read behavior. Backdated edits matching a settled timestamp remain a limitation.

## Costs

64 small scalar units, eight new PHP sessions, one output directory and warm filesystem caches. Median elapsed time inside the retained project call, excluding startup, native compilation and test inspection. Each session first emits all units even if files already exist.

| Operation | Units emitted | Median ms |
|---|---:|---:|
| First run | 64 | 12.761 |
| Unchanged | 0 | 1.625 |
| Change one function body | 1 | 2.838 |
| Restore the function | 1 | 2.811 |

A separate six-run CLI comparison including process startup measured 126.49 ms forced and 112.50 ms for complete verified reuse. The one-shot boundary retains substantial startup and filesystem cost. A retained no-op also still reads the output inventory and checks artifact bytes. The measured improvement applies to emission only.

One timed end-to-end control from forced CLI emission through checked execution took 1700.31 ms, including 126.37 ms CLI and 1571.50 ms native wall with 38.70 ms linking. Clang 18, O2/g0, one serial compile per unit, CPUs 4–7, libc++, LLD, section GC, no PCH, LTO or object reuse, prebuilt runtime and support archives. Cumulative Clang trace totals were 0 ms C++ frontend for the pure IR inputs, 80.99 ms optimizer and 58.31 ms code generation passes. These partial nested timers do not account for startup and all driver work. The native timer includes trace collection. The full harness also forced all 64 compilations after the body edit and checked the changed program output. No native incremental speedup is claimed.

## Regression status

The default preset on dev002 passed 953 of 978 tests at 24 jobs. The 25 failing names were identical to the saved 977-test baseline. The new test passed in 2.33 s in isolation. The baseline includes the compiler style failure. Local focused checking across touched PHP files found the same ten pre-existing style findings and no additions. PHP syntax and whitespace checks passed.

Before Goal II, review the conservative whole-program slot invalidation, the complete support archive, and whether to optimize verification reads after measuring real application workloads. The current lock and rollback protocol covers cooperating readers and ordinary exceptions. It does not provide power-loss recovery.
