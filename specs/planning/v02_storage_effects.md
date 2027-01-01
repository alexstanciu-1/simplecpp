# v0.2 storage effects and writable projections

Doc Status: planning

Branch `codex/writable-projections`, baseline `3fe6ee53f`. Continue the
[projection handoff](v02_generalization_worker_handoff.md) under the
[evaluation contract](../expression_evaluation.md). Keep the native v0.3
port on hold. [Decision inventory](v02_storage_effects_inventory.md).

## Design

Existing prepared producers describe the effects of evaluation on demand.
Consumers name the storage that must survive and for how long. A new
producer supplying sufficient evidence should work without consumer edits.
Keep assignability, visibility, readonly, representation and capability
checks independent. Use existing binding identities, field relationships,
writable iteration origins and checked provider slots. Different local names
for shared handles do not prove disjointness. A proven independent scalar
local can change during an interior borrow.

Distinguish reads, writes, replacement, structural change, release, re-entry,
escape, suspension and unknown effects. A possible trap alone does not move
storage. Include implicit conversions, receiver and selector evaluation,
materialization, calls and cleanup. Join reachable lazy alternatives without
executing either during analysis. Stop at the first unproven effect. Do not
cache across preparation revisions without dependency tracking. Pre-binding
unique-owner guards cannot depend on settled operations.

For a field store protect the slot through later selectors and the RHS.
Protect a read-modify-write from the initial read. Protect an iteration for
its active body and a call through remaining operands, execution and cleanup.
Retaining an owner cannot prevent relocation. Never retarget a live borrow
after an invalidating RHS. Only explicit conditional insertion can initialize
a missing row and reselect it with its saved key after fallback effects.

## Sequence and exit gates

Paths start at compiler/ unless qualified. Run each gate locally on C++ and
the refreshed Runtime 2 LLVM 2 SDK before advancing. Record disagreements
and distinguish missing capability, missing proof and real lifetime hazards.

1. **G6 inventory.** Review 03_parse/structures, 04_analyze/prepare, types,
   05_backend/{lowering,emit_cpp,emit_llvm_2}. Account for each storage
   decision and its migration. Baseline all eight writable_projections.py
   groups plus paired local and field reads, loops and method reproducers.
2. **G7 observation.** Add 04_analyze/prepare/{storage_effects,storage_stability}.php
   and register in boot.php. Use 03_parse/structures/{abstract,common,literals,
   expressions,match,structs,collections,strings,functions,blocks,loops,yield}.php,
   types/{conversion,definition}.php and prepare/{prepare,incremental}.php
   as owners of their respective evidence. Default unknown, compare previous
   admissions, verify checked traps, aliasing, pre-binding, conversions,
   mutations, suspension and reset. No unintended change to G6 outcomes.
3. **G8 reads.** Migrate field, index and RHS proof in structures/{structs,
   collections,expressions,match}.php and prepare/prepare.php. Audit lowering/
   {owners,field_places,collections}.php. Compare direct and saved operands,
   unary, cast, lazy and keyed reads. Check siblings, selector counts,
   missing before RHS, explicit insertion, readonly and invalidation.
4. **G9 iteration.** Migrate writable checks in prepare/iteration_observation.php
   and prepare.php to statement observation. Keep independent optimization
   eligibility. Check structures/{loops,common,structs,expressions,blocks}.php
   and lowering/{foreach,cleanup}.php. Require accumulator 3 and stored field
   2, nested blocks, exits, aliases, callbacks, escape and invalidation controls.
5. **G10 calls.** In prepare/{functions,methods,called_methods,prepare,incremental}.php
   and structures/functions.php prove bounded direct call effects, then
   migrate receiver and reference binding. Check lowering/{calls,methods,
   owners}.php. Require returned and reread 2, keyed receivers, reference
   mutation, argument and alias controls, unknown calls, escape, suspension,
   and safe to unsafe to repaired callee edits with unchanged callers.
6. **G11 audit.** Revisit the inventory, prepare/{semantic_operations,
   generic_requirements,generic_routes,shared_generics,element_contract,
   element_provider,authored_roles,collection_roles}.php, lowering/{physical_resolver,
   descriptor,projection_binding,elements,expressions,selection,collections,
   element_collections,field_places,owners,foreach,calls,methods,storage,cleanup,
   effects}.php, emit_cpp/{function,generics,hashes,sequences}.php and
   emit_llvm_2/{renderer,mutation,ownership,managed,descriptors,sparse_provider}.php.
   Remove duplicate admission, retain physical checks. Compare concrete,
   symbolic, metadata, authored and hybrid guarantees. Run strict expression
   and type audits. Keep G5 open until all findings have evidence.
7. **G12 qualification.** Extend tests/{writable_projections,writable_inline_paths,
   storage_effects}.py and root CMakeLists.txt as needed. Reconcile the 66
   original observations, 34 existing cases and handoff comparisons by case,
   recording untested or unsupported layouts separately. Compare output,
   effects, failure reasons, stored state and fresh versus retained repairs.
   Verify generated LLVM units with opt-18. Focused local runs only.

## Evidence

Append phase results here as gates pass. No full regression run is planned.

### G6

At 3fe6ee53f all eight projection groups passed locally on C++ and freshly
staged LLVM 2 (34 cases each). Eight independent handoff probes per backend
agreed. The local self-read stored 2, local iteration produced 3 and 2, and
the local method returned and stored 2. Both offset reads, the field-rooted
self-read, field loop and field receiver failed at their expected guards.

### G7

The transient observer replaces recursive Boolean overrides. The compatibility
query starts a fresh selection proof. Existing checked arithmetic also observes
operand conversions. Unknown operations stop traversal. Block traversal, loop
transfers and suspension are established before enabling writable body admission.
All G6 observations matched on both publications. Inline matrix, bounds and
edit checks, generic semantic checks including conflict isolation, both strict
dependency scans and compiler style passed locally.

### G8

All three shared-read reproducers now store 2 on C++ and freshly staged
LLVM 2. A paired regression also checks the saved offset, conditional cast,
keyed compound and untouched managed sibling. Effects, roots, missing,
ensure and generic groups passed, including invalidating RHS controls.
Rechecked effects, ensure and inline matrix, bounds and edits after moving
the branch proof behind conversion selection. The handoff loop and method
rejections are still present at this gate.

### G9

Writable field loops now observe statements and consumed mutations through
the same proof. Removed the three writable statement and value classifiers.
Read-only optimization remains separate. Roots, loop and effects passed
on both backends (20 cases each), including 3:2 before owner destruction,
nested accumulation, continue, keyed access, alias append and replacement,
setter restrictions, callbacks and exceptional exits. Both strict dependency
scans, generic semantic checks and PHP style passed.

### G10

Publish a bounded summary from the prepared callee. Check live projected
calls after implementation settlement on initial and incremental preparation.
Keep local ownership as an independent proof. A direct, checked shared field
can now supply the scoped receiver, record or exact scalar reference.
All eight G6 comparisons execute on both backends. Methods, references and
roots passed, including keyed and positional selectors, readonly and mutable
scalar references, both conditional destinations, unknown bodies and remaining
argument rejection. Both callee edit sequences failed and recovered identically
to fresh compilation with the unchanged caller retained on both publications.
Nested calls remain conservative. The summary does not follow a call graph.

### G11

Resolved the review findings on omitted constructor defaults, symbolic
Integer locals, key and position conversion, and the remaining lowering
override for a field destination. The five focused groups ran 35 cases per
backend. Inline matrix, bounds and edits passed. Generic projection checks
reported 10 shared bodies and 20 explicit specializations on each backend
with no implicit instances. Provider composition, hybrid publication including
forwarded observer mutation, descriptor and semantic checks passed. The two
extra native field checks initially lacked libscpp_llvm_support.a and passed
after building that local target. Five nested field checks passed across
PHP, C++, JS, ownership and last-owner paths. Both strict dependency checks
and style passed. See the [disposition](v02_storage_effects_inventory.md#g11-disposition).
