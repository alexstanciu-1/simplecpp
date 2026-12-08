<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/record_values.php';

/** Inline record construction and field selection over stable, prepared value storage. */
trait Lowered_Records
{
	use Lowered_Record_Values;
	/** Register the layouts used by this definition or direct call. */
	private function signature_layouts(ast_function_declaration $fn): void
	{
		if ($fn->return_type_def() === type_segment_range::instance()) $this->range_layout();
		if (($name = self::carrier_name($fn->return_type_def())) !== null) $this->carrier_layout($name);
		foreach ($fn->parameters as $p) {
			if ($p->type_def() === type_segment_range::instance()) $this->range_layout();
			if (($name = self::carrier_name($p->type_def())) !== null) $this->carrier_layout($name);
			if ($p->type_def() instanceof record_type_definition) {
				$record = $p->type_def();
				$destructible = isset($this->declarations->destructors[$record->declaration->name()]);
				$layout = $this->declarations->layout($record, $this->function, $destructible || Lowered_Declarations::managed_record($record));
				if ($destructible && !$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($p);
			}
		}
		if (($result = $fn->return_type_def()) instanceof record_type_definition) {
			$destructible = isset($this->declarations->destructors[$result->declaration->name()]);
			$layout = $this->declarations->layout($result, $this->function, $destructible || Lowered_Declarations::managed_record($result));
			if ($destructible && !$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($fn);
		}
	}

	/** Construct in local storage or assign a previously snapshotted whole value. */
	private function initialize_record(scalar_place $place, ast_expression $source): void
	{
		$call = $source instanceof ast_collection_expression || $source instanceof ast_keyed_collection_expression ? $source->record_call : null;
		if ($call === null && !$source instanceof ast_struct_default) {
			$this->function->store($place, $this->value($source));
			return;
		}
		$type = $source->type_def();
		if ($type instanceof shared_record_type_definition) $type = $type->payload;
		if ($source instanceof ast_struct_default && ($constructor = $type->constructor()) !== null) {
			$signature = $this->signatures[spl_object_id($constructor)] ?? Scalar_Lowering::unsupported($source);
			$this->scoped(function () use ($source, $signature, $place, $type, $constructor) {
				$arguments = $this->arguments($source, $signature, true, $constructor);
				$this->invoke_constructor($type, $place, $signature, $arguments);
			});
			return;
		}
		$values = [];
		$construction = $call ?? $source;
		$fields = $call === null ? array_values($type->declaration->fields) : $type->declaration->data_constructor->parameters;
		foreach ($construction->arguments as $i => $argument) {
			$slot = $construction->named->slots[$i] ?? $i;
			if ($this->function->layouts[$place->type]->managed_value && ($fields[$slot]->type_def() instanceof vector_type_definition || $fields[$slot]->type_def() instanceof hash_type_definition)) Scalar_Lowering::unsupported($argument);
			$field = $fields[$slot];
			if (($carrier = self::carrier_name($field->type_def())) !== null) $values[$field->short_name] = $this->carrier_value($carrier, $argument, $construction->conversion($i));
			elseif (self::narrow_integer($field->type_def())) $values[$field->short_name] = $this->narrow_operand($field->type_def(), $argument, $construction->conversion($i));
			elseif ($field->type_def() === type_uint8::instance()) $values[$field->short_name] = $this->byte_operand($argument, $construction->conversion($i));
			elseif ($construction->conversion($i) === value_conversion::identity) $values[$field->short_name] = $field->type_def() === type_float64::instance()
				? $this->float_operand($argument) : $this->value($argument);
			else Scalar_Lowering::unsupported($argument);
		}
		$this->initialize_fields($place, $type, $values);
	}

	/** Initialize in field order after snapshotting written arguments in their evaluation order. @param array<string,int|string> $values */
	private function initialize_fields(scalar_place $base, record_type_definition $type, array $values): void
	{
		if (($parent = $type->base()) !== null) $this->initialize_fields($this->function->field($base, lowered_layout::BASE), $parent, []);
		$this->declared_fields($base, $type, $values);
	}

	/** Initialize only the declaring subobject after construction of its base. @param array<string,int|string> $values */
	private function declared_fields(scalar_place $base, record_type_definition $type, array $values): void
	{
		foreach ($type->declaration->methods as $method) {
			if (!$method->has_virtual_dispatch()) continue;
			$slot = $this->function->field($base, '@method_' . $method->short_name);
			if ($method->is_abstract) {
				$this->function->instructions[] = new lowered_empty_field($slot);
				continue;
			}
			$target = $this->signatures[spl_object_id($method)];
			$this->function->signatures[$target->name] = $target;
			$this->function->instructions[] = new lowered_method_binding($slot, $target);
		}
		foreach ($type->declaration->fields as $field) {
			if ((self::string_hash($field->type_def()) || self::native_integer_hash($field->type_def()) !== null) && $field->initializer === null) continue;
			if ($field->initializer === null && in_array($field->type_def(), [type_string::instance(), type_vector_string::instance(), type_vector_int64::instance()], true)) continue;
			$place = $this->function->field($base, $field->short_name);
			if ($field->type_def() instanceof fixed_array_type) {
				if (isset($values[$field->short_name])) Scalar_Lowering::unsupported($field);
				if ($field->initializer !== null) $this->fixed_initialize($place, $field->type_def(), $field->initializer);
				else $this->function->define(scalar_opcode::bytes_zero, [$place, $field->type_def()->bytes]);
				continue;
			}
			if ($place->type === 'sequence') continue;
			if ($place->type === 'nullable_string') {
				if ($field->initializer !== null) $this->scoped(fn() => $this->write_nullable_string($place, $field->initializer, $field->conversion));
				continue;
			}
			if (in_array($place->type, ['string', 'vector_string'], true)) {
				if ($field->initializer !== null) $this->scoped(fn() => $this->assign_native_field($place, $field->initializer));
			} elseif ($place->type === 'shared') {
				if ($field->initializer !== null || isset($values[$field->short_name])) Scalar_Lowering::unsupported($field);
				$this->function->instructions[] = new lowered_empty_field($place);
			} elseif (isset($values[$field->short_name])) $this->function->store($place, $values[$field->short_name]);
			elseif (self::carrier_layout_name($place->type)) {
				if ($field->initializer !== null) $this->function->store($place, $this->carrier_value($place->type, $field->initializer, $field->conversion));
				else {
					$this->function->store($this->function->field($place, 'present'), 0);
					$this->function->store($this->function->field($place, 'payload'), 0);
				}
			} elseif ($field->initializer !== null && self::narrow_integer($field->type_def())) {
				$this->function->store($place, $this->narrow_operand($field->type_def(), $field->initializer, $field->conversion));
			} elseif ($field->initializer !== null && $field->type_def() === type_uint8::instance()) {
				$this->function->store($place, $this->byte_operand($field->initializer, $field->conversion));
			} elseif ($field->initializer !== null) {
				if ($field->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($field);
				$this->function->store($place, $place->type === 'f64' ? $this->float_operand($field->initializer) : $this->value($field->initializer));
			} elseif ($field->type_def() instanceof record_type_definition) {
				$nested = $field->type_def();
				if (($constructor = $nested->constructor()) === null) $this->initialize_fields($place, $nested, []);
				else $this->scoped(function () use ($nested, $place, $constructor) {
					$signature = $this->signatures[spl_object_id($constructor)];
					$this->invoke_constructor($nested, $place, $signature, $this->default_constructor_arguments($constructor, $signature));
				});
			}
			else $this->function->store($place, 0);
		}
	}
}
