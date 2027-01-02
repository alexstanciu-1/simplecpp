<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Tracks movement and conditional consumption of local storage.
 * Stage 3. Use the same availability transitions for concrete and symbolic moves.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::OWNERSHIP, Responsibility::EFFECTS)]
#[MigrationPending('M08')]
trait Preparation_Ownership
{
	/**
	 * A failed take can restore its own input on the corresponding normal edge.
	 * A handler or finalizer must still account for a transfer before an abrupt exit.
	 */
	private function record_consumption(ast_local_binding $source, unavailable_storage|ast_take_expression $cause): void
	{
		$id = $source->storage_id();
		$this->unavailable[$id] = $cause;
		$this->consumed_on_exit[$id] = $cause instanceof ast_take_expression ? unavailable_storage::consumed : $cause;
	}

	/**
	 * Consume owned storage only after checking the source and its live borrows.
	 * Stage 3. Use the same availability transitions for concrete and symbolic moves.
	 */
	#[Migrated('M08')]
	#[Action('move_value')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OWNERSHIP)]
	private function move_value(ast_ownership_expression $move, ast_local_binding $source): void
	{
		if (!Storage_Origin::owned_input($source) || isset($this->take_borrowed[$source->storage_id()])
			|| $move->operand->type_def() !== $source->type_def()) {
			throw new diagnostic($move->source(), $move->byte_start(), 'Move requires an unborrowed owned local or value parameter');
		}
		if (!$source->type_def()->supports_value_move())
			throw new diagnostic($move->source(), $move->byte_start(), 'Move requires Movable: ' . $source->type_def()->diagnostic_name());
		$this->require_collection_available($move, $source);
		$this->check_repeated_consumption($move, $source, 'value');
		$move->prepare(move_postcondition::unavailable);
		$this->record_consumption($source, unavailable_storage::moved);
	}

	/**
	 * Resolve exact output slots after evaluating the input and establish the status relation.
	 * Stage 3. Retain conditional recovery only for the matching take occurrence.
	 */
	#[Migrated('M08')]
	#[Action('take_value')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OWNERSHIP)]
	private function prepare_take(ast_take_expression $take, ?string $initializing): void
	{
		$test = $take;
		while ($test->parent instanceof ast_not_expression) $test = $test->parent;
		$site = $test->parent;
		$ternary_test = $site instanceof ast_ternary_expression && $site->condition === $test;
		$while_test = $site instanceof ast_while_statement && $site->condition === $take;
		if (!($site instanceof ast_take_statement || $site instanceof ast_local_declaration || $site instanceof ast_assignment_statement
			|| $site instanceof ast_if_arm || $site instanceof ast_return_statement || $ternary_test || $while_test)) {
			throw new diagnostic($take->source(), $take->byte_start(), 'Use take as a statement, assignment, return or direct if/ternary condition or positive while condition');
		}
		for ($ancestor = $while_test ? $site->parent : $site; $ancestor !== null && !$ancestor instanceof ast_statement_block; $ancestor = $ancestor->parent) {
			if ($ancestor instanceof ast_for_statement || $ancestor instanceof ast_tested_loop) {
				throw new diagnostic($take->source(), $take->byte_start(), 'Use take in the loop body');
			}
		}
		if (ast_function_declaration::produces_iterator($this->owner->parent)) throw new diagnostic($take->source(), $take->byte_start(), 'take outputs across generator suspension are unsupported');
		$this->value($take->input, $initializing);
		$type = $take->input->type_def()->result_protocol();
		$count = count($take->outputs);
		if ($type === null || $count > ($type->has_error_alternative() ? 3 : 2)) {
			throw new diagnostic($take->source(), $take->byte_start(), 'take requires a result and the output count for its family');
		}
		foreach ($take->outputs as $index => $output) {
			$expected = $index === 0 ? $type->payload_type : ($type->has_error_alternative() && $index === 1 ? type_registry::exception() : type_registry::boolean());
			if ($output instanceof ast_produced_binding) {
				if ($while_test && $expected instanceof carrier_type_definition) $expected->require_write($output, false);
				$output->settle_type($expected);
				$this->local_frames[array_key_last($this->local_frames)][$output->declaration_key()] = $output;
				$slot = $output;
			} else {
				$slot = $this->assignment_local($output, $output->name);
				if (ast_writable_element::origin($slot) !== null) throw new diagnostic($output->source(), $output->byte_start(), 'take requires whole-variable output storage');
				if ($index !== 0) $this->require_take_ready($output, $slot);
				if ($slot->type_def() !== $expected) throw new diagnostic($output->source(), $output->byte_start(), 'take output requires exact ' . $expected->name);
				if ($expected instanceof carrier_type_definition) $expected->require_write($output, false);
				$output->settle_local($slot, unknown: true);
				$this->record_assignment($slot, null);
			}
			if (in_array($slot, $take->slots, true)) throw new diagnostic($output->source(), $output->byte_start(), 'take requires distinct output slots');
			$take->slots[] = $slot;
		}
		// A nested lazy operand can be skipped while a pre-existing status is still true.
		if ($count > 1 && (!$ternary_test || $site->parent instanceof ast_statement)) {
			for ($index = 1; $index < $count; ++$index) $this->track_take_status($take->slots[$index], $take);
		}
		$take->settle_take();
		if ($type->consumes_payload() && $take->input instanceof ast_name_expression) {
			$binding = $take->input->local_binding();
			$this->check_repeated_consumption($take, $binding, 'move-only result');
			$this->record_consumption($binding, $take);
		}
	}
}
