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
for outstanding decisions and the [inventory guide](../../../specs/planning/v02_compiler_stage_skeleton.md)
for the cross-stage checks.
