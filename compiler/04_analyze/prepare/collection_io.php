<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select only published native signatures that the compact collections SDK supplies. */
final class Collection_IO extends runtime_function
{
	/**
	 * Validate the two physical signatures against the generated source contracts.
	 * @param array<string,string> $native
	 * @return array<string,string>
	 */
	public static function operations(array $native): array
	{
		$operations = [];
		$vector = type_vector_string::instance();
		$text = type_string::instance();
		$signatures = [];
		foreach ($native as $key => $symbol) {
			$fn = is_string($key) ? runtime_functions::resolve($key) : null;
			if ($fn instanceof runtime_overloads) $fn = $fn->by_arity[2][$vector::class] ?? null;
			if (!$fn instanceof runtime_function || !is_string($symbol) || !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $symbol)) {
				throw new \RuntimeException('Invalid collection ABI operation');
			}
			$output = $fn->parameters === [] && $fn->return_type_def() === $vector;
			$input = $fn->return_type_def() === $text && in_array($fn->parameters, [[$text, $vector], [$vector, $text]], true);
			if ((!$input && !$output) || ($signatures[$symbol] ?? $output) !== $output || isset($operations[$fn->symbol])) {
				throw new \RuntimeException('Incompatible collection ABI signature');
			}
			$signatures[$symbol] = $output;
			$operations[$fn->symbol] = $symbol;
		}
		if (!in_array(true, $signatures, true) || !in_array(false, $signatures, true)) throw new \RuntimeException('Incomplete collection ABI');
		return $operations;
	}

	public static function operation(published_runtime_call $binding, type_availability $availability): ?string
	{
		if ($binding instanceof runtime_overloads) $binding = $binding->by_arity[2][type_vector_string::class] ?? null;
		return $binding instanceof runtime_function ? ($availability->collection_io[$binding->symbol] ?? null) : null;
	}

	/** Preserve the written operand order. Only the SDK boundary receives a normalized order. */
	public static function bind(published_runtime_call $binding, record_type_definition $vector, string $symbol): published_runtime_call
	{
		if ($binding instanceof runtime_overloads) {
			$variants = $binding->by_arity;
			$source = $variants[2][type_vector_string::class];
			unset($variants[2][type_vector_string::class]);
			$variants[2][$vector::class] = self::bind($source, $vector, $symbol);
			return new runtime_overloads($variants, $binding->argument_index, $binding->receiver_method,
				$vector, $binding->required_module, $binding->project_selector, $binding->fixed);
		}
		$params = $binding->parameters;
		foreach ($params as $i => $type) if ($type === type_vector_string::instance()) $params[$i] = $vector;
		$result = $binding->return_type_def();
		return new self($binding->name(), $params, $result === type_vector_string::instance() ? $vector : $result,
			$symbol, '', $binding->adapter_flavor,
			const_reference_mask: (1 << count($params)) - 1, retains_receiver: false, exact_arguments: $binding->exact_arguments);
	}
}
