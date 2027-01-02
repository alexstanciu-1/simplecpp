# C07 Compiler stage boundaries

Doc Status: planning

Start at d9087f3f4 on codex/compiler-stage-skeleton. P, L and E below refer
to compiler/04_analyze/prepare, compiler/05_backend/lowering and
compiler/05_backend/emit_llvm_2. Runtime 2 and LLVM 2 are the sole targets.
Continue the [C06 audit](v02_final_responsibilities.md). Keep a single
semantic visit, existing occurrence identities, the 2,048-byte shared
budget and explicit specialization. A decision can be needed before
lowering runs. Keep pure physical queries separate from stage traversal.
Never invoke a later stage worker to answer a semantic question.

## Ownership and increments

Three GPT-6.3 Astra agents prepare independent patches. A owns semantic
validation, B owns physical eligibility and C owns LLVM consumers. Integration
owns the shared checkout, conflict review, scanner, evidence and commits.
Develop in parallel, integrate in order. Within each increment isolate the
decision first, switch consumers and retire duplicates, then verify before
committing. Do not copy the AST or add another generic visitor.

| Step | Files and decisions | Verification |
|---|---|---|
| C07.1 | Integration extends compiler/tools/check_stages.py to inspect references inside unannotated helpers. Extend tests/generic_operations/retirement_inventory.py for C07. A, B and C trace each boundary. | Freeze counts, callback diagnostic, mixed providers, visits, signatures, verified IR and exact fit. |
| C07.2 | A shares the observation rule in P/collection_roles.php and P/generics.php with L/generic_planning.php after forwarding. Move worker decisions from L/storage_requirements.php, call_requirements.php and signature_requirements.php to P/mt_safety.php and semantic_requirements.php. | Read-only and mutating helpers, worker loans and scalar inputs, body edit, failure and restoration. |
| C07.3 | A separates callback_input and P/generics.php::callback_provider from physical adapter limits in L/signature_requirements.php, record_projection.php and calls.php. | Named and captured targets, mode errors, adapter widths, retained signature edits and exact diagnostic locations. |
| C07.4 | B separates P/element_provider.php grants and P/prepare.php::structural_collection from header, leaf and presence choices in types/physical_storage.php, L/projection_binding.php and scratch_requirements.php. Review P/generics.php binding checks. | Metadata, authored and hybrid grants, missing provider, nullable presence, borrows, unsupported layouts and JSON defaults. |
| C07.5 | B moves physical edge positions and aligned limits from P/shared_generics.php to L/projection_binding.php and scratch planning. Review generic_planning.php, types/library_record.php and library_generic.php for forwarded and installed contracts. | Exact fit, unequal widths, multiple bindings, overflow, forwarding, callee edits and recovery. |
| C07.6 | C settles transfers and range acquisition in L/buffer_transfer.php and descriptor.php. E/buffers.php and managed.php encode them. Check instructions.php, control.php, nullable.php and generators.php for synthetic places. | Self assignment, rollback, staged and forwarded acquisition, builder extent, destruction, Valgrind. |
| C07.7 | C supplies child, range and rollback evidence from L/descriptor.php and structured.php to E/composition.php, sparse.php, descriptors.php and nullable.php. Preserve target validation. | Mixed descriptors, sparse identity, partial failure, cleanup, retained publication and definition counts. |
| C07.8 | Integration checks retired decisions in compiler/tools/check_stages.py and updates the three stage guides. A audits emission, B audits semantic validation, C audits physical eligibility. | Repeat focused comparisons, negative scanner controls, supported SDK defaults at 24 jobs, supplemental compiler checks, shared/storage matrices, isolated slow tests and cost samples on dev002. |

Run focused local checks through C07.7. For each candidate lint changed
PHP, compare 60 physical signatures and visit counts, check stage wiring,
policy and generic inventories, replay graph edits and compare verified
ordinary, shared and explicit Unit LLVM hashes. Keep target service failure
distinct from a source restriction. Revalidate semantic grants after
transitive changes and preserve dependencies through failed publication.

## C07.1 Initial evidence

Run python3 -B compiler/tools/check_stages.py --decisions to list the stage,
file, lexical owner, method, reference and line of selected PHP token uses.
The baseline contains 113 preparation, 51 lowering and 70 emission sites.
These are review signals. Some are legitimate queries or encoding choices.
The scan covers selected static references and constructors, including
helpers without Action attributes. Instance calls, aliases and meaning
require manual review. Keep the 168 action checks separate.

A identified additional worker defaults and callback adapter checks.
B traced structural projections into codecs, traversal and selectors and
found installed snapshot limits. C traced implicit transfers in generator,
capture, nullable and builder paths alongside explicit assignments.
The baseline passed the focused gate. Unequal widths used 1,032 + 1,016
bytes, mixed byte delivery retained a shared definition and the inferred
callback kept the named synchronous target diagnostic.

## C07.2 Centralize receiver observation and worker eligibility in preparation

Collection_Roles::verify_observation checks both the authored declaration and the settled receiver effect. Mt_Rules interprets parameter modes, callable sources, local transfer evidence and the ordinary dispatch fact from replay. The shared graph still propagates exclusions.

The focused gate, direct and forwarded mutations followed by restoration in both provider profiles, worker environment and retained effect edits passed. The retained sequence includes scalar copies, a runtime call, rejection and recovery.

## C07.3 Separate callable entry contracts from adapter and service selection

callback_type_definition::unary_value_result owns the common signature fact. Generic_Requirements selects transport for concrete and symbolic adapters. Lowered_Callables::lambda_entry classifies named service requirements independently of lexical source validity. The service diagnostic remains at the requesting occurrence.

Adapter discard passed in all three modes. Inferred input, mode mismatch and capture retained distinct diagnostics. Service absence, defaults and receiver loans passed direct checks. All 17 retained callable edits matched fresh compilation and 12 distinct LLVM units verified. The focused gate passed.

## C07.4 Qualify collection grants against the physical provider

The semantic grant remains on Element_Provider. Physical_Storage resolves the declared dense prefix and exact address geometry. Generic_Requirements selects presence, table delivery and replacement storage. Native table providers explicitly publish the normalized word contract. A compact header alone grants no authored observation.

The focused gate, both keyed presence profiles, mixed providers, selected and consumed postfix mutations passed. A first selector named postfix matched no cases, so the actual post_value and selected probes were run individually. All JSON defaults, recursive owners, retained edits and the invalid-field diagnostic matched C06. The intrinsic vector assertion remains mandatory in the repository profile.

## C07.5 Settle call positions and frame budgets in lowering

generic_call_edge publishes complete argument positions after late binding. Each cloned plan owns its shared_frame. Local reservations, staged copies, forwarded limits, aligned descriptors and replacement multiplicity remain distinct. record_projection::relay checks storage before publishing the promoted relay. The retirement inventory tracks frame producers and consumers.

The focused gate and scratch tests passed. Exact fit used 2,048 bytes. One shared implementation handled 1,056 and 160 bytes and both direct and forwarded excess remained rejected. Seven retained width edits matched fresh builds with ten distinct verified modules. Five mixed Integer edits also matched.

## C07.6 Publish owner transfers and range acquisition before LLVM encoding

The unit binds copy and relocation plans per physical owner and classifies byte, bound and forwarded range acquisition. Repeated publication reuses the plan. A late scalar overlay refreshes the earlier opaque move. Synthetic text, builder and parts operations use the same published transfer contract. Target text keys and target-dependent extents stay in LLVM.

The focused gate, managed copy, extracted isolation, throw and retry, late-layout publication and nine Valgrind checks passed. They cover re-entry, self replacement, alias failure, unwinding, rollback, repeated inputs and a cancelled string result.

## C07.7 Bind child descriptors, delivery companions and rollback on lowered operations

Physical element bindings publish child and member descriptors. Physical_Elements supplies text equality and range operands. Acquisitions carry the staged flag and delivery companion, with a final frame agreement check in LLVM. The unit rejects a delivery callback combined with staged acquisition.

The focused gate, destination identity, staged calls, managed copy, throw/retry and a throwing interval with two backings (48 bytes) passed. Nested nullable inline buffers, a nullable hash and a three-case text range matched C06 byte for byte with verified LLVM. Nine frame edits matched fresh builds and nine distinct modules verified.

## C07.8 Audit and qualification

Each agent reviewed another agent's area at b9cb297d9. No release blocker
was identified in the supported path. The default stage check now rejects
retired frame calculations, source observation predicates in lowering and
descriptor construction in LLVM. Six negative and three legal helper examples
exercise that check without relying on migration attributes.

| Selected token references | C06 | C07 |
|---|---:|---:|
| Preparation | 113 | 83 |
| Lowering | 51 | 50 |
| LLVM 2 | 70 | 43 |
| Total | 234 | 176 |

These counts compare the same signal set. They do not measure correctness.
For example, validating acquisition against the final frame is necessary.
All 168 registered actions remain verified.

### Behavior change and residual decisions

The worker audit found a missed local check in C06. This helper ran in a
worker with a scalar argument even though the same local owner is excluded
by the ordinary worker rule.

```php
function relay<T>(T $x):T where T:Element {
    $row buffer<T>;
    return leaf<T>($x);
}
```

C07 rejects the worker call and accepts the same helper outside the worker.
The worker environment fixture exercises both outcomes with the same leaf.
The existing generic diagnostic mentions scalar or segment parameters even
when a local caused the rejection. More precise transitive reasons remain
useful follow-up work.

| Remaining boundary | Reason to retain or revisit |
|---|---|
| P/generics.php::supplies and P/element_provider.php | Vector layout, fixed slot, initialization and borrow checks still use physical facts. Separate the remaining provider promises before expanding admission. |
| P/shared_generics.php::settle_owners | Coordinates owner settlement during the existing graph join. The edge mapping and frame rules now live in lowering. |
| L/signature_requirements.php::summary and P/mt_safety.php | Dispatch and representation facts arrive during replay. Worker eligibility consumes those facts conservatively. |
| P/generics.php::bind and bind_application | Query applied callback availability during substitution. The physical query does not walk a body. |
| E/buffers.php and E/managed.php | Encoding still indexes published copy/move pairs by operation and branches on forward-range disposal. Consider binding the individual transfer on each instruction if the pairs become ambiguous. |

Two retired emitters still reference the former shared_generic_plan slot
constant. They are outside the supported build and were left unchanged.
Runtime 2 library implementation and the native port are outside this pass.

### Selected implementation excerpts

Preparation owns the observation promise, including revalidation after the
graph propagates writes.

```php
Collection_Roles::verify_observation($owner, $pending[$name]->record?->mutates_receiver ?? false);
```

Each publication owns its frame limits. LLVM checks the final frame against
the bound acquisition.

```php
$this->frame = clone $this->frame;
```

```php
$this->verify_acquisition($step->to, $step->staged_result);
```

### Verification record

The dev002 candidate matched the 4,909-file manifest. A clean default preset
built the compiler publication and Runtime 2 SDK targets with PHP 8.5.12.
The supported Runtime 2 SDK selection passed 158/158 at 24 jobs. The
supplemental compiler and policy selection passed 31/31. The strengthened
worker test was synchronized after the initial default run. The updated
manifest matched and the worker test passed separately on the same SDK.
The selections exclude the retired emitters and runtimes.

The final local candidate passed nine Valgrind checks, the JSON retained
schema edits and the five executable JSON controls with verified LLVM.
The unsupported field retained its preparation diagnostic. Both dependency
policies covered 529 PHP units and templates. The PHP style check covered
all 58 changed PHP files. All 60 physical signatures, the visit counts and
the inferred Unit LLVM hashes matched the baseline.

All 56 on-demand shared and storage matrices passed in 238.34 seconds.
All 19 isolated reruns passed, including the updated worker test in 2.95
seconds. Seven existing checks remained over three seconds. Generic policy
took 3.69 seconds. Projection effects, methods, ensure, generics, loop and
roots took 6.54, 6.25, 3.92, 3.64, 4.85 and 4.08 seconds respectively.
No registrations moved to on-demand.

Five medians of 51 fresh leaf and relay preparations were 0.657, 0.658,
0.662, 0.663 and 0.666 ms. Peak process memory was 21,988,312 bytes.
This fixture measures preparation only.

Changes from d9087f3f4 pair old and new lines within each zero-context
hunk. Tests include CMake registration and documentation includes inventories.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and policies | 763 | 151 | 391 |
| Tests | 205 | 29 | 0 |
| Documentation | 338 | 1032 | 0 |
