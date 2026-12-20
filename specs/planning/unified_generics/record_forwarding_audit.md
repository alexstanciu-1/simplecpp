# Record projection and method forwarding

Doc Status: planning

Audited `00c60df34` on `codex/unified-generics`. Goal 7 completed. The preflight below describes the baseline. See the [outcome](#goal-7-results) for the current compiler. The [direct call contract](../../metaprogramming_contract.md#direct-calls-to-shared-algorithms) and source permissions stay unchanged.

## Evidence

The [eight-program census](coverage.md#goal-6-observations) has 94 shared owners and 12 concrete bodies. Nine concrete instances across seven declarations involve records or methods. Three others invoke callbacks and should be tracked separately. Replacing the nine with one owner per declaration would give 101 shared plus three concrete, or 104 total versus 106 today, assuming no other changes. The main benefit is limiting growth as more types are used.

A separate scratch PHS program exercised a one-field data record `Slot<T>` with int and string. It invoked both method binders with the same U = int. Each backend emitted the following owner counts locally with opaque visibility, counting definitions before optimization. This was an emission check only.

| Body | Specialized | Default route, opaque |
|---|---:|---:|
| Free identity and relay, each used at int | 2 | 2 shared |
| Construct Slot from T via a local, copy this via a local | 4 | 2 shared |
| Free field read, copy from a parameter, forward to constructor | 6 | 6 concrete |
| Method field read, return U unchanged, relay U to identity | 6 | 6 concrete |

For example, the two `relay_arg<U>` methods both called the same `scpp_g_pass` with the same integer descriptor. The only difference in the printed C++ signatures was the receiver type. Neither body read it. Both calls must still evaluate the source receiver and respect its lifetime.

## Current boundaries and reusable machinery

1. [Record specialization](../../../compiler/03_parse/structures/structs.php#L251) owns applied identity and [method checking](../../../compiler/04_analyze/prepare/generics.php#L878) already checks an abstract receiver with its own method binder. Keep those, signature settlement, demand retirement and the [existing function and method work loop](../../../compiler/04_analyze/prepare/program.php#L150). Concrete signatures may survive even when bodies share.
2. [Ordinary preparation](../../../compiler/04_analyze/prepare/prepare.php#L143) excludes method owners from collecting physical requirements. [Symbolic detection](../../../compiler/04_analyze/prepare/generics.php#L630) and [call substitution](../../../compiler/04_analyze/prepare/generics.php#L159) descend through vectors and hashes. An applied record needs the same ordered substitution using its canonical family. Simply extending the symbolic predicate would route records into consumers expecting element storage.
3. [Shared demand](../../../compiler/04_analyze/prepare/shared_generics.php#L162) resolves edges as free functions by name. Its cycle checks, ordered substitutions, propagated obligations and visibility budget are reusable. Use the existing declaration identity with its family for methods and distinct receiver and method binder positions. Preserve dependencies on symbolic calls when retiring concrete bodies. Compare the full convention on edits, including same-arity changes to projection order, providers or result lifetime. [Current method route snapshots](../../../compiler/04_analyze/prepare/generics.php#L744) encode name and input count.
4. [Product qualification](../../../compiler/04_analyze/prepare/element_contract.php#L257) recognizes an immediately returned local built from this or identity field arguments. Output fields are restricted to int, float, string and suitable integer enums. [Signature selection](../../../compiler/05_backend/lowering/scalar_ir.php#L365) supplies output descriptors. [Call lowering](../../../compiler/05_backend/lowering/calls.php#L583) passes every receiver and result field address. [Record lowering](../../../compiler/05_backend/lowering/records.php#L172) reconstructs their positions and writes each field by replacement. Generalizing that pattern for each expression would recreate an alternate compiler.
5. [Record storage](../../../compiler/05_backend/lowering/record_values.php#L73) already starts member lifetimes and [replacement](../../../compiler/05_backend/lowering/record_values.php#L137) stages a source. Reuse prepared field identity, argument snapshots, slot access, equality, table lookup, normal return and cleanup. An address alone does not say whether storage is active. Distinguish an inactive field needing construction from a live field needing replacement. Preserve a whole by-value snapshot where required even when only one field is read.

## Original Goal 7 plan

| Stage | Work | Evidence |
|---|---|---|
| 1. Bind methods in the existing graph | Separate receiver evaluation from physical receiver use. Make method-owned calls participate in the ordinary demand and visibility walk. | Slot::duplicate and the two-receiver relay share. Exercise effectful receivers, same-named methods, recursion, failed edits and last caller retirement. |
| 2. Supply ordinary input places | Resolve fields from a parameter, local or receiver through one binding. Let the caller supply only required addresses and providers. | key_matches uses equality on the key. Index::find uses the existing hash lookup with rows as its source. Verify copying, borrows and argument order. |
| 3. Compose result places and calls | Pass the prepared destination through ordinary calls, including swapped binders, indexed expressions, live temporaries and method results. Retire the immediate-return shortcut completely. | swap_binding, both locate_element bindings, forward_payload and both binding_for bindings. Include aliasing, throwing second-field acquisition, reverse cleanup and cross-unit calls. |
| 4. Qualify and measure | Compare specialized, opaque and default on dev002. Test fresh, worker and incremental builds, sanitizers and same-arity edits. | Reconcile every residual body, scale both binder axes independently, measure native build time, memory, IR, binary size and runtime. Include record-heavy workloads beyond the existing collection benchmark. |

Keep the private calling convention statically selected. Start with caller-supplied field addresses when a field is needed. A concrete caller knows the offsets. Avoid putting a runtime layout lookup or a table of method pointers in every record. When a shared function itself creates a record local, use ordinary lifetime-managed storage and require evidence of complete layout or independent safe field lifetimes. Retain the concrete route where that evidence is absent. Keep source-level permissions, public ABI, callbacks and speculative automatic borrowing outside this goal.

## Required retirement and preflight

Goal 7 must retire record body-pattern recognition completely. No replacement recognizer should depend on statement count, adjacency, local spelling or the shape of the return expression. Preserve ordinary diagnostics and keep specialization available for missing physical providers.

The [generic parameter](../../../compiler/04_analyze/prepare/generics.php#L7) is already a type definition. The [generator requirements](../../../tools/api_generator/php/compiler_families.php#L6) produce flags and implication masks. Use one symbolic identity per binder with the generated closure of its declared capabilities. Preserve explicit weaker constraints and the distinction between Integer and a possible future Numeric. Do not assign a physical layout to an abstract parameter.

Before implementation, trace construction, read, replacement, call, return and cleanup for direct and forwarded values. For each, locate the ordinary prepared fact, the missing physical requirement and the consumer that will use it. Include a record local that must survive a call and a throwing acquisition into a live destination. Establish the baseline with specialization and default on both targets. Include methods sharing a name across families and receiver and method binders that coincide in one call but diverge in another.

Completion requires removing Element_Contract::product and bind_product as body selectors, the project_record shortcut and the special field-count branches in function and return lowering. Reuse physical field address formation as needed. Prove equivalent programs with an extra local, a branch, a forwarded call or reordered named arguments use ordinary lowering when their operations are supported. Keep the separate whole-value forwarding selector under review and exclude callback invocation from this goal.

## Goal 7 preflight

| Operation | Existing prepared fact | Physical need and consumer |
|---|---|---|
| Construct | record_call carries written arguments, conversions and named slots | Acquire fields in written order, publish named places only after success |
| Read | field_access and the receiver's canonical declaration identify the member | Resolve the same reference for parameter, receiver and local, including a borrowed table |
| Replace | Assignment identifies the live destination and source | Stage acquisitions before nonthrowing commit. Never assign to inactive storage |
| Forward | Direct signature, ordered arguments and generic application | Bind the callee's physical positions to caller places, retaining receiver effects and value snapshots |
| Return | Prepared result type and conversion | Deliver through the result places at the actual return, including branch exits |
| Cleanup | Lexical scope and exceptional instructions | Arm each successful acquisition separately. The cleanup planner unwinds earlier fields if a later copy throws |

The former shortcut skipped the return and wrote live output fields while visiting a declaration. It cannot represent a surviving local or a failed second acquisition. The call graph also omitted methods, so independent forwarding from otherwise identical methods retained concrete bodies. Qualification must cover both call graph closure and storage providers.

## Goal 7 results

All four stages are implemented. The [operation collector](../../../compiler/04_analyze/prepare/element_contract.php) uses the prepared operations and the same symbolic binders as ordinary generic preparation. The [field convention](../../../compiler/04_analyze/prepare/record_projection.php) records named places and required providers. Record signatures bypass the older whole-value selector even if qualification fails. The former product, bind_product and project_record routines and the early return shortcut are gone. The separate non-record whole-value selector remains.

1. Receiver and method binders occupy independent positions. Qualified methods join the demand graph, including the visibility and invalidation walks. A same-arity change from reading left to reading right exposed stale caller code. The graph now tracks the immediate callee convention, including member identities.
2. Concrete callers evaluate receivers even when no receiver address is needed. A whole-value use may still request all receiver fields. Equality, vector slot access and table lookup use their existing providers. Vector stride follows physical storage independently of the read result. LLVM table lookup now uses the receiver type just as C++ does.
3. [Field places](../../../compiler/05_backend/lowering/field_places.php) carry input, local and result addresses through ordinary function lowering. Acquisition follows written order, while named bindings follow declaration order. Replacement stages all fields. Successful partial acquisitions stay armed for reverse cleanup until publication. Concrete signatures and field layouts still exist at call boundaries.
4. Sharing requires supported operations and available physical providers. The compiler still specializes unsupported layouts, user destruction, missing initializers, unsupported conversions, incomplete forwarding conventions or excessive scratch storage. The existing public ABI and source permissions are unchanged. No new Numeric constraint was introduced.

### Counts and coverage

The eight-project census counts lowered implementations before inlining. Full specialization produced 258. Goal 6 produced 94 shared and 12 concrete. Goal 7 produced 101 shared and three concrete, down from 106 to 104 total. All remaining concrete instances in this census invoke callbacks (apply_value, apply_vector and map_values). This is a sample of programs, not a proof of universal coverage.

| Receiver types × method argument types | Specialized | Shared | Residual concrete |
|---|---:|---:|---:|
| 1 × 1 | 5 | 5 | 0 |
| 1 × 3 | 17 | 5 | 0 |
| 3 × 1 | 17 | 5 | 0 |
| 3 × 3 | 39 | 5 | 0 |

The [grouped tests](../../../compiler/tests/compiler_capabilities/unified_records/run.sh) run from the repository root with bash. The main fixture has eight shared symbols. The scaling fixture has five and uses int, string and float. The 3 × 3 outputs matched across both backends and policies. Specialization, opaque sharing, default visibility and forced inline passed on dev002. The native harness injected a failure at each of six acquisitions and checked reverse destruction and unchanged live destinations. ASan and UBSan ran with ASAN_OPTIONS=alloc_dealloc_mismatch=0 for the existing libc++ mismatch. That particular check remains unverified.

Both backends passed resident versus fresh comparisons across seven edit steps under three visibility policies, including a failed edit, retirement and recovery. Authored record, unified generic and collection suites also passed, including worker rejection and recursive graph checks. A separate local two-method recursion probe emitted one definition per method in each backend without executing the cycle.

Clean default preset runs on dev002 using ctest --preset default -j24 passed 957 of 982 on both 00c60df34 and Goal 7. The same 25 tests failed by name, including compiler style, collection fixtures, providers, generator parity and native qualification checks. Failure-name parity does not establish that all diagnostics are identical. The optional all-target build also encountered existing native frontend qualification trouble and FCGI headers were unavailable. Focused native runs used the runtime, JSON and LLVM support archives.

### Measurements

[Record results](goal7_records.csv) and [collection controls](goal7_collections.csv) compare oldvisible (00c60df34) with visible (Goal 7), with specialized and opaque controls. Use the unified_generics measure.py runner with a fresh output directory, the reference checkout and --records. Use unified_collections measure.py without --records for the control. Split units, no ThinLTO. Medians cover three interleaved builds and eleven executions of 250,000 calls per workload with checked sums. Totals are measured independently of component medians.

| Record workload or artifact | C++ before → after | LLVM before → after |
|---|---:|---:|
| Read, ns | 1.990 → 1.336 | 1.976 → 1.106 |
| Method relay, ns | 2.850 → 1.983 | 2.627 → 1.752 |
| Forward and reverse, ns | 3.730 → 1.978 | 3.935 → 1.756 |
| Mixed int and string, ns | 65.283 → 48.956 | 69.469 → 58.954 |
| String read through a local, ns | 28.992 → 32.086 | 30.782 → 33.544 |
| Lower and emit, ms | 3.664 → 2.864 | 3.474 → 2.895 |
| Total build, ms | 375.832 → 374.072 | 257.394 → 277.041 |
| PHP peak, bytes | 25,675,288 → 25,594,280 | 25,796,376 → 25,834,848 |
| Emitted bytes | 35,548 → 38,512 | 37,667 → 50,764 |
| Optimized IR bytes | 49,920 → 49,536 | 29,346 → 31,725 |
| Stripped bytes | 755,512 → 756,568 | 761,256 → 762,648 |

An intermediate build left three C++ and four LLVM shared calls in the measured callers. The forwarding chain took about 37–39 ns. A bounded extra 32 visibility units for record dependencies and inline preference for small projected bodies (cost at most 12) brought residual shared calls to zero across the nine default callers. Opaque sharing still costs about 38 ns on that chain.

The LLVM record build regression is concentrated in native compilation. Investigate excess visible bodies and managed copies before increasing visibility further. The string getter regression is repeatable. Its source includes a temporary, so inspect copy and cleanup traffic without changing value semantics. The LLVM collection control showed noisy short timings despite identical emitted units and byte-identical stripped binaries. Collection total build medians were 378.680 → 369.504 ms in C++ and 255.143 → 251.233 ms in LLVM.
