<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Combine prepared cursor, equality and result-builder recipes for each native collection visit. */
trait Lowered_Collection_Algorithms
{
	/** @param lowered_runtime_argument[] $args */
	private function collection_transform_call(collection_transform_function $fn, array $args, ?scalar_place $destination): lowered_runtime_call
	{
		$first = $fn->name() === 'array_map';
		$type = $fn->parameters[$first ? 1 : 0];
		$callback = $fn->parameters[$first ? 0 : 1] ?? null;
		$output = $fn->return_type_def();
		$element = $type->iteration_value_type();
		$slot = $type->iteration_output_type();
		$item = $slot === null ? 'item' : 'item.value';
		$operation = $fn->filter ? 'filter' : 'map';
		$select = $callback === null ? $element->lower_cpp_condition($item) : "callback($item)";
		$value = $fn->filter ? 'static_cast<' . $element->cpp_type() . '&&>(' . $item . ')' : 'static_cast<decltype(mapped)&&>(mapped)';
		$insert = $output->lower_cpp_insert_entry('result', 'key', $value);
		$parameter = $fn->filter ? 'auto& item' : 'auto&& mapped';
		$body = 'auto result = ' . $output->lower_cpp_empty() . "; ::scpp::detail::{$operation}_entries<" . $type->cpp_entry_key_type()
			. ', ' . ($slot ?? $element->cpp_type()) . '>(' . $type->lower_cpp_entry_cursor('source')
			. ", [&](auto& item) { return $select; }, [&](auto& key, $parameter) { $insert; }); return result;";
		$params = [new cpp_adapter_parameter($type, 'source', cpp_adapter_mode::const_reference)];
		if ($callback !== null) {
			$params[] = new cpp_adapter_parameter($callback, 'callback', cpp_adapter_mode::value);
			if ($first) $params = array_reverse($params);
		}
		$recipe = new cpp_inline_adapter($fn->name(), $params, $output, $body, false,
			headers: ["scpp/collection_$operation.hpp", ...($callback === null ? $element->condition_headers() : []), ...$output->cpp_headers()]);
		return new lowered_runtime_call($fn->name(), $fn->header, $args, $destination, adapter: new lowered_native_adapter($recipe, callable: $callback));
	}

	/** @param lowered_runtime_argument[] $args */
	private function collection_membership_call(collection_membership_function $fn, array $args, ?scalar_place $destination): lowered_runtime_call
	{
		[$element, $source] = $fn->parameters;
		$item = $source->iteration_output_type();
		$cursor = $source->lower_cpp_value_cursor('source');
		$equal = $element->lower_cpp_binary(binary_operator::equal, 'needle', $item === null ? 'item' : 'item.value', $element);
		$output = $item ?? $element->cpp_type();
		$recipe = new cpp_inline_adapter($fn->name(), [
			new cpp_adapter_parameter($element, 'needle', cpp_adapter_mode::const_reference),
			new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::const_reference),
		], type_bool::instance(), "return {$fn->symbol}<$output>($cursor, [&](const auto& item) { return $equal; });",
			false, headers: [$fn->header, ...$element->binary_headers(binary_operator::equal)]);
		// Preparation requires exact element types. The optional flag has been evaluated above.
		return new lowered_runtime_call($fn->name(), $fn->header, array_slice($args, 0, 2), $destination, adapter: new lowered_native_adapter($recipe));
	}
}
