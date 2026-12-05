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
