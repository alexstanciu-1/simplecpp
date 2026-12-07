<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline record construction and field selection over stable, prepared value storage. */
trait Lowered_Records
{
	/** Register the layouts used by this definition or direct call. */
	private function signature_layouts(ast_function_declaration $fn): void
	{
		if (($name = self::carrier_name($fn->return_type_def())) !== null) $this->carrier_layout($name);
		foreach ($fn->parameters as $p) {
			if (($name = self::carrier_name($p->type_def())) !== null) $this->carrier_layout($name);
			if ($p->type_def() instanceof record_type_definition) $this->declarations->layout($p->type_def(), $this->function);
		}
		if ($fn->return_type_def() instanceof record_type_definition) $this->declarations->layout($fn->return_type_def(), $this->function);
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
		if ($source instanceof ast_struct_default && ($constructor = $type->constructor()) !== null) {
			$signature = $this->signatures[spl_object_id($constructor)] ?? Scalar_Lowering::unsupported($source);
			$this->scoped(function () use ($source, $signature, $place, $type) {
				$arguments = $this->arguments($source, $signature, true);
				$this->invoke_constructor($type, $place, $signature, $arguments);
			});
			return;
		}
		$values = [];
		$construction = $call ?? $source;
		$fields = $call === null ? array_values($type->declaration->fields) : $type->declaration->data_constructor->parameters;
		foreach ($construction->arguments as $i => $argument) {
			if ($construction->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($argument);
			$slot = $construction->named->slots[$i] ?? $i;
			$field = $fields[$slot];
			$values[$field->short_name] = $this->value($argument);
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
			$place = $this->function->field($base, $field->short_name);
			if ($place->type === 'shared') {
				if ($field->initializer !== null || isset($values[$field->short_name])) Scalar_Lowering::unsupported($field);
				$this->function->instructions[] = new lowered_empty_field($place);
			} elseif (isset($values[$field->short_name])) $this->function->store($place, $values[$field->short_name]);
			elseif ($field->initializer !== null) {
				if ($field->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($field);
				$this->function->store($place, $this->value($field->initializer));
			} elseif ($field->type_def() instanceof record_type_definition) $this->initialize_fields($place, $field->type_def(), []);
			else $this->function->store($place, 0);
		}
	}
}
