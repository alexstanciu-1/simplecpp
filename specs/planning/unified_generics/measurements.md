# Measurement protocol

Doc Status: planning

## Goal 6 results

[Full build and execution medians](goal6.csv) on dev002. The [driver](../../../compiler/tests/compiler_capabilities/unified_collections/measure.py) compared `2effc14dc` with Goal 6 using identical input and native archives. The old default is spec. Old and oldvisible are the Goal 5 opt-in controls. Shared and visible are Goal 6 opaque and the new default respectively. Three split builds per configuration, 11 executions of nine checked workloads, 50,000 calls per workload. The times below are medians, with total wall time measured independently of component medians.

| Backend and policy | Build ms | PHP peak bytes | Optimized IR bytes | Stripped bytes | Hot generic calls |
|---|---:|---:|---:|---:|---:|
| C++ old default | 356.31 | 23,299,528 | 38,098 | 642,680 | 0 |
| C++ old visible | 363.94 | 23,677,536 | 43,638 | 643,160 | 0 |
| C++ new default | 374.87 | 23,474,368 | 43,626 | 643,160 | 0 |
| LLVM old default | 239.03 | 23,468,848 | 17,605 | 848,384 | 0 |
| LLVM old visible | 249.84 | 23,978,728 | 26,940 | 670,000 | 0 |
| LLVM new default | 247.51 | 23,635,496 | 26,928 | 670,000 | 0 |

Against specialization the build medians rose 5.2% and 3.5%. The LLVM executable shrank by 178,384 bytes. C++ grew by 480 bytes. Compared with Goal 5 under matching visibility, stripped disassembly excluding the objdump filename banner was identical in all four pairs, including opaque builds. Opaque retained ten hot calls on each target. The build sample is too small to establish small speed changes.

A second shuffled replay used 31 executions per configuration to check variation in the shortest C++ loops. Median ns per call follow, comparing defaults. Some optimized loops collapse, so these numbers apply to the particular caller and workload.

| Workload | C++ specialized → shared visible | LLVM specialized → shared visible |
|---|---:|---:|
| Integer traversal | 14.804 → 1.103 | 17.072 → 1.097 |
| Indexed forwarding | 1.753 → 1.102 | 1.753 → 2.193 |
| Cross-vector append | 22.344 → 22.302 | 23.321 → 25.409 |
| String traversal | 203.420 → 184.447 | 205.481 → 185.830 |
| String growth | 456.754 → 442.491 | 462.266 → 457.019 |
| Integer-key traversal | 18.336 → 15.917 | 25.163 → 28.029 |
| Integer-key lookup | 5.508 → 4.847 | 5.509 → 5.949 |
| Text-key traversal | 21.358 → 5.067 | 23.838 → 7.269 |
| Text-key lookup | 23.871 → 17.645 | 24.899 → 19.141 |

Prioritize LLVM indexed forwarding (+25%), integer traversal of tables (+11%), append (+9%) and integer lookup (+8%) for follow-up. These differences are present in the old visible implementation too. The benchmark excludes callback and projected record costs.

**Incremental checks.** Eleven alternating edits per combination matched fresh emission. Opaque C++ and LLVM edit medians changed from 7.54 to 7.47 and 7.52 to 7.49 ms. Visible medians changed from 8.62 to 8.60 and 8.53 to 8.51 ms. Unchanged builds emitted nothing. In a separate two-process upgrade check each backend reused the same output directory across compilers. Goal 5 built and hit cache, Goal 6 rebuilt once and then hit cache, and a fresh Goal 6 process hit cache twice. Same-session tests include specialization, alias, visibility, transitive descriptor changes and restoration of the unset default. Visible dependencies are source-granular, so editing an over-budget function in the same file as visible functions can still rebuild a caller.

**Verification.** Both targets passed the grouped ownership and collection fixtures, the 972 revision checks across three policies, expanded record edits, worker controls and authored generic sanitizer builds. ASan and UBSan used the existing dev002 libc++ workaround `ASAN_OPTIONS=alloc_dealloc_mismatch=0`. During migration UBSan exposed signed overflow on a full-width unsigned product. Wrapping word operations now use unsigned C++ intermediates and LLVM operations without signed overflow assumptions. The rerun passed. The full default CTest preset passed 960 of 990 with the same 30 failing names as Goal 5. This establishes parity of failing test names only.

**Size of the change.** Relative to Goal 5 the handwritten compiler and private headers added 598 lines and removed 1,239, a net reduction of 641. No generator or generated output changed. Tests and planning are excluded. See [coverage](coverage.md#goal-6-observations) for counts and remaining concrete execution.

## Goal 5 results

[Full medians](goal5.csv) from dev002 using the Goal 4 protocol below. Old and oldvisible use the Goal 4 compiler, shared and visible use Goal 5, and spec is the Goal 4 specialization control. All builds used the same updated native support and the same fixture. These timings isolate compiler changes on the existing nine workloads. New provider cases were tested for correctness separately.

| Backend and visibility | Total build ms, before → after | PHP peak bytes, before → after | Optimized IR bytes, before → after | Stripped bytes, both | Hot generic calls, both |
|---|---:|---:|---:|---:|---:|
| C++ opaque | 370.55 → 358.02 | 23,646,360 → 23,671,912 | 53,066 → 53,094 | 644,088 | 10 |
| C++ visible | 366.39 → 366.44 | 23,647,968 → 23,674,320 | 43,638 → 43,626 | 643,160 | 0 |
| LLVM opaque | 240.66 → 243.64 | 23,880,840 → 23,907,568 | 17,905 → 17,917 | 669,792 | 10 |
| LLVM visible | 260.37 → 254.98 | 23,882,440 → 23,975,512 | 26,940 → 26,928 | 670,000 | 0 |

Three builds give limited precision. All four matched pairs had identical stripped disassembly after removing the file banner. Both visible binaries were byte-identical to their respective controls. The 12-byte visible IR difference reflects the shorter paths. C++ visible integer traversal initially rose from 1.097 to 1.394 ns, so all eight shared configurations were replayed in shuffled order for 31 executions each. Median ns per call follow for the visible cases.

| Workload | C++ Goal 4 → 5 | LLVM Goal 4 → 5 |
|---|---:|---:|
| Integer traversal | 1.103 → 1.097 | 1.103 → 1.097 |
| Indexed forwarding | 1.102 → 1.096 | 2.203 → 2.203 |
| Cross-vector append | 21.681 → 21.685 | 25.410 → 25.334 |
| String traversal | 184.405 → 184.504 | 185.845 → 185.783 |
| String growth | 440.716 → 443.231 | 457.442 → 457.488 |
| Integer-key traversal | 15.918 → 15.858 | 28.031 → 28.029 |
| Integer-key lookup | 4.847 → 4.847 | 5.947 → 5.947 |
| Text-key traversal | 5.066 → 5.066 | 7.269 → 7.269 |
| Text-key lookup | 17.698 → 17.677 | 19.144 → 19.159 |

The integer loop can collapse to a size observation. Opaque traversal still takes 19.94 ns in C++ and 19.93 ns in LLVM. Keep specialization as the default pending review of this cost and [remaining coverage](coverage.md#goal-5-observations).

**Incremental and verification.** Eleven alternating edits on each backend matched fresh emission. Opaque edits rewrote ops only, visible edits also rewrote main. Median opaque edit times in ms were 7.54 → 7.54 C++ and 7.54 → 7.51 LLVM. Visible times were 8.58 → 8.51 and 8.56 → 8.51. Unchanged builds emitted nothing. The 972 revision checks passed. Passing `--transitive` to [edits.php](../../../compiler/tests/compiler_capabilities/unified_collections/edits.php) also verified 18 three-unit states across both targets and three policies, changing count to traversal and back without changing a signature.

Both backends passed grouped ASan and UBSan controls with the same allocator mismatch workaround as Goal 4, worker and recursive checks, transfer and lifetime checks. The default suite passed 960/990 with the same 30 failing names as the baseline. The production diff from a06572323 adds 205 and removes 94 PHP lines plus 11 additions and 6 deletions in private native code. The style checker reports the same seven findings in prepare.php and hashes.php as the reference.

## Goal 4 results

[Full medians](goal4.csv) on dev002 against `1978ee44b`. [The split benchmark](../../../compiler/tests/compiler_capabilities/unified_collections/measure.py) ran the same nine checked workloads with Clang 18, libc++, -O2 and no ThinLTO. Three shuffled builds and eleven executions of ten configurations produced 30 builds and 990 workload observations, 50,000 calls each on CPU 6. Columns are independent medians. Both compilers used the same updated support libraries. In the CSV, old and oldvisible denote Goal 3, shared and visible denote Goal 4, and spec is the reference specialization control.

| Visible builds | Total ms | Native ms | PHP peak bytes | Emitted bytes | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|---:|
| C++ before | 365.20 | 246.59 | 23,508,464 | 26,303 | 43,638 | 643,160 |
| C++ after | 368.01 | 244.15 | 23,503,800 | 25,654 | 43,626 | 643,160 |
| LLVM before | 323.69 | 209.22 | 23,732,008 | 27,761 | 44,924 | 662,432 |
| LLVM after | 250.72 | 126.49 | 23,738,272 | 26,375 | 26,928 | 667,112 |

Previously a generated runtime_bindings.cpp cost 65.8 ms in Clang's visible inspection trace (56.7 frontend, 8.0 backend). The trial generates no such translation unit for this workload. PHP lowering and emission overall took 2.53 then 2.61 ms. The new private support object took 282 ms once in the Ninja build and occupied 28,120 bytes before linking. Its cost is excluded from app builds. The support archive has five policy entry points, twelve direct leaves (read, limit and snapshot on four layouts), and four text-table copy/drop functions. C++ and the archive use the same private table implementation. The compiler does not import template definitions as source-language generics.

| Visible execution, ns per call | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Integer traversal | 1.10 | 1.10 | 1.10 | 1.39 |
| Indexed forwarding | 1.10 | 1.10 | 2.10 | 2.78 |
| Cross-vector append | 21.62 | 21.61 | 24.97 | 24.92 |
| String traversal | 184.50 | 184.52 | 185.27 | 188.67 |
| String append and growth | 442.83 | 442.26 | 451.36 | 458.15 |
| Integer-key traversal | 15.91 | 15.91 | 34.87 | 24.72 |
| Integer-key lookup | 4.85 | 4.85 | 7.05 | 6.19 |
| Text-key traversal | 5.07 | 5.11 | 11.90 | 7.49 |
| Text-key lookup | 17.48 | 17.49 | 21.08 | 18.91 |

Visible wrappers retain zero generic algorithm calls on both targets. The eight optimized LLVM table call sites now directly invoke native limit, snapshot or read operations. Hashing and key equality still belong to the native provider. Forwarding retains the checked sequence access and transfer retains the snapshot append. The integer traversal can optimize to a size observation. Opaque wrappers retain ten generic calls. LLVM opaque builds fell from 321.15 to 240.39 ms, but integer-key traversal rose from 41.05 to 48.07 ns and lookup from 6.61 to 7.71 ns.

A separate 31-execution shuffled replay of the four LLVM binaries confirmed the opaque regressions (41.07 to 48.12 and 6.61 to 7.71 ns). Visible integer traversal was effectively unchanged (1.103 to 1.097), forwarding rose from 1.98 to 2.20, transfer was flat at 24.75, and string growth rose from 449.95 to 458.64 ns. Visible table medians in table order were 34.88 to 24.72, 7.05 to 6.17, 11.94 to 7.49 and 21.02 to 18.81 ns. These observations do not establish the cause of the forwarding difference.

**Incremental emission.** Run [edits.php](../../../compiler/tests/compiler_capabilities/unified_collections/edits.php) with a fresh directory, backend, visibility policy and checkout root. Eleven alternating same-cost transfer index edits were compared byte-for-byte to fresh emissions. Opaque builds rewrote only ops and visible builds also rewrote main. No unchanged build emitted a unit. Median resident edit times in ms for C++ shared, LLVM shared, C++ visible and LLVM visible were 6.01, 6.01, 7.09, 7.03 before and 5.97, 6.02, 7.08, 7.05 after. No-op times ranged from 0.42 to 0.61 ms. These timings end at emission and exclude native recompilation.

**Verification.** Both targets passed the collection and unified generic sanitizer fixtures, the composed control, legacy visibility and lifetime checks, Integer and local controls, worker rejection and recursive publication. The 162 edits per backend and each of shared, visible and inline passed (972 checks). Address and undefined behavior sanitizers used the dev002 libc++ workaround ASAN_OPTIONS=alloc_dealloc_mismatch=0. The final default suite passed 960 of 990 with the same 30 failing names as the baseline. See [coverage](coverage.md#goal-4-observations) for remaining fallbacks.

**Decision pending.** Keep specialization as the default. Review opaque dispatch cost, residual vector access calls and the concrete availability gaps before changing rollout policy.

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

## Goal 8 results

The reference is Goal 7 at `72fe1c5e3`. The [record](goal8_records.csv), [collection](goal8_collections.csv) and [ordinary generic](goal8_values.csv) measurements compare oldvisible with visible. Each file also contains the specialized reference and both opaque controls.

### Preparation and implementation counts

[Element_Contract](../../../compiler/04_analyze/prepare/element_contract.php) collects physical needs during ordinary preparation. Shared_Generics::select and the second scan of the function body are gone. The former one-callee fields and synthesized emitter imports have been removed. Each direct call contributes its own binder substitution and input positions. [The graph](../../../compiler/04_analyze/prepare/shared_generics.php) closes the required descriptor set over those edges. A caller can use the same generic function at different binder positions in one body.

The eight-program census still reports 101 ordinary shared owners and three specialized callback implementations (apply_value, apply_vector and map_values). Thirteen shared bodies use the whole-value storage convention. All thirteen used the previous selector. The grouped tests now exercise additional locals, two calls to the same declaration with distinct substitutions, multiple calls returning whole containers and incremental edits between direct and indirect delivery. The independent receiver and method scaling fixture retains five shared owners versus 39 specialized bodies at 3 × 3.

Sharing still requires qualified providers, supported operations and bounded scratch space. Whole-value forwarding currently accepts exact, addressable arguments and direct calls. Mixed storage and collection operations, complex argument expressions, writable references and missing providers can require concrete lowering. Existing collection-specific checks such as the two-level vector read remain. Counts describe the census, not the entire source language.

### Delivery and visibility

The [private return proof](../../../compiler/04_analyze/prepare/transfer.php) is shared with ordinary string lowering. For a qualified Element local initialized immediately before an identity return, the shared function can construct directly into the caller's inactive result. Eligibility for sharing is independent of this optimization. Borrowed sources still need acquisition, and live destinations still use staged replacement. This does not infer general last use across branches, defer effects or introduce automatic borrowing.

The Slot getter in the [lifetime test](../../../compiler/tests/compiler_capabilities/unified_records/lifetime.cpp) fails on a second acquisition. Both backends now succeed with one, and optimized code confirms two string copy calls fell to one. The six failure injection points on multi-field delivery remain covered.

[LLVM emission](../../../compiler/05_backend/emit_llvm/function.php) accumulates required descriptor fields while emitting the actual instructions, including cleanup registrations. Only those loads are hoisted to entry. Across the record units this reduced emitted copy, drop, commit and assign address calculations from 92 to 44. Default optimized callers contain zero shared calls in all three measured programs.

Two temporary visibility trials compared reduced budgets (oldvisible) with the normal policy (visible) after the delivery and descriptor changes. [64 with no record allowance](goal8_budget64.csv) retained the same emitted volume. [40 with no allowance](goal8_budget40.csv) saved 4,390 LLVM bytes but left two calls in the hot callers. Forwarding took 38.19 ns in C++ and 39.20 ns in LLVM, versus 1.98 and 1.99 ns. Retain the existing 64 plus up to 32 record units. No new inlining policy was justified.

### Performance on dev002

Ubuntu Clang 18.1.3, libc++, -O2 -g0, separate compilation units, no LTO, no PCH or compilation cache, one compilation job and one LLD thread. The drivers and runtime archives were reused. The [generic runner](../../../compiler/tests/compiler_capabilities/unified_generics/measure.py) accepts a fresh output directory and reference checkout, plus --records for the record program. The [collection runner](../../../compiler/tests/compiler_capabilities/unified_collections/measure.py) uses the same two directories. Each configuration used three interleaved builds and eleven seeded executions pinned to CPU 6 with nine checked workloads. Records and ordinary values use 250,000 calls per workload, collections 50,000. Timings are independent medians. Optimizer trace time is included in backend time. An LLVM unit with no Clang source frontend reports zero for that phase. Native wall time includes driver work beyond the trace events.

| Record build | C++ before → after | LLVM before → after |
|---|---:|---:|
| PHP wall ms | 125.69 → 127.23 | 129.72 → 127.36 |
| Lowering and emission ms | 3.05 → 2.81 | 2.92 → 2.84 |
| Clang frontend ms | 102.35 → 104.44 | 0 → 0 |
| Backend including optimizer ms | 38.14 → 38.32 | 34.69 → 30.70 |
| Optimizer ms | 21.67 → 21.54 | 15.50 → 13.44 |
| Link ms | 43.90 → 44.40 | 50.14 → 49.87 |
| Native wall ms | 257.29 → 261.61 | 147.19 → 134.12 |
| Total wall ms | 383.69 → 389.69 | 297.80 → 264.01 |
| PHP peak bytes | 25,600,304 → 25,598,024 | 25,840,936 → 25,825,392 |
| Emitted bytes | 38,512 → 38,304 | 50,764 → 42,990 |
| Optimized IR bytes | 49,536 → 47,504 | 31,725 → 30,227 |
| Stripped bytes | 756,568 → 756,392 | 762,648 → 762,344 |

| Workload, ns per call | C++ before → after | LLVM before → after |
|---|---:|---:|
| String getter | 31.52 → 28.27 | 33.53 → 26.70 |
| Mixed record | 48.80 → 50.51 | 58.92 → 53.91 |
| Forward and reverse | 1.976 → 1.961 | 1.743 → 1.975 |
| Field read | 1.307 → 1.307 | 1.089 → 1.321 |
| Generic string loop | 44.24 → 44.24 | 45.40 → 45.37 |
| Collection string growth | 436.31 → 437.52 | 459.23 → 460.63 |

The two very short LLVM record functions still compile to the same mov and ret instructions. Their addresses changed. The timings alone do not identify the cause of the difference. Mixed C++ record execution regressed 3.5%. The paired build totals for collections were 386.61 → 374.80 ms and 284.31 → 258.64 ms. Ordinary values took 375.23 → 385.60 ms and 320.28 → 324.94 ms. Three builds give limited precision. The data support reduced LLVM input volume and a faster getter, with no uniform build speedup.

### Verification and source changes

Clean default builds on dev002 used the root default CMake presets and ctest --preset default -j24. Both revisions passed 957/982 with identical lists of 25 failing tests by name. These include compiler style, collection fixtures, providers, generated contract parity and native qualification. This comparison checks the failure set, not every diagnostic. Focused shared and composed generic, Integer, capability, unified value, collection and record drivers passed. Authored generic and record tests passed for C++, LLVM and incremental compilation, including rejected edits, recovery and retirement. The sanitizer runs used ASAN_OPTIONS=alloc_dealloc_mismatch=0 for the existing libc++ mismatch. That particular check remains outside the evidence.

All changed PHP files passed syntax checks. The local whole-compiler writing check still reports historical findings. The only findings among changed files were six existing reports in unchanged sections of prepare.php. No generated sources, source contracts or native ABI were changed.

The preparation owner now publishes the operation summary directly.

```php
if ($generic) $syntax->parent->summarize_generic($contract?->summary($syntax->parent));
```

The graph projects each child requirement onto the current edge.

```php
foreach ($callee->needs as $slot) $this->needs[] = $callee->forwarded_slot($edge, $slot);
```

## Goal 9 results

### Callback composition and scope

The eight-project census moved from 101 shared implementations and three concrete ones to **104 shared and zero concrete**. The three newly shared declarations are `apply_value`, `apply_vector` and `map_values`. The count is per declaration across those projects. It excludes consumer copies for optimization, callback targets and physical adapters.

Preparation substitutes callback components recursively and uses ordinary argument binding and diagnostics. A plan records which parameters borrow and which storage operations are needed. A concrete caller supplies a typed function target and an invocation adapter for the duration of a synchronous call. The adapter is independent of the Element descriptor. The C++ context points at a typed function-pointer object. LLVM uses a function pointer directly. These are private backend conventions. The native runtime ABI and public language permissions are unchanged.

```php
$input = $callback->type_def()->input_mode(0) === passing_mode::value ? $this->element_acquire($arg) : $this->reference($arg);
$this->function->instructions[] = new lowered_callback_invoke($this->locals[spl_object_id($callback)], $input, $to);
```

The ordinary loop snapshots the source before invoking a by-value target. A borrowed vector needs no element copy descriptor for a direct call. A separate vector provider constructs an empty local, moves it into inactive result storage on success and uses ordinary descriptor cleanup on exceptional edges. The grouped test also exercises this provider without a callback in `repeat_for`.

```php
$providers['dv'] = [$this->result, generic_projection::storage];
$providers['init'] = [$this->result, generic_projection::initialize];
```

Current shared callback providers cover one input and an int or bool result. Inputs can be int, bool or shared records by value, or int or a qualified vector by readonly reference. Qualification also checks binder positions, identity conversions and addressable operands. Vector construction here covers int and bool outputs. Inline record inputs to this vector output path, other result lifetimes, wider callback arities, writable references, reference results and generic-to-generic forwarding of these plans retain the existing specialization or diagnostic. Capturing closures, owned callable storage and suspension are outside this private convention.

### Verification on dev002

Run `bash compiler/tests/compiler_capabilities/unified_callbacks/run.sh` from the root with runtime archives available. The split fixture passed on both backends under specialization, opaque sharing, budgeted visibility and forced visibility. It checks named functions, an inferred lambda, typed target forwarding, scalar and vector borrows, physical bool storage, empty and nonempty output, and a throw on the second shared item. Only the first two effects occur, the original destination survives and the source remains live. ASan and UBSan were enabled with the existing libc++ allocation mismatch check disabled. Direct LLVM uses address instrumentation and the native support receives both sanitizers.

* The grouped fixture has five shared bodies and one deliberate writable-reference specialization. Clang at O0 exposes six C++ callback entry thunks. LLVM emits four adapters because the three address forms share a pointer signature. Separate vector lifetime providers cover two layouts.
* With 1, 16 and 64 different named targets of the same signature, each backend produced one algorithm and one callback adapter. All outputs were checked. These counts do not imply that different signatures cost nothing.
* Eight incremental revisions under shared, visible and inline policies on each backend matched fresh compilation, including diagnostics, recovery, changed result layout, repeated appends, retirement and recreation. Unchanged successful runs emitted no sources.
* Seven existing capability drivers and the authored generics and records native and incremental checks passed. Clean CMake default preset builds and `ctest --preset default -j24` passed 957 of 982 at both `62f4692de` and Goal 9. The 25 failing test names matched. This comparison does not establish identical failure diagnostics.
* PHP lint passed. The compiler-wide style check retained 376 findings, including two pre-existing missing purpose comments in generics.php.

### Measurements

Run `python3 compiler/tests/compiler_capabilities/unified_generics/measure.py OUTPUT REFERENCE --callbacks` with a fresh output directory and a Goal 8 reference checkout. The [medians](goal9_callbacks.csv) compare specialization, the previous unified compiler with and without visibility and both new policies. Three interleaved builds and eleven interleaved executions per configuration use Clang 18, C++23 with libc++, -O2 -g0, no LTO, one job, single-threaded LLD, no PCH or compilation cache, reused runtime archives and a prebuilt timing driver. Each check sums 250,000 calls per workload on CPU 6. The CSV separates PHP, Clang frontend, backend, optimizer and link timings. Optimizer time is nested within backend time. Medians need not sum to the median total.

The benchmark had six specialized bodies before and three shared algorithms after. With opaque sharing, both linked executables retained four callback adapters and two vector construction providers. With budgeted visibility, neither executable retained any of those six helper symbols. The nine optimized driver bodies contained zero indirect calls and zero calls to shared algorithms. Opaque builds still called shared algorithms at all nine sites. An indirect call inside a separately emitted algorithm is outside the driver count.

| Metric | C++ Goal 8 | C++ Goal 9 | LLVM Goal 8 | LLVM Goal 9 |
|---|---:|---:|---:|---:|
| Total build, ms | 563.65 | 367.15 | 288.65 | 300.42 |
| Native build, ms | 435.86 | 246.39 | 156.84 | 183.54 |
| Clang frontend, ms | 315.79 | 113.69 | 23.12 | 22.79 |
| Backend including optimizer, ms | 23.82 | 43.69 | 26.16 | 42.28 |
| Optimizer, ms | 9.32 | 28.38 | 10.16 | 23.86 |
| Link, ms | 45.48 | 41.04 | 42.79 | 50.40 |
| Emitted bytes | 16,458 | 25,156 | 16,951 | 25,163 |
| Optimized textual IR bytes | 41,522 | 38,037 | 26,015 | 30,990 |
| Stripped executable bytes | 755,848 | 755,928 | 766,368 | 766,656 |
| Identity callback, ns | 1.789 | 1.329 | 1.550 | 1.329 |
| Borrow vector and read first, ns | 22.260 | 22.056 | 23.794 | 22.483 |
| Map eight ints, ns | 123.479 | 118.501 | 140.895 | 127.244 |
| Map eight flags, ns | 151.735 | 132.646 | 175.851 | 146.627 |

Both visible builds improved the nine execution medians in this fixture. Opaque integer mapping took 175.85 ns in C++ and 185.05 ns in LLVM. Keep visibility enabled for small bodies. The split C++ build benefited from lower frontend cost. LLVM optimizer time increased and its total build rose 4.1%. Three interleaved builds provide limited precision. These measurements cover the tested caller layout and small vectors only.
