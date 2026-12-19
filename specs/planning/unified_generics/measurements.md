# Measurement protocol

Doc Status: planning

## Goal 3 results

The [dev002 medians](goal3.csv) compare the Goal 3 worktree to `b74608652` on the same host and archives. Run [measure.py](../../../compiler/tests/compiler_capabilities/unified_collections/measure.py) from the root with a fresh output directory and the reference checkout. The driver validates each sum. Ten split configurations use Clang 18, libc++, -O2 and no ThinLTO. Three shuffled builds and eleven executions of 50,000 calls per workload give 30 build samples and 990 workload observations. Each column has an independent median. The final fixed-result Integer regression test was added after timing and is outside the timed wrappers.

| Backend and visibility | Total build ms | PHP peak bytes | Emitted bytes | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|
| C++ previous visible | 367.79 | 23,459,304 | 15,518 | 38,099 | 642,680 |
| C++ unified opaque | 353.74 | 23,447,720 | 21,196 | 51,889 | 644,024 |
| C++ unified visible | 363.96 | 23,449,320 | 26,303 | 43,626 | 643,160 |
| LLVM previous visible | 235.35 | 23,682,760 | 16,166 | 17,543 | 844,672 |
| LLVM unified opaque | 319.58 | 23,671,248 | 19,010 | 34,393 | 661,984 |
| LLVM unified visible | 336.68 | 23,672,848 | 27,761 | 44,906 | 662,384 |

| Time in ns per wrapper call | C++ previous visible | C++ visible | LLVM previous visible | LLVM visible |
|---|---:|---:|---:|---:|
| Count by iterating eight integers | 14.91 | 1.22 | 18.81 | 1.10 |
| Forward an indexed integer | 1.75 | 1.12 | 1.75 | 2.19 |
| Append to a second vector | 22.21 | 21.63 | 23.53 | 24.52 |
| Count by iterating eight strings | 203.64 | 184.74 | 204.94 | 189.35 |
| Copy and grow strings | 456.67 | 446.38 | 469.07 | 462.27 |
| Traverse eight integer keys | 18.34 | 15.95 | 24.95 | 35.36 |
| Integer lookup | 5.51 | 4.88 | 5.51 | 7.71 |
| Traverse one string key | 21.00 | 5.09 | 23.82 | 10.86 |
| String lookup | 23.87 | 17.77 | 24.95 | 20.78 |

The integer loop only counts. The optimizer can eliminate the loop, so this is not evidence of payload scan bandwidth. The two tables have different sizes. Compare each workload horizontally. The nine visible wrappers retain zero direct calls to shared algorithms versus ten opaque calls. The old wrappers call specialized symbols which this counter excludes.

The first version selected a key and requested a second reference for each snapshot. Using the provider's value iteration reduced visible integer traversal from 28.15 to 15.95 ns in C++ and from 46.93 to 35.36 ns in LLVM. C++ optimized IR now calls iteration_next directly. LLVM still calls the separate native policy for the limit and each advance. Compare exposing just those operations before changing defaults. Visible LLVM native compilation and linking rose from 106.30 to 213.32 ms. Its smaller stripped binary coexists with larger optimized IR. Three builds cannot establish small timing differences.

The [coverage checks](coverage.md#goal-3-observations) include both split suites under specialization and three unified visibility policies with ASan and UBSan. The existing dev002 allocation mismatch exclusion applies. Each policy passed 162 incremental edits on each backend, including 152 successful clean comparisons and ten diagnostic and recovery checks. A same-cost edit from index zero to one previously left a stale visible caller. Changes in a visible body owner now invalidate callers even when the summary is identical.

The final fixed-tree run of `ctest --preset default -j24` passed 960 of 990 tests. All 30 failing names matched the earlier baseline. Two earlier runs overlapped file transfers and had additional failures that passed in isolation. One reported incomplete PHP source during transfer. Use a fixed checkout for the entire replay.

Handwritten compiler PHP changed by +516 and −29 lines including the shared native adapter renderer. Private native support added four lines. Tests and measurement tooling changed by +416 and −7 lines. The generator and generated sources are unchanged. The six pre-existing style findings in prepare.php reproduce on the reference.

## Goal 2 results

The [dev002 medians](goal2.csv) use the Goal 1 protocol below. The candidate is the Goal 2 worktree on `1249c5f98`. The same run includes fresh measurements of the frozen reference. These are split builds without ThinLTO. Three builds give a useful warning about cost, with limited precision. Each execution column has eleven samples. The throughput workload uses the same functions as before. Additional unused declarations in the fixture can affect frontend work.

| Median | C++ Goal 1 → 2 | LLVM Goal 1 → 2 |
|---|---:|---:|
| Opaque nested int, ns | 10.927 → 5.461 | 10.927 → 6.340 |
| Opaque nested int32, ns | 12.277 → 7.226 | 13.353 → 8.324 |
| Opaque string loop, ns | 52.391 → 45.022 | 52.150 → 49.820 |
| Visible nested int, ns | 1.743 → 1.751 | 1.743 → 1.757 |
| Visible nested int32, ns | 2.855 → 2.854 | 3.949 → 3.951 |
| Visible string loop, ns | 44.611 → 45.530 | 50.812 → 44.889 |
| Visible total build, ms | 366.177 → 387.525 | 298.493 → 308.300 |
| Visible lowering and emission, ms | 2.063 → 2.108 | 2.159 → 2.260 |
| Visible PHP peak, bytes | 22,887,320 → 23,058,760 | 23,091,872 → 23,270,008 |
| Visible optimized IR, bytes | 30,997 → 31,247 | 16,380 → 19,532 |
| Visible stripped binary, bytes | 748,584 → 748,552 | 754,312 → 754,040 |
| Opaque optimized IR, bytes | 36,367 → 37,805 | 18,682 → 20,119 |

Optimized IR and object disassembly show two direct add_ten calls in opaque twice on each backend. The input memcpy and indirect integer operations disappeared. Both visible nested int wrappers reduce to a return. The visible string loop uses one live assignment and the LLVM sample lost its last hot generic call. Opaque samples retain eight hot generic calls each. Direct width selection costs IR. The frozen opaque nested int still takes 5.026 / 5.033 ns and the frozen visible string loop 41.374 / 46.377 ns. Some frozen operations specialize. Keep the opt-in policy.

The [expanded coverage](coverage.md#goal-2-observations) and all six sanitizer configurations passed with the same dev002 mismatch exclusion described below. The native harness fails each of four acquisition positions. All three unified visibility policies passed the incremental replay on both backends. Shared vector, composed and Integer controls passed. The first default replay passed 960/990 and matched the Goal 1 failure set. The final parallel replay passed 956/990. The additional four tests all passed twice with -j1, including a rerun after the parallel suite completed. Two timed out at 90 seconds (compiler_unit_headers_native and compiler_incremental_executable_native) and two failed cache reuse assertions (compiler_native_build and compiler_project_generator). The cause under load remains unconfirmed. No new failure reproduced in isolation. The provider test compiled both available types on the default dev002 profile and all ten with the full registry in a separate directory. JSON document also ran under both sanitizers. The final explicit member projection refactor and expanded compile-only provider checks were validated after timing.

Relative to Goal 1, compiler PHP changed by +393 / −219 lines, private native support +33 / −3 and tests +146 / −8. No generator, generated source or public ABI edits. Net production growth is 204 lines. Dedicated reduction remains separate.

## Goal 1 results

The [final medians](goal1.csv) compare the frozen reference and opt-in unified mode on dev002, Ryzen 9 5950X, Clang 18.1.3, libc++, C++23, -O2, lld and no ThinLTO. Three split source units, three shuffled builds per configuration, eleven executions of 250,000 iterations per workload, ten configurations. Each time column is an independent median. The PHP peak is in bytes. Native time includes linking. Both runs showed the same direction for nested calls and the managed loop. Compilation varied between runs.

| Median | C++ previous → unified | LLVM previous → unified |
|---|---:|---:|
| Visible total build, ms | 361.73 → 366.18 | 299.39 → 298.49 |
| Visible lowering and emission, ms | 2.25 → 2.06 | 2.33 → 2.16 |
| Visible optimized IR, bytes | 28,332 → 30,997 | 15,239 → 16,380 |
| Visible stripped binary, bytes | 748,264 → 748,584 | 753,768 → 754,312 |
| Visible nested int, ns | 2.625 → 1.743 | 2.845 → 1.743 |
| Visible nested int32, ns | 3.730 → 2.855 | 4.821 → 3.949 |
| Visible string loop, ns | 41.369 → 44.611 | 46.365 → 50.812 |
| Opaque nested int, ns | 5.028 → 10.927 | 5.023 → 10.927 |
| Opaque string loop, ns | 43.387 → 52.391 | 45.778 → 52.150 |

The old route specializes the nested wrapper and managed loop. Comparing the same source measures the change in compiler policy, including those fallbacks. Opaque hot generic calls rose from four to eight. With visibility the C++ sample has zero remaining hot generic calls and LLVM has one in the managed workload. Integer scratch skips managed cleanup and the existing visibility budget permits forced inlining of small acyclic forwarding bodies. Opaque execution still works independently. Median absolute deviations for visible unified nested int were 0.000 and 0.012 ns and for the string loop 0.025 and 0.097 ns respectively. Keep the policy experimental.

Handwritten compiler PHP grew by 502 additions and 38 deletions, net +464. Private native support added 16 lines, total net +480. No generator, generated source or public runtime changes. The implementation count fell from 14 to seven under sharing on the [coverage fixture](coverage.md#goal-1-observations). No legacy algorithm family could be deleted globally. The physical eligibility walk and compatibility selection are remaining complexity. Revisit them when composed providers can use the same convention.

### Reproduction

From the repository root with the default runtime archives, set `t=compiler/tests/compiler_capabilities`. Run `bash "$t/unified_generics/run.sh"` and `python3 -B "$t/unified_generics/measure.py" "$(mktemp -d)" /path/to/c64269757` with the same generated registry available to both compilers. The measurement script retains raw samples in its output directory. CSV modes spec, old and oldvisible use the reference. Shared and visible use `SCPP_SHARED_GENERICS=unified` with the corresponding `SCPP_GENERIC_VISIBILITY`.

All six C++ and LLVM combinations of shared, visible and inline passed. ASan and UBSan were enabled. The dev002 libc++ installation reproduces an allocation/deallocation mismatch with a standalone throw and catch of std::out_of_range. Throwing tests used `ASAN_OPTIONS=alloc_dealloc_mismatch=0`. The check remains enabled by default in the script.

For each visibility run `php "$t/shared_generics/revisions.php" "$(mktemp -d)"` with the selected environment. All 158 edits × two backends × three policies matched fresh output or preserved prior output on rejection, for both unified and previous sharing. The shared vector sweeps and grouped reference suites passed. Composed calls and Integer execution also passed when replayed with unified sharing. The default preset on dev002 finished with 960/990 passing. The 30 failed names matched the previous X5 baseline. Four additional failures in the first run exposed an early expression type query, now limited to symbolic Integer functions.

## Comparisons

Use the frozen `c64269757` checkout for the specialized and G4X.C descriptor references. Compare the candidate in the same environment. Include ordinary non-generic controls. Separate opaque split-unit calls from optimizer-visible calls. Use builds without ThinLTO as the primary comparison and label any ThinLTO runs separately.

Run focused checks locally. Use dev002 for sustained timing, matrices and full suites. Record commit, toolchain, hardware, flags, input sizes, iteration counts, source split, policy and commands. Use the root CMake presets and `ctest --preset default -j24`. Compare failing identities and causes against a matched reference. Run grouped execution and sanitizer checks separately from timing.

| Question | Record for each backend and route |
|---|---|
| Did we compile one algorithm? | Per-declaration definitions, call edges, concrete instances, descriptor constants, legacy routes and fallbacks before optimization |
| What did the optimizer retain? | Optimized calls, indirect operations, width loads, range checks, physical stores, IR bytes, text and stripped executable bytes |
| What does compiling cost? | Frontend, preparation, lowering and emission, native compilation, link, total wall time, peak memory and changed units |
| What does execution cost? | Median and dispersion per operation, checked output, allocation and lifetime counts where applicable |
| Does it scale? | Same body with increasing bindings, repeated calls and additional caller units. Keep input work constant when comparing execution. |
| What was removed? | Handwritten additions and removals, dispatch branches, generator and generated changes, runtime and tests reported separately |

For Goal 1 include identity, checked addition, nested calls, branch selection and managed loop workloads. Check opaque calls first. Inspect narrow negative and unsigned loads, adjacent slots and checked stores. Keep symbols observable so optimization cannot erase the workload. Interleave builds and runs, retain raw samples and repeat suspicious differences before judging regressions.

## Historical references

[Last combined report](../compiler_capabilities/generic_composable_lowering.md#c9-verification-and-measurements) and [raw build medians](../compiler_capabilities/g4x_c.csv) cover a split vector benchmark with three compilation samples and eleven execution samples per build. These workloads are regression controls, not predictions for Goal 1.

| Visible shared build without ThinLTO | C++ | LLVM |
|---|---:|---:|
| Total build, ms | 327.865 | 240.940 |
| Optimized IR, bytes | 48,160 | 27,298 |
| Stripped executable, bytes | 751,920 | 767,992 |
| Remaining hot generic calls | 0 | 0 |

The separate 37-binding fixture produced twelve shared bodies and no specializations. The previous default run passed 960 of 990 with the same thirty failed names as X5. Recheck the baseline before attributing failures. See also [Integer measurements](../compiler_capabilities/generic_integer_dev002.csv) and [body scaling](../compiler_capabilities/generic_body_scaling_dev002.csv).
