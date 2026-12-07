<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Recognize creation of the language's root exception at its prepared source site. */
final class Exception_Construction
{
	public static function message(ast_expression $site): ?ast_expression
	{
		if (!$site->type_def() instanceof type_exception) return null;
		if ($site instanceof ast_new_expression || ($site instanceof ast_call_expression && ($site->constructed_record() !== null
			|| $site->runtime_binding() === $site->type_def()->factory))) return $site->arguments[0];
		return null;
	}
}

/** Visit handlers in selection order. A root arm exhausts language exceptions. */
final class Catch_Selection
{
	/** Return whether every language exception has a handler after emitting the reachable arms. */
	public static function walk(ast_try_statement $statement, callable $emit): bool
	{
		foreach ($statement->handlers as $index => $arm) {
			$type = $arm->binding->type_def();
			$root = $type === type_registry::exception();
			$emit($arm, $index, $type, $root);
			if ($root) return true;
		}
		return false;
	}
}

/** A bare throw refers to the original object of its nearest lexical catch. */
final class Rethrow_Source
{
	/** @return array{ast_catch_clause,bool} Handler and whether lookup crossed a finalizer. */
	public static function locate(ast_rethrow_statement $statement): array
	{
		$finalizer = false;
		for ($node = $statement; !$node instanceof ast_catch_clause; $node = $node->parent) {
			if ($node->parent instanceof ast_try_statement && $node === $node->parent->finalizer) $finalizer = true;
		}
		return [$node, $finalizer];
	}
}
