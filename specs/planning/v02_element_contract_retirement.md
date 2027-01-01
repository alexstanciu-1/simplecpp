# v0.2 — Retiring Element_Contract

Doc Status: planning

Starting point is `codex/writable-projections` at `4bbc6c533`. This follows
[SG01–SG12](v02_shared_operations.md) and the [generic contract](../metaprogramming_contract.md).
Only Runtime 2 and LLVM 2 are in scope. The native compiler port remains on hold.

## Invariant and migration

Adding an unrelated binder preserves ordinary closed parameters, locals,
operations, results and lifetimes. Commit requirements at the existing semantic
operation, after selection. A speculative query has no publication effects.
Resolve known facts immediately. Keep only unresolved obligations and facts
needed by callers. Preserve source origins and independent binder identities.
An operation publishes once, and each use adds only its own delivery needs.
An absent producer contract cannot mean that the operation has no requirements.
Keep lazy selection, mutation, cleanup and invalidation under ordinary preparation.

No new AST or recursive generic visitor. During migration compare the old
and new plans in tests only. A decline cannot silently request specialization.
The implementation sequence below owns the SG13–SG20 functional gates.
NG01–NG04 have a separate [storage effects record](v02_storage_effects_ng.md).
Storage safety never follows from the availability of a physical provider.

## Sequence and acceptance

Paths are relative to compiler/. A is 03_parse/structures, P is
04_analyze/prepare, L is 05_backend/lowering, E is 05_backend/emit_llvm_2,
T is types, C is compiler and Q is tests/generic_operations. The file groups
name owners to inspect. Change files only where the implementation needs it.

### EC01 — SG13 and initial SG19

Reconcile P/{element_contract,record_projection,element_provider,generics,
generic_requirements,shared_generics,generic_routes,prepare}.php and indirect
plan consumers throughout compiler/. Classify retained decisions, their
replacement owners and verification in [the inventory](v02_element_contract_inventory.tsv).
Use Q/{inventory,retirement_inventory,shared_cases,shared_comparisons,
shared_signatures}.py. Vary parameters, constraints, results, application
arguments and bodies independently. Record stage, output, IR and actual
definition counts. Reproduce the 168 SG12 expectations and additional signature
and capture failures before implementation. Measure fresh preparation, capture
ordered conventions, scratch, writes, range obligations and worker eligibility.

### EC02 — Publication and SG14 fixed result delivery

P/{semantic_operations,operation_requirements,prepare,functions,scratch_requirements}.php
and A/{common,expressions,functions}.php publish committed facts. T/{definition,
physical_description,physical_storage,physical_lifetime}.php supply evidence.
Separate result binding from parameter projections in P/{record_projection,
shared_generics,generic_requirements,generics}.php and L/{scalar_ir,calls,
returns,elements}.php. Use ordinary output layouts where closed. Preserve
any binder-dependent reads in a closed result expression. Compare Q/requirements.php,
the baseline conventions and Integer calculation controls. Check float, ordinary
record, bool, text and word outputs with different inputs, failed speculation,
no-op preparation and no retained per-expression records for closed operations.

### EC03 — Expression and statement admission, SG15

Move publication to the existing producers in A/{abstract,expressions,match,
blocks,loops,common,functions}.php and P/prepare.php. Retire the statement
submission and redundant collect_inputs traversal once covered. Deferred
physical adapters accept settled operations only. P/{storage_effects,
storage_stability,transfer}.php retain independent safety proofs. Review
L/{expressions,selection,control}.php. Exercise Q/{shared_expressions,
shared_effects,shared_signatures}.py for lazy operands, single evaluation,
nullable presence, absence, direct, saved, selected and forwarded results.
Audit result carriers separately. Reject unhandled providers specifically.
Remove element.statement_form and element.value_form as catch-all admission.

### EC04 — Storage and lifetime, SG15–SG16

P/{operation_requirements,scratch_requirements,destination,transfer,element_provider,
prepare}.php finalize ownership, pending exits and active reservations.
A/common.php and T/{physical_storage,physical_lifetime}.php supply settled
storage. Retire projection_uses where direct evidence replaces it. Use
L/{storage,function,elements,cleanup,returns,handlers}.php and E/{ownership,
renderer}.php for guarded results. Verify Q/{shared_locals,replacement,
shared_effects}.py and scratch.php. Check partial construction, moves,
self-replacement, reverse cleanup, re-entry, cancellation and nested finally.
Failed delivery preserves the caller's prior result. Preserve frame limits.

### EC05 — Composed storage, SG17

P/{record_projection,generic_requirements,element_provider,prepare,
iteration_observation,storage_stability}.php use independent places and roles
from A/{collections,structs,loops}.php. Bind them in L/{field_places,
element_collections,collections,foreach,sparse,records}.php and E/{buffers,
descriptors}.php. Compare Q/{dense,keyed,projections,shared_collections,
shared_members,shared_receivers}.py. Exercise multiple receivers, reordered
binders, nested values, managed keys, missing keys, explicit insertion, live
iteration, readonly and invalidation. Include metadata, source and hybrid roles.

### EC06 — Calls and environments, SG17–SG18

P/{generics,shared_generics,methods,called_methods,program,prepare}.php and
A/functions.php publish receiver, argument, default, capture and call edges.
Use T/callback.php and L/{calls,callables,runtime_calls,collection_algorithms,
publication}.php with E/{composition,worker_binding}.php and C/dependencies.php.
Check Q/{callbacks,methods,forwarding,shared_calls,shared_callbacks,
worker_environment}.py and call/projection edits. Verify scoped, copied and
escaping environments separately, including T, composed records and collections,
nested closures, alias escape, worker restrictions and descriptor lifetime.

### EC07 — Composed conventions

Replace function-wide dispatch in P/{shared_generics,generic_requirements,
generics,record_projection}.php and L/{physical_binding,physical_resolver,
projection_binding,descriptor,scalar_ir,elements,function,declarations,
publication,requirements}.php. E/{descriptors,composition,renderer}.php consume
bindings. C/{incremental,generation_cleanup}.php and 01_prepare_inputs/changes.php
track convention changes. Verify same-arity edits, recursion, ordered providers,
unused and repeated arguments, independent destinations and reachable definitions.
Keep optimized conventions only with equivalent behavior.

### EC08 — SG19 closeout and SG20 qualification

Move generic_call_edge to its graph owner. Remove P/element_contract.php,
the require in shared_generics.php, obsolete modes, temporary adapters and parity
infrastructure. Reconcile P/generic_routes.php, tools/*dependency_policy.json,
Q/inventory.py, CMakeLists.txt, compiler/docs and the owning specifications.
Repeat SG13 comparisons, mixed-binding, effect and edit controls. Compare
fresh, retained, failed, removed and repaired publications. Check LLVM IR,
definition counts, diagnostics, strict scanners, style, preparation cost and
memory. No generic-specific second visitor or silent specialization may remain.

## Separate storage-effect gates

Run NG03 inventory alongside EC01. After EC04 resolve NG01 direct dependencies
and invalidate callers through body edits. Then address NG02 loop and exit
proofs and NG04 producer-specific hazards before EC05. Preserve the active
iteration identity, unknown-call conservatism and first conflict. Measure
preparation and invalidation cost independently. Keep these tests separate
from shared result convention acceptance.

## Evidence

Use local focused checks at each gate. Full qualification belongs on dev002
and is not part of local verification. Record executed checks and unresolved
restrictions below before advancing.

### EC01 baseline at 4bbc6c533

* SG12 repeated all 168 expectations. SG13 varied signatures independently.
  Of 36 cases, 29 executed with verified IR and definition counts. Only shared
  mode rejected direct and conditional null, named and present nullable, float,
  ordinary Slot and symbolic capture. Rejections emitted no IR.
* Compared 60 local summaries across two staged copies, including ordered
  conventions, uses, destinations, worker eligibility, writes and range keys.
  Collection programs use their own SDK checks. Requirements, scratch and
  both strict dependency scans passed. The isolated preparation probe measured
  0.974 ms median and 20,647,216 bytes process peak on this host.
* NG03 identified 107 concrete observers including 43 using the unknown default.
  All 12 separate storage controls reproduced their expected outcomes.
* EC01 reconciled 129 decisions, 29 methods and 22 properties of Element_Contract
  with direct and indirect plan consumers. The inventory is a migration ledger.
  The source scan checks locations and multiplicity, not semantic equivalence.

### EC02 focused verification

* Checked casts, local initializers and returns now publish range requirements
  at conversion settlement. All 60 EC01 summaries matched byte for byte.
  Scratch, range forwarding and independent binder controls passed.
* Closed outputs can use the ordinary ABI with shared projected inputs. The
  original six result rejections now execute. Checked absence and presence,
  selected and forwarded nullable values, float, plain and managed records,
  discard, exceptions, caller preservation and destructor output. The ten
  retained result edits matched fresh publications, including two bindings,
  failure and repair, removal and restoration, and no work on repeat.
* SG17 remains open. With T constrained to Element, a constant float return
  works but an extra float parameter in the same position still needs a
  projected input provider. Reproducer is shared_signatures.py --case
  fixed_parameter. Move the independent value outside the helper if possible.
  SG18 capture still requires a concrete snapshot in the Integer example.
* Forwarded open calls preserve their shared providers and the callee's return
  layout. Retained call and projection edit controls passed. The preparation
  probe measured 0.963 ms median and 20,652,688 bytes peak. This small sample
  provides no basis for a speed claim.

### EC03 — Operand publication

The ordinary return conversion already validates absence. Removing the
collection-only null gate lets literal delivery use the existing operand
contract. A second check in Runtime_Requirements was treating any projected
input as a request for descriptor result storage. The scalar signature now
distinguishes that convention for both runtime requirements and LLVM output.

The signature matrix runs 23 ordinary, 23 explicit and 28 shared expectations.
It includes checked integer success and error delivery through direct, named,
forwarded and open calls, checked text, and five open relays. Two shared
diagnostics remain expected for SG17 and SG18. All 72 executions passed LLVM
verification and definition checks. Both strict dependency scans, style,
retained result publication and the focused unwind control passed.

Preparation now publishes settled inputs as part of each operation. The
collect_inputs traversal is gone. Storage, calls and handlers still use an
observer adapter. The 60 ordered convention summaries matched EC01. All 55
shared controls, 30 control-flow and 10 cast checks passed. Eight retained
cast edits exposed and then verified the fix for stale provider selection,
including a same-arity binder change. An isolated preparation sample was
0.998 ms and 20,668,008 peak bytes versus 0.974 ms and 20,647,216 at EC01.

### EC04 — Local storage and guarded delivery

Closed local layout is independent of evidence for its initializer.
Preparation publishes ordered keys and values and clears publication on
reset. The projection_uses counter and collect_initializer flag are gone.
All 30 initializer comparisons passed, including two shared keyed literals
previously rejected. Local, member, collection, worker, replacement,
partial construction, effect and scratch checks passed, as did local,
collection and effect edits and all 55 shared comparisons.

Pending managed results use the ordinary guarded result slot. Unowned fixed
words retain their ABI. All 27 pending comparisons passed across ordinary,
shared and explicitly specialized declarations, including Element and
Integer, nested finalizers, cancellation, nullable and checked results.
A throwing finalizer leaked 36 bytes for a shared string before this change.
The same case passed Valgrind after repair. Eight retained publications
matched fresh builds. Both strict dependency checks, style and both route
inventories passed. These checks cover fixed outputs. Symbolic transport
and callback environments remain separate gates.

### EC05 — Fixed inputs alongside symbolic operations

Ordinary projected inputs use the declaration's addressable layout for both
caller and callee. Preparation records the place independently of result
delivery. Both callers use the same value snapshot or borrow, including
the original ordered staging boundary when a record has authored cleanup.
This fixed the SG13 float parameter rejection, an observed narrow scalar
width mismatch and two discrepancies in record destructor counts and order.
All 60 parameter expectations matched across three modes. All nine managed
cases passed Valgrind. The alias fixture passed 36 ordinary/shared checks
including byte and signed narrow inputs, both directions across a symbolic
reference and eight negative temporary-reference controls.

The 55 shared comparisons and 60 baseline conventions matched. The signature
matrix now has one outstanding shared capture. Dense, invalidation, keyed
and projection fixtures passed LLVM verification, as did shared collection,
member and receiver controls. Member, collection and projection edits passed.
The projection edit exposed a previously rejected safe generic wrapper.
Both scalar-family and explicit routes now follow checked calls, while
invalidating bodies and non-scalar substitutions still fail. All 16 storage
edits matched fresh builds. Both inventories, strict scans and style passed.

### EC06 — Lexical, owned and borrowed environments

The original Integer capture now returns 2 from one shared definition.
All 74 signature expectations matched. A projected closure publishes
its own helper calls during ordinary body preparation. Its entry receives
the descriptor for each captured binding and separately forwards the
destination policy of each writable reference. This corrected a signed
16-bit write that returned 0 but left the caller at −65536. A lexical
Element snapshot uses guarded descriptor acquisition. A copied compact
owner retains its own contents while the original is modified. An owned
Integer environment stores the value bytes and an independently valid
descriptor. Projected calls preserve the callable result payload.

The 66 environment expectations include negative controls. All 18 binding
and forwarding checks and nine managed Element cases passed. Valgrind
confirmed the managed cases, owned snapshots and a returned pair of
different widths sharing one body. The latter produced −1234|254|−1234.
Six retained capture edits matched fresh publications through changed
helper demands, removal and repair. Method, callback, worker, forwarding,
ordinary call and projection checks passed. The 60 ordered baseline
conventions were unchanged.

Remaining ordinary transport limits also apply to shared bodies. For a
read of a managed row, capture the field with `$v=$r->value;` and
`$f=fn():int=>(int)$v;`. A field snapshot cannot replace a live borrow.
For a writable vector or row reference, perform the mutation in the
owning scope or pass the storage explicitly to a direct helper. Callback
views still require a supported Runtime 2 storage provider. Escaping a
borrow and writing a readonly capture remain source errors.

Further EC06 comparisons found two order-dependent failures. Projecting
an environment now preserves earlier helper edges and counts all earlier
snapshot slots. Lexical workers use the enclosing descriptor budget with
their own local names. Eight additional cases ran in all three modes,
bringing the Element comparisons to 33. Count-only vector captures passed
in all modes without requiring an unused element read.

### EC07 — Composed bindings

Generic_Requirements resolves each operation's source against its applied
declaration. The same binding supplies ordinary projected calls and free
calls. Destination descriptors cannot overwrite result metadata. A change
in whole storage, member layout or sparse equality invalidates a retained
caller even when descriptor counts agree. Earlier declaration order and
all 60 baseline conventions matched.

A compact owner borrowed by two same-type arguments needs two distinct
addresses even if its descriptor is shared. A work queue propagates only
demanded input addresses through incoming edges, including cycles. All
15 swapped, single-input, double-input and recursive relay cases passed.
Named method arguments produced 211242 in all three modes. The SDK uses
authored hash records, so the free table convention was checked separately
with a canonical library type. Mixed, repeated, reversed and recursive
bindings, keyed and dense operations, independent destinations, member
and receiver checks, graph, policy, capture, cast, call, owner and projection
edits passed. LLVM layout verification, style, both strict scans and both
inventories passed. A standalone preparation probe measured 1.235 ms
median and 20,818,272 bytes peak before final qualification.

### EC08 — SG19 retirement and SG20 local qualification

The ordinary preparation traversal now submits selected operations to
`operation_requirements`. Input, call, storage and signature requirements
have separate owners. Statements submit their storage contexts directly.
Scratch and staging facts are recorded as their operands settle. The call
graph owns `generic_call_edge`. The old collector and its body visit are
gone. Missing evidence still declines the shared plan at the operation.
A closure with a symbolic entry signature now reports
`element.callback_signature` separately from missing capture storage.

The static call control exposed an early request for a method implementation
during scratch planning. Preparation now queries the settled call signature
for staging, storage and projected call requirements. The static helper
returned 3 in both ordinary and shared modes. All 18 shared call controls,
13 shared method definitions and 26 explicit method definitions passed.

All 60 ordered baseline conventions matched. The final shared checks
covered 55 comparison programs, 28 signature cases, 20 parameter cases
and 18 argument storage cases, including expected diagnostics. Shared
environment, Element snapshot, capture address, mixed binding, method,
forwarding, dense and keyed checks passed. The projection control found
10 shared definitions, 20 explicit specializations and zero implicit
instances. LLVM verification, staging, scratch limits and 651 Integer
calculations passed. All twelve edit and cleanup checks passed, including
pending result cancellation under Valgrind. Graph and policy edits passed.
NG01–NG04 remained separate and their 15 call, 27 nested and 16 retained
edit cases passed again.

The route inventory covers 182 static decisions and 173 route reasons.
The retirement ledger records 1,453 live and 334 retired entries. Both
strict scans passed on 467 units and style passed on 720 files. These
counts measure coverage of the recorded sites. They cannot establish
that all possible compositions have a provider.

Three paired local runs of the two-function relay used the same
`prepare_operations` helper, five warmups and 51 timed samples per run.
The isolated comparison omitted the semantic test preamble because its
loop expectations changed under NG02. Median times ranged from 0.932 to
1.044 ms at SG12 and 0.989 to 1.046 ms at EC08. Process peaks were
19,564,856 and 19,703,960 bytes respectively. With the current semantic
controls included the EC08 probe measured 0.975 to 1.004 ms and
20,880,824 bytes peak. These are local preparation measurements only.

#### Remaining provider boundaries

A lexical by-value Element capture can use a guarded frame snapshot.
Returning that environment requires independently owned descriptor storage.
Keep the invocation in scope or return its computed result. For example,
use `return $f();` when the caller needs the value. A closure such as
`fn(int $ignored):T=>$x` needs a symbolic entry convention even if the
capture itself is supported. Use a direct generic helper for that signature.
The compact collection snapshot currently covers an unkeyed Integer-bound
parameter captured by value in an inferred local, even for count-only use.
For a count snapshot, compute the count before capturing it. The EC06
borrow, row and callback-view restrictions still apply.

This closes the local gates only. Full dev002 qualification remains pending.
The native compiler port stays on hold.
