<?php

declare(strict_types=1);
namespace scpp\compiler;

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
