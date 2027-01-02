<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Lower read-only fields from native values with published field types.
 * Stage 3: preserve native member lifetime when reusing applied layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
trait Lowered_Native_Fields
{
	/** A PHP property can map to a free native getter with a different spelling. */
	private static function property_binding(ast_field_expression $field): ?runtime_function
	{
		$type = $field->receiver->member_type();
		if (!$type instanceof runtime_handle_type || !self::native_handle($type)) return null;
		$fn = runtime_functions::resolve($field->source()->flavor->name . ':property:' . $type->name . ':' . $field->field);
		return $fn instanceof runtime_function && $fn->return_type_def() === $field->type_def() ? $fn : null;
	}

	private static function published_field(ast_field_expression $field): bool
	{
		$type = $field->receiver->member_type();
		return self::property_binding($field) !== null || $type instanceof type_mysqli_transaction_state || $type instanceof type_regex_nullable_offset_capture || $type instanceof type_regex_offset_capture || $type instanceof type_json_parse_error || $type instanceof type_fcgi_request || $type instanceof type_curl_response || $type instanceof type_file_stamp || $type instanceof type_process_output || $type instanceof type_function_fragment;
	}

	/** Both native members and projected lists must keep their selected receiver alive through the read. */
	private function native_field_receiver(type_definition $type, ast_expression $source, bool $extract): scalar_place
	{
		if ($extract || ($source instanceof ast_call_expression && $type instanceof native_snapshot_value
			&& $source->type_def() === $type && $source->reference_origin() === null)) {
			return $this->native_snapshot($type, $source, value_conversion::identity);
		}
		if ($type instanceof native_snapshot_value && $source instanceof ast_index_expression && $source->collection_call) {
			return $this->native_snapshot($type, $source->collection_call, value_conversion::identity);
		}
		if ($source instanceof ast_index_expression && self::native_collection($source->receiver->type_def())) {
			$from = $this->opaque_slot($type);
			$this->function->instructions[] = $this->native_collection_call($source->receiver, 'at', $source->index, $from);
			return $from;
		}
		return $this->reference($source);
	}

	/** Build the runtime adapter for reading a prepared native field. */
	private function native_field(ast_field_expression $field, scalar_place $out): lowered_runtime_call
	{
		$source = $field->receiver;
		$type = $source->member_type();
		$extract = $source instanceof ast_cast_expression && ($source->conversion() & value_conversion::EXTRACT);
		if ($field->collection_output !== null) {
			$from = $this->native_field_receiver($type, $source, $extract);
			return new lowered_runtime_call($field->collection_output, '', [new lowered_runtime_argument($from->type, $from)],
				$this->collection_prefix($out), native_access::output_slot);
		}
		if (($property = self::property_binding($field)) !== null) {
			if ($extract || $source->member_borrow !== null || $source instanceof ast_call_expression || $source instanceof ast_new_expression) {
				$from = $this->opaque_slot($type);
				$conversion = $source->member_borrow === null ? value_conversion::identity : value_conversion::EXTRACT | value_conversion::identity;
				$this->write_native_value($from, $type, $source, $conversion);
			} else $from = $this->reference($source);
			return new lowered_runtime_call(ltrim($property->symbol, ':'), $property->header,
				[new lowered_runtime_argument($from->type, $from)], $out, binding: $property);
		}
		if ($type->runtime_field($field->field) !== $field->type_def()) Scalar_Lowering::unsupported($field);
		$carrier = $source->member_borrow;
		if ($carrier?->result_protocol()?->has_error_alternative()) {
			$from = $this->runtime_carrier_operand($source);
			$member = $field->field . ($type instanceof runtime_field_getters ? '()' : '');
			$payload = $carrier->lower_cpp_borrow('input');
			$recipe = new cpp_inline_adapter('result_field_' . $field->field,
				[new cpp_adapter_parameter($carrier, 'input', cpp_adapter_mode::const_reference)],
				$field->type_def(), "return $payload.$member;", false, headers: $carrier->cpp_headers());
			return new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				[new lowered_runtime_argument($from->type, $from)], $out, adapter: new lowered_native_adapter($recipe));
		}
		$from = $this->native_field_receiver($type, $source, $extract);
		if ($source->type_def() instanceof type_nullable_json_parse_error) {
			$payload = $this->opaque_slot($type);
			$this->function->define(scalar_opcode::result_copy_payload, [$payload, $from]);
			$from = $payload;
		}
		return new lowered_runtime_call($field->field, $type->cpp_headers()[0], [new lowered_runtime_argument($from->type, $from)], $out, $type instanceof runtime_field_getters ? native_access::method : native_access::field);
	}
}
