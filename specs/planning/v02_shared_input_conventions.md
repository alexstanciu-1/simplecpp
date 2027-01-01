# SG28–SG34 shared input conventions and operation composition

Doc Status: planning

Branch `codex/writable-projections`, baseline `542096bb6`. See the
[previous delivery review](v02_shared_delivery.md), [decision inventory](v02_shared_delivery_inventory.md)
and [generic contracts](../metaprogramming_contract.md). Runtime 2 and LLVM 2
only. Keep the native compiler port on hold. Each phase gates the next.
Reserve full qualification and sustained measurements for dev002.

## Design

Prepare the operation once. A source input can contribute zero, one or
several physical places. Keep source evaluation, conversion, ownership and
cleanup obligations even when no storage crosses the call. Identify each
projected place by source position and field path, retaining its binder,
mode, width and address policy. Hidden results, services, descriptors and
writable overrides are separate. A real method receiver is explicit.
Collect demand before finalizing a convention. Reuse record_projection and
shared_generic_plan through signature generation, argument staging, body
binding, forwarding, cleanup and incremental publication. Verify agreement
before LLVM emission. No silent specialization, padding or second AST walk.

Reordering declarations and corresponding arguments, inserting an unrelated
parameter or deleting an unrelated read must preserve validity and observable
behavior, subject to written evaluation order. Compare ordinary, default
shared and explicit control bodies. Verify outputs, stored and untouched
values, diagnostics, opt verification and actual definition counts. Check
retained changes, failure, deletion, repair and fresh equivalence.

## Phases and verification

Paths below start in compiler/. P denotes 04_analyze/prepare, L denotes
05_backend/lowering, E denotes 05_backend/emit_llvm_2, Q denotes
tests/generic_operations.

| Phase | File owners and work | Gate |
| --- | --- | --- |
| SG28 P0 | L/function.php, elements.php and field_places.php. Use projected binding once and check consistency. Q/shared_input_mapping.py and shared_delivery_edits.php, root CMakeLists.txt. Resolve layout units from the manifest entry. | Separate commit. Original and reversed orders, used and unused inputs, fixed vector, hash, float, nullable, struct and word results. No notices or invalid stores. Check both manifest layouts. |
| SG29 | P/signature_requirements.php, record_projection.php and shared_generics.php. L/scalar_ir.php, scalars.php, calls.php and field_places.php. Distinguish genuine receivers from positional shortcuts and consolidate the physical mapping. | Reorder mixed inputs and binders, insert unrelated leading parameters, compare methods and free functions, exercise nested forwarding. |
| SG30 | P/call_requirements.php and storage_requirements.php, L/function.php, calls.php, elements.php and cleanup.php. Separate evaluation from incoming storage and private copies. | Neither, either and both used, gaps, split inputs, aliases, named and omitted arguments, throwing conversions, destructor order and use-only edits. |
| SG31 | P/input_requirements.php and storage_requirements.php, L/collections.php, field_places.php and expressions.php. Pair prepared read and write with a retained typed key. | Prefix, postfix, compounds, single evaluation, misses, explicit insertion, aliases, narrow widths and failure before commit. Preserve live-borrow and invalidation rules. |
| SG32 | types/resolution.php and carrier.php, P/element_provider.php, record_projection.php, L/returns.php and E/nullable.php. Resolve active payload layout and lifetime recursively. | Fixed and symbolic nullable and checked vectors, presence, errors, forwarding, copy, move, cancellation and exactly-once retirement. |
| SG33 | A. P/input_requirements.php, call_requirements.php, prepare.php, L/callables.php and calls.php. Separate entry defaults from captures. B. P/generics.php, record_projection.php, shared_generics.php and L/field_places.php. Bind nested temporary owners independently of result and origin. | Supplied and omitted defaults, mixed signatures, split row parameters and captures, local vector literals and append, outer body and lexical worker, managed siblings and escape negatives. |
| SG34 | Q comparison and edit fixtures, compiler/dependencies.php, tools policies, inventories and CMakeLists.txt. | Recheck nested calls, input demand and return edits, provider removal and repair, IR and behavior, strict checks and preparation cost. Full dev002 qualification at 24 jobs. |

## Baseline and confirmed boundaries

The caller placed the scalar 2 in a slot and passed its address as p0.
The callee bound source 1 to p0, then tried to initialize it from nonexistent
p1. The ordinary result route exposed this second initialization. Clang and
opt-18 rejected the vector examples and fixed hash, float, nullable integer
and struct variants. Reversing the parameters or reading both inputs passed.

Other reproduced boundaries include shared keyed increment, decrement and
compound update, open nullable and checked vector signatures in both generic
modes, defaulted symbolic closure entries and a mixed defaulted entry also
failing ordinary compilation. Forming a vector of rows from a row parameter
failed inside and outside a closure. Empty construction plus append reached
element.local_owner, while a vector of the captured field reached
plan.temporary_binding. Keep these stages distinct. Other observations in
the previous inventory remain candidates until independently reproduced.

## SG28 evidence

Projected bodies now bind physical places once. The second ordinary scalar
initialization loop no longer writes through the incoming address. Both
ordinary and descriptor results use the projected input count. Binding
checks the count, input mode and source identity before body emission.

All 37 input comparisons passed without stderr, including the default SDK
smoke. The six previously invalid shared bodies verified with opt-18 and
no longer read p1 or store through p0. The vector remained 1 in every
comparison. Delivery, callable and result publication checks matched fresh
builds across 15, 15 and 10 edits. Shared layouts verified. Manifest lookup
uses the published entry and same-module sibling. A prefixed replay with a
decoy module passed. Removing either source or the entry failed the check.
Both strict dependency scans, route and retirement inventories and style
passed. Full qualification remains the SG34 gate.
