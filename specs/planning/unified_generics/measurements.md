# Measurement protocol

Doc Status: planning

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
