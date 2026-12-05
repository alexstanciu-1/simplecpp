<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The first concrete record contract. Field order is also the integer offset in words. */
final readonly class Plain_Layout
{
	/** @var array<string,int> Defaults in declaration order. */
	public array $fields;
	public string $type;
	public int $bytes;

	/** Admit only trivial plain integer structures and record their embedded contract. */
	public function __construct(ast_record_declaration $record, Llvm_Module_Inputs $inputs)
	{
		if ($record->kind !== record_kind::structure || $record->definition->base() !== null
			|| $record->methods || $record->trait_hooks || $record->interface_references || $record->static_properties
			|| $record->constants || $record->data_constructor !== null || !$record->fields) Function_Plan::unsupported($record);
		$fields = [];
		foreach ($record->fields as $field) {
			if ($field->type_def() !== type_int64::instance()
				|| ($field->initializer !== null && !$field->initializer instanceof ast_integer_expression)) Function_Plan::unsupported($field);
			$fields[$field->short_name] = $field->initializer?->integer() ?? 0;
		}
		$this->fields = $fields;
		$this->bytes = count($fields) * 8;
		$this->type = '{ ' . implode(', ', array_fill(0, count($fields), 'i64')) . ' }';
		$inputs->layouts[$record->symbol_key()] = true;
	}
}
