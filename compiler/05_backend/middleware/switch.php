<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stream the lexical clauses after selecting the subject once. */
final class Switch_Walk
{
	/** Supply the fallthrough destination separately from the switch exit. Return whether a default exists. */
	public static function bodies(ast_switch_statement $statement, \Closure $clause): bool
	{
		$default = false;
		$last = array_key_last($statement->arms);
		foreach ($statement->arms as $index => $arm) {
			$default = $default || $arm->condition === null;
			$clause($arm, $index, $index === $last ? null : $index + 1);
		}
		return $default;
	}
}

/** The default can be written anywhere but is selected only after the other labels miss. */
final class Match_Walk
{
	/** @return \Generator<int,ast_match_arm,mixed,ast_match_arm> Tested arms and the prepared default. */
	public static function tested(ast_match_expression $source): \Generator
	{
		foreach ($source->arms as $index => $arm) {
			if ($arm->labels === []) $default = $arm;
			else yield $index => $arm;
		}
		return $default;
	}
}
