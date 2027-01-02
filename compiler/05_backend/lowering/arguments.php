<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Transfer captured records into independent parameter slots.
 * Stage 3: preserve the original slot lifetime when combining concrete and projected inputs.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
trait Lowering_Arguments
{
	/**
	 * Move staged values into independent parameter slots, preserving each moved-from object's lifetime.
	 * @param array<int,array{record_type_definition,scalar_place}> $staged_records
	 * @param array<int,scalar_place|string|int> $args
	 * Stage 3: complete each staged record before transferring it to either calling convention.
	 */
	#[Action('stage_arguments')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function move_staged_arguments(
		array &$staged_records /** array<uint32,array{record_type_definition,scalar_place}> */,
		array &$args /** array<uint32,scalar_place|string|int> */
	): void
	{
		foreach ($staged_records as $slot => [$type, $staged]) {
			$args[$slot] = $this->record_slot($type);
			$this->copy_record($args[$slot], $staged, physical_operation::acquire, move_strings: true);
			$this->complete_record($type, $args[$slot]);
		}
		$staged_records = [];
	}
}
