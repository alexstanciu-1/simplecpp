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
		$setup = '';
		foreach (['left', 'right'] as $name) {
			$operand = $site->$name;
			$type = $operand->type_def();
			array_push($headers, ...$type->cpp_headers());
			if (isset($split[$name])) {
				$native = $type->cpp_type();
				$absent = match ($site->peer_equality->$name) {
					value_projection::nullable => "$native{}",
					value_projection::false_sentinel => "$native::from_false()",
					value_projection::bool_sentinel => "({$name}_value ? $native::from_true() : $native::from_false())",
					default => Scalar_Lowering::unsupported($operand),
				};
				$setup .= "auto $name = {$name}_present ? $native({$name}_value) : $absent; ";
			} elseif ($type === type_null::instance()) $setup .= "auto $name = nullptr; ";
			$expressions[] = $site->peer_equality->observation?->lower_operand($operand, $name) ?? $name;
		}
		$carrier = $site->left->type_def() instanceof carrier_type_definition ? $site->left->type_def() : $site->right->type_def();
		$body = $carrier->lower_prepared_binary($site, ...$expressions);
		// A fixed identity result still consumes both already evaluated inputs.
		$setup .= '(void)left; (void)right; ';
		return new cpp_inline_adapter('compare_carriers', $parameters, type_bool::instance(), $setup . "return $body;", false, headers: array_values(array_unique($headers)));
	}
}
