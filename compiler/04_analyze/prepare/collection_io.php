<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The three split policies share a calling convention but cannot share an implementation symbol. */
enum collection_abi
{
	case arguments;
	case join;
	case split_php;
	case split_cpp;
	case split_js;
	case csv;

	/** Match generated contracts before substituting the selected SDK's concrete vector. */
	public static function signature(runtime_function $fn): self
	{
		$vector = type_vector_string::instance();
		$text = type_string::instance();
		$params = $fn->parameters;
		$result = $fn->return_type_def();
		if (($result === $text) && ($fn->required_parameters === 2)
			&& in_array($params, [[$text, $vector], [$vector, $text]], true)) {
			return self::join;
		}
		if ($result === $vector)
		{
			if ($params === []) {
				return self::arguments;
			}
			if (($fn->name() === 'str_getcsv') && ($fn->required_parameters === 1)
				&& ($params === [$text, $text, $text, $text])) {
				return self::csv;
			}
			if (($fn->name() === 'explode') && ($fn->required_parameters === 2)
				&& ($params === [$text, $text, type_int64::instance()]))
			{
				return match ($fn->adapter_flavor) {
					'php' => self::split_php,
					'cpp' => self::split_cpp,
					'js' => self::split_js,
					default => throw new \RuntimeException('Incompatible collection ABI signature'),
				};
			}
		}
		throw new \RuntimeException('Incompatible collection ABI signature');
	}
}

/** Select only published native signatures that the compact collections SDK supplies. */
final class Collection_IO extends runtime_function
{
	public private(set) collection_abi $abi;

	/** Preserve the generated source contract while replacing native collection storage and dispatch. */
	private function __construct(runtime_function $binding, record_type_definition $vector, string $symbol)
	{
		$this->abi = collection_abi::signature($binding);
		$params = $binding->parameters;
		foreach ($params as $i => $type) {
			if ($type === type_vector_string::instance()) {
				$params[$i] = $vector;
			}
		}
		$result = $binding->return_type_def();
		parent::__construct($binding->name(), $params, $result === type_vector_string::instance() ? $vector : $result,
			$symbol, '', $binding->adapter_flavor, $binding->required_parameters,
			const_reference_mask: $binding->const_reference_mask, retains_receiver: false,
			parameter_names: $binding->parameter_names, exact_arguments: $binding->exact_arguments,
			php_argument_labels: $binding->php_argument_labels, php_exact_inputs: $binding->php_exact_inputs);
	}

	/**
	 * Older SDKs provide just the argument producer and join operations.
	 * @param string[] $native
	 * @return string[]
	 */
	public static function operations(array $native /** array<string,string> */): array /** array<string,string> */
	{
		$operations = [];
		$signatures = [];
		foreach ($native as $key => $symbol)
		{
			$fn = is_string($key) ? runtime_functions::resolve($key) : null;
			if ($fn instanceof runtime_overloads) {
				$fn = $fn->by_arity[2][type_vector_string::class] ?? null;
			}
			if (!($fn instanceof runtime_function) || !is_string($symbol)
				|| !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $symbol)) {
				throw new \RuntimeException('Invalid collection ABI operation');
			}
			$abi = collection_abi::signature($fn);
			if ((($signatures[$symbol] ?? $abi) !== $abi) || isset($operations[$fn->symbol])) {
				throw new \RuntimeException('Incompatible collection ABI signature');
			}
			$signatures[$symbol] = $abi;
			$operations[$fn->symbol] = $symbol;
		}
		if (!in_array(collection_abi::arguments, $signatures, true) || !in_array(collection_abi::join, $signatures, true)) {
			throw new \RuntimeException('Incomplete collection ABI');
		}
		return $operations;
	}

	public static function operation(published_runtime_call $binding, type_availability $availability): ?string
	{
		if ($binding instanceof runtime_overloads) {
			$binding = $binding->by_arity[2][type_vector_string::class] ?? null;
		}
		return $binding instanceof runtime_function ? ($availability->collection_io[$binding->symbol] ?? null) : null;
	}

	/** Preserve the written operand order. Only the SDK boundary receives a normalized order. */
	public static function bind(published_runtime_call $binding, record_type_definition $vector, string $symbol): published_runtime_call
	{
		if ($binding instanceof runtime_overloads)
		{
			$variants = $binding->by_arity;
			$source = $variants[2][type_vector_string::class];
			unset($variants[2][type_vector_string::class]);
			$variants[2][$vector::class] = self::bind($source, $vector, $symbol);
			return new runtime_overloads($variants, $binding->argument_index, $binding->receiver_method,
				$vector, $binding->required_module, $binding->project_selector, $binding->fixed);
		}
		return new self($binding, $vector, $symbol);
	}
}
