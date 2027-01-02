# C06 Final compiler responsibilities

Doc Status: planning

Baseline ece2a20af on codex/compiler-stage-skeleton. Target PHP 8.5, PHS,
Runtime 2 and LLVM 2. Keep the existing AST, one semantic walk, incremental
watches, explicit specialization and the 2,048-byte shared scratch cap.
An action earns migration after moving its decision and checking its consumers.
The action count alone cannot certify the stage boundaries.

## Integration order

A owns flow, B owns closures and schema, C owns physical selection. Integration
owns the shared checkout, cross-stage contracts, inventories, tests and commits.
Develop independent patches in parallel. Apply and qualify one increment at a time.
Paths below use P for compiler/04_analyze/prepare, L for compiler/05_backend/lowering
and E for compiler/05_backend/emit_llvm_2.

| Step | File ownership and change | Evidence required before commit |
|---|---|---|
| C06.1 | A inventories P/statements.php and control_flow.php. B traces closures.php, mt_safety.php, serialization.php and prepare.php. C traces L/descriptor.php, returns.php and E/descriptors.php, control.php. Integration freezes shared_control.py probes. | Count visits, diagnostics, output, IR and 60 existing signatures. |
| C06.2 | A separates block traversal and statement admission in P/statements.php. Check body.php, semantic_requirements.php, iteration_observation.php and L/demand_replay.php for order. | Reachability, sparse observations, loop exits and demand order, no second walk. |
| C06.3 | A groups reachable state joins in P/control_flow.php and flow_state.php where useful. Check construction.php, ownership.php, selection.php and exceptions.php. | Returning and moving arms, absent else, take, initialization, exception and finalizer edges. |
| C06.4 | B reconciles P/closures.php and borrowing.php. A checks mt_safety.php, mt_traversal.php and mt_provisioning.php. Review L/callables.php, parallel.php, input_requirements.php and demand_replay.php. | Capture modes, callback substitutions, escape, worker helper and isolation negatives, retained edits. |
| C06.5 | B publishes semantic decoder facts in P/serialization.php and prepare.php. Consume them through L/record_decoder.php, json_record_steps.php, optional_records.php and publication.php. | Defaults, required and nullable fields, nested data, unsupported inputs, cleanup and invalidation. |
| C06.6 | C settles providers through L/descriptor.php, physical_binding.php, physical_resolver.php and projection_binding.php. Review scratch_requirements.php, scratch_frame.php and buffer_transfer.php. E/descriptors.php and verification.php encode and check. | Concrete and forwarded descriptors, mixed binders, storage width, provider failures and frame boundaries. |
| C06.7 | Integration and C settle exits through L/returns.php, delivery.php, control_ir.php and scalar_ir.php. Review cleanup.php and handlers.php. E/control.php and returns.php encode the settled transport. | Direct and implicit exits, managed returns, checked carriers, cancellation, re-entry and rollback. |
| C06.8 | A audits lowering, B audits emission and C audits preparation. Integration updates the stage guides and verifies check_stages.py, dependency policies and inventories. | Independent findings, focused Valgrind, retained/fresh recovery, supported SDK defaults at 24 jobs, shared and storage matrices and cost samples on dev002. |

Use focused local checks through C06.7. Reuse an existing contract when it
already supplies the fact. Compare ordinary, default shared and explicitly
specialized implementations for equivalent source programs. Preserve actual
definition counts, verified LLVM and side effects. Keep unsupported language
features and unrelated library changes outside the migration.

## C06.1 Baseline

161 of 168 actions verified. Both body kinds already use sequence. Block
demands and the sparse suffix proof must survive the separation. Conditional
arms independently track constructor, guard, availability and take facts.
Closure checking shares the lexical walk but mixes callback exceptions and
capture validation. Workers distinguish shared evidence from direct helper
visits. Decoder publication repeats part of the prepared field classification.
LLVM still selects descriptor providers and return transports for both
explicit exits and fallthrough.

The new returning-move and nested-loop probes printed 8|7 and F22|F23 in
all three modes. All three unreachable controls were rejected before emission.
The stage composition, retained graph, strict dependencies, signature and
visit baselines passed. The Unit module hashes matched in all modes.

## C06.2 Separate statement preparation from block traversal

The shared sequence loop owns visits, demand order, reachability, barriers and completion. The individual handlers own admission, yield conversion, nested frames, append and return preparation. The sparse suffix proof remains conditional. Existing body setup and replay already share this order.

The new join probes passed in three modes, as did focused switch, post-test and nested block checks. Retained graph checks, 60 signatures, visit counts, Unit IR and both strict scans passed. The expression inventory adds typed helper parameters only.

## C06.3 Join availability and initialization on reachable paths

flow_join in structures.php combines possible consumption, definite readiness, matching take witnesses and constructor initialization. Conditions and ternaries reuse it. Lexical guards and finalizer deltas stay with their owners. A catch now conservatively merges conflicting consumption witnesses.

A move in a returning arm preserves the other path. A move in a continuing arm correctly rejected the later read in all three modes. Focused constructor checks accepted initialization in both arms and diagnosed a missing else. Nested exits, take, nullsafe calls, retained graph, signatures, visits, stage wiring and strict inventories passed.

## C06.4 Share callback validation and publish worker exclusions

Closure entry now binds the environment before replaying its body. The separate per-capture demand is gone. Declaration and substitution use callback_input. Worker helper checks use the bound parameter types and preparation publishes unconditional exclusions for output, handlers and closures. Ordinary segment loans and transitive shared worker guarantees remain distinct.

All nine callback rejection comparisons passed. Worker environment checks, retained effects including added output and repair, capture edits and 17 callable edits (12 verified LLVM units) passed. An omitted-argument comparison initially changed the worker diagnostic. Keeping the ordinary arity restriction on direct traversal restored the original shared diagnostic. Signatures, graph visits and strict inventories passed.

## C06.5 Publish decoder field contracts during semantic preparation

The existing binding now carries prepared_decode_schema entries keyed by record name. Preparation watches each reachable declaration, resolves the nominal reader by scalar capability and folds supported defaults once. Lowering maps those fields to owners, layouts and staging. The existing JSON qualification now exercises retained edits with the installed provider.

Applied and nested defaults, vector defaults, nullable owners and a recursive child produced abc2, abc7true, 7, 7 and 25 on a JSON-enabled Runtime 2 SDK with verified LLVM. An unsupported float field failed during preparation. Five retained edits matched fresh compilation and recovered. Malformed nested input reached the checked carrier failure without a Valgrind error. The standard SDK gates and strict inventories passed.

## C06.6 Bind descriptor delivery and forwarded providers in lowering

Physical_Elements resolves argument and projected field providers during structured_unit publication. LLVM encodes those choices and checks geometry. Five retained mixed-provider edits agreed with fresh builds. Exact 2,048-byte storage passed, two bindings shared one body at 1,056 and 160 bytes, and both overflow controls failed as required. Mixed byte, binding, width, signature and inventory checks passed.

## C06.7 Publish the physical return route on each lowered exit

Explicit, resumed and residual exits share return_delivery::bind. Fallthrough binds after cleanup and repeated publication reuses the same exit. Llvm2_Control::leave encodes the supplied route. Two builder name checks were removed and the private boxed protocol check moved to lowering.

Eight publication comparisons and the invalid address control passed. Nested returns, both cancellation paths and nested loop exits passed, as did eight retained string publications against fresh builds. Valgrind passed cancelled delivery and seven rollback, borrow, alias and re-entry probes. All 60 physical signatures remained stable. The action inventory now reports 168 verified and zero pending.

## C06.8 Independent boundary audit

Three independent reviews of ffd75f732 found no confirmed release blocker.
The scanner counts 74 preparation, 67 lowering and 27 LLVM 2 actions. All
168 marked actions passed the inventory check. This measures the registered
actions only. The following decisions remain coupled across stages.

| Owner today | Next boundary to review | Evidence to preserve |
|---|---|---|
| P/shared_generics.php, shared_generic_plan limits and generic_call_edge::settle | Settle scratch bytes, alignment and binding positions in lowering. | Unequal widths, exact fit, forward overflow and unchanged callers. |
| P/element_provider.php, P/prepare.php::structural_collection and P/generics.php::callback_provider | Split the semantic grant from compact layout, header and callback width eligibility. | Missing services and invalid defaults still receive source diagnostics. |
| L/generic_planning.php::demand and P/generics.php::verify_templates | Share the read-only observation rule while retaining transitive validation after forwarding. | A changed callee can withdraw a grant. |
| L/storage_requirements.php::local_operation and L/call_requirements.php | Publish remaining worker eligibility after substitution. Keep the existing conservative checks until then. | A borrowed segment in a direct helper differs from a shared scalar call. |
| L/calls.php::callback_operand | Distinguish the named synchronous target service limit from source callable validity. | Test target availability and callable entry independently. |
| E/buffers.php::transfer and E/managed.php::owner_copy | Move remaining transfer and range acquisition choices upstream. | Preserve source reset, forwarded owners and rollback. |
| E/descriptors.php::element, E/composition.php and E/sparse.php | Supply projected rollback and child descriptors from lowering. | Keep final target geometry and trusted sparse validation in emission. |

Selected source excerpts show where the cross-stage decisions now occur.
The continuing predecessor contributes all four facts at once.

```php
$join->include_path($remaining_storage, $remaining_ready, $remaining_status, $before);
```

The same typed exit binds an explicit return or the final expression.
LLVM receives the selected route from that exit.

```php
$this->delivery = return_delivery::bind($signature, $kind, $value);
```

```php
$route = $exit->delivery;
```

### Qualification

The dev002 candidate matched the 4,907-file input manifest at ffd75f732.
C06.8 only changes the guides and this report. A clean default preset built
the Runtime 2 SDK and compiler publication targets with PHP 8.5.12.
The supported Runtime 2 SDK default selection passed 158/158 at 24 jobs
and the supplemental compiler, publication and policy selection passed 30/30.
The selections exclude retired backends and runtimes.

The JSON-enabled SDK passed the five retained schema edits on dev002.
Locally the final JSON rerun matched all five executable cases and the
unsupported-field diagnostic. The separate native preview comparison was
outside this LLVM 2 run. Both strict dependency checks scanned 529 PHP units
and templates without errors. The 60 signature baseline, visit counts and
the inferred Unit LLVM hashes in ordinary, shared and explicit modes matched.

All 56 on-demand shared and storage matrices passed in 240.89 seconds.
All 19 isolated reruns passed. The same seven controls as C05 exceeded
three seconds in isolation. Generic policy took 3.72 seconds. Projection
effects, methods, ensure, generics, loop and roots took 6.43, 6.24, 3.77,
3.59, 4.79 and 4.19 seconds respectively. No test was reclassified.

Five medians of 51 fresh preparations of the leaf and relay fixture were
0.657, 0.656, 0.648, 0.657 and 0.657 ms. Peak process memory was 21,984,920
bytes. These observations cover the preparation fixture only.

Changes since ece2a20af pair old and new lines within each zero-context
hunk. Tests include JSON qualification and documentation includes inventories.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and policies | 943 | 263 | 492 |
| Tests | 125 | 2 | 0 |
| Documentation | 205 | 237 | 0 |
