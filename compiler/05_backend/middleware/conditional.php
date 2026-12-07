<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stream each prepared test before its lexical body. A missing else always permits fallthrough. */
final class Conditional_Walk
{
	/** Report termination only when every path through the conditional exits. */
	public static function emit(ast_if_statement $statement, \Closure $open, \Closure $body, \Closure $close): bool
	{
		$terminated = true;
		foreach ($statement->arms as $index => $arm) {
			$edge = $open($arm, $index);
			$ended = $body($arm->body);
			$close($arm, $edge, $ended);
			$terminated = $terminated && $ended;
		}
		return $terminated && $arm->condition === null;
	}
}

/** Visit the two result operands with the conversion selected during preparation.
 * A null true arm denotes the condition value already captured by an Elvis expression.
 */
final class Ternary_Walk
{
	public static function arms(ast_ternary_expression $source, \Closure $visit): void
	{
		$visit(true, $source->when_true, $source->true_conversion);
		$visit(false, $source->when_false, $source->false_conversion);
	}
}

/** A local or field conditional write selects its place once, before the lazy fallback. */
final class Conditional_Write
{
	/** @template T @param \Closure(mixed,ast_node,ast_expression,int):T $if_absent @return T */
	public static function emit(ast_assignment_statement $source, \Closure $select, \Closure $if_absent): mixed
	{
		$target = $source instanceof ast_property_compound ? $source->target : $source->local_def();
		$place = $select($target);
		return $if_absent($place, $target, $source->value, $source->conversion());
	}
}

/** A single-key conditional store keeps the selected collection place and the evaluated key. */
final class Conditional_Entry
{
	/** @return array{mixed,mixed} Backend-owned place and key. */
	public static function select(ast_index_expression $entry, \Closure $place, \Closure $key): array
	{
		$selected = $place($entry->receiver);
		return [$selected, $key($entry->index)];
	}
}

/** A guarded index reads the selected field after its key has run. */
final class Guarded_Index
{
	public static function field(ast_index_expression $index, ?ast_expression $active): ?ast_field_expression
	{
		return $active !== null && $index->receiver instanceof ast_field_expression && $index->in_nullsafe_index_run()
			? $index->receiver : null;
	}
}

/** Peel boxed index and named-property projections back to their writable root. */
final class Boxed_Path
{
	/** @return array{ast_expression,array<int,ast_expression|string>} Parents keyed by source end, in evaluation order. */
	public static function split(ast_expression $row): array
	{
		$keys = [];
		while ($row instanceof ast_index_expression || ($row instanceof ast_field_expression && $row->is_dynamic_key())) {
			$keys[$row->end] = $row instanceof ast_index_expression ? $row->index : $row->field;
			$row = $row->receiver;
		}
		return [$row, array_reverse($keys, true)];
	}
}

/** Visit a membership needle before its collection and publish the prepared capture boundary. */
final class Membership_Walk
{
	public static function emit(ast_binary_expression $source, \Closure $needle, \Closure $collection, \Closure $test): mixed
	{
		$key = $needle($source->left);
		$sequence = $collection($source->right);
		return $test($key, $sequence, $source->stages_membership_key());
	}
}

/** Carry each captured interior operand into the next comparison on its success edge. */
final class Comparison_Chain
{
	/** Evaluate each written operand once and publish its test before visiting the next operand. */
	public static function emit(ast_comparison_chain $chain, \Closure $operand, \Closure $compare): void
	{
		$left = $operand($chain->links[0]->left, 0, false);
		$last = array_key_last($chain->links);
		foreach ($chain->links as $i => $link) {
			$final = $i === $last;
			$right = $operand($link->right, $i + 1, $final && $link->operator->membership() && !$chain->suspends);
			$compare($link, $left, $right, $final);
			$left = $right;
		}
	}
}
