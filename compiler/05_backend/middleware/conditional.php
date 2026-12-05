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
