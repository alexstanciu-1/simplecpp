<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Concrete word-aligned payload. Owner fields occupy one pointer each. */
final readonly class Plain_Layout
{
	/** PROPERTIES */
	/** @var array<int,true> Indices of binary64 fields. */
	public array $floating;
	/** @var array<string,int|float> Defaults in declaration order. */
	public array $fields;
	public string $type;
	public int $bytes;
	public bool $address_only;
	public bool $has_initializers;
	/** @var array<int,string> Nonempty string initializers, in declaration order. */
	public array $strings;
	/** @var array<int,Owner_Layout|Native_Layout|Plain_Layout> Owned fields by offset. */
	public array $members;

	/** CONSTRUCTOR */
	/** Record embedded offsets and distinguish shared fields from scalar defaults. */
	public function __construct(ast_record_declaration $record, Llvm_Module_Inputs $inputs, ?Llvm_Contracts $contracts = null)
	{
		if ($record->definition->base() !== null
			|| ($record->kind === record_kind::structure && $record->methods) || $record->trait_hooks || ($record->kind === record_kind::interface_type && $record->interface_references) || $record->static_properties
			|| $record->constants) Function_Plan::unsupported($record);
		$floating = $fields = $members = $types = $strings = [];
		$extra_bytes = 0;
		$aggregate = $nested_initializers = false;
		foreach ($record->fields as $field) {
			$type = $field->type_def();
			$collection = Native_Layout::collection($type) !== null;
			if ((Native_Layout::carrier($type) !== null && ($field->initializer === null || ($field->initializer instanceof ast_keyword_expression && $field->initializer->word === 'null')))
				|| (($collection || $type instanceof type_exception) && $field->initializer === null)
				|| ($type === type_string::instance() && ($field->initializer === null || $field->initializer instanceof ast_string_expression))) {
				if ($field->initializer instanceof ast_string_expression && $field->initializer->bytes() !== '') $strings[count($fields)] = $field->initializer->bytes();
				$member = $members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = $member->type;
				$fields[$field->short_name] = 0;
				$aggregate = true;
				$extra_bytes += $member->bytes - 8;
				continue;
			}
			if ($field->type_def() instanceof record_type_definition && $field->initializer === null) {
				$member = $members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = $member->type;
				$fields[$field->short_name] = 0;
				$extra_bytes += $member->bytes - 8;
				$aggregate = true;
				$nested_initializers = $nested_initializers || $member->has_initializers;
				continue;
			}
			if ($field->type_def() instanceof shared_record_type_definition && $field->initializer === null) {
				$member = $members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = $member->type;
				if ($member instanceof Interface_Layout) {
					$aggregate = true;
					$extra_bytes += $member->bytes - 8;
				}
				$fields[$field->short_name] = 0;
				continue;
			}
			if ($type === type_float64::instance()) {
				$initial = $field->initializer;
				if ($initial !== null && !is_float($initial->constant()) && !is_int($initial->constant())) Function_Plan::unsupported($field);
				$floating[count($fields)] = true;
				$types[] = 'double';
				$fields[$field->short_name] = (float)($initial?->constant() ?? 0.0);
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
		$this->floating = $floating;
		$this->strings = $strings;
		$this->members = $members;
		$this->fields = $fields;
		$this->address_only = $aggregate;
		$this->has_initializers = (bool)$strings || $nested_initializers;
		$this->bytes = max(1, count($fields)) * 8 + $extra_bytes;
		$this->type = '{ ' . implode(', ', $types ?: ['i64']) . ' }';
		$inputs->layouts[$record->symbol_key()] = true;
	}

	/** METHODS */
	/** Build the aggregate once with the correct empty handle representation. */
	public function defaults(): string
	{
		if (!$this->fields) return 'zeroinitializer';
		$defaults = [];
		foreach (array_values($this->fields) as $i => $n) $defaults[] = isset($this->members[$i]) ? 'ptr null' : (is_float($n) ? 'double ' . Float_Constant::operand($n)->name : "i64 $n");
		return '{ ' . implode(', ', $defaults) . ' }';
	}
}
