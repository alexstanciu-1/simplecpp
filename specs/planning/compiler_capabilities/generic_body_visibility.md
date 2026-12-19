# Small generic bodies across source units without ThinLTO

Doc Status: planning

Audit at `2befe45ba`. Initial audit followed by [X1–X6 results](#x1x6-results). Continue the [V1–V3 experiment](generic_optimizer_visibility.md#v1v3-experiment-on-dev002) within the existing [private convention](../../metaprogramming_contract.md#shared-generic-implementations). Keep ordinary specialization as default. Scope is authored generic free functions within the prepared program. External libraries supplying only declarations remain opaque.

## Decision to test

Keep one strong callable definition per shared declaration in its owner. Offer a matching body for optimization in each consuming unit, once per algorithm regardless of the number of tuples or calls. The cost scales with consuming units and chain size. Inlining can still duplicate instructions at call sites. Count both costs. Do not generate a common header containing every algorithm.

For a three-source chain main → outer → relay, main needs outer and relay together. Outer owns its definition and may import relay. Relay owns its definition. A second independent caller gets its own optimizer copies. Prefer complete bounded chains. Reject a cycle, an unavailable edge or an over-budget chain for this experiment. Preserve the canonical call at every opaque boundary. Use one unit-wide choice per symbol. An imported definition can affect every use of that symbol in that unit.

## Infrastructure and gaps

| Stage | Reuse | Required change |
|---|---|---|
| Preparation | [Shared_Generics](../../../compiler/04_analyze/prepare/shared_generics.php) publishes source-owned settled plans with binder maps, copies, descriptor positions and forwarding edges. [Generic_Functions](../../../compiler/04_analyze/prepare/generics.php) already knows concrete caller source keys. | Preserve source permissions. Collect direct roots and canonical owners from settled live demands. Avoid foreign AST walks and per-tuple code. |
| Selection | [Incremental_Project](../../../compiler/compiler/incremental_project.php#L76) compares prior and candidate destination plans before emission. Both [C++](../../../compiler/05_backend/emit_cpp/program.php#L72) and [LLVM](../../../compiler/05_backend/emit_llvm/program.php#L59) choose changed units before lowering. | Plan visibility before this filter. Key per-unit dependencies by stable algorithm identity, complete normalized body facts, ordered edges, convention, policy and owning source. Compare old and new sets, including removals. Publish only after successful output. Keep semantic preparation separate. |
| Lowering | [Publication](../../../compiler/05_backend/lowering/publication.php#L167) sees all owners. [structured_unit](../../../compiler/05_backend/lowering/structured.php#L16) collects actual call arities and local descriptors, including helpers and closures. | Preserve separate owned definitions, optimization bodies and declarations. Current arity pairs cannot reconstruct a body. Include forwarded dependencies and deduplicate, with local definitions taking precedence. Check consistency with actual calls. |
| C++ | [Cpp_Generics](../../../compiler/05_backend/emit_cpp/generics.php) already emits declarations before bodies. [Partitioning](../../../compiler/05_backend/emit_cpp/program.php#L138) keeps generic units intact. | Render the same plan with Clang GNU extern-inline linkage for foreign bodies. Keep the owner strong. Avoid a conflicting ordinary inline definition. Unsupported toolchains can use declarations. No new header graph required. |
| LLVM | [Ownership helpers](../../../compiler/05_backend/emit_llvm/owners.php#L59) already separate direct uses from ABI references. [Generic emission](../../../compiler/05_backend/emit_llvm/unit.php#L127) owns descriptor, personality and declaration assembly. | Render a foreign plan with available_externally at its original symbol. Emit one definition or declaration per symbol. Include required exception personality, cleanup and nested dependencies. Use current plans directly without a second offline index. |
| Reuse | [Input capture](../../../compiler/01_prepare_inputs/changes.php#L15) and [LLVM reuse](../../../compiler/compiler/project.php#L215) can skip compilation before preparation. | Include sharing and visibility policy in reuse identities. The current experimental environment flag is read in preparation and absent from the explicit input snapshot. Test switching modes with a reused directory and a resident session. |

A literal change from 1 to 2 in a leaf can leave every descriptor position, parameter type and result type identical. Today a separately linked call observes the new leaf. After import an unchanged caller can retain 1. Add this to [revision checks](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) alongside same-signature argument reordering, threshold crossings, cycles, last demand, worker and generator callers, failed edits, recovery and no-op builds. Verify object reuse for unrelated sources and compare resident output and execution against a fresh build.

## Linkage evidence and limits

A standalone Clang 18.1.3 C++23 check on dev002 compiled separate owner and caller files without LTO. The owner supplied ordinary C-linkage leaf and outer definitions. The caller saw matching definitions inside an extern C block using explicit extern inline with gnu_inline. A parallel handwritten LLVM caller used available_externally. Each called outer(41) through a driver and checked 42. Both -O0 caller objects had an undefined outer reference resolved by the owner. Both -O2 caller objects had neither generic symbol in nm. All four executables passed. Clang's C++ pre-optimization IR at -O2 marked both functions available_externally. This checks linkage only. It does not measure descriptor calls or prove inlining with dynamic storage.

See [Clang GNU inline semantics](https://clang.llvm.org/docs/AttributeReference.html#gnu-inline), [LLVM linkage](https://releases.llvm.org/18.1.8/docs/LangRef.html#linkage-types) and [C++ inline declaration consistency](https://eel.is/c++draft/dcl.inline). GNU inline is a Clang extension. Test the actual generated namespace, declarations and diagnostics before adopting it.

## Proposed experiment

1. Freeze the current split reference, specialization and ThinLTO controls. Verify canonical symbols at -O0 and -O2, including mixed visible and opaque callers.
2. Select complete small acyclic chains from settled plans. Start with the measured envelope of up to four bodies and two forwarded copies per body. Bound cumulative work and per-unit volume. Make decisions deterministic. Include local roots and shared descendants.
3. Track the selected bodies and policy before incremental unit selection. Validate the same plan in full and partial emission.
4. Render consumer-only C++ and LLVM definitions. Compare visibility alone and visibility plus selective forced inlining. Preserve a callable fallback. Do not force arbitrary opaque owner-to-owner edges.
5. Exercise the existing runtime, over-alignment, throwing copy and incremental controls. Inspect residual shared calls, indirect calls, stack writes, symbol ownership and duplicate bodies.
6. Measure one, several and many callers across units independently of tuple count. Include ordinary split builds, ThinLTO reference, clean and leaf-edit build times, retained memory, IR, stripped size and runtime-dependent inputs. Consider fixed temporary storage only as a control if alignment remains costly.

Keep V4 semantic forwarding summaries and V5 caller-provided scratch separate. Neither is required to test body visibility.

## X1–X6 results

Implemented as an opt-in compiler experiment. Specialization remains the default. Set `SCPP_SHARED_GENERICS=1` for the shared reference. With sharing enabled, `SCPP_GENERIC_VISIBILITY=visible` exposes bodies and `SCPP_GENERIC_VISIBILITY=inline` also requests forced inlining. Other values keep ordinary shared calls. This targets Clang and the LLVM emitter. The C++ optimization path depends on Clang's GNU inline extension. Source permissions, descriptor layout and public ABI are unchanged.

* X1 uses the V1–V3 nine-driver fixture with actual compiler output throughout. No output transformations.
* X2 selects only complete acyclic chains reached from concrete calls. A forwarding owner alone does not force the next edge. Each chain can contain four definitions and each definition can make two copies. A provisional limit of 64 units per consuming file charges one per distinct definition plus its input count and twice its forwarded copy count. Roots and selected symbols are sorted by name. This protects per-file volume, with no global cap on the number of consuming files.
* X3 compares the settled plans, owner keys and force policy with the last successful selection before filtering changed sources. Switching sharing on or off starts a fresh frontend. Switching visibility only changes dependent emissions. Both disk input identities include the effective policy.
* X4 reuses the ordinary algorithm renderers. Only foreign definitions get GNU extern inline or LLVM available_externally. Each selected algorithm appears once per consuming source, independent of concrete tuples. Each owner retains its strong symbol.
* X5 checks symbol ownership, worker calls, generator operations, over-aligned payloads, exceptional copies and result construction, switching policy, budget crossing, recursion, unchanged signatures, permutation edits and recovery. Both backends passed the grouped tests at -O0 and -O2 on dev002. The shared fixture had exactly eight strong shared algorithm definitions with no weak duplicates in every shared configuration. The 16-step resident test and 13 additional visibility and budget steps per backend matched fresh content on successful builds and retained prior output on expected errors. The capability suite passed 156 capability and 16 storage checks per optimization level. Default CTest passed 962/990 with the same 28 failing names as G2. PHP lint, whitespace and comparison against 376 baseline mechanical style findings showed no new issues.
* X6 compares [32 build configurations](generic_body_visibility_dev002.csv) and [24 clean/edit pairs](generic_body_scaling_dev002.csv). Run the following in a fresh scratch directory with the usual dev002 runtime archives.

```bash
exp=experiments/generic_visibility
work=$(mktemp -d)
python3 -B "$exp/imports.py" "$work/build"
python3 -B "$exp/scaling.py" "$work/edit"
OPT=-O0 bash compiler/tests/compiler_capabilities/shared_generics/run.sh
OPT=-O2 bash compiler/tests/compiler_capabilities/shared_generics/run.sh
```

### Measurement protocol

AMD Ryzen 9 5950X, Clang and LLD 18.1.3, C++23 libc++, -O2 -g0, one compilation job, one linker thread and one ThinLTO job. No PCH or compile cache. Reused native driver and runtime, JSON and LLVM support archives. Driver compiled outside LTO. Five shuffled fresh compiler and native builds per configuration. Native wall includes compilation and link. Overall wall includes PHP startup, emission and trace processing. Frontend and backend are cumulative Clang trace times with optimization nested in backend. ThinLTO link includes additional optimization and code generation. Independent medians need not sum. The LLVM fixture needs no C++ bridge. Optimized IR is summed textual application IR or saved post-ThinLTO optimized modules. Stripped executable sizes include the runtime and timing driver. Fifteen shuffled runs per configuration on CPU 6, 250,000 calls per workload, 4,320 workload timings. All checksums passed.

### Ordinary split compilation

Forward, repeated, deep and reordered are nanoseconds per driver. Compilation times are milliseconds, sizes are bytes.

| Target and mode | Forward | Repeated | Deep | Reordered | Frontend | Backend | Opt | Link | Native | Overall | Emitted | Optimized IR | Stripped |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| cpp spec | 2.179 | 2.848 | 2.178 | 2.191 | 18.601 | 19.503 | 7.845 | 46.716 | 147.054 | 264.551 | 8931 | 28187 | 638320 |
| cpp shared | 5.903 | 7.879 | 11.846 | 7.907 | 37.029 | 25.411 | 11.003 | 47.132 | 172.946 | 292.417 | 8905 | 32827 | 639488 |
| cpp visible | 5.906 | 7.868 | 11.826 | 7.909 | 38.206 | 28.594 | 14.479 | 43.563 | 172.779 | 293.659 | 11858 | 32017 | 639424 |
| cpp inline | 1.743 | 1.755 | 1.752 | 1.745 | 41.139 | 26.534 | 13.807 | 45.649 | 179.897 | 295.593 | 12106 | 26814 | 638912 |
| llvm spec | 2.19 | 2.847 | 2.182 | 2.189 | 0 | 17.797 | 6.441 | 47.18 | 120.48 | 240.667 | 11708 | 13361 | 643792 |
| llvm shared | 5.682 | 7.866 | 11.611 | 8.123 | 0 | 22.318 | 8.3 | 46.933 | 122.85 | 239.519 | 12679 | 17146 | 645040 |
| llvm visible | 5.694 | 7.867 | 11.607 | 8.126 | 0 | 25.168 | 10.783 | 46.946 | 131.669 | 250.461 | 19626 | 16836 | 644912 |
| llvm inline | 1.961 | 1.975 | 2.178 | 1.973 | 0 | 29.491 | 13.475 | 48.131 | 144.328 | 263.544 | 19730 | 20815 | 644592 |

All four forwarding drivers retained a shared call with visibility alone. All four lost it with selective inlining on both backends. Direct leaf identity improved even with visibility alone. The shared reference still uses dynamically aligned scratch. V3 fixed slots were not added. Small timing differences near the driver floor cannot establish a general advantage over specialization. PHP peak increased by 848 bytes per backend from ordinary sharing to inline on this split fixture.

### Incremental cost

The scaling runner varies consuming source count independently of tuple count. Each consumer makes three calls. The leaf returns a literal which changes from 1 to 2 through a shared forwarding declaration. Every resident generation matched fresh physical source content. The script recompiled byte-changed objects only, relinked and checked exit values on all 48 runs. This tests source selection and native equivalence with a separate sequential Clang driver, not the production parallel build scheduler. Times are single observations. Combined time sums resident compilation and native wall, excluding fresh verification and startup. Exact rebuild counts are more informative than individual wall times.

| 16 caller files, three tuples | Imports | Prepared bodies after edit | Rebuilt objects | Combined edit ms |
|---|---:|---:|---:|---:|
| C++ shared | 0 | 1 | 1 | 97.8 |
| C++ inline | 32 | 1 | 17 | 594.8 |
| LLVM shared | 0 | 1 | 1 | 72.4 |
| LLVM inline | 32 | 1 | 17 | 480.9 |

One, four and sixteen caller files used two, eight and 32 optimizer definitions respectively for both one and three tuples. The intermediate owner and unrelated sources stayed reusable on this edit. The per-file budget cannot contain this rebuild fan-out. Keep opaque sharing available for edit-heavy builds. Review whether optimized builds should use selective visibility, and whether a cross-unit budget is worthwhile before changing defaults. V4 and V5 remain separate.
