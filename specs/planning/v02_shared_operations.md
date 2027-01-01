# v0.2 shared operation consolidation

Doc Status: planning

Start from `codex/writable-projections` at `8b6715e34`. Follow the
[generic contract](../metaprogramming_contract.md), [evaluation rules](../expression_evaluation.md)
and [publication contract](../authored_libraries.md). This continues the
[two G5 record cases](v02_storage_effects_g13_g19.md#cost-and-scope).

## Design and verification policy

Ordinary preparation owns permission, identity, conversion, destination,
delivery and effects on the existing AST. Resolve each physical requirement
independently. Materialize summaries for unresolved requirements and
caller-visible obligations only. Use ordinary lowering for closed operations,
including concrete values reached through projected addresses. Closedness
includes synthesized calls, defaults, lifetime, storage and cleanup. An
address alone confers no permission and may need no descriptor. Bindings
may be concrete, forwarded or composed. Diagnose unavailable providers.
Keep specialization explicit. Preserve metadata, authored and hybrid provider
equivalence, owner-private operations and published library conventions.

Advance one phase at a time after recording evidence. Use local PHP 8.5
with Xdebug off and a matching staged Runtime 2 SDK. Require LLVM 2, verify
IR with opt and execute positive cases. Compare ordinary, default shared
and explicit specialization for applicable cases, including output, stored
state, side effects, diagnostics and definition counts. For changed facts
exercise retained edit, error or deletion, recovery and fresh equivalence.
Track declaration watches through failure and retire only after readers finish.
Check strict type and expression dependencies and compiler style. Keep
qualification focused. No legacy emitters or runtimes, remote suite, implicit
specialization, new language constraints, native port or scratch budget increase.

## Sequence

Paths below are relative to compiler/. P denotes 04_analyze/prepare/,
A denotes 03_parse/structures/, L denotes 05_backend/lowering/ and E denotes
05_backend/emit_llvm_2/. File lists identify owners to review. Change a file
only when evidence shows that it needs a change.

### SG01 — Baseline and inventory

Use tests/generic_operations/{shared_cases,shared_comparisons,inventory,
counts,selection}.py, routes.php, tests/writable_projection_generics.py,
tests/writable_projections.py, root CMakeLists.txt and
[the inventory](generic_operations_inventory.tsv). Classify each decision
as remove, generalize, preserve or investigate, with an owner and reason.

Gate: reproduce 51 triples and three storage controls. Expect 21 matched
successes, 27 shared-only failures, one failure in both generic modes and two
all-mode failures. Include localSlot and fixedSlot, logical stores, managed
hash keys, explicit route counts and a baseline for preparation time and memory.

### SG02 — Separate preparation from physical collection

P/prepare.php separates symbolic context from the live collector. P/functions.php
finalizes after transfer.php and scoped validation. P/semantic_operations.php,
generics.php, iteration_observation.php and generic_routes.php keep semantic
permission independent of route availability. Extract obligation and scratch
accounting from P/element_contract.php into P/generic_requirements.php,
shared_generics.php and dedicated operation_requirements.php or
scratch_requirements.php as needed. Retain checked constants and writes.

Gate: compare existing successful plans, unused template diagnostics, later
semantic errors following physical failures, ranges, borrowed addresses,
snapshots, slot padding, buffer headers, staged scratch, boundary and overflow.
Preserve 2048 bytes, 24-byte slots, four iteration stages and callee limits.
Use semantic.php, guarantees.php, element.php, ranges.php and retained edits.

### SG03 — Resolve each physical requirement

Review types/{physical_description,physical_storage,physical_lifetime}.php,
P/{element_provider,record_projection,generic_requirements,shared_generics}.php,
L/{physical_resolver,physical_binding,projection_binding,descriptor,scalar_ir,
requirements,structured}.php and E/{descriptors,composition}.php. Bind each
ordered purpose after substitution. Validate all positions before publication.

Gate: forwarding.py, composition.py, projections.py, range_exports.py and
physical_symbolic_incremental.php plus mixed sources. Test repeated, reordered
and unused binders, permitted optional absence, missing providers, child order,
same-arity edits, library compatibility and one shared implementation.

### SG04 — Common lowering environment

L/publication.php supplies complete signatures, file slots, services and
layouts to L/function.php. L/requirements.php snapshots and merges roles,
origins and feature flags. Review L/{declarations,storage,calls,expressions,
field_places,structured}.php, E/renderer.php, P/mt_safety.php and
compiler/incremental_project.php for visibility and registration.

Gate: concrete scalar and managed layout setup, destructor availability,
multi-unit service replay, unavailable services, unchanged shared counts,
service addition/removal and recovery. Use physical_description_incremental.php,
physical_lifetime_incremental.php and targeted publication tests. Repeat cost probe.

### SG05 — Locals and lifetime

Remove migrated local guards in P/element_contract.php. Reuse P/{structures,
transfer,record_projection}.php, types/physical_lifetime.php and L/{function,
records,record_values,owners,exact_ownership,stored_value,cleanup,returns}.php.
Check E/{ownership,managed,returns}.php.

Gate: scalar, float, text, nullable, owner, concrete and mixed record locals,
symbolic copies and moves, partial initialization, early return, exact drops,
reentrant replacement, independent snapshots and edited lifetime requirements.
Concrete locals must not inflate generic scratch.

### SG06 — Expressions and control flow

Use A/{expressions,match,strings}.php and P/{semantic_operations,strings,
selector,element_contract}.php with types/conversion.php. Resolve operations
through L/{expressions,numeric,scalars,strings,control,selection,selectors,
elements}.php and E/{numeric,text,renderer}.php.

Gate: inline versus saved ternary, if and match, truth conversions, reached
and skipped effects, traps, checked casts, narrowing negatives, ordinary
text output and concatenation. Verify diagnostics and dependency policy.

### SG07 — Writable projections

Separate member location from value operation. Review A/{structs,object_access}.php,
P/{destination,record_projection,storage_effects,storage_stability,readonly,
element_contract}.php, types/{record_storage,struct}.php, L/{field_places,
expressions,records,owners,collections}.php and E/{mutation,renderer}.php.

Gate: fixedSlot, fixed and symbolic members before and after variable layout,
assignment, compound, update, conditional writes and replacement. Check stored
state, untouched members, single evaluation, readonly, alias escape, invalidating
RHS and absence of copy-back.

### SG08 — Collections and iteration

Use A/{collections,loops}.php, P/{collection_roles,collection_io,
iteration_observation,record_projection,generic_requirements,element_provider}.php,
types/{vector,hash}.php, L/{collections,element_collections,sequences,hashes,
foreach,collection_algorithms,weak_hashes}.php and E/{keys,buffers,descriptors}.php.

Gate: localSlot, concrete parameters, symbolic keys and values, mixed rows,
nested layouts, weak keys, reads, append, presence, replacement, independent
key snapshots, explicit insertion through ??=, missing keys, readonly and live
iteration, structural mutation negatives and staging limits.

### SG09 — Calls

Review A/functions.php, P/{prepare,generics,shared_generics,functions,
storage_effects,storage_stability,generic_routes}.php, L/{calls,runtime_calls,
returns,requirements,publication}.php and E/{descriptors,returns}.php.
Share ordinary arguments and consume qualified, settled callee guarantees.

Gate: ordinary, shared, mixed and explicit targets, direct two() and generic
identity calls inline versus saved, defaults, conversions, ordered effects,
cleanup, recursive forwarding, unbounded growth negatives, body-only safe
to unsafe edits and recovery. Measure preparation and invalidation again.

### SG10 — Methods and callbacks

Review A/{functions,object_access}.php, P/{methods,called_methods,object_access,
prepare,storage_stability,shared_generics}.php, types/callback.php,
L/{callables,methods,calls,collection_algorithms,publication}.php and
E/{renderer,ownership}.php. Preserve existing capture and receiver guarantees.

Gate: local and inline callbacks with scalar, reference and strong owner
captures, method predicates, live receiver mutation, exact scoped references,
later arguments, throws and escaping aliases. Assess both all-mode borrowed
parameter failures independently. Verify nested callable publication.

### SG11 — Effects, failures, workers and incremental reuse

Review P/{storage_effects,storage_stability,mt_safety,mt_traversal,
mt_provisioning,program,incremental,shared_generics}.php, compiler/{dependencies,
incremental,incremental_project,generation_cleanup}.php, 01_prepare_inputs/changes.php,
L/{handlers,cleanup,errors,returns}.php and E/{renderer,worker_binding}.php.

Gate: graph and policy edits, storage call edits, preparation and publication
recovery. Change same-arity requirements, layout, cleanup, services, effects,
worker eligibility and last demand. Compare fresh outputs and reuse. Check
exceptional construction, reverse cleanup, finally, suspension and unknown calls.
Do not infer worker safety from implementation selection.

### SG12 — Retire duplicate admission and qualify

Retire obsolete branches in P/{element_contract,prepare,generics,shared_generics,
generic_requirements,generic_routes,record_projection}.php, L/{elements,
element_collections,function,scalar_ir}.php and E/descriptors.php. Delete the
collector when its remaining responsibilities have owners. Reconcile inventory,
tools/check_{type,expression}_dependencies.php and the owning specifications.

Gate: rerun comparisons and classify every remaining restriction with evidence.
Verify both G5 cases, three storage controls, route counts, providers, scratch,
lifetime, retained recovery, strict scanners, style, LLVM verification and
cost deltas. Record unresolved cases explicitly. Passing snapshots alone does
not establish that a new producer can use existing operations without a new
generic admission branch.

## Evidence

### SG01 passed on 8b6715e34

The staged Runtime 2 SDK matched the handwritten compiler. Run
`python3 -B compiler/tests/generic_operations/shared_comparisons.py --sdk SDK`.
All 162 expectations passed locally in 125 s. The original 51 triples had
the expected split (21, 27, 1, 2). Three supplemental programs confirmed
the inline generic call gap. Six additional G5 variants confirmed both
shared rejections and successful ordinary and specialized execution.
124 programs executed with verified IR and definition counts. 38 produced
the expected diagnostics. The two shared G5 probes are the fast default.
The comparison sweep compiles each program separately for diagnostic isolation
and is on demand. Five existing projection tests, graph edits, range edits,
Integer guarantees, Element providers, style and strict dependency checks
passed. Inventory reconciled 124 static decisions and 174 distinct route
reasons at 182 site/reason pairs.

With Xdebug off, `php compiler/tests/generic_operations/preparation_cost.php SDK/compiler`
measured 1.253 ms median fresh collection and preparation for the relay
fixture (51 samples after five warmups), 20,541,808 bytes process peak
including the semantic checks. This is a local observation, not an end-to-end
benchmark or regression threshold.

### SG02 passed

Sparse authorization and borrow observation now survive a collector decline.
The new operation_requirements collects checked constants, parameter writes,
descriptor needs, relay positions and call edges. shared_scratch owns frame
charges and padded bounds. Element_Contract still selects legacy shapes during
migration. The extracted collector performs no expression dispatch.

Compared 35 plan summaries from successful non-collection preparation probes
against the SG01 SDK. Ordered conventions, uses, destinations, worker values,
writes and range keys matched. Five executable shared projection cases and
eight shared child cases passed on the updated SDK. Requirements, scratch
(85/86 fixed and 64/65 padded slots), trusted and untrusted sparse contexts,
Element providers, semantic checks, 651 Integer calculations, graph and range
edit/recovery, inventory, strict dependency and style checks passed. The
isolated range fixture uses the default preparation policy as its standalone
declaration has no baseline projected plan. Range edits also ran through the
Runtime 2 SDK. Revisit this difference with projected conversions in SG06.

### SG03 passed

Closed, direct scalar child operations can now bind a local provider alongside
forwarded parameters. Managed snapshots, stride and destination overrides
still require their own physical proofs. Exact word operands use independent
normalized argument storage. The forwarding flag still identifies argument
delivery context. It no longer selects every provider's source. Projection
fingerprints include member and destination.

Mixed, reversed, repeated, entirely fixed and transitive child calls returned
`238:18:240:-18:3:-256` with verified LLVM IR. No forwarding-only word
descriptor remained on outer signatures. Invalid providers failed before
publication. Range exports smoke, symbolic descriptions, graph edits,
permuted forwarding, compound composition, 10 projected bodies with 20
explicit specializations and zero implicit instances, five generic projection
cases and 14 shared comparison cases passed. The old symbolic incremental
driver references the retired emitter. Used mixed_edits.php with the Runtime 2
retained driver for same-arity argument reorder, deletion, recovery and no-op
reuse. Both strict scanners and style passed.

### SG04 passed

Ordinary functions and shared implementations now use a single lowering
worker factory. Each shared body collects independent service uses and
merges them, including all feature flags and diagnostic origins, into each
consumer. Closed signature layouts and embedded destructors register without
constructing open record layouts. During integration the dense service check
attempted to materialize an unresolved T. It now leaves open element service
selection to concrete descriptor publication. The projection regression
then passed.

Verified closed and open layouts, two Tag cleanups, opt verification,
service removal and restoration, visible policy edits, graph edits, checked
shifts, mixed bindings, 10 projected bodies, 10 shared dense algorithms,
keyed operations, 63 value controls, reentrant replacement and failures.
Worker admission passed two positive and two negative caller-segment cases,
without claiming native threading coverage. Strict dependency and style
checks passed. The SG01 cost probe measured 0.970 ms median and 20,561,864
bytes process peak on this run. Timing noise precludes a speedup claim.

### SG05 verified locally

Preparation publishes ordinary storage for closed initializers. This avoids
descriptor scratch for concrete locals. A saved projected row instead carries
its member requirements through the snapshot. Verified scalar, float, nullable,
default, independent copy, managed, shared owner and thrown initialization
in ordinary and shared bodies. Destructor order, early exit and preserved
caller result matched. Replacement of a saved mixed row produced abcabc91 in
all three modes with verified IR and left the original row unchanged.
Changing only the local type through managed layout, inaccessible destructor,
recovery and restoration matched fresh output. Strict scans, style and inventory
passed. The localSlot case now reaches the collection literal (SG08). Explicit
constructor calls that depend on a binder still need SG09 call collection.

### SG06 verified locally

Collect requirements on both possible branches of a prepared conditional,
match or lazy expression. Runtime selection remains in ordinary lowering.
Literal evaluation needs no operand binding even when the value needs cleanup.
Narrow closed Integer arguments carry the exact input width to the child
without adding a binder or changing reference conventions.

All 20 expression programs passed, including four expected runtime failures
for reached division and narrowing. Eight shared child comparisons passed,
including byte, int16, uint32 and the intentionally invalid unconstrained
narrowing of T. Verified text concatenation, output, worker restrictions,
managed values, range edits, mixed forwarding and edits, graph and policy
edits, methods, 10 projected bodies, strict dependency checks and style.
Old negative controls based on echo now exercise unsupported handlers.

### SG07 verified locally

A closed collection parameter lends a whole ordinary place. A mixed row
uses the descriptor ordinal to select a field and its prepared operation
to mutate the place. Closed receiver calls register their own method demand.
An isolated read caught a missing demand masked by an unrelated caller read.
The G5 fixedSlot probe now returns and stores 5. The localSlot probe still
reaches the SG08 owner literal decision.

Verified 26 member programs, 15 shared field comparisons and both G5
expectations. These cover narrow signed wrap, selection, skipped invalid
index, managed replacement, unrelated members, single evaluation, missing
key, readonly and invalidating RHS. Retained layout reordering, readonly
error and recovery matched fresh output across 25 verified LLVM units.
Composition, projections, dense and keyed checks and the five G5 generic
storage regressions passed, as did strict scans, style and inventory.
The closed reference loop currently lacks a summary and moves to SG08.

### SG08 verified locally

A closed collection uses ordinary layout and ownership independently of a
symbolic enclosing function. The receiver of a generated literal initializer
comes from its owning literal. A live iteration binding retains that same
storage convention. Record and scalar local storage can be ordinary even
when initializer operands still need collection. Weak identity services
follow publication of a shared user and retire with the last user.

Both G5 cases passed in all three modes. Thirteen ordinary/shared collection
pairs covered borrowed words and records, live and read iteration, key
reassignment, append, nested reads, explicit insertion, missing keys,
invalidation and weak values. Retained provider changes and removal matched
fresh builds with 30 verified units. Also verified projected and dense
algorithms, keyed fallback, presence, forwarding, managed selected text,
scratch limits, dependency policy, inventory and style.

### SG09 verified locally

Ordinary free calls and constructors use their prepared argument delivery.
A fully bound child obtains its own providers. Open arguments still forward
the caller's providers. Explicit concrete specializations follow reachable
demand and retire with it. Scalar projection guarantees are rechecked
after edits to the live generic family.

Fifteen ordinary/shared pairs passed including named effects, defaults,
cleanup, Element callers and closed managed results. Verified explicit
policy, permutations, growth, mixed providers, ranges, composition, graph
edits, call removal and recovery, alias invalidation and scalar projection
edits (24 call and 28 projection IR units). Strict scanners, inventory,
style and whitespace passed. Fresh relay preparation measured 0.913 ms
median and 20,620,728 bytes process peak. The local call edit fixture
took 0.96 s including fresh controls and verification, not isolated
invalidation time.

### SG10 verified locally

Closed callable environments use ordinary lexical capture and publication.
An open capture or receiver borrow still needs a provider. The shared
callback parameter adapter is selected only for its own binding. A mutable
borrowed collection root must pass the alias and callee proof used for
shared fields. Both original parameter failures now execute in all three
modes with independently verified stored state.

Thirteen ordinary/shared callable pairs cover local and inline captures,
nested definitions, an owner method predicate, reference effects, parameter
and local callbacks together, later arguments, throw and escape. Eleven
receiver pairs cover alias replacement, readonly, throw and stored state.
Existing symbolic callbacks, methods, worker environment, keyed operations,
strict scans, inventory and style passed.

### SG11 verified locally

A protected region uses ordinary handlers, including the caught binding,
rethrow and dynamic messages. Suspension in a handler and a cancellable
managed return without guarded storage remain separate provider failures.
Shared worker-local eligibility now uses the direct worker rule. Previously,
a managed string local in a transitive helper escaped the worker restriction.

Eleven ordinary/shared effect pairs passed, including reverse cleanup,
nested finalizers, failed construction and retained caller state. Sixteen
retained edits matched fresh preparation and verified 65 IR files, including
worker rejection and restoration. Worker helpers, replacement, storage calls,
graph, policy and the migrated negative controls passed. The unified-record
driver hardcodes a retired backend. Its changed cases ran through the Runtime 2
edit harness. Both dependency scans, inventory and style passed.

### SG12 verified locally

Existing expression producers now publish operand reads and result deliveries
through `collect_inputs()`. A literal needs no inputs. A continued comparison
owns only its new operand. Selections collect all potential edges while
lowering keeps evaluation lazy. The collector no longer recognizes separate
signed literals, local-only word reads, unary, match or ternary shapes, or
rechecks a second list of binary operator permissions. Fixed parameters of
a whole-value body now supply ordinary reads. Additional pairs exercised
Elvis, indexed presence, fixed parameters and managed child operands.

One further comparison found an undefined symbol when a shared method
called an explicitly specialized free function. Resolve shared method and
free function demand together until no reachable caller remains unvisited.
A dormant signature is insufficient to publish a method or its children.
The final call fixture covered 15 edits and verified 60 LLVM units, including
an unused and restored relay through a concrete receiver. No implicit
specialization was observed.

Reproduced on the final staged SDK with Xdebug disabled, using
`python3 -B compiler/tests/generic_operations/shared_comparisons.py --sdk SDK --mode MODE`
for each mode. All 168 expectations passed. The 58 ordinary programs ran.
Each generic mode ran 54 programs and rejected one. All 166 executions
matched output and status, passed opt verification and matched the expected
probe definition counts. Both G5 cases and all three supplemental storage
controls passed. Of the original 51 triples, 50 now execute in every mode.
The remaining direct `(byte)$z` cast from symbolic T is outside the Integer
conversion guarantee in both generic modes. Convert through the integer
word when an explicit narrowing check is intended.

The final focused checks also covered the six retained edit drivers,
graph and policy edits, mixed providers, checked ranges, scratch limits,
worker eligibility, managed replacement, dense and keyed operations,
callbacks, explicit method counts, projection controls and service replay.
Both strict dependency scans passed on 464 units and style on 710 files.
The relay preparation probe measured 0.946 ms median with a 20,647,216-byte
process peak, compared with 1.253 ms and 20,541,808 bytes at SG01. This
small local observation cannot establish an end-to-end speedup.

### Boundaries at SG12

This section describes the SG12 baseline. See the [retirement
record](v02_element_contract_retirement.md) for subsequent changes and
current restrictions.

The [decision inventory](generic_operations_inventory.tsv) records 148
static decisions and 169 distinct route reasons across 178 site/reason
pairs. The 198 preserve and 119 generalize labels classify decisions,
including changes already made. They are neither test counts nor a claim
that every representation is supported. Refresh review locations with
`python3 -B compiler/tests/generic_operations/inventory.py --update-lines`.
The normal check detects changed route counts, missing scopes and stale
anchors. It cannot find all semantic restrictions by syntax alone.

At SG12 Element_Contract was the collector for projected layouts, physical
call conventions, snapshot and scratch requirements. Its remaining
unclassified expression and statement fallbacks still decline an unsupported
physical plan. In particular open closure environments, specialized calls
with unresolved arguments, some composed row and collection transports,
suspending handlers and managed returns crossing a cancelling finalizer
without guarded result storage need additional providers or proofs.
Missing lifetime evidence, readonly writes, unsupported capabilities and
frame overflow remain errors. No broader language permission follows
from the comparison results. Full qualification and the v0.3 port are
outside this local pass.
