# Unified generics roadmap

Doc Status: planning

| Goal | Status | Completion test |
|---|---|---|
| 1. Unified function compilation | Committed in `1249c5f98`, experimental | The original fixture passed. The follow-up audit found a scalar borrow regression below. |
| 2. Consolidation and type-family composition | Committed in `b74608652`, experimental | See the [qualified families](coverage.md#goal-2-observations). |
| 3. Collection algorithms | Committed in `1978ee44b`, experimental | See the [collection coverage](coverage.md#goal-3-observations) and [dev002 results](measurements.md#goal-3-results). |
| 4. Consolidation and default policy | Committed in `df4d3473c`, experimental | See [coverage](coverage.md#goal-4-observations) and [dev002 results](measurements.md#goal-4-results). Specialization remains the default. |
| 5. Physical providers and generic composition | Committed in `2effc14dc`, experimental | [Reuse ordinary operations through direct and forwarded calls](#goal-5--physical-providers-and-generic-composition). |
| 6. One compiler and shared lowering by default | Committed in `00c60df34` | [Default qualification](measurements.md#goal-6-results) and [12 remaining concrete bodies](coverage.md#concrete-bodies-for-review). |
| 7. Record projection and method forwarding | Committed in `72fe1c5e3` | [Audit, reuse and qualification](record_forwarding_audit.md) |
| 8. Whole-value preparation and result delivery | Committed in `62f4692de` | [Operation requirements, visibility trials and measurements](measurements.md#goal-8-results) |
| 9. Callback composition and independent vector results | Committed in `debc12911` | [Implementation counts, adapter scaling and performance](measurements.md#goal-9-results) |
| 10. Capability composition | Committed in `e2d066fff` | [Matrix, performance and remaining method specializations](goal10.md) |
| 11. Forward physical capabilities through record methods | Committed in `76360f0d8` | [Consolidation, differential tests, measurements and open reference issues](goal11.md) |
| 12. Scalar slots, field delivery and suspended operations | Committed in `76360f0d8` | [Results, width conflict and specialization controls](goal12.md) |
| 13. Physical destinations through shared calls | Committed in `d7ac64133`, 4,278 shared applications in 4,518 cases. Concrete mixed-width borrows remain open | [Transfer, live aliases and width measurements](goal13.md) |

See the [runtime composition roadmap](runtime_roadmap.md) for the next project, Goals A–F.

## Goal 1 scope

Start with synchronous authored free functions, one type parameter and ordinary fixed parameters. Use the existing language. Exercise all three layers together in split source files.

```php
function identity<T>(T $value): T {
    return $value;
}

function add_ten<T>(T $value): T where T: Integer {
    return $value + 10;
}

function twice<T>(T $value): T where T: Integer {
    return add_ten<T>(add_ten<T>($value));
}

function select_value<T>(bool $condition, const T &$a, const T &$b): T {
    if ($condition) { return $a; }
    return $b;
}
```

Add a loop with a managed local, an independent copy, live replacement and early return. Include failure during acquisition and after a successful acquisition. Exercise Integer forwarding to Element, a Copyable-only declaration and a declaration without callers. A successful leaf alone cannot prove that its caller shared.

### Work within this goal

1. Capture the reference results and review the private descriptor convention against the contract. Establish immutable physical providers for basic scalars and owned string. Keep the existing specialized default during evaluation.
2. Connect symbolic signatures, places, arguments and fresh results to ordinary lowering. Exercise checked Integer calculations, nested calls, branches, loops and cleanup together. Use the ordinary preparation and lowering paths for both emitters.
3. Replace overlapping legacy paths where coverage is equivalent. Verify the [matrix](coverage.md) and [measurements](measurements.md). Report unsupported shapes and any parallel implementation still required.

**Exit test.** Compile an eligible body without consulting a concrete caller, then bind several concrete types without rebuilding the algorithm. Inspect actual lowering and both emitted targets. Check execution, failure order, cleanup and stable cross-unit signatures. Reject a result obtained solely through specialization, the legacy stream or mandatory inlining.

## Goal 2 audit and implementation order

The following observations describe the Goal 1 baseline. See [Goal 2 results](measurements.md#goal-2-results). Track handwritten changes separately from qualification. Leave dedicated code reduction to Goal 4.

The [measurements](measurements.md#goal-1-results) show 480 more handwritten production lines despite fewer executable bodies. Treat the frozen branch as the benchmark control. Retain the specialized fallback. Avoid maintaining two shared implementations of each migrated shape for comparison.

### 1. Preserve argument identity and unify delivery

This program exited with 2 under specialization and previous sharing, and 1 under unified sharing on both C++ and LLVM on dev002 at -O2.

```php
function change(int &$x):int { $x = 2; return 3; }
function first<T>(const T &$a, T $b):T { return $a; }
$x int = 1;
return first<int>($x, change($x));
```

[Binding publication](../../../compiler/04_analyze/prepare/generics.php#L214) flags the concrete scalar as physical. [Argument lowering](../../../compiler/05_backend/lowering/calls.php#L668) selects a snapshot for ordinary shared plans even when the argument is a borrow. The emitted call passes a different slot from the one changed. Require a live borrowed address or keep the existing fallback where canonical storage cannot be borrowed. Preserve independent by-value inputs. Check both parameter modes, both argument orders, narrow signed and unsigned storage, forwarded calls and aliasing across a throwing argument.

Make ordinary call lowering own evaluation, conversions, snapshots, fresh results and cleanup. [Symbolic construction](../../../compiler/05_backend/lowering/elements.php#L68) currently rebuilds a signature, loops over arguments and chooses borrows itself. Supply symbolic addresses and forwarded descriptors to the same call machinery. Remove duplicate argument decisions and target-specific forwarded-call formatting once equivalent.

### 2. Select physical providers once

[Slot layout and replacement](../../../compiler/05_backend/lowering/structured.php) and [element layout](../../../compiler/05_backend/lowering/elements.php) derive overlapping width, alignment, copy and read facts. The element path re-parses key strings and repeats the 24-byte string layout. [Native projections](../../../compiler/05_backend/native/generic_storage.hpp) expose bounds and relocation at different offsets. Preserve existing ABI views. Derive them from one qualified provider with explicit operation availability and ordered children. Never reinterpret one extension as another. Keep canonical objects distinct from calculation words, borrowed slots and retained collection storage.

In the optimized dev002 artifacts, both opaque twice implementations call memcpy and add_ten twice. Each successful add_ten indirectly widens and copies. Visible int callers optimized down to a return. Test forwarding a stable private input when the callee provably only reads it and no alias or observable copy can intervene. Compare direct width-aware loads and checked stores with callbacks. Preserve intermediate narrowing, bounds and native overflow rules. Measure the effect on opaque code size as well as time.

The old LLVM rotate uses scpp_string_replace. The unified path copies into scratch, drops the old value and relocates. Visible C++ inlines this sequence and still regresses. Visible LLVM retains the call. Reuse an existing live assignment operation when its alias, pinning and failure guarantees suffice. Keep staged replacement for other providers. Compare identical loop counts, failure points and observable lifetime effects before attributing a speedup.

### 3. Consolidate preparation and publication

[Element eligibility](../../../compiler/04_analyze/prepare/element_contract.php) walks prepared syntax again. [Shared planning](../../../compiler/04_analyze/prepare/shared_generics.php) separately recognizes locals, vectors and tail calls, preselects collection compatibility and traverses two call graphs. Accumulate physical requirements while preparing ordinary operations. Publish one immutable summary per declaration and one graph for binding substitutions, worker propagation, dependencies and visibility. Do not have a caller reselect a foreign executable body. Retain source admission independently of provider availability.

The [visibility walk](../../../compiler/04_analyze/prepare/shared_generics.php#L715) rejects a repeated node as a cycle. A focused LLVM emission probe under visible policy with root returning left(right(x)) and both wrappers calling leaf published four shared definitions but zero visible copies in main. A three-node chain published all three copies. Distinguish an active recursion edge from a completed dependency. Charge each body once and test true recursion, shared descendants, budget boundaries and incremental edits.

### 4. Compose families and retire old paths

Qualify the Goal 2 families below through the common providers. Start with mixed scalar and collection callers of one declaration in both orders. Remove compatibility selection and old scalar and local operation streams as their last users migrate. Keep still-needed vector primitives until Goal 3. Track remaining consumers of shared_statements, statement_ends, both stream emitters and Llvm_Generic_Lifetime. Keep target instruction rendering separate. Delete redundant semantic and lifetime decisions.

Require zero new fallback on the existing matrices, identical failure order, fresh and incremental equivalence and one body per eligible declaration. Repeat the split benchmark and compare both opaque and visible builds against Goal 1 and the frozen reference. Report production PHP, private native support, tests and generated changes separately. Measure handwritten growth without making reduction a release condition for this goal.

**Goal 2 family scope.** Derive providers for inline and managed records, value classes, enums, ownership handles, nullable and eligible imported values. Preserve unique and result restrictions. Resolve composed vector and hash providers, HashKey, ordered child arguments, generic records, methods and repeated or reordered binders. Measure implementation growth as bindings multiply.

## Goal 4 — consolidation and default policy

Use `1978ee44b` as the implementation baseline. Carry the following work into Goal 4. Preserve source permissions, physical layouts and the public native ABI. Keep specialization available for comparison and for applications without a proven physical provider.

1. **LLVM visibility and build cost.** Start with the remaining native policy calls for integer lookup and ordered traversal. Reuse the provider's key and iteration rules. Measure the cost of generating and compiling the native adapters separately. Compare the nine [split workloads](goal3.csv) with opaque and visible bodies. Check indexed forwarding and cross-vector append as well. Inspect optimized calls, IR size, stripped size, memory, cold builds and incremental rebuilds.
2. **Collection coverage.** Fix writable nullable integer traversal. Qualify the two-index read with a vector-valued binder and independent whole-table delivery for both string-valued tables and the int-keyed vector-valued table. Check failure rollback, aliasing, holes and final release. Track key-consuming loops, identity keys, composed forwarding and methods separately. Distinguish missing publication from a missing compiler operation.
3. **Consolidation.** Trace remaining users of the vector primitives, shared statement summaries, operation streams and LLVM lifetime traversal. Migrate users through ordinary preparation and lowering where the same physical guarantees hold. Remove redundant paths once their last users move. Count canonical bodies, concrete instances and private adapters separately.
4. **Verification and decision.** Replay the 73, 192, 132 and 126 case matrices, both grouped sanitizer suites, worker and recursion controls and all 162 edits per backend and visibility policy. Run the default suite on a fixed dev002 tree and compare failing names with the 30 known failures. Report remaining fallbacks and regressions before deciding whether to change the default.

## Goal 5 — physical providers and generic composition

Implemented and verified on dev002. See [coverage](coverage.md#goal-5-observations) and [measurements](measurements.md#goal-5-results) before considering rollout. Start from the [paired probes and implementation audit](provider_composition_audit.md) at `df4d3473c`. Apply the [common compilation contract](../../metaprogramming_contract.md#common-compilation-of-generic-declarations). Keep source permissions, publication, layouts, public ABI and the specialization default unchanged.

### 5.1 — Follow an ordinary operation from preparation to emission

Start with `count($a)`, then a checked indexed read and a live indexed store. Compare concrete, shared and specialized calls. Identify which ordinary prepared fact selects each operation, destination and transfer. Where a fact is missing, add it at the ordinary decision point for all consumers. Derive physical needs from that decision. Keep source constraints such as Element intact even when the generated code needs only a header.

Use the existing collection and call lowering entry points. Limit descriptor-specific code to obtaining physical operands and emitting the required primitive. Retire corresponding syntax tests in Element_Contract and duplicated statement handling as their users migrate. Do not extend the retained operation stream. Preserve unsupported routes and classify the first missing fact in the test harness.

Exit when a header observation needs no element descriptor, an independent read does not require live replacement, and an actual write still checks replacement. Compare diagnostics, evaluation order, throwing acquisition and cleanup. Record the shared code path and remaining exceptions for each operation.

### 5.2 — Carry requirements through ordinary bound calls

Start with a wrapper around count. Use its already bound target, argument order, modes and result. Carry ordered substitutions on each call edge through the existing dependency worklist. Preserve fixed arguments, repeated or reordered binders and nested vector and hash children. Keep one executable per eligible declaration even when the same caller invokes it with two different substitutions. Reuse ordinary call lowering and result delivery. Propagate only the physical requirements of the callee.

Replay the 30 paired probes before expanding providers. Require all five count wrappers to share and compare first and copy wrappers to their direct leaves. Exercise the composed fixture, two substitutions in one caller, mixed caller order, worker rejection, recursive closure, expanding recursion and same-cost cross-unit edits. Distinguish wrapper failures from missing leaf providers.

### 5.3 — Supply missing physical operations

Qualify whole-sequence copies using retained layout and lifetime evidence, then inline and managed record slot reads and writes using actual stride, alignment and member cleanup. Reuse concrete identity-key operations for published shared and optional owner keys. Qualify membership, read, replacement and iteration independently. Preserve null behavior, retention, order, holes, rollback and final release. A new provider should benefit direct and forwarded calls without another source-expression case.

Test independent results after mutation, aliasing, partial failure and destruction on both targets. Report unpublished applications, unavailable storage, missing operations and specialized fallbacks separately. Keep generic method bodies on their existing route and check calls from methods to shared free functions.

### 5.4 — Verify equivalence and review the default

Run the 73, 192, 132 and 126 matrices, paired probes, grouped sanitizer and incremental suites and the default suite on dev002. Compare both backends with Goal 4 and specialized controls. Count canonical algorithms, concrete instances, private adapters and optimizer copies separately. Measure build time, memory, execution, optimized IR and executable size with opaque and visible bodies. Report any remaining duplicated decisions. Review the evidence before changing the default.

At each slice ask whether a new source operation would need its semantics implemented twice. If so, move the decision to its ordinary owner before expanding coverage. Keep receiver sharing, publication expansion and opaque performance tuning separate.
