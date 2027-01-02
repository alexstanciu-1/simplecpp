# C04 Writable destinations, ownership and lifetime

Doc Status: planning

Baseline 993defacb on codex/compiler-stage-skeleton. PHS with Runtime 2
and LLVM 2. Preserve ordinary, shared and explicit compilation, C01 settlement,
C02 argument maps and C03 expression uses. Reuse prepared occurrences and
existing physical places. Keep source diagnostics in preparation, physical
decisions in lowering and translation and consistency checks in emission.

## Sequence and ownership

A owns compiler/04_analyze/prepare, B owns compiler/05_backend/lowering
and C owns compiler/05_backend/emit_llvm_2. Integration owns wiring,
regressions, cross-stage review and one verified commit per increment.
Consolidate existing mechanisms before moving decisions within each step.

| Step | A | B | C | Gate |
|---|---|---|---|---|
| C04.1 | Inventory destination.php, assignments.php, storage_stability.php and borrowing.php | Trace destinations.php, assignments.php, field_places.php and selection.php | Trace mutation.php, ownership.php, cleanup.php and storage.php | Register shared_destinations.py, compare modes, definitions, effects, diagnostics and verified IR |
| C04.2 | storage_origin.php, prepare.php and existing AST binding helpers | destinations.php and field_places.php | storage.php and verification.php | Distinguish frame slots, aliases, captures, fields, indices and writable iteration, validate storage identities |
| C04.3 | storage_dependency.php, storage_stability.php, storage_effects.php and iteration_observation.php | physical_value.php and cleanup.php | ownership.php and cleanup.php | Protect identity, backing, presence, address and payload through nested selectors and invalidating RHS effects |
| C04.4 | arguments.php, borrowing.php, called_methods.php, storage_stability.php and incremental.php | arguments.php, calls.php and delivery.php | calls.php, signatures.php and cleanup.php | Formal-relative effects, later arguments, escapes and body edits with compiler/compiler/dependencies.php, retained vs fresh recovery |
| C04.5 | semantic_destination.php, assignments.php, selection.php and expressions.php | physical_selection.php, destinations.php, selection.php, selectors.php and field_places.php | instructions.php, mutation.php and verification.php | Nested lazy selections, writable results and selectors evaluated once |
| C04.6 | assignments.php, operators.php, conversions.php and ownership.php | physical_destination.php, assignments.php, collections.php, element_collections.php, hashes.php and records.php | mutation.php, managed.php and ownership.php | Common read, borrow, construct and commit for updates, snapshots, missing keys and explicit insertion |
| C04.7 | ownership.php, transfer.php, construction.php and borrowing.php | cleanup.php, exact_ownership.php, stored_value.php, scratch.php and scratch_frame.php | cleanup.php, ownership.php, storage.php and renderer.php | Rollback, self-assignment, destructor re-entry, finally cancellation, scratch limits and Valgrind |
| C04.8 | Reconcile semantic classifiers | Remove redundant routes | Verify encoding boundaries | Stage and dependency audits, C01–03 controls, signature comparisons, shared and storage matrices, measurements and default suite at 24 jobs on dev002 |

Keep checks focused and local through C04.7. Preserve genuine borrow and
capability restrictions. Retaining a shared object protects its identity,
without guaranteeing stability of its collection backing. Never repair an
invalidated interior borrow by reselecting a key. Leave collection provider
redesign to C05.

## C04.1 baseline

Preparation's Destination_Plan is a terminal append optimization. The actual
write checks span assignments.php and prepare.php. Reference captures share
provenance with their source, while the current frame still owns its binding.
Storage_Stability retains the first conflict and successful call watches.

Four lowered_owner_member constructions repeat row offset projection.
selected_reference, selected_mutation and selected_snapshot repeat selection
tests. Preserve staged rollback and distinguish replacement from a live borrow.
LLVM descriptors.php chooses commit behavior, cleanup.php interprets some
physical ownership facts and storage.php can conflate missing descriptor
metadata with an explicit null. Static slots may omit forwarding. Resumable writes in generators.php select ownership separately. Dense compaction in mutation.php belongs to C05.

Nine focused comparisons passed. The managed inline field printed IRlive|4,
the keyed post-increment printed K2|3 and the alias invalidation failed during
preparation without IR in each mode. Verified successful modules and actual
definition counts. Stage, dependency, signature, retained graph, visit count
and Unit IR controls matched C03.

## C04.2 storage origins

Storage_Origin queries settled leaves and compares frame bindings, preserving
the distinct provenance of reference captures. Relations concern slots only.
Four row member projections now use member_place. LLVM verification rejects
known consuming aliases and inconsistent scratch groups while permitting
borrowed self-replacement. No runtime pointer comparison was added.

Three origin comparisons printed I7|28|1 with verified definitions and IR.
Capture, reference-return, writable edit recovery, malformed plan, stage,
strict dependency, signature, visit and Unit IR checks passed.

## C04.3 survival intervals

Each transient proof carries its selected occurrence, interval and live
requirements. Identity drives retention, backing drives interior proof and
the iteration interval permits in-place changes to the current payload.
A separate proof covers each protected selector. Unknown hazards still fail.
Lowering shares cleanup registration for initialized owners, weak locks
and checked receiver snapshots, including suspended method and field uses.

The retained receiver printed KRD5S2D22 and the throwing path KXD2C2D22 in
all three modes. Invalidating inline aliases still failed before emission.
Owner IR ordering, weak-key values, hazards, strict scans, retained graph,
signature, stage and Unit IR gates passed. A standalone aliased owner run
returned 7 with one allocation, one free and zero Valgrind errors.

## C04.4 call intervals

A direct helper applied to a detached scalar reference originally failed
the RHS proof even when the helper only incremented that scalar. Map written
arguments to formal slots and treat mutable references as possible writes,
readonly references as reads. Check exact named storage, scalar cleanup,
value defaults and conversions. Follow the existing transitive edges and
revalidate live bodies after edits. Interior borrows still require a direct
callee guarantee. Indirect calls and recursive proof cycles remain conservative.

Lowering shares exact borrowed input delivery, preserving value snapshots
and specialized width handling. LLVM rejects missing or numeric address
operands before encoding. The Unit control caught a local name shadowing
the forwarded signature during development. The final IR hashes matched.

Named, forwarded, throwing and branch-selected inputs passed 12 comparisons.
The four relay edits and prior method, reference, loop and ordinary edit
histories matched fresh compilation. Cycle, alias and later-argument negatives,
stage, policy, inventory, visit and signature controls passed.

## C04.5 reachable selection and borrowed owners

Semantic_Destination shares reachable leaves, prior selections and receiver
requirements. Lowered_Physical_Selection uses distinct missing and false edges.
The existing revision-bound Destination_Plan remains an optional append
candidate query. Runtime 2 publishes no fused provider. Verified unchanged
plan reuse, deselection and ordinary fallback. Equal-depth successors must
agree on their cleanup stop.

A new differential check exposed early retirement in a selected reference.
With visit(flag ? owner.field : local, replace(owner)), the original owner
was destroyed before visit. Preparation now records retention during binding.
A call-scoped guard holds only the winning shared receiver through invocation
or unwind. Both branches of rebind and throwing match passed in three modes,
including destructor order and stored mutation. Both shared cases passed
Valgrind. Nested match, coalescing, Elvis, managed and reselected destinations,
reference-mode edits, verified IR, strict scans, signature and Unit gates passed.

## C04.6 physical destinations

Semantic_Destination classifies the current operation and provider.
Storage_Requirements consumes each original selection once and reuses the
prepared write for its leaf. Lowered_Physical_Destination owns slot steps
and checked numeric results. Indexed providers keep their saved receiver,
key, insertion and revalidation rules. Numeric continuations no longer
need a synthetic scratch slot just to compute a value.

Physical_Resolver chooses normalization for a narrow staged element going
into a word. Both commit forms pass width and signedness to LLVM. Other
commits exchange and retire. Dynamic member adjustment remains conditional.

Nine comparisons verified chaining, existing-key conditional insertion and
inline fields. Shared replacement, missing-after-erase, failed RHS and lazy
insertion passed, along with reselect, edit recovery, descriptor IR checks,
Valgrind on the commit fixture, stage, signature, visit and Unit IR gates.
Three newly separated requirement methods are tracked by the inventory.

## C04.7 ownership and rollback

Preparation records consumption once for normal and exceptional exits.
The field assignment owns its identity-transfer evidence and clears it
alongside conversion and replacement. Exact ownership now requires the
guarded factory to transfer completion into a distinct local slot. Escapes,
missing guards and mismatched types keep ordinary cleanup. Shared bodies
retain descriptor-based retirement. Lowering binds private discard companions
and validates scratch lifetime marks and backing membership. LLVM reads
staging from the completed frame.

Self-assignment and failed replacement matched in all three modes. Four
focused Valgrind cases passed, including rebind and unwind. The staged
1,048-byte fixture passed on success and in two local experiments forcing
each copy to fail. All three freed their allocation. Re-entry, pending return
cancellation, checked extraction and repeated take passed. Sequential and
finally cases each used one 1,032-byte backing, 2,048 bytes fit and 2,064
bytes rejected. The cap and existing staging policy are unchanged. Stage,
inventory, signature, visit, Unit IR and strict dependency checks passed.

## C04.8 boundary review

The final comparison exposed two independent decisions in an expression
such as `(($n=null) ?? $x)++`. Shared preparation requested a second
provider for the mutation arm. Ordinary lowering lost the missing edge
when continuing the mutation. Fresh leaves now introduce provider demands
and the mutation keeps its own. Lowering tests the committed carrier before
taking the payload. Presence and truth stay separate even when an inner
Elvis selects a plain zero. A consumed postfix result keeps the old scalar.

A second probe cleared a nullable integer through a reference during the
RHS. With an initial 1 and a helper returning 7, replacement and compound
assignment both left the slot absent. The split scalar now publishes presence
after successful payload commit, yielding 7 and 8 respectively. A throwing
helper still leaves its clear visible. This requires stable inline storage.
It grants no permission to reuse a displaced collection address.

Exact rollback requires the same guarded allocation across nested regions.
A same-type replacement, empty write, alias or overwritten factory invalidates
the proof. An unrelated inner write preserves it. This is a local optimization.
Ordinary guarded cleanup remains available when the proof fails.

The three stage guides now identify the decision owners. M07 and M08 have
8 and 21 verified actions respectively and none pending. Across all stages
157 actions are verified and 11 remain. The 60 physical signatures, visit
counts and Unit IR controls matched. Both strict dependency checks covered
525 PHP units and templates with zero migration sites. Seven focused shared
Valgrind runs covered rebind, unwind, self-assignment, failed replacement,
two RHS alias paths and reverse nesting.

Indirect calls and cyclic guarantees stay conservative. Projected borrows
require proof through the last use on every reached path. Replacement via
a checked provider and a live interior address remain distinct. C05 owns
collection provider consolidation. No Runtime 2 changes or new staging
policy were needed.

### Qualification

The first remote upload omitted the NG inventory used by storage_observers.
Restored the input and verified all 4,895 staged files against the local
candidate before a clean rerun on dev002 with PHP 8.5.12. At 24 jobs all
156 Runtime 2 SDK default tests, 23 supplementary compiler checks and 55
on-demand shared and storage matrices passed. This covers the supported
SDK and compiler selection. Historical targets were outside the run.

The destination matrix ran 29 cases in ordinary, shared and explicit modes.
84 executions matched output and definition checks with verified LLVM.
Three invalidating alias programs failed during preparation as required.
All 18 isolated reruns passed. The same seven known slow tests exceeded
three seconds (3.52–6.54 s) in isolation. No registrations changed.
Five fresh preparation medians ranged from 0.648 to 0.656 ms with a process
peak of 21,891,048 bytes.

## Deferred debt — Interior references across structural mutation

BP01 retains the [storage survival requirement](../expression_evaluation.md).
For `update($s->rows[0]->n, $s)`, keep rejecting a call that can invalidate
the borrowed field before its last use. No new reference semantics are approved.

Revisit whether a reference identifies storage, an element or a logical
position. Evaluate retaining detached backing on whole collection replacement
separately from removal, shifting and reallocation. Keeping an allocation
alive alone does not preserve the initialized element or its identity.

Compare increments through a live reference after replacement, removal of
the selected or a preceding element, and append with and without spare
capacity. Require consistent observable results across capacities. Measure
copying, allocation, retained memory and destructor timing, including unwind,
aliases, inline storage and descriptor-backed values. Preserve direct address
delivery for proven stable borrows. See the [buffer contract](../buffer_storage.md).
