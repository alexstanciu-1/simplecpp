# Lowering

Doc Status: supporting

[Lowering_Publication](publication.php) creates a private worker against the
settled generation. [Scalar_Function_Lowering](function.php) builds a body.
[Physical_Plan](lowering.php) exposes existing scalar_function data through
get-only properties. Its referenced objects still belong to their original
owners. The view adds no parallel storage or additional body traversal.

## Contract

Consume prepared occurrences, selected conversions and semantic obligations.
Resolve representation, providers, descriptors, argument delivery and the
calling convention once. Map every source position explicitly, including
justified omissions, and keep hidden parameters separate. An omitted place
never cancels evaluation or cleanup. Reuse the same action for ordinary and
shared operations with either known layout or descriptor evidence.

[Shared_Generics](generic_planning.php) settles changed symbolic bodies
at the preparation join. [Demand_Replay](demand_replay.php) consumes the
sealed sequence once, including lexical boundaries. A declined convention
also completes that attempt. Never repeat binding to discover dependencies.
Use the separate graph pass for transitive obligations, exports and changed
caller contracts. Consult [Physical_Resolver](physical_resolver.php) for
Integer conversion and width restoration across fixed and projected layouts.

Publish [structured_unit](structured.php) with symbols, procedures, control
regions, operations, storage, cleanup and required services. The unit
still carries some generic plans. Use the bound signature for input origins,
descriptor order and result transport. [Scratch planning](scratch_frame.php)
charges backing after cleanup proves which intervals are disjoint. A unit
owns its global startup bodies, retirement order and inline requests.

[Call requirements](call_requirements.php) and [call delivery](calls.php)
use the prepared source permutation. [Arguments](arguments.php) captures
written operands, handles by-value snapshots and fills defaults in physical
order. Keep borrowed addresses live through the last callee use. Reserve
staged output before constructing it. Arm an owner guard only after success.
The [call instruction](scalar_ir.php) qualifies the indirect target and
records the failure rollback obligation.

## Expression values and instructions

[Physical reads](physical_value.php) reuse an immediate or captured word
and load a borrowed place at the read site. Use `scoped_word()` when a
result must survive cleanup of a receiver or argument. Keep the existing
[carrier snapshot](carriers.php) through the state test. Perform checked
extraction only on the selected edge. A borrowed reference retains its origin
and address through the last use.

[Selection](selection.php) delivers a returning match or ternary arm inside
its own cleanup region. Elvis reuses the tested operand. A throwing arm
writes no result. [Discard](control.php) still performs reached checks,
calls, mutations and cleanup. Select a destination once and retain the old
value when the operation needs it.

[Conversions](conversions.php) apply the prepared operation to the captured
input before delivery. A checked narrowing must succeed before publication.
[Arithmetic](numeric.php) restores the execution width before a separate
write-back conversion. A concrete signed word keeps native overflow semantics
even in a shared body. Projected arithmetic uses the selected binder's width.

[Width evidence](instructions.php) travels separately from the value and
shift count. A scalar width conversion carries fixed bits and signedness.
A projected shift uses its parameter descriptor for the count limit and
operates on an already extended word. Check the count before shifting
and restore the projected width after a left shift.
[Boxed operations](boxed.php) bind each admitted primitive before LLVM 2
encodes the runtime tag branches.

## Writable destinations

[Physical selection](physical_selection.php) visits only reached selectors
at runtime. Separate presence from truth and preserve the winning receiver
through the borrow. [Destination steps](physical_destination.php) consume
the selected slot or use the prepared indexed provider for replacement.
Capture the old value before the RHS. Commit after conversion succeeds.
[Exact ownership](exact_ownership.php) checks the identity of the guarded
allocation across nested regions before simplifying cleanup.

## Collection providers

[Collection binding](collection_binding.php) supplies the prepared method or
validated field for scans and traversal. Keep borrowed places distinct from
owned snapshots. A concrete owner in a shared body uses its own ordinary
storage when no projection is bound. [Symbolic elements](element_collections.php)
still require the selected layout and delivery evidence.

[Owner transfer](buffer_transfer.php) combines the place layout and element
lifetime with the target header key. Preserve the full relocation extent,
including a parts builder's trailing count. Publish before retirement when
element cleanup can observe the destination.

## Contracts at publication

[Decoder publication](record_decoder.php) maps prepared fields to layout,
staging and cleanup. Consume the schema attached to the binding, including
defaults, even when the call site did not change.

[Unit collection](structured.php) binds descriptor arguments by call and
physical position through [Physical_Elements](descriptor.php). Keep distinct
the forwarded companion and a locally acquired copy. Bind each explicit
and resumed [exit](control_ir.php) against its signature. Bind fallthrough
once after cleanup has settled the last expression. Compare explicit and
residual exits in [stage publication](../../tests/stage_publication.php).

## Binding after substitution

Use the settled input map to locate the collection receiver. Resolve each
associated type from that receiver. Derive snapshot demands from value
parameters, results and operation projections. An opaque borrow alone
does not require a fixed copy. Qualify compact storage independently of
the source declaration's Element grant.

[Generic_Requirements](generic_requirements.php) qualifies presence,
table policy, staged replacement and callback adapters after the source
grant. A late position mapping is published only after every required
owner is bound. [shared_frame](scratch_requirements.php) is cloned with its
plan. Keep local capacity separate from the aligned limit inherited from
callees. A staged local can still forward a restricted binding.

[Physical_Elements](descriptor.php) binds child descriptors, range
acquisition and owner transfer pairs for the unit. A later concrete layout
may refine an earlier opaque element. Recheck dependent moves when that
changes the lifetime operation. Bind delivery companions and failure
rollback on [element instructions](elements.php) before emission.

## Before moving a decision

1. Compare ordinary, shared and explicitly specialized outputs and actual
   emitted definitions. Preserve direct construction and source order.
2. Establish initialized state on each exit. Reuse a slot only after all
   borrows, retained owners and cleanup obligations on every path have ended.
   Check widths, alignment and the shared scratch budget before publication.
3. Rebuild only affected units. Preserve prior published results on failure
   and invalidate unchanged callers when provider or signature facts change.

Run `python3 -B compiler/tools/check_stages.py --progress` from the repository
root. A method marked `Migrated` overrides its owner's pending default only
for that action. See the [migration record](../../../specs/planning/v02_compiler_stage_migration.md)
for the initial split, the [C06 audit](../../../specs/planning/v02_final_responsibilities.md)
for the earlier audit, the [C07 decision inventory](../../../specs/planning/v02_stage_boundaries.md)
for the previous boundaries, the [C08 provider review](../../../specs/planning/v02_provider_qualification.md)
for current qualification and the [inventory guide](../../../specs/planning/v02_compiler_stage_skeleton.md)
for the cross-stage checks.
