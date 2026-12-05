<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Concrete word-aligned payload. Owner fields occupy one pointer each. */
final readonly class Plain_Layout
{
	/** PROPERTIES */
	/** @var array<string,int> Defaults in declaration order. */
	public array $fields;
	public string $type;
	public int $bytes;
	/** @var array<int,Owner_Layout> Owned fields by offset. */
	public array $members;

	/** CONSTRUCTOR */
	/** Record embedded offsets and distinguish shared fields from scalar defaults. */
	public function __construct(ast_record_declaration $record, Llvm_Module_Inputs $inputs, ?Llvm_Contracts $contracts = null)
	{
		if ($record->definition->base() !== null
			|| ($record->kind === record_kind::structure && $record->methods) || $record->trait_hooks || $record->interface_references || $record->static_properties
			|| $record->constants || $record->data_constructor !== null || !$record->fields) Function_Plan::unsupported($record);
		$fields = $members = $types = [];
		foreach ($record->fields as $field) {
			if ($field->type_def() instanceof shared_record_type_definition && $field->initializer === null) {
				$members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = 'ptr';
				$fields[$field->short_name] = 0;
				continue;
			}
			$types[] = 'i64';
			if ($field->type_def() !== type_int64::instance()
				|| ($field->initializer !== null && !$field->initializer instanceof ast_integer_expression)) Function_Plan::unsupported($field);
			$fields[$field->short_name] = $field->initializer?->integer() ?? 0;
		}
		$this->members = $members;
		$this->fields = $fields;
		$this->bytes = count($fields) * 8;
		$this->type = '{ ' . implode(', ', $types) . ' }';
		$inputs->layouts[$record->symbol_key()] = true;
	}

	/** METHODS */
	/** Build the aggregate once with the correct empty handle representation. */
	public function defaults(): string
	{
		$defaults = [];
		foreach (array_values($this->fields) as $i => $n) $defaults[] = isset($this->members[$i]) ? 'ptr null' : "i64 $n";
		return '{ ' . implode(', ', $defaults) . ' }';
	}
}
