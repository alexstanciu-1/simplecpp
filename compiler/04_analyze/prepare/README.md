# Preparation

Doc Status: supporting

Start at [Program_Preparation](program.php) for declaration order and
[Preparation_Body](body.php) for the single traversal of a body.
[Preparation](prepare.php) composes the action traits. Look for an
`Action` attribute to find a semantic decision. Helpers inherit their
declaring type's stage, subject, responsibilities and migration slice.

## Contract

Consume source occurrences, settled declarations and published capabilities.
Keep the selected operation, type, conversion, destination, effect and
borrow facts on their existing nodes. Preserve separate occurrences even
when they use the same type. Report invalid source here. A missing physical
provider is a distinct implementation problem.

[Semantic_Requirements](semantic_requirements.php) records the ordered uses
of symbolic operands during the same visit. Each entry borrows its original
node. Ordinary bodies need no sequence. Body completion seals the sequence
and publishes the terminal transfer proof. Invalidation detaches both the
sequence and its summary. The previous published ABI survives for comparison.

[Program_Preparation](program.php) joins free bodies and method templates
before asking [lowering](../../05_backend/lowering/generic_planning.php) to
settle pending demands. Validate authored read-only receiver contracts after
this join and before requesting exports. Keep installed contracts intact.

[Argument binding](arguments.php) consumes the selected declaration or
callable signature. Ask it for arity, passing mode and fixed defaults.
Use the binding for substituted input types. Keep conversions indexed by
written occurrence. The invocation's `formal_slot()` maps written positions
to parameters. Its `written_index()` excludes omitted defaults. Keep the
complete permutation for construction and default enumeration. A published
provider can have synthetic receiver operands. [Runtime calls](runtime_calls.php)
select its overload before applying the common checks.

## Expression requests

Pass the consumer's [expression use](../../03_parse/structures/abstract.php)
to [value()](expressions.php). Its `request()` is transient. A short ternary
can test and deliver the same occurrence. Keep each arm's conversion and
access facts on the existing syntax and evaluate only the chosen arm.

| Request | Preparation rule |
|---|---|
| `read_value` | Join value types for delivery. A condition checks truth separately on each returning arm. |
| `borrow_value` | Check exact storage, origin, access mode and lifetime on every returning path. |
| `select_destination` | Check replacement permission and, for an update, read permission. A writable path need not lend an address. |
| `construct_value` | Request initialization explicitly for ordinary locals, by-value arguments and value returns. A contextual type alone does not request construction. |
| `discard_expression` | Preserve reached effects, checks and cleanup. A void return also rejects any returning value arm. |

[Reset and reprepare](../../tests/expression_use.php) must restore permissions
and visit counts. For [retained edits](../../tests/generic_operations/shared_cast_edits.php),
reuse unchanged caller syntax, retain the last successful output on error
and compare diagnostics and recovered modules with fresh compilation.
Repeating a successful build must leave preparation and emission idle.

## Writable destinations

[Semantic_Destination](semantic_destination.php) reads the prepared operations
on the existing expression. A mutation arm supplies its own provider demands.
[Storage_Origin](storage_origin.php) identifies what was selected.
[Storage_Dependency](storage_dependency.php) records what must survive.
Keep the first conflict and successful call dependencies when checking an
RHS or later arguments. Retaining a receiver cannot protect a relocated element.

## Collection operations

[Collection roles](collection_roles.php) resolve adopted argument names against
the current declaration. The [contract](collection_contract.php) separates
public operations from the grants for live indexed access and writable
iteration. A named positional getter and replacement can implement an eager
update. A returned value alone cannot back a reference. Keep a missing key,
a present null and a present zero distinct when selecting a probe.

[Element requirements](element_provider.php) distinguish lending an address
from acquiring an independent value. Validate source and installed provider
signatures before granting access. Retain the declaration dependency when
an edited provider withdraws or restores a role.

Rebinding a collection replaces both private grants together. A nested
field write requires scoped access and replacement from the selected owner
and consumer. Check these through [inline_write](collection_roles.php).
A terminal argument ends evaluation before conversion or dispatch, including
when [binding](arguments.php) has already substituted a generic signature.

## Reachable paths and declaration evidence

[Statements](statements.php) visit each source occurrence once. Add continuing
predecessors to [flow_join](structures.php) so unavailable storage, take
readiness, status and constructor initialization agree about reachability.
Keep condition evaluation and completion in [control flow](control_flow.php).

Use the substituted entry types in [closures](closures.php) and
[worker checks](mt_safety.php). A shared helper needs its transitive worker
guarantee. Direct helpers can require inspection of their bodies.
[Decoder preparation](serialization.php) owns watched field declarations,
supported defaults and required fields. Recheck a changed nested schema
against a fresh build before relying on its published binding.

## Published guarantees

Use [verify_observation](collection_roles.php) at declaration validation
and again after forwarding receiver effects. Preserve each caller's treatment
of an unavailable summary. A helper called by a worker still needs its own
transitive proof. [Mt_Rules](mt_safety.php) checks symbolic locals, parameter
modes and ordinary dispatch. A locally owned buffer is excluded even when
the substituted inputs and result are scalar.

Resolve the callable signature and capture permissions here. A missing
adapter or service is a separate [physical query](../../05_backend/lowering/generic_requirements.php).
Keep that distinction when diagnosing an unchanged caller after a callee edit.

## Before moving a decision

1. Trace the consumer of the fact and its invalidation watch. Retain the
   current implementation while proving the extracted action behaves identically.
2. Transfer descriptor selection, physical copies, scratch and ABI choices
   to lowering. Preserve source ownership, alias restrictions, required
   presence, short circuit and observable evaluation order here.
3. Reset stale occurrences through [reset.php](reset.php). Keep failed work
   pending. Read foreign declarations only after publication. Compare a
   body edit, failure and restoration with a fresh build.

Run `python3 -B compiler/tools/check_stages.py --progress` from the repository
root. A method marked `Migrated` overrides its owner's pending default only
for that action. See the [migration record](../../../specs/planning/v02_compiler_stage_migration.md)
for the initial split, the [C06 audit](../../../specs/planning/v02_final_responsibilities.md)
for the earlier audit, the [C07 decision inventory](../../../specs/planning/v02_stage_boundaries.md)
for the previous boundaries, the [C08 provider review](../../../specs/planning/v02_provider_qualification.md)
for current qualification and the [inventory guide](../../../specs/planning/v02_compiler_stage_skeleton.md)
for the cross-stage checks.
