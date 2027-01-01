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

Paths start at compiler/ unless qualified. For work after `af4a3f7fd`, follow
the [LLVM 2 support decision](../developer_workflow.md#supported-emission-target).
Run focused checks against a refreshed [Runtime 2 SDK](../developer_workflow.md#supported-runtime)
and verify generated IR. Exclude the obsolete `runtime/` and `runtime_next/`
implementations from qualification.
Earlier comparisons with the legacy C++ emitter document the original G6–G12
qualification. C++ emission differences no longer block consolidation.
Distinguish missing capability, missing proof and real lifetime hazards.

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

### G12 differential qualification

The final local C++ selection passed all 13 CTest groups. The equivalent
13 groups passed directly against the refreshed staged LLVM 2 SDK. These
include 47 projection cases in eight groups per backend, two storage
comparisons, method and reference edit histories, and the inline-path
matrix, bounds and edit groups. The staged projection harness verifies
generated LLVM units with opt-18. Strict type and expression dependency
checks passed against both publications. The style check passed across
694 PHP files. No full suite, remote run or full 66-program rerun.

The [projection fixture](../../compiler/tests/writable_projections.py)
and its sibling groups cover reads, calls, references, ensure, generics,
loops, roots and missing keys. [Storage comparisons](../../compiler/tests/storage_effects.py)
also check the owner and saved-value traces, copy isolation, conditional
argument delivery and a single evaluated string key. [Body edits](../../compiler/tests/storage_call_edits.py)
compare diagnostics and output products with fresh preparation, protect the
last successful publication, check unchanged caller identity and verify
no pending work after repair.

The handoff's 22 probes (16 executions and six restrictions), 14 comparisons
and five method/missing-key checks are historical observations from the
reviewer. Individual program manifests were not supplied for those three
sets. The paired eight local/field programs, selector counters, caller edits,
alias rereads and missing-key checks exercise the described differences.
Do not add those reported counts to the current fixture count.

### Original 66 observations

Case mapping reviewed at `7dbd8616a` and supplemented with focused probes at `15cd1b466`. Each brace expands to one case per alternative. Counts refer to distinct appendix programs. Fixture names identify comparable operations in `compiler/tests/`. They do not establish a fresh run of the appendix. The original 33 executions and 33 rejections belong to the merge baseline.

| Appendix cases | Count | Current disposition and focused evidence |
|---|---:|---|
| `{vec,field}_{set,compound,post,deep,text}` | 10 | Supported. `writable_inline_paths.py` matrix exercises local and retained field vectors, managed siblings, nested updates and stored results. `inline_vector_field_write.phs` checks nested assignment and selector counts. |
| `map_{set,compound,post,deep,text}` | 5 | Supported with an existing checked slot. `effects`, `shared-read`, `ensure_managed_record`, `ensure_record` and `shared_managed` cover related keyed operations. Some use string keys or explicit insertion. `missing-int` and `missing-string` require failure without insertion. |
| `{vec,map}_ref`, `field_ref` | 3 | Supported for exact scoped scalar references. `references` covers local vector and string-key hash. G10 `shared-scalar-selection` covers both shared paths. `alias`, `later-argument` and `shared-reference-unknown` retain lifetime checks. |
| `{vec,map}_loop_{set,compound,post,deep,text}` | 10 | Supported. `loop-fields` tests both collections, earlier copies, nested assignment, consumed numeric updates and managed replacement. |
| `field_loop_{set,compound,post,deep,text}` | 5 | Supported for bounded synchronous bodies on a named shared owner. `field_owner`, `independent-local` and `nested-local` cover representative operations. `field_alias_*` rejects replacement, append and unproved calls. |
| `{vec,map,field}_loop_ref` | 3 | Originally restricted. G17 now supports exact scoped field borrows. See `loop-field-borrow` and `loop-calls` for LLVM 2 evidence. |
| `rhs_{literal,arith,branch,local,paren,member}`, `proof_{local_member,test,neg,cast,read_index}` | 11 | Supported by operation. `effects`, `shared-read` and `writable_inline_edits.php` exercise scalar reads, arithmetic, casts, negation, both conditional paths and checked reads. |
| `rhs_fn`, `call` | 2 | Originally restricted. G16 now supports proven direct helpers. See `direct-helpers`, `ensure_direct_rhs` and `ensure_unstable_rhs` for success and invalidation controls. |
| `invalidating`, `readonly` | 2 | Restricted. `writable_inline_edits.php` rejects collection replacement during RHS evaluation and writing through a const reference. |
| `cb_{inline,local,named}` | 3 | Supported controls. `generic_operations/callbacks.py` compares capture-free callback forms through direct, shared and specialized routes. |
| `owner`, `temp`, `copy` | 3 | Both backends produced `O:2:0:A`, `V:2:0:A` and `:1:0:A` respectively. |
| `read`, `arg_{inline,indexed,local,branch}` | 5 | Both backends produced `A:1:0:A` for the field read and `A` for each argument. |
| `generic`, `saved`, `arg_generic` | 3 | Staged LLVM 2 produced `A:1:0:A`, `A:1:0:A` and `A`. Native C++ rejected all three during descriptor binding, including on the original baseline. |
| `proof_trap` | 1 | Both produced 0 for 1 divided by 2. This does not exercise a zero divisor. |
| **Total** | **66** | **Historical checkpoint with 47 mapped by operation, seven exact negative controls, nine further paired successes and three backend differences.** |

The 19 exact follow-up comparisons used the appendix sources on staged
LLVM 2 with numeric support. The resident C++ runner adds its expected
exit code 8. The 47 operation mappings are not 47 additional executions.

### Separate native transport follow-up

Reproduce with the appendix's `get<Slot>` and the mixed `Slot` containing
integer, string and nested `Meta`. An ordinary `read` passes. Both direct
and saved generic results fail at `plan.provider` in the native publication.
Confirmed on `3fe6ee53f` as well as this branch, including a separate
current check using the numeric manifest. `generic_call_binding::supplies`
in `compiler/04_analyze/prepare/generics.php` requires dense-vector transfer
and value transport. The nested record exceeds the plain-slot guarantee
in `compiler/types/physical_storage.php`. `Element_Provider::fixed_slot`
does not supply the mixed managed snapshot either. Qualify copying,
retirement and descriptor delivery together before widening either gate.
The [LLVM 2 support decision](../developer_workflow.md#supported-emission-target)
closes this G5 transport difference and the C++-only nested hash layout gap
below as obsolete. No silent specialization or copy-back workaround was added.
The shared preparation and LLVM 2 audit remains open for other provider
combinations and slots spanning suspension.

Outside the 66, the handoff reports a native C++ outer layout gap for `hash<hash<Item,string>,string>` with inline records, even for declaration alone. The staged provider admitted it. `ensure_nested_row` and `ensure_nested_storage` exercise other layouts. The ordinary non-generic call binding in a shared generic body is also separate from the shared generic returned-key fixture. Keep these questions and the 24 GC15 narrow-reference cases outside the appendix counts.
