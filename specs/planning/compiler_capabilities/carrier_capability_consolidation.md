# Carrier capabilities through semantic preparation

Doc Status: planning

Baseline `88a447ed9` · [Program progress](progress.md) · [Stage checklist](audit_checklist.md) · [Normative responsibilities](../../type_use_modifiers.md#carrier-capability-responsibilities)

**Priority** — complete this review and consolidation before discussing authored
and imported generics. The [backend worklist](numeric_operators_audit.md#remaining-numeric-and-carrier-lowering-worklist)
stays parked. Batches A–C are implemented. See the [review](#implementation-review) below.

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

## Implementation order

Plan one coordinated pass with three review points. Work across all six
families in each batch. Use the existing [family matrices](matrices/README.md)
and [cross-family ledger](cross_family_ledger.md) for individual cases.

### A. Establish the common decisions and freeze behavior

- [x] **1. Trace the full path.** For each family capture a whole-value use,
  a payload use and a rejected use. Record metadata, generated provider,
  syntax, symbol owner, resolution, preparation decision, diagnostic stage
  and prepared facts. Classify each decision using the four categories.
  Separate duplication from intended restrictions before deleting code.
- [x] **2. Formation and publication.** Audit every flavor's syntax, aliases,
  imports, defaults, required class handles, inline overrides and existing
  substitution points. Resolve once through [type resolution](../../../compiler/types/resolution.php).
  Check composition after resolution. Preserve declaration watches, missing
  symbol dependencies and result restrictions on parameters, fields,
  globals and collection elements. No new generic features.
- [x] **3. Define the shared queries.** Reuse canonical definitions,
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

- [x] **4. Publish capabilities.** Start with read, write, presence and
  homogeneous coalescing. A capability specifies what is available. A
  compiler implementation trait supplies shared behavior for definitions
  with the same contract. Reuse a base implementation when it already owns
  the behavior. Generate overrides only for real differences. Keep authored
  record capabilities derivable without runtime metadata rows.
- [x] **5. Remove generated pair dispatch.** Factor a shared query out of
  ordinary numeric promotion that accepts resolved operands and an operator
  and returns execution and both conversions without settling the AST.
  Let scalar and carrier preparation consume it once. Validate the family
  rules against admitted rows during generation. Preserve partial catalogs,
  flavor gates, negative operators, strict identity, null observations and
  disjoint sentinel comparisons. Target zero duplicated mixed numeric pair
  guards in the carrier resolver for the current publication.
- [x] **6. Test the generator as a consumer.** Extend [generator tests](../../../tools/api_generator/tests/compiler.php).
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

- [x] **7. Operators and conversions.** Share operand access for unary,
  binary, comparison, compound and prefix/postfix families. Check explicit
  casts, typed initialization, assignment, promotion and write-back
  separately. Test both operand orders, alternate states, failed left
  checks, mutable RHS expressions and single evaluation.
- [x] **8. Calls, storage and lifetime.** Share record lookup and destination
  selection across construction, fields, methods, function calls, arguments
  and returns. Preserve reference invariance, receiver selection, temporary
  lifetime, locking, initialization, transfer, partial cleanup and read-only
  restrictions. Verify repeated copyable extraction and single consumption
  of move-only results. Include failure and ambiguous control-flow joins.
- [x] **9. Control structures.** Audit truth, presence, short-circuiting,
  coalescing, conditional arms, switch, match, loops, traversal, returns,
  exceptions and existing suspension boundaries. Preserve the distinction
  between absence, zero, expiry, failure and a boolean sentinel. Keep
  indexed membership independent of nullable presence. Mark unsupported
  forms with their rejection stage or explain why they do not apply.
- [x] **10. Close out.** Remove redundant helpers and generated predicates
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

## Implementation review

The implementation baseline is `04eb809e9`, which added the contracts and plan
to the compiler at `88a447ed9`. Source admission, physical layouts, lowering and
native bindings stayed fixed.

### A. Decision traces

Type syntax and aliases enter the existing flavor parsers. Collection of
symbols publishes the declaration, its namespace and imports, signatures
and fields. [Resolution](../../../compiler/types/resolution.php) watches the
declaration and resolves storage against the canonical payload. Syntax
alone cannot authorize an operation. The rows below cover preparation
after that common path. All listed negatives are diagnosed before lowering.

| Family and provider | Whole use and owner | Delegation and prepared fact | Restricted use and stage |
|---|---|---|---|
| Nullable, generated specialization or authored optional | A local `?int` owns its empty state. A strict null test selects a presence side. | In a proven arm, arithmetic uses the integer operand. The read holds the proof and assignment invalidates it. | Stacked nullable fails type resolution. A readable narrow payload alone cannot grant compound write-back. |
| Shared, canonical record handle | A class declaration supplies the required default. Copying a handle retains the allocation. | A field read uses the declaring record and the selected receiver. | Explicit `?shared<S>` fails resolution. Required initialization still checks the destination. |
| Unique, same declaration | Passing or returning an owner requires the permitted transfer. | A safe method call borrows the same receiver record while binding arguments. | Comparing two unique owners fails operator preparation. A conflicting move fails borrow checking. |
| Weak, same declaration | Copy or select an observer without locking it. | `lock($w)->n` resolves the field on the resulting strong handle. The observer exposes layout but no instance receiver. | Direct field access and ordinary `isset` fail body preparation. |
| Inline struct or `value<C>`, authored declaration | Construct the inline layout and derive copy and cleanup from its fields. | Constructor and member lookup share the record declaration and access checks. | Implicit handle-to-inline conversion fails destination preparation. Recursive inline fields fail layout preparation. |
| Result and both sentinel protocols, generated or authored | `take` binds exact outputs. An error slot exists only for a structured error. Named consuming results require explicit forwarding. | For admitted equality, project each operand once and retain execution, two conversions and alternate-state semantics. | Parameter and field declarations reject results. Repeated consuming extraction fails flow preparation. PHP `??` cannot recover a failed result. |

[Formation and revision tests](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php)
cover PHP, C++, JS and Python, including provider replacement, removal of
the declaration, failure recovery, fresh equivalence and zero work on a
no-op. The PHP result provider also changes shared → unique → shared.
[Owner formation](../../../compiler/tests/compiler_capabilities/owner_formation.phs)
covers imported declarations, aliases, defaults and required handles.
[Admission tests](../../../compiler/tests/compiler_capabilities/carrier_admission.php)
cover parameter modes, properties, globals, collection elements, nested
forms, generic constraints, use-site proof reset and ambiguous consumption.
No new cache, substitution step or per-expression property was needed.

### B. Generated decisions

| Before | After |
|---|---|
| Ordinary presence inspected scalar kinds and nominal classes per query. | Generated nullable scalar providers, authored optional records and enums, strong owners and exceptions publish `ordinary_presence_type`. Native availability of a presence test alone remains insufficient. |
| PHP writes compared three payload names on each query. | The same three publications select `writable_nullable_payload`. The trait checks flavor and uses the published operand projection. Other carriers deny updates by default. |
| 25 generated definitions repeated a homogeneous fallback method. | Those definitions use one trait. Plain fallback, matching fallback and write access remain independent. |
| Peer equality re-listed eleven strict identities and emitted mixed pairs. | Strict peers use the existing registry and actual binary contract. Numeric binary, compound and peer consumers share execution and conversions. The generator retains exact residual rows for incomplete groups. |

[Generator tests](../../../tools/api_generator/tests/compiler.php) vary participation,
ordinary and strict equality, promotions, write support and homogeneous
fallback. A one-way integer pair stays one-way. A differential probe enumerated
57 canonical singletons (published carriers, strict scalars and null), both
operand positions, all four flavors, the four equality operators and addition
as a negative control. All 64,980 resolver queries matched, including null
bindings, comparator, execution, conversions and observation. All 57 presence,
write and homogeneous fallback rows also matched. These are resolver probes.
Source acceptance additionally requires syntax and payload validation.

### C. Consumers and measurements

Construction and static qualification now query the record layout. Instance
access still requires a receiver. Protected calls consume that receiver
directly. The result protocol supplies error availability and consumption
to initialization, selection, take, move, returns, error access and dumping.
Matching and plain carrier fallback share one place-retention path.

Retain exact checks for native specialization availability, reference and
destination invariance, the narrow PHP typed `result<?int>` extraction,
nominal ancestry, unique moves, weak lock, required shared handles and
authored aggregate transport. Existing read and update queries already
cover unary, binary, compound and prefix/postfix uses. Cast permission,
operator promotion and write-back remain separate. Conditional and loop
guards keep their own proofs. Switch and match keep label identity and
exhaustiveness. Traversal requires an iterable provider. Whole results
cannot implicitly become iterators or escape through closure capture.
Exception rollback, suspension restrictions, evaluation order, indexed
membership and short-circuit paths remain with their current owners.

Counts use PHP tokens in the changed implementation files, excluding tests.
The generator column measures executable generator code. Template contents
are counted in the regenerated PHP only. Only `types/carriers.php` and
`types/registry.php` changed among 39 generated artifacts.

| Measure | Handwritten compiler | Generator PHP | Generated compiler |
|---|---:|---:|---:|
| `if` plus `elseif` | 1,287 → 1,284 | 198 → 200 | 91 → 43 |
| `match` | 22 → 22 | 18 → 18 | 121 → 71 |
| `instanceof` | 1,010 → 990 | 0 → 0 | 10 → 9 |
| Nullsafe accesses | 154 → 167 | 2 → 2 | 2 → 2 |

The generated peer resolver went from 50 ordered pair guards and 100
operator arms to zero of each. These overlap the token counts above.
The two generated files shrank from 4,886 to 4,396 lines and from 327,528
to 303,651 bytes. Handwritten compiler source grew by 39 lines and generator
plus templates by 17. Fewer concrete tests did not eliminate conditional
work in general. In particular, optional protocol calls still check for null.

With Xdebug off, local PHP boot memory fell from 15,918,304 to 15,831,744
bytes. Warm retained bytes and expression visits matched for arithmetic,
record reads, presence, owner joins, record declarations and replacements.
For 200 comparisons of `?int` with `result<float>`, both runs retained
614,024 bytes and visited 603 expressions. This measures the tested
frontend process and makes no execution speed claim.

### Verification

The local generator mutation tests passed and the freshness check verified
39 artifacts. The style checker reported the same 303 baseline findings
after normalizing line numbers. On dev002 the default configure and build
succeeded. The default suite at 24 jobs passed 948 of 973 in 88.50 seconds,
with the same 25 failing names as the baseline, including generator parity,
style, collection and runtime contract tests. This is not a green full suite.
The separate capability run passed 22 of 22 in 10.20 seconds including
C++ and LLVM execution and incremental checks. Numeric payloads passed
in isolation in 1.29 seconds.
