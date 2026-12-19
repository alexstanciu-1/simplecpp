# Compiler capabilities audit progress

Doc Status: planning

Last reviewed: 2026-12-19

**Composition 2.2** — [Operator composition and generic constraints](operator_composition.md). Audit complete. The [G1–G2 audit](generic_capabilities_and_descriptors.md) records the agreed Element default and Integer implications, implementation slices and review decisions. G1 complete with [eligibility and measurements](generic_capabilities_and_descriptors.md#g1-results). [G2](generic_capabilities_and_descriptors.md#g2-results) is implemented behind an experimental switch. [G2B.1 B1–B5](generic_direct_calls.md#b1b5-results) removes typed adapters and synthetic declarations for eligible direct calls. [G2B.2](generic_optimizer_visibility.md) measured temporary storage and visibility. [G2B.3](generic_body_visibility.md#x1x6-results) adds opt-in cross-unit bodies. [G3](generic_integer_arithmetic.md#g31g37-results) covers Integer arithmetic, casts and checked compound statements. [G4A](generic_collection_composition.md#g4a-results) adds recursive collection requirements and HashKey. [G4B](generic_composed_descriptors.md#g4b-results) shares borrowed collection forwarding and qualified whole-value copies. [G4C.1](generic_vector_operations.md#g4c1-results) shares qualified vector observations, checked reads and append with the current ABI. [G4C.2](generic_vector_parameters.md#g4c2-results) unifies synchronous vector parameter storage and header observations. [G4C.3](generic_vector_mutation.md#g4c3-results) shares checked reserve, clear and qualified resize. [G4C.4](generic_vector_transfer.md#g4c4-results) shares physical inputs, scalar reads, trivial replacement and policy-backed removal. [G4C.5.1–3](generic_vector_projections.md#g4c513-results) consolidates physical inputs and read projections. [G4C.5.4](generic_vector_projections.md#g4c54-results--managed-replacement) shares 20 of 21 emitted parameter replacements. Owner-bearing records, sibling writes and weak reads remain separate. Finish G4C–G4E before the separate [authored collections goal](generic_collection_composition.md#authored-collections-after-g4). The imported-generics goal is retired. Specialization remains the default pending review of incremental costs.

**G4X** — [Composable descriptor-based generic lowering](generic_composable_lowering.md). [X1–X3](generic_composable_lowering.md#x1x3-results), [W1–W6](generic_composable_lowering.md#g4xw-results), [X4](generic_composable_lowering.md#x4-results), [X5](generic_composable_lowering.md#x5-results) and [G4X.C](generic_composable_lowering.md#g4xc-results) implemented. Review remaining physical providers and call requirements before X6.

**Composition 2.1** — [Operator capability discovery](operator_discovery.md). OD1–OD8 complete. Generic Equatable accepts nullable values with whole-value strict identity. The 6,468 expression comparisons matched baseline. Typed Python vector membership still has a lowering gap.

**Storage and lifetime follow-ups** — 1.1–1.8 closed for the agreed scope. Revisit these separately after moving to operators and conversions. Automatic borrowing remains deferred.

- **1.9 — Move-only aggregates and derived transfer capabilities.** Derive copy, move construction and replacement independently from members, starting with a unique owner field. Review rollback, partial moves and final release before changing [field admission](../../ownership_slice.md).
- **1.10 — Replacement of values with authored destruction.** Prove safe staged replacement for nested authored cleanup, including nullable refill, failed acquisition and exactly-once destruction. Preserve [formation independently of replacement](../../type_use_modifiers.md) until the operation is proved.

**Composition 1.8** — [Core managed fields](core_field_storage.md#cf1cf7-verification). Both builders and both exception spellings compose in structs, shared classes and value classes. The 150-case matrix has 136 dual emissions, 14 expected reference restrictions and no lowering failures.

**Composition 1.7** — [Borrowing, aliasing and reference lifetime](borrowing_aliasing.md#b1b7-results) B1–B7. Same-origin slot returns, cursor aliases and stable guard proofs. The standard and expanded matrices have no remaining lowering failures.

**Composition 1.6** — [Destruction and final release](destruction_final_release.md#d1d7-implementation-and-verification) D1–D7. Shared record release order, nested rollback and successful carrier publication. The 37-case matrix emits on both backends and all 3,427 prior observations match.

**Composition 1.5F** — [Cleanup across calls and exceptional control flow](conditional_cleanup.md) CL1–CL8. Native lifetime operations share failure evidence. LLVM preserves compatible field facts and reuses identical cleanup-only landing pads.

**Composition 1.5E** — [Lifetime guards and LLVM visibility](lifetime_guards.md) LG1–LG8. Retained the canonical layouts and eliminated redundant field operations on proven paths. All 3,427 observations match IS1–IS6.

**Composition 1.5D** — [Inactive physical storage](inactive_storage.md#is1is6-implementation-and-verification) IS1–IS6. Guarded fields start only on initialization. Of 75 candidate profiles, 57 now support nullable holder formation and each result family, 56 support refill.

**Composition 1.5C** — [Carrier reset and retirement](carrier_reset.md#cr61cr68-formation-and-operation-checks) CR1–CR6.8 implemented. Of 75 candidate field profiles, 56 support nullable formation and each result protocol, 55 support ordinary nullable replacement. Review provider backing and nested cleanup before further publication.

**Composition 1.5B** — [Common field storage and lifetime](imported_field_storage.md#implementation-and-verification) F1–F11 implemented. All 693 provider cases emit on both backends. The replacement replay now has 487 emissions, 94 frontend rejections and three deferred field layouts (two builders and Exception).

**Composition 1.5** — [Replacement and assignment](replacement_assignment.md) R1–R10 implemented. Of 584 cases, 454 emit on both backends, 94 reject in the frontend and 36 stop on deferred field layouts. See [measurements](replacement_assignment.md#r1r10-verification).

**Composition 1.4** — [Move construction and ownership transfer](move_construction.md) M1–M10 implemented. Named ordinary returns require Copyable or explicit transfer with Movable. Both delivery sweeps reached zero shared lowering failures. The 26 default failures match CP11. See the [measurements and remaining gaps](move_construction.md#m1m10-verification).

**Composition 1.3** — [Copy construction and Copyable](copy_construction.md) CP1–CP11 implemented. Existing-value copies require source evidence, including symbolic composites. Imported copies retain shared state. CP11 keeps worker admission closed and guards owner-thread final release for desktop handles.

**Composition 1.2** — [Construction C1–C9](value_construction.md) separates a live default, deferred initialization and explicit inputs. Generic binders can require `DefaultConstructible` independently of copying.

**Composition 1.1** — [Storage S1–S7](storage_eligibility.md) separates implicit storage from copy, transfer, staged replacement and publication. Source permissions remain unchanged.

**Physical representation** — [A1–A3](physical_descriptor_a1_a3.md) introduced lazy carrier plans. [A4–A6](physical_descriptor_a4_a6.md) share managed writes and active alternative transfers. [B0](physical_descriptor_b0.md) removed obsolete emitter support. [B0.1](physical_descriptor_b01.md) retired five generated query families and preserved metadata validation. [B1](physical_descriptor_b1.md) exposed weak operations, replacement and take to LLVM. [B1.1](physical_descriptor_b11.md) measured selected native imports and batch compilation on dev002. [Build-scoped workers](llvm_build_workers.md) compared Clang, processes and threads without imports. The [native build graph audit](native_build_graph_plan.md) defines seven integration slices. [Goal I](incremental_llvm_emission.md) verified selective LLVM text emission and publication on dev002. [Goal II](native_llvm_build.md) added object reuse, ordered linking and executable recovery. [Goal III](threaded_llvm_executor.md) integrated the optional threaded LLVM executor. [Goal IV](selective_llvm_imports.md) verified opt-in ownership imports and declarations-only controls. Nullable storage elimination remains open.

**Semantic coverage** — [Goal 1 architecture review](coverage_architecture.md). [Goal 2 scalar writes](scalar_writes_pilot.md) records the first independent table and remaining gaps. [Goal 3 plain writes](plain_scalar_writes.md) covers 9,801 decisions across nine destinations.

**Carrier writes** — [Goal 4 investigation](carrier_writes.md) identifies unavailable nullable widths, a checked byte store lowering gap and boolean field diagnostic differences. [Goal 5](carrier_closeout.md) covers checked byte extraction, field permissions and the two newly published nullable widths.

**Generator finalization** — [Protected suspension](horizontal/generator_finally.md). All 147 cross-family witnesses now have settled outcomes. Both backends passed 113 native cases and preparation rejected 34 intended negatives.

**Qualified global writes** — [Storage and worker checks](horizontal/qualified_globals.md). All 78 global cases match their static property peers. Both backends pass 702 write cases and 112 cross-family witnesses.

**Integer-backed enum ordering** — [Comparison coverage](matrices/integer_backed_enum.md). All five ordering operators delegate to integer comparisons for same-type peers. The cross-family sweep now has 111 dual native passes and two exploratory preparation stops.

**Goal F** — [Writable inline record references](horizontal/goal_f.md). Both struct and value-class reference probes pass on C++ and LLVM. The cross-family sweep has 110 native passes and three open preparation decisions.

**Goal E** — [Async result delivery](horizontal/goal_e.md). All 17 blocked async boundary cases now run on both backends. The [ledger](horizontal/goal_e.tsv) separates transport changes from the 22 corrected numeric expectations.

**Goal D** — [Numeric power and remainder](horizontal/goal_d.md). All 624 writes match the expected output on C++ and LLVM, including the 40 previously rejected cases.

**Goal C** — [Writable destinations and static lifetime](horizontal/goal_c.md). All eight destinations pass the same 73 of 78 write cases. Five operator restrictions per destination remain.

**Goal B** — [Field write review and case ledger](horizontal/goal_b.md). All 125 late failures from Goal A now pass both backends. Each instance receiver matches locals across the sweep.

**Goal A** — [Compound and update review](horizontal/goal_a.md). The write sweep gained 28 dual native matches. All 125 earlier lowering failures remain open.

**Horizontal review** — [All nine passes and evidence](horizontal/README.md) at `67005859a`. The destination sweep found 125 shared lowering failures in 624 cases. Review nullable field writes and async result transport before implementation. This snapshot supplements the earlier family entries below.

**Review** — [Carrier consolidation through preparation](carrier_capability_consolidation.md#implementation-review) completed batches A–C. The default generated peer resolver dropped 50 ordered pair guards. Review the measured trade-offs before generics. The [numeric backend worklist](numeric_operators_audit.md#remaining-numeric-and-carrier-lowering-worklist) is parked.

The baseline combines [common value capabilities](value_capability_inventory.md#goal-1-review),
[carrier composition](carrier_composition_audit.md#implementation-review),
[payload delegation](payload_delegation.md) and [generalized authored results](generalized_results.md).
The composition audit recorded 78 emissions and 20 preparation rejections
in its 98-case probe. [Result operations](result_operations.md#implementation-order)
tracks PHP success queries, sentinel conversions and equality. The
[nullable result fixture](../../../compiler/tests/compiler_capabilities/nullable_results.phs)
and [generalized result fixture](../../../compiler/tests/compiler_capabilities/generalized_results.phs)
cover distinct success, absence, transfer and failure states.

[Folder guide](README.md) · [Conformance baseline](baseline.md)

The [family matrices](matrices/README.md) track individual capabilities. The
[cross-family ledger](cross_family_ledger.md) tracks work that spans families.
The [Basic Types audit walk](basic_types_walk.md) defines the pass used to review
the three plain scalar families at `084973b55`.

The Basic Types pass added two registered, grouped regressions in the
[capability test folder](../../../compiler/tests/compiler_capabilities/README.md).
`compiler_capabilities_integer_control` and
`compiler_capabilities_floating_boolean` compile and execute PHP-flavor
sources on C++ and LLVM, verify the emitted LLVM IR, and check preparation
rejections. Local verification passed 15 distinct focused CTest checks,
including the two new tests, plus the Python frontend regression. The full
dev002 suite remains unverified because the host did not resolve.

The Special Types pass added `compiler_capabilities_null_presence` and
`compiler_capabilities_void_never`. Both execute PHP-flavor source on C++
and LLVM, check preparation diagnostics, and validate emitted LLVM IR.
The return fixture checks the cross-file nonreturning ABI on both backends.
All four capability fixtures and seven related existing checks passed
locally. The full dev002 suite remains unverified.

The [integer scalar audit](integer_scalar_audit.md) is complete for the reviewed
snapshot `3f648f945`. The [integer correction tracker](integer_scalar_progress.md)
records verified and proposed work. Optional integer globals, static fields,
instance-field compounds, shared representation for locals, casts, ordinary
by-value arguments and returns, and family promotion and prepared execution for plain numeric
addition, subtraction and multiplication are verified locally.
The [numeric operator audit](numeric_operators_audit.md) records the baseline at
`f92b05f66`, the shared strategy implementation, and local verification.

**Queued** means the area has no dedicated audit yet. **Partial** means the
linked work covered a stated subset of that area. **Audited** means the listed
scope has been traced and findings recorded. Correction status lives with the
work item. Update a row when new evidence changes its coverage, and add the
audit link and reviewed revision.

| Group | Area | Audit coverage and remaining work |
|---|---|---|
| **1. Types** | Integer scalars | **Audited** for the PHP branch snapshot. Core widths, optional widths and transport-only `uint64` have recorded dispositions. [Matrix](matrices/integer.md) |
| | Floating-point scalars | **Audited** for the plain scalar surface. Indexed float updates have a recorded preparation/lowering gap. [Matrix](matrices/floating_point.md) |
| | Boolean scalars | **Audited** for the plain scalar surface, including numeric boundaries and flavor-specific logic. [Matrix](matrices/boolean.md) |
| | Special types | **Audited** for plain null, ordinary void, and the direct PHP never slice at `4473a1b87`. [Null](matrices/null.md) · [Void](matrices/void.md) · [Never](matrices/never.md) |
| | Integer-backed enums | **Audited and closed out** for the plain enum surface. The grouped tests cover nominal identity, native layout, shared lookup data, namespace globals and incremental recovery. [Matrix](matrices/integer_backed_enum.md) |
| | Payload enums with Basic scalar payloads | **Audited** for PHS scalar construction, local storage, by-value calls and pattern matching. The matrix records capability and lowering follow-ups. [Matrix](matrices/scalar_payload_enum.md) |
| | Plain inline structs | **Audited** for Basic scalar fields, integer-backed enum fields, local values, and direct by-value calls. Floating field defaults use their prepared conversions. [Matrix](matrices/inline_struct.md) |
| | Other records and enums | **Partial.** Audit classes, managed fields and records, string-backed enums after Strings, and payloads that depend on allocation or record lifetime. |
| | Strings and allocation-backed values | **Audited for owned strings.** Local compound write-back preserves the previous value across an aliased RHS. Literal-initialized namespace globals have cross-file and lifetime evidence. The strings audit tracks provider, representation, and adjacent family follow-ups. [Strings coverage audit](strings_audit.md) · [Owned string matrix](matrices/owned_string.md) |
| | Positional collections | **Partial.** Integer elements, extents, indices, and narrow indexed updates were traced. Audit vectors, fixed arrays and segment bounds, traversal and mutation. [Indexed update evidence](cross_family_ledger.md#narrow-indexed-numeric-updates) · [Float vector gap](cross_family_ledger.md#floating-point-vector-indexed-updates) |
| | Keyed collections | **Partial.** Integer keys, publication, transport, and narrow indexed updates were traced. Audit key equality, missing entries, insertion, replacement and traversal order. [Indexed update evidence](cross_family_ledger.md#narrow-indexed-numeric-updates) |
| | Carriers and dynamic values | **Partial.** [Resolved value slices 1–7](carrier_preparation_plan.md#resolved-values-slices-17) cover ordinary modifiers, result separation and payload access. [Follow-up goals 1–3](carrier_preparation_plan.md#follow-up-evidence-for-goals-13) cover startup cost, read selection and owner transport. New nested results and runtime kind checks remain open. |
| | Shared, weak, and unique handles | **Audited for settled owner contracts.** Grouped C++ and LLVM tests cover construction rollback and weak publication, presence and identity, owner calls and references, local and field writes, writable traversal, cleanup on control transfer, and formation across the four source flavors. The family matrix links stage and runtime evidence and records source decisions and the LLVM task-result follow-up. [Owner handle matrix](matrices/owner_handles.md#settled-contract-closeout) |
| | Callable and runtime types | **Partial.** Integer-facing signatures and transport were reviewed. Audit callbacks, generator and async results, and resource handles. |
| **2. Operators** | Arithmetic and unary signs | **Audited** for active numeric scalars, including power, mixed integer/float promotion, and flavor division. [Numeric operator audit](numeric_operators_audit.md#audit-by-operator-group) |
| | Bitwise and shifts | **Audited** for active numeric scalars and count admission. Boxed and carrier paths remain provider-specific regression boundaries. [Numeric operator audit](numeric_operators_audit.md#audit-by-operator-group) |
| | Comparison | **Partial.** Numeric equality, strict identity, ordering, three-way comparison, and Python chains were audited. Other comparison domains remain open. [Numeric operator audit](numeric_operators_audit.md#confirmed-admission-and-lowering-gaps) |
| | Logic and selection | **Partial.** Integer truthiness and the Python bool-only logical boundary were covered. Audit short-circuiting, coalescing and conditional result selection. |
| | Text and collection operations | **Partial.** Integer index, key and membership boundaries were identified. Audit concatenation, lookup, membership and presence across providers. |
| | Updates | **Partial.** Numeric compounds and increment/decrement were audited across preparation and storage routes. [Numeric operator audit](numeric_operators_audit.md#audit-by-operator-group) |
| **3. Casts and conversions** | Value conversions | **Partial.** Integer identity, widening, checked narrowing, numeric rounding and text boundaries were traced. Null identity and optional presence have focused evidence. Audit the other family pairs and formatting/parsing strategies. |
| | Representation and state conversions | **Partial.** Integer extraction and boxing/unboxing were traced. Audit wrapping, state preservation and nominal conversions such as upcasts. |
| | Conversion contexts | **Partial.** Integer casts, typed destinations, assignment, promotion and compound write-back were reviewed. Compare context permissions across the remaining families. |
| **4. Calls** | Targets and binding | **Partial.** Integer arguments, results, defaults, references and native binding were reviewed. Audit free, member, constructor, callback and runtime targets, plus overloads, generics, receiver requirements and move modes. |
| | Effects | **Partial.** Integer transport and reference boundaries were reviewed. Audit result lifetime, failure, suspension and effect ordering across targets. |
| **5. Storage, access, and lifetime** | Places and access | **Partial.** Integer locals, parameters, globals, fields and indexed uses were reviewed. Audit temporaries, reads, initialization, replacement, insertion, borrowing and ownership transfer across families. |
| | Lifetime | **Queued** for a dedicated audit of construction, copying, moves, reset, destruction, cleanup, mutability and borrow validity. The integer field findings provide an initial receiver-lifetime case. |
| **6. Control structures** | Branching, selection, loops and traversal | **Partial.** Integer conditions, switch dispatch, loop participation and traversal boundaries were reviewed. Audit `if`, `switch`, `match`, exhaustiveness, bindings and writable traversal across families. |
| | Control transfer and failure | **Partial.** Integer entry and special return boundaries were reviewed. Void forwarding and direct never calls have catch/finally evidence. Audit the remaining value-return, loop-transfer, handler and cleanup surfaces. [Special control flow](cross_family_ledger.md#void-and-nonreturning-control-flow) |
| | Suspension and concurrency | **Partial.** Integer frame and joined-worker transport were mapped. Audit `yield`, `await`, joined workers and retained storage. |
| **7. Declarations and binding** | Names, scopes, modules, imports and visibility | **Partial.** Canonical integer aliases and optional module availability were reviewed. Audit the remaining lookup and publication paths. |
| | Type and member contracts | **Partial.** Integer declaration capabilities, fields and enum backing were reviewed. Audit generics, interfaces, inheritance and source-language traits. |

For each slice, record which of C++, PHP, JS and Python were checked, which
behavior is specific to a flavor, and whether resident recovery matches fresh
compilation. Track compiler phase ownership and native compiler concurrency
against the [native ownership plan](../two_traversal_preparation.md).
