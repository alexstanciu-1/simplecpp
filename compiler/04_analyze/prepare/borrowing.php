<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Guards unique slot selection across nested updates.
 * Stage 3. Protect the selected slot through both ordinary and generic argument evaluation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::EFFECTS)]
#[MigrationPending('M08')]
trait Preparation_Borrowing
{
	/** A lexical alias or reference capture can invalidate the original slot's presence and take guards. */
	private function expose_slot(ast_local_binding $binding): void
	{
		$id = $binding->storage_id();
		$this->take_borrowed[$id] = true;
		unset($this->guards[$id], $this->take_status[$id]);
	}

	/** Direct and continued field stores protect the same selected owner during an effectful RHS. */
	private function prepare_field_rhs(ast_assignment_statement|ast_field_assignment $write, ?ast_field_expression $root,
		?string $initializing, ?type_definition $destination): void
	{
		if ($root?->field_access === record_access::checked_unique && !$this->stable_operand($write->value)) {
			$this->with_unique_borrow($root->receiver, $write,
				fn() => $this->value($write->value, $initializing, destination: $destination));
		} else $this->value($write->value, $initializing, destination: $destination);
	}

	/**
	 * Exclude transfers, aliases and suspension while evaluating a borrowed receiver's arguments or RHS.
	 * Stage 3. Protect the selected slot through both ordinary and generic argument evaluation.
	 */
	#[Migrated('M08')]
	#[Action('unique_borrow')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OWNERSHIP)]
	private function with_unique_borrow(ast_expression $receiver, ast_assignment_statement|ast_field_assignment|ast_call_expression|ast_index_expression|ast_index_assignment $site, \Closure $prepare): mixed
	{
		$binding = $receiver instanceof ast_name_expression ? $receiver->local_binding() : null;
		$owned = $binding instanceof ast_local_declaration && !$binding instanceof ast_local_alias
			|| ($binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::value);
		$id = $binding?->storage_id();
		if (!$owned || isset($this->take_borrowed[$id])) {
			throw new diagnostic($site->source(), $site->byte_start(), $site instanceof ast_call_expression
				? 'Unique method receiver requires an unaliased owner' : 'Cannot prove unique field owner stays live across the compound RHS');
		}
		$previous = $this->selected_unique_slots[$id] ?? null;
		$this->selected_unique_slots[$id] = $site;
		$before = $this->suspension_count;
		try {
			$result = $prepare();
			if (isset($this->take_borrowed[$id]) || $before !== $this->suspension_count) $this->require_unselected_unique_slot($id);
			return $result;
		} finally {
			if ($previous === null) unset($this->selected_unique_slots[$id]);
			else $this->selected_unique_slots[$id] = $previous;
		}
	}

	/** An active field borrow excludes writes, transfers, or new aliases of its owner slot. */
	private function require_unselected_unique_slot(int $id /** uint32 */): void
	{
		$site = $this->selected_unique_slots[$id] ?? null;
		if ($site instanceof ast_call_expression) throw new diagnostic($site->source(), $site->byte_start(), 'Argument may invalidate the unique method receiver');
		if ($site instanceof ast_index_expression || $site instanceof ast_index_assignment) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Indexed access may invalidate the selected unique field owner');
		}
		if ($site !== null) throw new diagnostic($site->value->source(), $site->value->byte_start(),
			$site instanceof ast_field_assignment ? 'Assignment RHS may invalidate the selected unique field owner'
				: 'Compound RHS may invalidate the selected unique field owner');
	}
}
