# SG26 — Shared delivery decisions

Doc Status: planning

SG26 review of SG21–SG25, following [EC08](v02_element_contract_retirement.md).
This source audit covers all 48 methods in the four preparation traits below.
The [route inventory](generic_operations_inventory.tsv) locates individual
declines. The [retirement ledger](v02_element_contract_inventory.tsv) also
covers producer dispatch, scratch helpers and graph consumers.

**Evidence** identifies a settled fact worth keeping. **Optimization** can
change cost or representation if delivery remains equivalent. **Safety**
requires a proof even when a provider exists. **Gap** marks a shape test
that limits delivery or substitutes for missing provider or proof data.
A repeated shape test is duplicate admission only when an earlier producer
has already proved the same physical fact. Reproduce suspected gaps before
claiming a failure.

## Delivery across nested types

* **Closed outside, symbolic operation inside.** A fixed result or local uses
  ordinary storage. Its selected conversions, calls and operands still publish
  generic requirements. The [owner cases](../../compiler/tests/generic_operations/shared_owner_returns.py)
  and [retained edits](../../compiler/tests/generic_operations/shared_delivery_edits.php)
  exercise branch order, discards and guarded pending returns.
* **Symbolic outside, fixed member inside.** Keep each fixed field and managed
  sibling in the layout. Resolve the binder and provider for each symbolic
  member. [Composed returns](../../compiler/tests/generic_operations/shared_composed_returns.py)
  cover records containing vectors and vectors containing records. The open
  nullable vector also fails explicit specialization, so this is a generic
  signature restriction outside shared delivery.
* **Independent callable obligations.** A fixed entry can capture an open
  value, and an open entry can have no captures. [Entry comparisons](../../compiler/tests/generic_operations/shared_callable_entries.py)
  and [retained edits](../../compiler/tests/generic_operations/shared_callable_edits.php)
  cover both directions, including swapped descriptor order and reference
  destinations. A defaulted symbolic entry still lacks a shared convention.


## [Input requirements](../../compiler/04_analyze/prepare/input_requirements.php) · 22 methods

| Method | Classification and review |
|---|---|
| `input`, `missing_input` | **Evidence.** Honor prior publication or dispatch one prepared use. Diagnose an unbound symbolic provider separately from an unpublished closed operand. |
| `delivery`, `mutation_input` | **Evidence.** Charge field delivery separately from a read. Reuse the selected mutation and its destination. |
| `owner_use` | **Evidence + gap.** Ordinary local storage and already bound owners need no temporary projection. Earlier edges, collection mode or vector output can still block promotion when a temporary owner needs providers. |
| `projected_collection`, `receiver_name` | **Gap.** A receiver field, parameter or exact local buffer stands in for a proven address and layout. Other origins need both facts. |
| `index`, `indexed_input` | **Gap + safety.** Key names, produced bindings and receiver roots select transports. Preserve exact key type, materialize an unstable key and retain the authored read call. |
| `reserve_iteration_result`, `reserve_fields` | **Safety.** Each owned result or projected field needs a bound descriptor and a bounded live snapshot. |
| `projected_input_snapshot` | **Gap.** Direct parameter or receiver fields drive copy accounting. Charge the actual source and mode once, including nested projections. |
| `capture_provider` | **Evidence.** Resolve parameters, results and captures separately. Preserve prior relay copies and required binders when promoting to projected storage. |
| `capture_owner` | **Evidence + safety.** Bind the applied owner slots for a lexical local or parameter. A borrow uses the original header. A snapshot additionally needs a complete descriptor and bounded storage. [Collection cases](../../compiler/tests/generic_operations/shared_collection_captures.py). |
| `capture_row` | **Evidence + gap.** Qualify a split data row through `record_projection::split_row`. Copy all siblings by value or retain their original slots by reference. A contiguous indexed snapshot needs a different source mapping. [Row cases](../../compiler/tests/generic_operations/shared_environments.py). |
| `environment` | **Safety + gap.** Publish entry providers independently of the environment. Preserve the lexical boundary for live references. [Owned snapshots](../../compiler/tests/generic_operations/shared_owned_captures.py) retain their descriptors until release. Symbolic entries with defaults, variadic slots, reference results or escaping lifetimes still lack transports. |
| `owner_literal` | **Evidence.** Construct the applied owner and account for its selected initializer calls and field slots. |
| `read_input`, `projected_member` | **Gap + safety.** Named roots, receiver fields and indexed rows select places. An owned keyed read cannot supply a writable address. Preserve the checked live selection. |
| `binary` | **Evidence + optimization.** Presence and equality follow selected operations. Immediate lookup and comparison-chain reuse must preserve lazy edges and single evaluation. |
| `probe_input`, `key_input` | **Evidence + gap.** Hash and sparse operations require bound providers. Primitive names and argument positions still select some buffer and projected-field obligations. |

## [Signature requirements](../../compiler/04_analyze/prepare/signature_requirements.php) · 7 methods

| Method | Classification and review |
|---|---|
| `begin`, `receiver` | **Gap.** First borrowed parameter, binder zero, binder count, callback presence and result shape select a convention early. Vary declaration order and unused binders while preserving the same effective roles. |
| `has_destination`, `has_callback`, `nullable_word` | **Evidence.** Parameter mode, callable type and payload representation identify individual obligations. Their presence alone cannot choose every other parameter's storage. |
| `summary` | **Safety + gap.** Preserve checked ranges, per-reference destinations, frame limits, worker exclusions and guarded pending results. Separate those proofs from whole, projected, unary callback and vector-result restrictions. **Optimization.** Single-binder copy, header-only observation and terminal transfer need equivalent ordinary delivery. |
| `scratch_statement` | **Optimization.** Publish top-level staging facts to [shared scratch](../../compiler/04_analyze/prepare/scratch_requirements.php). The frame bound remains mandatory when reuse is unavailable. |

## [Storage requirements](../../compiler/04_analyze/prepare/storage_requirements.php) · 15 methods

| Method | Classification and review |
|---|---|
| `relay_local`, `fixed_input` | **Evidence.** Retain possible private copies across relay promotion. Keep ordinary places, fixed references and absent nullable words distinct. A closed shared holder uses an ordinary handle. Retain the by-value snapshot before later operands and preserve the original address for a borrow. |
| `nested_collection`, `flat_storage` | **Gap.** The nested dense convention assumes a terminal two-index read. Intermediate owners need a bound layout and lifetime. |
| `local_operation` | **Evidence + gap.** A published symbolic lambda initializer already owns its entry obligations. Requiring ordinary local storage again would duplicate admission. Empty buffer and vector requirements remain in compact modes. Projected owner literals publish the selected initializer calls. |
| `assignment_operation` | **Gap + safety.** Named sources affect staging. Whole identity, operator and projected owner restrictions need separate conversion, replacement and rollback evidence. |
| `write_operation`, `field_write` | **Evidence + gap.** Keep the selected branch, mutation and member destination. Remaining local-name and field tests need an addressable writable place for each alternative. |
| `indexed_update`, `index_write` | **Gap + safety.** Positional Integer calls, dense slots and named vector outputs have distinct paths. Require matched read and write-back, stable selection and correct insertion or replacement semantics. |
| `iteration_operation` | **Gap + safety.** Receiver roots, keys-only mode and identity delivery constrain traversal. Owned items need copies. Borrowed items need live slots and a separate stability proof. |
| `handler_operation` | **Safety + gap.** A cancelling finalizer needs guarded pending storage. Suspension and temporary-owner returns need explicit cleanup and frame support. |
| `call_operation` | **Safety + gap.** Discarded closed results need a real output address, evaluation and cleanup. Whole, projected and collection paths still constrain other discarded forms differently. |
| `return_operation` | **Evidence + gap.** An ordinary closed result publishes each operand independently. Projected literals, parameters, calls and initialized locals supply owner evidence per return. Named vector locals and terminal double indexing remain separate conventions. |
| `readonly_tail_relay` | **Optimization.** Export, a single return and positional parameter names select direct forwarding. Preserve readonly addresses, identity conversion and a fresh caller result. Check the fallback independently. |

## [Call requirements](../../compiler/04_analyze/prepare/call_requirements.php) · 4 methods

| Method | Classification and review |
|---|---|
| `storage_input` | **Gap.** Whole storage expects names or direct calls, exact arity and identity arguments. Resolve each selected operand, parameter slot and required conversion before forwarding. |
| `operation` | **Gap.** Runtime binding and cardinality are evidence. Member names, arities and positional operands still select physical operations. Named calls need the same settled slot mapping. |
| `invocation` | **Evidence + gap.** Lexical entries map written operands to prepared slots, charging snapshots for value inputs and results. Mutable inputs still require names. Unary callback parameters and first-parameter collection relays retain separate restrictions. **Optimization.** Preserve evaluation order in the single Integer shortcut. |
| `projected_call` | **Evidence + safety.** A split value argument may use `record_projection::materialize_row` and guarded `row_argument` acquisition. A writable borrow must retain a live contiguous address. **Gap.** Direct receiver and argument forms still stand in for some owner and staging proofs. |

## Remaining review boundaries

* **Possible duplicate admission.** `local_operation` and `return_operation`
  both select an owner literal. Both defer to `owner_literal` for the
  actual provider and initializer obligations. Their distinct local and
  output lifetime checks still apply.
* **Missing proof.** An addressable indexed row is insufficient evidence for
  a stable writable borrow across later effects. Keep selection, replacement
  and cleanup checks even when the member descriptors exist.
* **Missing provider.** A scoped split-row borrow and an escaping owned
  environment require different storage. The former does not establish a
  descriptor-backed lifetime for every captured aggregate.
* **Semantic restriction.** Readonly writes and escapes of borrowed
  environments must still fail before delivery. A rejected physical route
  cannot suppress later source errors. See [requirements](../../compiler/tests/generic_operations/requirements.php).

## Separate evidence

Use [storage-effect checks](v02_storage_effects_ng.md) for re-entry, aliasing,
replacement and escape. A descriptor alone proves none of them. The 24
narrow-reference cases in [GC15](general_operations.md#gc15--qualification-on-dev002)
are historical and unconfirmed here. Metadata publication and boxed-value
policy remain separate. This audit makes no new runtime qualification claim.
