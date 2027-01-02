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
	#[Migrated('M09')]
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

	/**
	 * Finish independent copies before the final trivial operand when its evaluation is observable.
	 * @param array[] $staged Pending record snapshots by source slot.
	 * @param array $ordered Captured values by formal position.
	 */
	private function stage_before_operand(array &$staged /** array<uint32,array{record_type_definition,scalar_place}> */,
		array &$ordered /** array<int|string,scalar_place|array|string|int> */, int $index /** uint32 */,
		?int $last_effect /** uint32 */, ast_expression $operand): void
	{
		if ($staged && $index === $last_effect && $operand->type_def()->cpp_trivial_value()) {
			$this->move_staged_arguments($staged, $ordered);
		}
	}

	/**
	 * Retain a by-value record until the final ordered operand has completed.
	 * @param array[] $staged Pending record snapshots by source slot.
	 */
	private function capture_ordinary_input(array &$staged /** array<uint32,array{record_type_definition,scalar_place}> */,
		int $index /** uint32 */, type_definition $type, passing_mode $mode, ast_expression $operand,
		int $conversion /** uint16 */, ?int $last_effect /** uint32 */): scalar_place
	{
		$place = $this->ordinary_input_place($type, $mode, $operand, $conversion);
		if ($mode === passing_mode::value && $last_effect !== null && $this->observable_staging_copy($type)) {
			$staged[$index] = [$type, $place];
		}
		return $place;
	}
}
