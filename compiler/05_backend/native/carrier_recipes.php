<?php

declare(strict_types=1);
namespace scpp\compiler;

/** C++ runtime spellings for carrier operations called by either IR emitter. */
final class Native_Carrier_Recipes
{
	/** One native condition recipe for both the publisher and a prepared caller. */
	public static function truth(type_definition $type, cpp_adapter_mode $mode, bool $checked): cpp_inline_adapter
	{
		return new cpp_inline_adapter('truth', [new cpp_adapter_parameter($type, 'value', $mode)], type_bool::instance(),
			'return ' . ($checked && $type->result_protocol()?->family === 'result'
				? $type->payload_type->lower_cpp_condition('value.checked_ref()') : $type->lower_cpp_condition('value')) . ';', false, headers: $type->condition_headers(), variant: $checked ? 'checked' : null);
	}

	/** A checked observation must fail before evaluation of the next operand. */
	public static function require_payload(carrier_type_definition $type): cpp_inline_adapter
	{
		return new cpp_inline_adapter('require_result', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
			type_void::instance(), '(void)input.checked_ref();', false, headers: $type->cpp_headers());
	}

	/** Preserve the prepared conversion and the already selected operand representation. */
	public static function conversion(type_definition $input, type_definition $target, cpp_adapter_mode $mode,
		int $conversion /** uint16 */, ?ast_expression $source = null): cpp_inline_adapter
	{
		$expression = $target->lower_cpp_conversion($conversion, 'input', $source, $input);
		return new cpp_inline_adapter('convert_carrier', [new cpp_adapter_parameter($input, 'input', $mode)],
			$target, "return $expression;", false, headers: [...$input->cpp_headers(), ...$target->conversion_headers($conversion)], variant: (string)$conversion);
	}

	/** The explicit cast of an active boolean alternative uses the ordinary scalar conversion. */
	public static function alternative(type_definition $target, int $conversion /** uint16 */): cpp_inline_adapter
	{
		$bool = type_bool::instance();
		$body = $target->lower_cpp_conversion($conversion, 'input', source_type: $bool);
		return new cpp_inline_adapter('convert_alternative', [new cpp_adapter_parameter($bool, 'input', cpp_adapter_mode::value)],
			$target, "return $body;", false, headers: $target->conversion_headers($conversion));
	}

	/** A failure alternative must contain a real error before publication. */
	public static function validate_error(scalar_place $error): lowered_runtime_call
	{
		$type = type_registry::exception();
		$recipe = new cpp_inline_adapter('require_record_result_error',
			[new cpp_adapter_parameter($type, 'error', cpp_adapter_mode::const_reference)], type_void::instance(),
			'if (!error.has_error()) throw std::invalid_argument("result_requires_real_error");', false,
			headers: ['stdexcept', ...$type->cpp_headers()]);
		return new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			[new lowered_runtime_argument('exception', $error)], null, adapter: new lowered_native_adapter($recipe));
	}

	/** @param list<cpp_adapter_parameter> $parameters */
	public static function active(carrier_type_definition $type, type_definition $target, array $parameters, bool $split,
		int $conversion /** uint16 */, int $alternate /** uint16 */, ?ast_expression $source = null): cpp_inline_adapter
	{
		$input = $split ? $type->payload_type : $type;
		if ($split) $conversion &= ~value_conversion::EXTRACT;
		$present = $split ? 'present' : 'input.has_value()';
		$sentinel = $split ? 'bool(input)' : ($type->false_only_sentinel() ? 'false' : 'input.is_true()');
		$value = $target->lower_cpp_conversion($conversion, 'input', $source, $input);
		$other = $target->lower_cpp_conversion($alternate, $sentinel, source_type: type_bool::instance());
		$headers = [...$input->cpp_headers(), ...$target->conversion_headers($conversion), ...$target->conversion_headers($alternate)];
		return new cpp_inline_adapter('convert_active', $parameters, $target,
			"return $present ? $value : $other;", false, headers: array_unique($headers));
	}

	/** A record exposes an error slot. A native result owns the check and extraction. */
	public static function error(?carrier_type_definition $type, scalar_place $value, ?scalar_place $destination): lowered_runtime_call
	{
		$exception = type_registry::exception();
		$header = $exception->cpp_headers()[0];
		if ($type === null) {
			$argument = new lowered_runtime_argument('exception', $value);
			$recipe = new cpp_inline_adapter('checked_record_result_error',
				[new cpp_adapter_parameter($exception, 'error', cpp_adapter_mode::const_reference)], $exception,
				'if (!error.has_error()) throw std::runtime_error("result_no_error"); return error;', false,
				headers: [$header, 'stdexcept']);
		} else {
			$argument = new lowered_runtime_argument('native_result', $value);
			$recipe = new cpp_inline_adapter('checked_native_result_error',
				[new cpp_adapter_parameter($type, 'result', cpp_adapter_mode::const_reference)], $exception,
				'return result.error();', false, headers: [$header]);
		}
		return new lowered_runtime_call($recipe->pattern, $header, [$argument], $destination, adapter: new lowered_native_adapter($recipe));
	}

	/** Construct the native error alternative from an evaluated exception. */
	public static function failure(carrier_type_definition $target, string $name): cpp_inline_adapter
	{
		return new cpp_inline_adapter('fail_' . $name,
			[new cpp_adapter_parameter(type_registry::exception(), 'error', cpp_adapter_mode::const_reference)],
			$target, "return {$target->cpp_type()}(error);", false, headers: $target->cpp_headers());
	}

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
			$expressions[] = self::comparison_operand($site->peer_equality->observation, $operand, $name);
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

	/** Observe each operand before evaluation of its sibling can replace its storage. */
	private static function comparison_operand(?result_observation $observation, ast_expression $syntax, string $operand): string
	{
		if ($observation === null) return $operand;
		$type = $syntax->type_def();
		if ($type instanceof carrier_type_definition) return $type->lower_result_observation($observation, $operand);
		if ($type === type_null::instance()) return $syntax instanceof ast_keyword_expression ? 'true' : '((void)(' . $operand . '), true)';
		return $operand;
	}
}
