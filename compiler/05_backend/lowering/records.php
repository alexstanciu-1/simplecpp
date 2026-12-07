<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline record construction and field selection over stable, prepared value storage. */
trait Lowered_Records
{
	/** Register the layouts used by this definition or direct call. */
	private function signature_layouts(ast_function_declaration $fn): void
	{
		foreach ($fn->parameters as $p) {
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
		foreach ($type->declaration->fields as $field) {
			$place = $this->function->field($base, $field->short_name);
			if (isset($values[$field->short_name])) $this->function->store($place, $values[$field->short_name]);
			elseif ($field->initializer !== null) {
				if ($field->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($field);
				$this->function->store($place, $this->value($field->initializer));
			} elseif ($field->type_def() instanceof record_type_definition) $this->initialize_fields($place, $field->type_def(), []);
			else $this->function->store($place, 0);
		}
	}
}
