<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stable C entry point for one published native overload and supplied arity. */
final class Llvm_String_Abi
{
	/** Yield the concrete overloads in the selected runtime publication. */
	public static function bindings(): \Generator
	{
		foreach (['bool', 'int8', 'byte', 'int16', 'uint16', 'int32', 'uint32', 'int64', 'uint64', 'float',
			'string', 'string_parts_builder', 'text_builder'] as $name) {
			$formatter = type_registry::resolve($name)?->native_string_formatter();
			if ($formatter !== null) yield $formatter;
		}
		foreach (Llvm_String_Publication::KEYS as $key) {
			$binding = runtime_functions::resolve($key);
			if ($binding instanceof runtime_function) yield $binding;
			elseif ($binding instanceof runtime_overloads) {
				foreach ($binding->by_arity as $variants) {
					foreach (is_array($variants) ? $variants : [$variants] as $variant) yield $variant;
				}
			}
		}
	}

	/** Check the precise native overload before publishing a module that references it. */
	public static function admits(string $symbol): bool
	{
		static $symbols = null;
		if ($symbols === null) {
			$symbols = [];
			foreach (self::bindings() as $binding) {
				for ($arity = $binding->required_parameters; $arity <= count($binding->parameters); ++$arity) {
					$symbols[self::symbol($binding, $arity)] = true;
				}
			}
		}
		return isset($symbols[$symbol]);
	}

	public static function type_id(type_definition $type): string
	{
		return preg_replace('/[^a-zA-Z0-9_]/', '_', $type->name);
	}

	public static function peer(type_definition $left, type_definition $right, binary_operator $operator): string
	{
		return 'scpp_llvm_peer_' . self::type_id($left) . '_' . self::type_id($right) . '_' . $operator->name;
	}

	public static function conversion(type_definition $source, type_definition $destination, int $code /** uint16 */): string
	{
		return 'scpp_llvm_convert_' . self::type_id($source) . '_' . self::type_id($destination) . '_' . $code;
	}

	/** Include the supplied arity so native default arguments are applied inside the provider. */
	public static function symbol(runtime_function $binding, int $arity /** uint32 */): string
	{
		$types = array_map(static fn(type_definition $type): string => $type->name, $binding->parameters);
		$key = [$binding->header, $binding->symbol, $binding->receiver_method, $binding->full_arity_argument,
			$types, $binding->return_type_def()->name, $arity];
		return 'scpp_llvm_' . $binding->name() . '_' . substr(hash('sha256', serialize($key)), 0, 20);
	}
}
