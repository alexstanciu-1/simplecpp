<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Bounded by-value traversal of a typed collection with identity-converted outputs. */
final class Iteration_Walk
{
	public static function supports(ast_foreach_statement $loop): bool
	{
		$type = $loop->source_value->type_def();
		return ($type instanceof vector_type_definition || $type instanceof hash_type_definition) && !$loop->keys_only
			&& !$loop->value instanceof ast_writable_element && $loop->conversion === value_conversion::identity;
	}

	/** Select source once, bind outputs, then advance before every execution of the lexical body. */
	public static function emit(ast_foreach_statement $loop, \Closure $select, \Closure $bind, \Closure $advance, \Closure $body, \Closure $finish): void
	{
		$source = $select($loop->source_value);
		$key = $loop->key === null ? null : $bind($loop->key, true);
		$value = $bind($loop->destination, $loop->destination === $loop->value);
		$advance($source, $key, $value);
		$finish($body($loop->body));
	}
}
