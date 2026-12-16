# Carrier capabilities through semantic preparation

Doc Status: planning

Baseline `88a447ed9` · [Program progress](progress.md) · [Stage checklist](audit_checklist.md) · [Normative responsibilities](../../type_use_modifiers.md#carrier-capability-responsibilities)

**Priority** — complete this review and consolidation before discussing authored
and imported generics. The [backend worklist](numeric_operators_audit.md#remaining-numeric-and-carrier-lowering-worklist)
stays parked. No implementation batch below has started.

## Decision to make

Can another published type with the same capabilities use the existing paths
without adding a type test, an operand pair or a new carrier specialization
to semantic dispatch? Apply that test to the **generated PHP** as well as the
handwritten compiler. A generator loop that prints the same decision for
each type pair still leaves a pair matrix in the compiler.

Keep canonical identity for declarations, nominal compatibility, aliases,
exact destinations, specialization availability, diagnostics and native
bindings. A type spelling in the parser or an identity in a publication
table is legitimate. A repeated list of spellings deciding which operation
to perform after resolution needs a capability or a documented exception.

### Responsibility by family

| Family | Owned or restricted decisions | Delegated or derived decisions |
|---|---|---|
| Nullable | Presence, reset, checked or proven access, permission to write back | Present-value operations use T. Storage, copy and cleanup depend on T. |
| Shared, including ordinary classes | Requiredness, empty access, retention, aliasing and allocation identity | Use the record's member contract. Copying a handle does not require copying the record. |
| Unique | Exclusive transfer, empty access, borrow validity, source state after move | Use the same receiver contract where borrowing is safe. Derive cleanup from owned storage. |
| Weak | Observation, expiry and explicit lock. No implicit receiver. | The resulting shared handle supplies ordinary access after locking. |
| Inline struct and value class | Resolve storage and preserve declaration identity and visibility. No extra carrier state for value. | Use the same record members and derive construction, copy and destruction from fields. |
| All result protocols | Success, failure or sentinel, forwarding, local-use restrictions, take and consumption | Ask the exact success type for the admitted operation. Derive transfer and active cleanup. Apply the sentinel's own capability where specified. |

Use the [composition rules](../../type_use_modifiers.md#carrier-composition),
[implicit access list](../../carrier_slice.md#implicit-checked-payload-access)
and [PHP active alternatives](../../error_values_and_take.md#php-result-operations).
A permitted shape, a published representation, an admitted operation and
a proof at a particular read are four different facts.

## Baseline and implementation owners

| Evidence at baseline | Proposed change |
|---|---|
| [Carrier metadata](../../../runtime/metadata/runtime.json) lists three PHP write payloads and four homogeneous coalescing payloads. [Family preparation](../../../tools/api_generator/php/families.php) sets publication facts. | Identify the capability each list represents. Preserve the current publication boundary separately from payload support. |
| [Carrier renderer](../../../tools/api_generator/php/render_compiler_carriers.php) emits a payload-name test for writes and a list of eleven scalar names for strict peers. | Generate participation from published capabilities. Reuse the scalar identity contract where equivalent. Preserve enum and other non-scalar providers. |
| The local generated `types/carriers.php` function `peer_equality_binding` contains 50 ordered concrete pair guards and 100 ordinary equality arms. [The template](../../../tools/api_generator/templates/carriers/peer_equality.php.tpl) receives those arms from the renderer. | Share the ordinary numeric promotion decision. Keep alternate-state matching, result observations and strict disjoint identity separate. |
| [Resolved_Value](../../../compiler/types/definition.php) exposes storage and absence. Ordinary presence still classifies payloads. [Carrier definitions](../../../compiler/types/carrier.php) already distinguish read and update access. | Publish the applicable presence and access capabilities once. Keep flow proofs on uses. |
| [Record definitions](../../../compiler/types/struct.php) share strong receivers. [Body preparation](../../../compiler/04_analyze/prepare/prepare.php) still has distinct owner, coalescing, field, call and return paths. | Share common selection and access. Keep the decisions that differ for retention, weak locking, move, aliasing and suspension. |

Reproduce the counts after generating the default compiler publication.
Within `peer_equality_binding`, count two concrete singleton predicates
joined in one ordered guard, then count the `equal` and `not_equal` arms
constructing a prepared peer equality. The counts measure generated source,
not runtime visits. Count strict identity and publication entries separately.

## Proposed order

Plan one coordinated pass with three review points. Work across all six
families in each batch. Use the existing [family matrices](matrices/README.md)
and [cross-family ledger](cross_family_ledger.md) for individual cases.

### A. Establish the common decisions and freeze behavior

- [ ] **1. Trace the full path.** For each family capture a whole-value use,
  a payload use and a rejected use. Record metadata, generated provider,
  syntax, symbol owner, resolution, preparation decision, diagnostic stage
  and prepared facts. Classify each decision using the four categories.
  Separate duplication from intended restrictions before deleting code.
- [ ] **2. Formation and publication.** Audit every flavor's syntax, aliases,
  imports, defaults, required class handles, inline overrides and existing
  substitution points. Resolve once through [type resolution](../../../compiler/types/resolution.php).
  Check composition after resolution. Preserve declaration watches, missing
  symbol dependencies and result restrictions on parameters, fields,
  globals and collection elements. No new generic features.
- [ ] **3. Define the shared queries.** Reuse canonical definitions,
  `Resolved_Value`, `result_protocol()`, `receiver_record()`, operand
  access and storage facts. Identify missing answers for presence, checked
  read, writable projection and transfer. Distinguish an operation on the
  whole value from an admitted borrow, copy or consuming use. Record only
  the missing use-specific facts on existing nodes.

**Review A** — produce a before/after decision table and a list of justified
identity checks. Resolve any disagreement with published behavior before
changing admission. Avoid a new descriptor, traversal or global cache unless
measurements justify it.

### B. Consolidate metadata, generator and generated behavior together

- [ ] **4. Publish capabilities.** Start with read, write, presence and
  homogeneous coalescing. A capability specifies what is available. A
  compiler implementation trait supplies shared behavior for definitions
  with the same contract. Reuse a base implementation when it already owns
  the behavior. Generate overrides only for real differences. Keep authored
  record capabilities derivable without runtime metadata rows.
- [ ] **5. Remove generated pair dispatch.** Factor a shared query out of
  ordinary numeric promotion that accepts resolved operands and an operator
  and returns execution and both conversions without settling the AST.
  Let scalar and carrier preparation consume it once. Validate the family
  rules against admitted rows during generation. Preserve partial catalogs,
  flavor gates, negative operators, strict identity, null observations and
  disjoint sentinel comparisons. Target zero duplicated mixed numeric pair
  guards in the carrier resolver for the current publication.
- [ ] **6. Test the generator as a consumer.** Extend [generator tests](../../../tools/api_generator/tests/compiler.php).
  Independently disable ordinary equality, strict identity, family participation,
  write access and coalescing. Test partial publications and an excluded
  type within an otherwise eligible family. An incomplete family must not
  silently acquire missing pairs. Verify generated behavior and count
  branches in regenerated artifacts. Never hand-edit generated files.

**Review B** — compare the accepted and rejected sets, prepared execution
and conversions, and generated branch counts. For example, a payload's
ability to add does not grant nullable compound write-back. If a capability
cannot express the existing narrower publication, retain an explicit
availability restriction and document it. Do not hide a name list inside
a trait or add a flag for every type/operator pair.

### C. Migrate semantic consumers and remove superseded paths

- [ ] **7. Operators and conversions.** Share operand access for unary,
  binary, comparison, compound and prefix/postfix families. Check explicit
  casts, typed initialization, assignment, promotion and write-back
  separately. Test both operand orders, alternate states, failed left
  checks, mutable RHS expressions and single evaluation.
- [ ] **8. Calls, storage and lifetime.** Share record lookup and destination
  selection across construction, fields, methods, function calls, arguments
  and returns. Preserve reference invariance, receiver selection, temporary
  lifetime, locking, initialization, transfer, partial cleanup and read-only
  restrictions. Verify repeated copyable extraction and single consumption
  of move-only results. Include failure and ambiguous control-flow joins.
- [ ] **9. Control structures.** Audit truth, presence, short-circuiting,
  coalescing, conditional arms, switch, match, loops, traversal, returns,
  exceptions and existing suspension boundaries. Preserve the distinction
  between absence, zero, expiry, failure and a boolean sentinel. Keep
  indexed membership independent of nullable presence. Mark unsupported
  forms with their rejection stage or explain why they do not apply.
- [ ] **10. Close out.** Remove redundant helpers and generated predicates
  as each consumer moves. Check incremental edits, invalidation, deletion,
  diagnostic recovery and fresh equivalence for every supported flavor.
  Confirm the new path does not revisit operands or leak proofs between uses.

**Review C** — use the existing [grouped capability tests](../../../compiler/tests/compiler_capabilities/)
and add missing cases there. Inspect prepared facts and diagnostics before
checking emitted C++ and LLVM behavior. Re-run the default suite on dev002
and compare failing names with the baseline. Report handwritten compiler
and generator changes, generated decisions removed, exceptions retained,
preparation visits and retained memory separately. No source, layout or
native ABI changes are proposed. Record backend-only findings in the parked
worklist. Review this evidence before opening the generics discussion.
