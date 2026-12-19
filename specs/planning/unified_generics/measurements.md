# Measurement protocol

Doc Status: planning

No unified implementation has been measured. Keep the historical numbers below as context and rerun matched controls for each decision.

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
