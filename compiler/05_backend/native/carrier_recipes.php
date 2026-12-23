<?php

declare(strict_types=1);
namespace scpp\compiler;

/** C++ runtime spellings for carrier operations called by either IR emitter. */
final class Native_Carrier_Recipes
{
	public static function presence(type_definition $type, bool $success = false): cpp_inline_adapter
	{
		$parameter = new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference);
		return new cpp_inline_adapter('carrier_presence', [$parameter], type_bool::instance(),
			$success ? 'return input.has_value();' : 'return ' . $type->lower_cpp_presence('input') . ';', false, headers: $type->cpp_headers());
	}

	/**
	 * Split scalar carriers arrive as a presence word and payload. Native carriers arrive by reference.
	 * @param list<cpp_adapter_parameter> $parameters
	 * @param array<string,bool> $split
	 */
	public static function comparison(ast_binary_expression $site, array $parameters, array $split): cpp_inline_adapter
	{
		$headers = $expressions = [];
		foreach (['left', 'right'] as $name) {
			$operand = $site->$name;
			array_push($headers, ...$operand->type_def()->cpp_headers());
			$expressions[] = $site->peer_equality->observation?->lower_operand($operand, $name) ?? $name;
		}
		$carrier = $site->left->type_def() instanceof carrier_type_definition ? $site->left->type_def() : $site->right->type_def();
		$body = $carrier->lower_prepared_binary($site, $expressions[0], $expressions[1], split: $split);
		return self::peer($parameters, $headers, $body, $site->operator);
	}

	/** @param cpp_adapter_parameter[] $parameters
	 * @param string[] $headers
	 */
	public static function peer(array $parameters /** list<cpp_adapter_parameter> */, array $headers /** list<string> */,
		string $body, binary_operator $operator): cpp_inline_adapter
	{
		// Fixed outcomes may leave parameters unused. All operands have already been evaluated.
		$setup = '';
		foreach ($parameters as $parameter) $setup .= "(void)$parameter->name; ";
		return new cpp_inline_adapter('compare_carriers', $parameters, type_bool::instance(), $setup . "return $body;", false, headers: array_values(array_unique($headers)), variant: $operator->name);
	}
}
