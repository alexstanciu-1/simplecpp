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
	public bool $address_only;
	/** @var array<int,Owner_Layout|String_Layout> Owned fields by offset. */
	public array $members;

	/** CONSTRUCTOR */
	/** Record embedded offsets and distinguish shared fields from scalar defaults. */
	public function __construct(ast_record_declaration $record, Llvm_Module_Inputs $inputs, ?Llvm_Contracts $contracts = null)
	{
		if ($record->definition->base() !== null
			|| ($record->kind === record_kind::structure && $record->methods) || $record->trait_hooks || $record->interface_references || $record->static_properties
			|| $record->constants || $record->data_constructor !== null || !$record->fields) Function_Plan::unsupported($record);
		$fields = $members = $types = [];
		$string_fields = 0;
		foreach ($record->fields as $field) {
			if ($field->type_def() === type_string::instance() && $field->initializer === null) {
				$member = $members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = $member->type;
				$fields[$field->short_name] = 0;
				++$string_fields;
				continue;
			}
			if ($field->type_def() instanceof shared_record_type_definition && $field->initializer === null) {
				$members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = 'ptr';
				$fields[$field->short_name] = 0;
				continue;
			}
			$types[] = 'i64';
			$type = $field->type_def();
			if (!Llvm_Contracts::word($type)) Function_Plan::unsupported($field);
			$initial = $field->initializer;
			$fields[$field->short_name] = match (true) {
				$initial === null => 0,
				$initial instanceof ast_name_expression && $initial->declaration() instanceof ast_enum_case => $inputs->value($initial),
				is_int($initial->constant()), is_bool($initial->constant()) => (int)$initial->constant(),
				default => Function_Plan::unsupported($field),
			};
		}
		$this->members = $members;
		$this->fields = $fields;
		$this->address_only = $string_fields !== 0;
		$this->bytes = count($fields) * 8 + $string_fields * (String_Layout::SIZE - 8);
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
