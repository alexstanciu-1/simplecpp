<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Source operation on a selected slot, independent of how that slot is reached. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M07')]
enum destination_operation
{
	case replace;
	case compound;
	case coalesce;
	case update;

	public function interval(): storage_interval
	{
		return $this === self::replace ? storage_interval::store : storage_interval::read_modify_write;
	}
}

/** Storage supplying a write. A continued operation reuses its selected input. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M07')]
enum destination_provider
{
	case local;
	case field;
	case index;
	case selected;
	case unsupported;
}

/**
 * Query the original selection and its reachable destinations. The selected operation and
 * its conversions remain on each prepared write, keyed by the original leaf occurrence.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M07')]
final class Semantic_Destination
{
	/** Classify the current step. An update after conditional insertion has its own preceding write. */
	public static function operation(ast_assignment_statement|ast_field_assignment|ast_index_assignment|ast_update_statement $write): destination_operation
	{
		if ($write instanceof ast_update_statement) return destination_operation::update;
		if (!$write instanceof ast_assignment_statement || $write->operator === null) return destination_operation::replace;
		return $write->calculates_value() ? destination_operation::compound : destination_operation::coalesce;
	}

	/** Field and indexed updates specialize ordinary writes. Resets have a separate admission contract. */
	public static function provider(ast_storage_write|ast_field_assignment|ast_index_assignment $write): destination_provider
	{
		return match (true) {
			$write instanceof ast_field_assignment, $write instanceof ast_property_compound, $write instanceof ast_property_update => destination_provider::field,
			$write instanceof ast_index_assignment, $write instanceof ast_index_compound, $write instanceof ast_index_update => destination_provider::index,
			$write instanceof ast_assignment_statement, $write instanceof ast_update_statement =>
				$write->selected === null ? destination_provider::local : destination_provider::selected,
			default => destination_provider::unsupported,
		};
	}

	/** Settle a direct continuation or one checked alternative against the original storage type. */
	public static function settle_selected(ast_assignment_statement|ast_field_assignment|ast_update_statement $write,
		type_definition $type, ?ast_local_binding $local = null): void
	{
		$operation = self::operation($write);
		if ($operation === destination_operation::update) {
			$write->require_update_type($type);
			if ($local !== null) $write->settle_update($local);
		} elseif ($operation === destination_operation::replace) {
			$conversion = $type->prepare_conversion($write->value, conversion_context::assignment);
			if ($write instanceof ast_field_assignment) {
				$write->conversion = $conversion;
				$write->select_replacement(replacement_mode::prepare($type, $write->value, $conversion));
			} else $write->settle_selected($type, $conversion);
		} elseif ($operation === destination_operation::coalesce) $write->prepare_coalescing_assignment($type, $local);
		elseif ($local !== null) $write->prepare_local_compound($local);
		else $write->prepare_storage_compound($type, direct: true);
	}

	/**
	 * A preceding mutation supplies its own provider, including when it occurs inside an arm.
	 * Only fresh leaves introduce storage demands for this selection.
	 * @return \Generator<ast_expression,ast_statement>
	 */
	public static function initial_operations(ast_assignment_statement|ast_update_statement $write): \Generator
	{
		if ($write->branches === null || $write->selected instanceof prepared_mutation) return;
		foreach (self::leaves($write->selected) as $leaf) {
			if ($leaf instanceof prepared_mutation && $leaf->access->can_replace()) continue;
			yield $leaf => $write->branches->operation($leaf);
		}
	}

	/** Selection operators keep their lazy evaluation while the consumer supplies a destination operation. */
	public static function selection(ast_expression $target): bool
	{
		return $target instanceof ast_selection_expression || ($target instanceof ast_binary_expression && $target->operator === binary_operator::coalesce);
	}

	/** A selected argument reserves one owner guard. Only the reached field acquires a receiver. */
	public static function retains_receiver(ast_expression $source): bool
	{
		if ($source instanceof ast_field_expression) return $source->call_borrow && $source->field_access === record_access::checked_shared;
		return self::selection($source) && $source->retains_reference_receiver;
	}

	/** @return \Generator<int,ast_expression> A nonzero key selects the proven-present side of coalescing. */
	public static function leaves(ast_expression $target, bool $present = false): \Generator
	{
		if ($target->completion() === return_behavior::no_continuation) return;
		if ($target instanceof ast_ternary_expression) {
			yield from self::leaves($target->when_true ?? $target->condition, $present);
			yield from self::leaves($target->when_false, $present);
		} elseif ($target instanceof ast_match_expression) {
			foreach ($target->arms as $arm) yield from self::leaves($arm->result, $present);
		} elseif ($target instanceof ast_binary_expression && $target->operator === binary_operator::coalesce) {
			yield from self::leaves($target->left, true);
			yield from self::leaves($target->right, $present);
		} else yield (int)$present => $target;
	}

	/** A subsequent write visits the same alternatives as its prefix or assignment producer. */
	public static function branched(ast_expression $target): bool
	{
		return self::selection($target) || ($target instanceof ast_call_expression && $target->access->can_replace())
			|| self::prior_selection($target) !== null;
	}

	/** Follow only continued branched writes. A mutation inside an arm remains its own leaf. */
	public static function root(ast_expression $target): ast_expression
	{
		while (($prior = self::prior_selection($target)) !== null) $target = $prior;
		return $target;
	}

	/** A detached result, including a postfix value, cannot continue through an earlier selection. */
	private static function prior_selection(ast_expression $target): ?ast_expression
	{
		if (!$target instanceof prepared_mutation || !$target->access->can_replace()) return null;
		$write = $target->mutation();
		return ($write instanceof ast_assignment_statement || $write instanceof ast_update_statement) && $write->branches !== null
			? $write->selected : null;
	}
}
