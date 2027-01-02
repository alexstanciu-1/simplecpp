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

[Calls](calls.php) encode the instruction's selected indirect target and
staged result. Assert that the scratch frame agrees with the instruction.
Release uninitialized backing on the failure edge. Publish the result on
the success edge. [Callback adapters](descriptors.php) encode positions
bound in lowering using the same operand encoder as ordinary calls.

## Expression instructions

[Lowering](../lowering/physical_resolver.php) selects the integer opcode and
width restoration. Encode `nsw` only for the corresponding nonwrapping
opcodes. A shared function can contain both fixed and projected arithmetic.
Use the [same primitive encoders](instructions.php) for ordinary operands,
[resumed words](generators.php) and [boxed alternatives](boxed.php).
Dispatch on runtime tags using the supplied cases and predicates. Pass LLVM
operands directly to the encoders without constructing scalar instructions.

[Integer widths](../lowering/instructions.php) are separate from evaluated
operands. [Numeric emission](numeric.php) checks the count against the fixed
or descriptor width before narrowing or shifting. Guard floating conversions
before `fptosi`. For [descriptor stores](descriptors.php), check the logical
bounds before writing the destination at its physical width. Keep guards on
the reached edge with its cleanup and failure continuation.

## Writable destinations

Encode the commit and width supplied by lowering in
[descriptor operations](descriptors.php). Preserve independent addresses,
guarded retirement and failure edges. Verify the supplied storage mapping
before emission. A missing provider cannot be inferred from a source
parameter ordinal or replaced by an implicit null.

## Collection encoding

[Buffer instructions](buffers.php) verify range policies and projection
kinds before encoding addresses. Bind target keys for intrinsic text owners
and encode the [transfer action](../lowering/buffer_transfer.php) from the
place and element binding. Keep pointer equality, copy status and failure
branches explicit. [Managed copies](managed.php) and [repeated construction](mutation.php)
must honor the supplied lifetime and roll back only initialized elements.
Check synthetic places as well as instructions emitted for source calls.

## Descriptor and return encoding

[Descriptor encoding](descriptors.php) consumes the ordered bindings from
the published unit. Validate geometry and required services before emitting
addresses. Preserve the position of absent entries.

[Control emission](control.php) consumes the delivery on each lowered exit,
including fallthrough. Preserve the order of loads, resets, cleanup and
publication. Check a cancelled pending return as well as a successful one
when changing these instructions.

## Published physical operations

Use the consuming unit's [element bindings](../lowering/descriptor.php)
for range acquisition, child operands and text equality. Encode the
published transfer for the requested operation, including synthetic
cursor keys and captured text. The target supplies text header geometry.

Check [staged acquisitions](storage.php) against the final frame. A
disagreement is an internal error. Preserve the active cleanup edge,
the sparse trust check and the supplied delivery companion.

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
for the initial split, the [C06 audit](../../../specs/planning/v02_final_responsibilities.md)
for the earlier audit, the [C07 decision inventory](../../../specs/planning/v02_stage_boundaries.md)
for the previous boundaries, the [C08 provider review](../../../specs/planning/v02_provider_qualification.md)
for current qualification and the [inventory guide](../../../specs/planning/v02_compiler_stage_skeleton.md)
for the cross-stage checks.
