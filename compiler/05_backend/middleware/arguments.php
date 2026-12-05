<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The prepared slot mapping orders written arguments first, then omitted defaults. */
final class Call_Arguments
{
	/** @param array<int,mixed> $parameters @return iterable<int,mixed> */
	public static function evaluation(ast_node $site, array $parameters): iterable
	{
		return isset($site->named) ? self::named($site->named, $parameters) : $parameters;
	}

	/** @param array<int,mixed> $parameters */
	private static function named(Named_Arguments $named, array $parameters): \Generator
	{
		foreach ($named->slots as $i => $slot) yield $i => $parameters[$slot];
	}

	/** Bind previously staged values to the prepared native signature. @param array<int,mixed> $values @return array<int,mixed> */
	public static function ordered(ast_node $site, array $values): array
	{
		if (!isset($site->named)) return $values;
		$ordered = [];
		foreach ($site->named->slots as $i => $slot) $ordered[$slot] = $values[$i];
		ksort($ordered);
		return $ordered;
	}
}
