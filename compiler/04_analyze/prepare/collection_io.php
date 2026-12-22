<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select only published native signatures that the compact collections SDK supplies. */
final class Collection_IO extends runtime_function
{
	private const array OPERATIONS = [
		'::scpp::cli::arguments' => 'scpp_cli_arguments',
		'scpp::php::implode' => 'scpp_join_strings',
		'scpp::cpp::join' => 'scpp_join_strings',
		'scpp::js::join' => 'scpp_join_strings',
	];

	public static function supports(published_runtime_call $binding): bool
	{
		if ($binding instanceof runtime_overloads) $binding = $binding->by_arity[2][type_vector_string::class] ?? null;
		return $binding instanceof runtime_function && isset(self::OPERATIONS[$binding->symbol]);
	}

	/** Preserve the written operand order. Only the SDK boundary receives a normalized order. */
	public static function bind(published_runtime_call $binding, ?record_type_definition $vector): published_runtime_call
	{
		if (!$vector) return $binding;
		if ($binding instanceof runtime_overloads) {
			$variants = $binding->by_arity;
			$source = $variants[2][type_vector_string::class];
			unset($variants[2][type_vector_string::class]);
			$variants[2][$vector::class] = self::bind($source, $vector);
			return new runtime_overloads($variants, $binding->argument_index, $binding->receiver_method,
				$vector, $binding->required_module, $binding->project_selector, $binding->fixed);
		}
		$params = $binding->parameters;
		foreach ($params as $i => $type) if ($type === type_vector_string::instance()) $params[$i] = $vector;
		$result = $binding->return_type_def();
		return new self($binding->name(), $params, $result === type_vector_string::instance() ? $vector : $result,
			self::OPERATIONS[$binding->symbol], '', $binding->adapter_flavor,
			const_reference_mask: (1 << count($params)) - 1, retains_receiver: false, exact_arguments: $binding->exact_arguments);
	}
}
