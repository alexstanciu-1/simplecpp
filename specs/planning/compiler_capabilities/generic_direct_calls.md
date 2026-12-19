# G2B.1 — Direct generic calls and concrete signature retirement

Doc Status: planning

Baseline `57f76d606`. The initial audit precedes the [implementation results](#b1b5-results). The [G2 experiment](generic_capabilities_and_descriptors.md#g2-results) and [private convention](../../metaprogramming_contract.md#shared-generic-implementations) define the scope. Keep specialization as the default. Preserve every existing permission and failure rule.

## Findings

A focused local PHS probe used `second<A,B>(A $a,B $b):B` returning its second input and `pick<T,U>(T $x,U $y):T` returning `second<U,T>($y,$x)`. Five ordinary callers requested all four ordered int/string pairs and repeated int/int. The manifest enabled general API. Counts exclude caller definitions and lifetime helpers. Both emitters were run with Xdebug off and SCPP_SHARED_GENERICS set to 0 and 1. This measured emission only.

| Mode | Algorithm definitions | Typed adapters | C++ bytes | LLVM bytes |
|---|---:|---:|---:|---:|
| Specialized | 8 | 0 | 6,010 | 7,745 |
| G2 | 2 | 4 | 6,217 | 7,815 |
| Direct target | 2 | 0 | See matched rerun below | See matched rerun below |

Repeating one pair reused its binding. The G2 seven-integer control has two algorithms and seven adapters. Eliminating adapters removes per-tuple definitions. It still leaves per-call delivery work, and can increase output when many calls repeat the same binding. Measure both dimensions independently. In the G2 single-unit optimized integer control the adapter already disappeared while the dynamic temporary and indirect operations survived. Defer performance claims to measured results.

### Existing worker regression

With numeric published, the following program emits for both specialized targets. Sharing fails in preparation on both with `Function body is not complete`.

```php
function relay<T>(T $x):T { return $x; }
$n vector<int> = [3];
$values vector<int> = parallel {
    job (read: $a = segment($n,0,1)) { return relay<int>($a[0]); }
};
return $values[0];
```

[Worker validation](../../../compiler/04_analyze/prepare/mt_safety.php#L119) follows the concrete declaration to its absent body at line 137. Preserve the existing transitive checks, including by-value scalar or segment inputs and restrictions on helper calls. Validate the admitted symbolic operations and edges under the actual substitution, with cycle detection. Never skip a body merely because it has a shared plan. A helper forwarding to a forbidden const-reference helper must still be rejected. Check both direct launch and nested helper traversal. If an operation cannot yet be proved, retain the checked specialized path and report it separately.

## Ownership and dependencies

| Stage | Existing dependency | Proposed change |
|---|---|---|
| Selection | [generic_call](../../../compiler/04_analyze/prepare/prepare.php#L4328) resolves written or inferred arguments, checks capabilities and already watches the family. [request](../../../compiler/04_analyze/prepare/generics.php#L114) interns by family and tuple, creates a target slot and [reparses a header](../../../compiler/03_parse/parser.php#L3063) before knowing whether sharing applies. | Preserve family lookup and inference. For substitution-safe signatures use an ordered binding to the original family. Decide physical sharing after symbolic bodies settle. |
| Binding | [bind_arguments](../../../compiler/04_analyze/prepare/prepare.php#L4876) reads concrete parameter types, modes and counts. It validates reference availability after later arguments and uses ordinary value conversion. [settle_function](../../../compiler/03_parse/structures/functions.php#L405) requires a concrete AST declaration. | Reuse the common binder with a substituted parameter/result view. Preserve modes and source locations from the declaration and conversions on each expression. Do not construct fake parameter nodes or overwrite symbolic types. |
| Call identity | [prepared_call_target](../../../compiler/compiler/dependencies.php#L28) already separates direct signatures from named callback targets. [callable_signature](../../../compiler/03_parse/structures/functions.php#L7) exposes only name and result. [Forwarding](../../../compiler/04_analyze/prepare/shared_generics.php#L131) still reads the synthetic declaration and its family. | Use one compact target that supplies a bound signature and family identity. Use it for symbolic forwarding too. No public callback support change. Retain the distinct identities of equal physical types. |
| Demand and retirement | [Generic_Functions](../../../compiler/04_analyze/prepare/generics.php#L151) roots reachability at callers and publishes private functions. [Dependency watches](../../../compiler/compiler/dependencies.php#L332) forget callers. [Incremental counts](../../../compiler/04_analyze/prepare/incremental.php#L86) include published instances. | Track live uses separately from materialized functions. Keep the existing fallback cache for unsupported forms. Count symbolic checks, bindings, actual preparations, shared bodies, and adapters independently. Preserve generation retirement and recovery. |
| Call delivery | [Direct lookup](../../../compiler/05_backend/lowering/calls.php#L110) keys signatures by declaration identity. [bound_call](../../../compiler/05_backend/lowering/calls.php#L517) scopes borrowed receivers. [arguments](../../../compiler/05_backend/lowering/calls.php#L621) handles order, staging and modes. [String results](../../../compiler/05_backend/lowering/strings.php#L409) test AST identity. | Keep argument evaluation and cleanup in one path. Query the bound result and delivery facts instead of requiring a synthetic AST. Decide physical argument addresses after evaluating the prepared operands. |
| Publication and emission | [Publication](../../../compiler/05_backend/lowering/publication.php#L249) gathers descriptors in the adapter's source. [C++](../../../compiler/05_backend/emit_cpp/generics.php#L53) and [LLVM](../../../compiler/05_backend/emit_llvm/generics.php#L23) adapt independently. [Ordinary calls](../../../compiler/05_backend/lowering/scalar_ir.php#L448) register typed dependencies. | Intern descriptors in each consuming unit, including caller-only units with no local algorithm. Declare imported shared targets once. Keep the body in its defining unit. Both emitters consume the same direct-call operation and existing exception machinery. |

## Ordered implementation proposal

1. **B1 — Freeze behavior and repair worker validation.** Add the failing worker case, rejected transitive helpers, no-op/recovery controls and counters for header parses, synthetic targets and definitions. Compare the specialized reference and G2 without skipping unexpected fallback. Protect callbacks and noneligible shapes. No changes to worker admission.
2. **B2 — Separate the lowered call target from delivery.** Retain concrete headers temporarily. Publish one address convention per shared declaration. A caller plan names the target, descriptor sources in binder order, operand passing modes and result activation. Omit unused descriptors. Keep descriptor context and the existing word/string projections. Use ordinary conversion, borrow and cleanup decisions. A borrowed address may be reused. A value needs an independent snapshot when later operands can mutate its source.
3. **B3 — Call shared bodies directly on both targets.** Reuse the ordered operands. Place word temporaries in fixed storage and pass an existing inactive result destination when safe. Stage any replacement of live storage until construction succeeds. Keep C++ object lifetimes valid and route LLVM calls through the current unwind machinery. Cover call-as-argument, return, assignment, discarded result, throwing acquisition, field borrows, repeated and reordered binders, and separate compilation units.
4. **B4 — Retire adapter publication.** Drop typed definitions, prototypes and adapter-only dependencies for direct uses. Keep a typed bridge only where a genuine ABI consumer needs one. Generic templates are currently [excluded as callbacks](../../../compiler/04_analyze/prepare/prepare.php#L4861). Compare declaration counts, output bytes, compile time and memory before changing binding ownership. Test last-demand removal and caller-only descriptor changes.
5. **B5 — Remove synthetic header and function instances for eligible calls.** Substitute bare binders and fixed results directly using the existing canonical types. Prefer a small view over the original declaration plus ordered arguments. Share views for repeated tuples only if measurements justify the cache. Retain the early header path for nontrivial signatures. A simple signature can have an unsupported body. In that case materialize the ordinary implementation after the graph settles, reusing the checked binding and preserving diagnostics. Never require the callee body to be available during caller preparation. Recheck symbolic forwarding, recursion, workers, string results, deletion, recovery and transitions between routes.

### Incremental rule

Today a body-only change can alter the descriptor list while the typed adapter isolates its callers. After B3 the caller depends directly on that private convention. Publish a stable dependency for the selected route, ordered descriptor positions, input modes, output convention and physical projections. Propagate changes through forwarding edges after summaries settle. Re-emit affected callers even when the source signature stays unchanged. A body edit preserving the convention should only re-emit its owner unless another dependency changes. Invalidate semantic bindings on source contract changes. Compare fresh and resident results for both directions, including fallback, diagnostics and no-op builds. Never let a foreign preparation job traverse another owner's executable body.

### Review gates

Expect two algorithms, zero typed direct adapters and zero synthetic headers for eligible direct bindings in the two-body controls. Keep the number of source calls, distinct bindings, descriptor constants, copy/drop helpers, emitted bytes and optimized native calls visible. Compare repeated use of one tuple with many tuples. Run grouped execution, lifetime failure and incremental checks on both targets on dev002. Keep scratch optimization, inlining and larger scaling sweeps in the later G2B groups.

## B1–B5 results

The [contract](../../metaprogramming_contract.md#direct-calls-to-shared-algorithms) preserves the opt-in boundary. Set `SCPP_SHARED_GENERICS=1` for direct delivery. Specialization remains the default. The public ABI is unchanged.

| Slice | Implemented behavior |
|---|---|
| B1 | Worker checks require transferable substituted inputs and result. The admitted graph contains parameter reads, literals and exact forwarding only. A non-value parameter invalidates the by-value proof through every calling edge, including cycles. Ordinary fallback bodies retain full traversal. |
| B2 | The common binder applies source conversions and reference rules. The caller uses the existing argument evaluator, passes stable addresses and stages word values. A later mutation cannot change an earlier by-value input. |
| B3 | C++ constructs the string result in aligned storage and guards it while moving into the live destination. LLVM passes inactive output through ordinary call and unwind handling. Suspended calls needing addresses use the generator frame operation path. |
| B4 | Shared definitions stay with the template owner. Each consuming unit collects needed descriptors and target declarations from its calls, including workers, nested closures and generated frame helpers. Both adapter emitters and the adapter publication branch were removed. |
| B5 | Bare parameter substitutions and binder or fixed integer results borrow the original family and ordered canonical arguments. Eligible symbolic edges also avoid header parsing. The preparation barrier selects a plan or interns a specialized fallback for unsupported bodies. A changed route or ordered descriptor list invalidates callers. Signature edits use existing family watches. |

There is still one small semantic binding per call and a lowering delivery record using `scalar_signature`. Neither publishes a concrete function. Equal word projections do not merge source identities. Complex signatures, unsupported projections and unsupported bodies can still specialize. No change to generic methods, record instantiation, public callbacks, collection descriptors or numeric operator support.

### Counts

The permanent [count checks](../../../compiler/tests/compiler_capabilities/shared_generics/counts.php) inspect prepared implementations, actual direct calls, projections and emitted definitions. A separate local instrumented copy of each compiler counted invocations of `Parser::generic_instance`, including symbolic headers. The table compares G2 at `57f76d606` with B5 using identical fixture names. The earlier exploratory pair probe used shorter caller names. All rows retain two symbolic checks, two shared algorithms and zero concrete body preparations in sharing mode. Each projection has one copy and one drop operation per consuming unit.

| Direct sites | Tuples | Header parses | Concrete declarations / adapters each | Projections | C++ bytes | LLVM bytes |
|---|---:|---:|---:|---:|---:|---:|
| Four mixed scalar calls | 3 | 4 → 0 | 3 → 0 | 2 | 4,644 → 3,237 | 4,954 → 3,989 |
| Seven integer widths and signs | 7 | 8 → 0 | 7 → 0 | 1 | 6,487 → 3,063 | 5,302 → 3,076 |
| Same seven with all original promises | 7 | 8 → 0 | 7 → 0 | 1 | 6,487 → 3,063 | 5,302 → 3,076 |
| Seven int calls | 1 | 2 → 0 | 1 → 0 | 1 | 3,667 → 3,063 | 3,406 → 3,076 |
| Five reordered int/string pairs | 4 | 5 → 0 | 4 → 0 | 2 | 6,242 → 4,345 | 7,840 → 6,541 |

Seven distinct integers require 14 specialized algorithms. Repeating just int requires two. For this low-diversity case specialized output is smaller at 2,522 C++ and 1,995 LLVM bytes. Sharing removes per-tuple growth while per-site work remains.

### Verification

Run `OPT=-O0 bash compiler/tests/compiler_capabilities/shared_generics/run.sh` and repeat with `-O2` from the repository root. Also run `generic_capabilities/run.sh` in the same folder with sharing enabled. The grouped program compares specialized and direct execution on both targets. It covers converted and inferred inputs, field and float borrows, repeated and reordered binders, nested and discarded results, mutation during argument evaluation, workers and suspended calls. The separate native harness injects acquisition failures with an over-aligned payload. C++ and harness builds use ASan and UBSan, LLVM application functions use ASan. Support archives are reused.

Both optimization levels passed on both backends. The dev002 default suite passed 962/990 with the same 28 failing test names as G2.

The revision test compares resident and fresh emitted content across 16 steps per backend, including both directions of fallback with the same caller, transitive descriptor changes, recovery, removal and unchanged-build preparation. The worker control rejects a forwarded readonly reference in both modes. The G1 suite covers 156 capability and 16 storage checks. PHP lint and whitespace checks passed. The local mechanical style comparison retained the same 376 normalized findings.

### dev002 measurements

The [G2 methodology](generic_capabilities_and_descriptors.md#g2-results) and six checksum drivers are unchanged. B4 is the intermediate build after adapter removal with concrete headers still present. B5 uses direct substitutions. Preparation measurements on CPU 6 used 12 alternating processes per mode, five warmups then 21 fresh preparations each, Xdebug off. Live heap is the delta after module loading with the prepared program retained. Absolute peak includes loaded PHP code.

| Mode | Preparation ms one / split | Live bytes one / split | Peak bytes one / split |
|---|---:|---:|---:|
| B5 specialized | 2.172 / 2.240 | 193,784 / 199,128 | 14,316,632 / 14,323,016 |
| G2 shared | 1.622 / 1.686 | 146,856 / 151,824 | 14,335,160 / 14,341,160 |
| B4 shared | 1.628 / 1.698 | 147,376 / 152,344 | 14,338,520 / 14,344,488 |
| B5 shared | 1.470 / 1.548 | 126,040 / 130,632 | 14,338,080 / 14,343,552 |

Clang 18, C++23, libc++, -g0, one job, mold, no LTO, PCH or compile cache. Reused runtime, JSON, LLVM support and timing caller objects. Ten alternating builds per configuration at -O2 and four at -O0. Milliseconds are medians. Body lowering is nested in lowering plus emission, which is nested in PHP wall including startup. Clang frontend and backend are cumulative traces including the LLVM native bridge. Optimization is nested in backend. Native wall includes object processing and link. Independent medians need not sum.

#### -O2 builds

| Target | Body | Lower + emit | PHP wall | Frontend | Backend | Opt | Link | Native wall | Total wall |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| C++ one specialized | 0.84 | 1.48 | 106.1 | 25.27 | 12.88 | 5.25 | 29.8 | 95.97 | 202.73 |
| C++ one shared | 0.61 | 1.19 | 112.28 | 32.51 | 14.43 | 6.78 | 30.16 | 106.6 | 217.58 |
| C++ split specialized | 0.83 | 1.49 | 112.02 | 36.81 | 20.46 | 8.21 | 29.56 | 171.18 | 279.88 |
| C++ split shared | 0.61 | 1.23 | 110.46 | 51.94 | 19.01 | 8.53 | 29.17 | 174.9 | 280.03 |
| LLVM one specialized | 0.85 | 1.45 | 110.99 | 26.94 | 13.41 | 5.25 | 28.72 | 116.14 | 226.66 |
| LLVM one shared | 0.62 | 1.19 | 111.89 | 26.15 | 15.68 | 7.26 | 29.5 | 119.65 | 233.79 |
| LLVM split specialized | 0.83 | 1.44 | 106.26 | 26.22 | 19.73 | 7.65 | 29.27 | 166.69 | 273.37 |
| LLVM split shared | 0.62 | 1.21 | 105.99 | 26.09 | 21.4 | 8.56 | 29.05 | 168.75 | 274.57 |

#### -O0 builds

| Target | Body | Lower + emit | PHP wall | Frontend | Backend | Opt | Link | Native wall | Total wall |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| C++ one specialized | 0.86 | 1.52 | 106.92 | 24.47 | 3.86 | 0.05 | 31.32 | 85.4 | 194.63 |
| C++ one shared | 0.6 | 1.18 | 108.87 | 31.72 | 4.17 | 0.06 | 30.69 | 93.9 | 204.33 |
| C++ split specialized | 0.84 | 1.51 | 106.49 | 33.57 | 6.47 | 0.1 | 29.05 | 135.92 | 242.99 |
| C++ split shared | 0.61 | 1.22 | 109.9 | 54.83 | 7.26 | 0.12 | 33.94 | 176.95 | 282.6 |
| LLVM one specialized | 0.86 | 1.45 | 105.94 | 26.94 | 5.82 | 0.1 | 35.56 | 120.91 | 226.85 |
| LLVM one shared | 0.61 | 1.17 | 106.26 | 26.92 | 5.5 | 0.1 | 28.25 | 111.76 | 217.67 |
| LLVM split specialized | 0.85 | 1.47 | 109.03 | 25.37 | 7.6 | 0.16 | 30.36 | 149.76 | 259.05 |
| LLVM split shared | 0.63 | 1.21 | 106.65 | 26.64 | 7.16 | 0.15 | 33.01 | 155.71 | 266.51 |

#### -O2 output and optimized calls

Byte counts include application and bridge files. Optimized IR is Clang textual output. Call counts are static instructions across all optimized units, including exceptional cleanup edges. A split build retains a direct forwarding call. In one unit Clang inlines the inner relay and leaves the outer call in the numeric drivers.

| Target | Peak PHP bytes | Emitted bytes | Optimized IR | Stripped executable | .text | Shared calls | Indirect calls |
|---|---:|---:|---:|---:|---:|---:|---:|
| C++ one specialized | 22071384 | 7398 | 19121 | 639048 | 422638 | 0 | 0 |
| C++ one shared | 22054192 | 5637 | 20824 | 639264 | 422718 | 4 | 5 |
| C++ split specialized | 22077520 | 7628 | 26130 | 639080 | 422654 | 0 | 0 |
| C++ split shared | 22059480 | 7303 | 23174 | 639264 | 422718 | 5 | 4 |
| LLVM one specialized | 22221720 | 8733 | 11940 | 644440 | 425550 | 0 | 0 |
| LLVM one shared | 22193824 | 7877 | 11116 | 644728 | 425566 | 4 | 5 |
| LLVM split specialized | 22220912 | 11235 | 13717 | 644536 | 425502 | 0 | 0 |
| LLVM split shared | 22197584 | 8220 | 11820 | 644744 | 425566 | 5 | 4 |

#### Execution

Median ns per driver over 15 alternating runs per configuration pinned to CPU 6. Each run checked 3,000,000 across six groups of 500,000 calls. The drivers forward constants. These workloads are sensitive to constant folding.

| Target | int | Float and cast | Byte | Int equality | String equality | String forward and compare |
|---|---:|---:|---:|---:|---:|---:|
| -O2 C++ one specialized | 1.1 | 7.86 | 1.09 | 1.08 | 21.4 | 33.24 |
| -O2 C++ one shared | 4.8 | 12.26 | 4.81 | 1.09 | 21.48 | 31.51 |
| -O2 C++ split specialized | 1.54 | 8.73 | 1.52 | 1.09 | 20.77 | 32.81 |
| -O2 C++ split shared | 5.25 | 12.92 | 5.46 | 1.09 | 21.46 | 32.36 |
| -O2 LLVM one specialized | 1.1 | 9.17 | 1.09 | 1.09 | 22.94 | 31.43 |
| -O2 LLVM one shared | 5.02 | 13.13 | 5.04 | 1.1 | 23.14 | 30.83 |
| -O2 LLVM split specialized | 1.53 | 10.47 | 1.52 | 1.09 | 22.9 | 32.13 |
| -O2 LLVM split shared | 5.27 | 13.57 | 5.24 | 1.09 | 23.86 | 32.53 |
| -O0 C++ one specialized | 2.86 | 11.65 | 3.07 | 2.86 | 23.76 | 44.14 |
| -O0 C++ one shared | 14.3 | 20.07 | 14.3 | 2.85 | 24.2 | 49.45 |
| -O0 C++ split specialized | 3.04 | 11.43 | 3.08 | 2.63 | 23.75 | 43.67 |
| -O0 C++ split shared | 14.48 | 20.24 | 14.33 | 2.63 | 24.42 | 49.66 |
| -O0 LLVM one specialized | 2.92 | 12.28 | 2.85 | 2.4 | 24.98 | 34.34 |
| -O0 LLVM one shared | 6.36 | 15.79 | 6.39 | 2.41 | 25.86 | 36.12 |
| -O0 LLVM split specialized | 2.85 | 12.5 | 2.84 | 2.18 | 24.95 | 33.48 |
| -O0 LLVM split shared | 6.35 | 15.83 | 6.36 | 2.41 | 25.87 | 36.14 |

The biggest measured gain is in preparation and output volume. The direct shared integer still takes about 5 ns versus 1–1.5 ns specialized. The shared forwarding body retains dynamic aligned scratch and indirect copy and drop. Adapter removal alone does not close this gap. Compare optimizer visibility and scratch lifetime separately before considering a default change. The split C++ build still has a frontend premium and no broad compilation speedup is established.

### Change accounting

Relative to `57f76d606`, pairing replacement lines within each edit gives 201 added, 53 changed and 52 removed in the compiler. Tests have 60 added, 5 changed and 0 removed. The compiler grows by 149 lines. No generated source changes. The reduction is in emitted per-tuple implementations. The extra compiler code handles binding, fallback, dependencies and worker validation.
