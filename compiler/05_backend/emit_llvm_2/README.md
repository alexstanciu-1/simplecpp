# LLVM 2 emission

Doc Status: supporting

[Llvm2_Renderer](renderer.php) composes the encoding traits.
[Verification](verification.php) checks the available services before
rendering. Follow the `Action` annotations for individual instructions.

## Contract

Consume the settled structured_unit, explicit operands, service dependencies
and physical plans. Encode LLVM types, instructions, branches, ABI attributes,
intrinsics and target primitives. Verify that every physical input, storage
use and call agrees with its definition. Encode both direct and descriptor
operations from the supplied data.

## Before moving a decision

1. Identify the physical decision that still occurs in emission. For
   example, [storage](storage.php) encodes the supplied backing groups and
   checks slot identity against the [lowered plan](../lowering/scratch_frame.php).
   Keep budget calculation and cleanup analysis in lowering.
2. Require an explicit upstream choice for ownership transfer, copy strategy,
   scratch allocation and provider selection. Preserve failure edges and
   cleanup order during translation. Keep source diagnostics in preparation.
3. Compare emitted modules, verify LLVM and check observable execution,
   including failure and cancellation. Publish only successful units and
   retain the existing incremental dependency and retirement boundaries.

Run `python3 -B compiler/tools/check_stages.py --progress` from the repository
root. A method marked `Migrated` overrides its owner's pending default only
for that action. See the [migration record](../../../specs/planning/v02_compiler_stage_migration.md)
for outstanding decisions and the [inventory guide](../../../specs/planning/v02_compiler_stage_skeleton.md)
for the cross-stage checks.
