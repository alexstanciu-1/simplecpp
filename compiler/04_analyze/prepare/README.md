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

[Semantic_Requirements](semantic_requirements.php) is the existing publication
hook. Ordinary operations already carry node facts. The optional collector
still records extra shared demands and selects some implementation candidates.
Lowering binds descriptor order and physical inputs on the selected signature.
Keep binding identity and the source occurrence together. Never revisit the
whole body to discover them.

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
