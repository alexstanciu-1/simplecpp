<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Map handle ownership operations to the intrinsic representation.
 * Stage 3: keep the same retain and take semantics for projected handles.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::LIFETIME)]
#[MigrationPending('M02')]
trait Lowering_Representations
{
	/**
	 * Retain and take both publish the new control before retiring an occupied destination.
	 * Stage 3: retain publication order for direct and erased handle replacement.
	 */
	#[Migrated('M02')]
	#[Action('handle_representation')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	private static function handle(physical_operation $operation, string $kind): physical_binding
	{
		return new physical_binding($operation, physical_route::intrinsic, $kind, match ($operation) {
			physical_operation::initialize => owner_opcode::empty,
			physical_operation::acquire, physical_operation::replace => owner_opcode::retain,
			physical_operation::relocate, physical_operation::commit => owner_opcode::take,
			default => throw new \LogicException('Missing handle operation'),
		});
	}
}
