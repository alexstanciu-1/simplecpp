<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Concrete word-aligned payload. Owner fields occupy one pointer each. */
final readonly class Plain_Layout
{
	/** CONSTANTS */
	public const int BASE_READY = 1;

	/** PROPERTIES */
	/** @var array<int,Plan_Kind> Scalar fields with a distinct native representation. */
	public array $scalars;
	/** @var array<int,int> Source field indices to LLVM aggregate indices for mixed-width records. */
	public array $indices;
	/** @var array<int,int> Byte offsets for mixed-width collection elements. */
	public array $offsets;
	/** @var array<string,int|float> Defaults in declaration order. */
	public array $fields;
	public string $type;
	public int $bytes;
	public bool $address_only;
	public ?Plain_Layout $base;
	/** Provider callback for a base subobject with its own destructor body. */
	public ?string $base_destroy;
	public bool $has_initializers;
	/** @var array<int,string> Nonempty string initializers, in declaration order. */
	public array $strings;
	/** @var array<int,ast_function_declaration> Constructors selected for default-initialized embedded fields. */
	public array $constructors;
	/** @var array<int,Owner_Layout|Native_Layout|Plain_Layout> Owned fields by offset. */
	public array $members;

	/** CONSTRUCTOR */
	/** Record embedded offsets and distinguish shared fields from scalar defaults. */
	public function __construct(ast_record_declaration $record, Llvm_Module_Inputs $inputs, ?Llvm_Contracts $contracts = null)
	{
		if (($record->kind === record_kind::structure && isset($record->methods['__destruct'])) || $record->trait_hooks) Function_Plan::unsupported($record);
		$scalars = $fields = $members = $types = $strings = $constructors = [];
		$extra_bytes = 0;
		$aggregate = $nested_initializers = false;
		$base = $record->definition->base();
		$this->base = $base === null ? null : $contracts->layout($base);
		$this->base_destroy = isset($base->declaration->methods['__destruct']) ? Llvm_Owners::callback($base->declaration, $this->base) : null;
		if ($this->base !== null) {
			if ($record->definition->exception_descendant() && Interface_Layout::implemented($base)) Function_Plan::unsupported($record);
			$fields['@base'] = 0;
			$members[0] = $this->base;
			$types[] = $this->base->type;
			$extra_bytes = $this->base->bytes - 8;
			$aggregate = true;
			$nested_initializers = $this->base->has_initializers || $this->base_destroy !== null;
			if ($this->base_destroy !== null) {
				$fields['@base_ready'] = 0;
				$types[] = 'i64';
			}
		}
		foreach ($record->fields as $field) {
			$type = $field->type_def();
			$collection = Native_Layout::collection($type) !== null;
			if (((Native_Layout::carrier($type) !== null || $type instanceof boxed_type_definition) && ($field->initializer === null || ($field->initializer instanceof ast_keyword_expression && $field->initializer->word === 'null')))
				|| (($collection || $type instanceof type_exception || $type instanceof owned_callable_type) && $field->initializer === null)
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
				if (($ctor = $type->constructor()) !== null) $constructors[count($fields)] = $ctor;
				$member = $members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = $member->type;
				$fields[$field->short_name] = 0;
				$extra_bytes += $member->bytes - 8;
				$aggregate = true;
				$nested_initializers = $nested_initializers || $member->has_initializers;
				continue;
			}
			if (($type instanceof shared_record_type_definition || $type instanceof weak_record_type_definition || $type instanceof class_union_type_definition)
				&& ($field->initializer === null || ($field->initializer instanceof ast_keyword_expression && $field->initializer->word === 'null'))) {
				$member = $members[count($fields)] = $contracts->layout($field->type_def());
				$types[] = $member->type;
				if ($member instanceof Native_Layout) {
					$aggregate = true;
					$extra_bytes += $member->bytes - 8;
				}
				$fields[$field->short_name] = 0;
				continue;
			}
			if ($type === type_uint32::instance() || $type === type_uint8::instance()) {
				$initial = $field->initializer;
				if ($initial !== null && !is_int($initial->constant())) Function_Plan::unsupported($field);
				$kind = $scalars[count($fields)] = Plan_Kind::scalar($type);
				$types[] = $kind->ir();
				$fields[$field->short_name] = $initial?->constant() ?? 0;
				continue;
			}
			if ($type === type_float64::instance()) {
				$initial = $field->initializer;
				if ($initial !== null && !is_float($initial->constant()) && !is_int($initial->constant())) Function_Plan::unsupported($field);
				$scalars[count($fields)] = Plan_Kind::floating;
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
		$this->scalars = $scalars;
		$this->strings = $strings;
		$this->constructors = $constructors;
		$this->members = $members;
		$this->fields = $fields;
		$this->address_only = $aggregate;
		$this->has_initializers = (bool)$strings || (bool)$constructors || $nested_initializers;
		$indices = $offsets = [];
		$bytes = max(1, count($fields)) * 8 + $extra_bytes;
		if (in_array(Plan_Kind::uint32, $scalars, true) || in_array(Plan_Kind::uint8, $scalars, true)) {
			$physical = [];
			$bytes = 0;
			foreach ($types as $i => $ir) {
				$alignment = ($scalars[$i] ?? Plan_Kind::integer)->alignment();
				if ($alignment === 8 && ($bytes & 7)) $physical[] = '[0 x i64]';
				$bytes = ($bytes + $alignment - 1) & -$alignment;
				$indices[$i] = count($physical);
				$offsets[$i] = $bytes;
				$physical[] = $ir;
				$bytes += $members[$i]->bytes ?? $alignment;
			}
			// Even a record of only narrow words has the private aggregate's eight-byte alignment.
			$physical[] = '[0 x i64]';
			$types = $physical;
			$bytes = ($bytes + 7) & ~7;
		}
		$this->indices = $indices;
		$this->offsets = $offsets;
		$this->bytes = $bytes;
		$this->type = '{ ' . implode(', ', $types ?: ['i64']) . ' }';
		$inputs->layouts[$record->symbol_key()] = true;
	}

	/** METHODS */
	/** Build the aggregate once with the correct empty handle representation. */
	public function defaults(): string
	{
		if (!$this->fields) return 'zeroinitializer';
		$defaults = [];
		foreach (array_values($this->fields) as $i => $n) {
			if (($this->indices[$i] ?? $i) !== count($defaults)) $defaults[] = '[0 x i64] zeroinitializer';
			$defaults[] = isset($this->members[$i]) ? 'ptr null' : match ($this->scalars[$i] ?? null) {
				Plan_Kind::floating => 'double ' . Float_Constant::operand($n)->name, Plan_Kind::uint32 => "i32 $n", Plan_Kind::uint8 => "i8 $n", default => "i64 $n",
			};
		}
		if ($this->indices) $defaults[] = '[0 x i64] zeroinitializer';
		return '{ ' . implode(', ', $defaults) . ' }';
	}
}
