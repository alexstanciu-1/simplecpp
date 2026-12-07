<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Bounded traversal of a typed collection with identity-converted outputs. */
final class Iteration_Walk
{
	public static function supports(ast_foreach_statement $loop, bool $writable = false): bool
	{
		$type = $loop->source_value->type_def();
		return ($type instanceof vector_type_definition || $type instanceof hash_type_definition) && !$loop->keys_only
			&& ($writable || !$loop->value instanceof ast_writable_element) && $loop->conversion === value_conversion::identity;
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

/** Materialize each prepared key before its value. The backend finishes the hash after all inputs. */
final class Keyed_Input
{
	public static function emit(ast_keyed_collection_expression $source, \Closure $key, \Closure $entry): void
	{
		foreach ($source->entries as $i => $item) {
			$saved = $key($item->key);
			$entry($i, $saved, $item->value, $item->conversion);
		}
	}
}

/** Visit list elements in written order with their prepared destination conversions. */
final class Sequence_Input
{
	/** @return iterable<int,ast_expression> Each key is the conversion for that occurrence. */
	public static function elements(ast_collection_expression $source): iterable
	{
		foreach ($source->elements as $i => $element) yield $source->element_conversion($i) => $element;
	}
}
