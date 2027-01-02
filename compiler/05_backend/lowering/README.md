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
for outstanding decisions and the [inventory guide](../../../specs/planning/v02_compiler_stage_skeleton.md)
for the cross-stage checks.
