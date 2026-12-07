<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The prepared slot mapping orders written arguments first, then omitted defaults. */
final class Call_Arguments
{
	/** The prepared leading base initializer precedes the ordinary constructor statements. */
	public static function base_initializer(ast_function_declaration $function): ?ast_base_initialization
	{
		$first = $function->body()->statements[0] ?? null;
		return $first instanceof ast_base_statement ? $first->value : null;
	}

	/** A contextual record literal binds either the authored constructor or the generated field signature. */
	public static function data_signature(record_type_definition $record): ast_function_declaration|data_constructor_signature
	{
		return $record->constructor() ?? $record->declaration->data_constructor;
	}

	/** @param array<int,mixed> $parameters @return iterable<int,mixed> */
	public static function evaluation(?ast_node $site, array $parameters): iterable
	{
		return isset($site->named) ? self::named($site->named, $parameters) : $parameters;
	}

	/** @param array<int,mixed> $parameters */
	private static function named(Named_Arguments $named, array $parameters): \Generator
	{
		foreach ($named->slots as $i => $slot) yield $i => $parameters[$slot];
	}

	/** Select the prepared operand and conversion together. An omitted field may use native default construction. */
	public static function operand(ast_call_expression|ast_construction_expression|null $site, int $index, ast_parameter_declaration|ast_instance_field|type_definition $parameter, ?int &$conversion): ?ast_expression
	{
		if (isset($site->arguments[$index])) {
			$conversion = $site->conversion($index);
			return $site->arguments[$index];
		}
		if ($parameter instanceof type_definition) throw new \LogicException('A prepared callback requires every argument');
		if ($parameter instanceof ast_instance_field) {
			$conversion = $parameter->conversion;
			return $parameter->initializer;
		}
		$conversion = $parameter->default_conversion();
		return $parameter->default_value;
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

	/** Visit packed elements in source order. Each write finishes before the next operand. */
	public static function pack_elements(ast_call_expression|ast_construction_expression|null $site, int $start): \Generator
	{
		for ($i = $start, $count = count($site?->arguments ?? []); $i < $count; ++$i) yield $site->conversion($i) => $site->arguments[$i];
	}

	/** Select an owned callback before any argument that can replace its storage. */
	public static function snapshot_callable(ast_call_expression $call, callback_type_definition $signature): bool
	{
		if ($call->qualifier === call_qualifier::stored_value) return true;
		if (!$call->callable_binding()?->type_def() instanceof owned_callable_type) return false;
		foreach ($call->arguments as $position => $argument) {
			if ($argument instanceof ast_name_expression) continue;
			$slot = $call->named->slots[$position] ?? $position;
			$tail = $signature->variadic_slot;
			$type = $tail !== null && !($call->unpacked ?? false) && $position >= $tail
				? $signature->inputs[$tail]->write_type() : $signature->inputs[$slot];
			if (!self::inert_literal_argument($argument, $type, $call->conversion($position))) return true;
		}
		return false;
	}

	/** Literal initialization cannot observe a sibling when the prepared scalar conversion cannot fail. */
	public static function inert_literal_argument(ast_expression $argument, type_definition $type, int $conversion): bool
	{
		// An owning conversion can allocate, and a lambda can snapshot a sibling's mutable storage.
		if ($type instanceof owned_callable_type) return false;
		return $argument instanceof ast_callable_reference || $argument instanceof ast_lambda_expression || (($argument instanceof ast_integer_expression || $argument instanceof ast_float_expression
			|| $argument instanceof ast_keyword_expression) && self::inert_scalar_conversion($type, $conversion));
	}

	/** Only plain, nonthrowing scalar conversions can move across an old-value read. */
	public static function inert_scalar_conversion(type_definition $type, int $conversion): bool
	{
		if (!$type->cpp_trivial_value()) return false;
		return match ($conversion) {
			value_conversion::identity, value_conversion::boolean_integer, value_conversion::integer_boolean,
			value_conversion::integer_widen, value_conversion::integer_proven, value_conversion::numeric_floating,
			value_conversion::floating_boolean, value_conversion::floating_integer_proven => true,
			default => false,
		};
	}
}
