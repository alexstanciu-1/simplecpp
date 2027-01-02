<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Decode text or a started reader into initialized payload, presence and error storage.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
final class lowered_json_record_decode implements lowered_operation
{
	/** @param array<string,lowered_record_decoder> $schemas @param array<string,lowered_destructor> $drops @param array<string,scalar_signature> $factories */
	public function __construct(public private(set) string $record, public private(set) array $schemas,
		public private(set) array $drops, public private(set) scalar_place $input, public private(set) scalar_place $payload,
		public private(set) scalar_place $present, public private(set) scalar_place $error,
		public private(set) array $factories = [], public private(set) bool $cursor = false)
	{
	}

	public function symbol(): string
	{
		return ($this->cursor ? 'scpp_json_cursor_' : 'scpp_json_decode_') . $this->record;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Only a qualified compact owner can build, grow, roll back and transfer a staged list.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
final class lowered_decode_buffer
{
	public function __construct(public private(set) string $owner, public private(set) int $index /** uint32 */)
	{
	}
}

/**
 * Prepared input for one field of a native structural decoder.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
final class lowered_decode_field
{
	/** PROPERTIES */
	public private(set) string $name;
	public private(set) string $storage;
	public private(set) ?string $reader;
	public private(set) bool $sequence;
	public private(set) ?string $record_element;
	public private(set) bool $required;
	public private(set) int|bool|string|null $default;
	public private(set) ?string $owner_record;
	public private(set) bool $nullable_owner;

	/** CONSTRUCTOR */
	/** Capture the field's native reader and missing-input policy. */
	public function __construct(string $name, string $storage, ?string $reader, bool $sequence, bool $required,
		int|bool|string|null $default, ?string $record_element, ?string $owner_record, bool $nullable_owner,
		public private(set) ?string $projection = null, public private(set) ?lowered_decode_buffer $buffer = null,
		public private(set) ?string $bulk_reader = null, public private(set) ?ast_collection_expression $sequence_default = null)
	{
		$this->name = $name;
		$this->storage = $storage;
		$this->reader = $reader;
		$this->sequence = $sequence;
		$this->record_element = $record_element;
		$this->owner_record = $owner_record;
		$this->nullable_owner = $nullable_owner;
		$this->required = $required;
		$this->default = $default;
	}

	/** METHODS */
	/** The flat and recursive readers use the same text encoding for missing leaves. */
	public function schema_default(): string
	{
		return match ($this->reader) {
			'read_boolean' => $this->default ? '1' : '0',
			'read_integer' => (string)($this->default ?? 0),
			default => $this->default ?? '',
		};
	}

	/** The low bit remains the text-only required flag. Only the tree reader accepts a child row. */
	public function schema_flags(?ast_node $flat_site = null): int /** uint8 */
	{
		$kind = match ($this->reader) {
			'read_boolean' => 1,
			'read_integer' => $this->sequence ? 3 : 2,
			'read_string' => $this->sequence ? 4 : 0,
			null => $flat_site ? Scalar_Lowering::unsupported($flat_site) : ($this->sequence ? 6 : ($this->nullable_owner ? 7 : 5)),
		};
		return 2 * $kind + (int)$this->required;
	}
}

/**
 * An ordered schema and its lowered storage for a synchronous native Decoder consumer.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
final class lowered_record_decoder
{
	/** @param array<string,lowered_layout> $layouts @param list<lowered_decode_field> $fields */
	public function __construct(public private(set) lowered_layout $layout,
		public private(set) array $layouts /** array<string,lowered_layout> */,
		public private(set) array $fields /** list<lowered_decode_field> */, public private(set) bool $authored_drop)
	{
	}

	/** Nested construction and authored cleanup may invalidate the input through another alias. */
	public function borrows_input(): bool
	{
		if ($this->authored_drop) {
			return false;
		}
		foreach ($this->fields as $field) {
			if ($field->reader === null) {
				return false;
			}
		}
		return true;
	}
}

/**
 * Borrow the validated staging pools at each recursive record construction.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
final class json_tree_builders
{
	/** @param array<string,array<int,scalar_signature>> $entries */
	public function __construct(public private(set) array $entries, public private(set) scalar_place $stage)
	{
	}
}

/**
 * Read the checked source schema while its prepared types and defaults are available.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
final class Record_Decode_Publication
{
	public static function inputs_name(record_type_definition $type): string
	{
		return 'json_inputs_r_' . Lowered_Declarations::symbol($type->declaration->name());
	}

	/**
	 * Check that the data schema can be staged and construct the field contracts in storage order.
	 * @param array<string,structural_collection> $lists
	 * Stage 3: consume the same prepared schema for applied and ordinary records.
	 */
	#[Action('record_decoder')]
	#[Consumes(Contract::SEMANTIC_TYPE)]
	#[Produces(Contract::PHYSICAL_TYPE)]
	public static function publish(record_type_definition $type, Lowered_Declarations $declarations,
		bool $stage_inputs = false, bool $source_json = false, array $lists /** array<string,structural_collection> */ = [],
		?json_decoder_contract $contract = null, bool $immediate = false): lowered_record_decoder
	{
		$record = $type->declaration;
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)
			|| ($type->base() !== null && !$stage_inputs) || $record->data_constructor === null
			|| $type->constructor() !== null) Scalar_Lowering::unsupported($record);
		$layouts = [];
		$layout = $declarations->collect_layout($type, $layouts);
		$fields = $input_fields = $input_sequences = [];
		foreach ($record->data_constructor->parameters as $field) {
			$name = $field->short_name;
			$owner = $layouts['r_' . Lowered_Declarations::symbol($field->parent->name())] ?? Scalar_Lowering::unsupported($field);
			if (isset($input_fields[$name])) Scalar_Lowering::unsupported($field);
			$storage = $owner->fields[$name] ?? Scalar_Lowering::unsupported($field);
			$input = $field->storage_type();
			$list = $lists[$input->name] ?? null;
			$sequence = $list !== null || $input instanceof native_sequence_type;
			$leaf = $list ? $list->element : ($sequence ? $input->write_type() : $input);
			$reader = $contract?->nominal_text === null ? $leaf->structural_reader() : match ($leaf) {
				type_string::instance() => 'read_string',
				type_bool::instance() => 'read_boolean',
				type_int64::instance() => 'read_integer',
				default => null,
			};
			$record_element = $list && $leaf instanceof record_type_definition
				? $declarations->collect_layout($leaf, $layouts)->name : ($owner->sequence_elements[$name] ?? null);
			$owner_record = null;
			$nullable_owner = false;
			if ($source_json && ($storage === 'shared' || $list) && $leaf instanceof shared_record_type_definition) {
				$owner_record = self::inputs_name($leaf->payload);
				$nullable_owner = !$leaf->required;
				$reader = null;
			} elseif ($leaf instanceof record_type_definition && !$sequence && str_starts_with($storage, 'r_')) {
				$reader = null;
			} elseif ($leaf instanceof record_type_definition && $sequence && ($list || $storage === 'sequence') && $record_element !== null
				&& !$layouts[$record_element]->has_raw_owner_members($layouts)
				&& $field->initializer === null
				&& ((!$layouts[$record_element]->subobject_drops && $leaf->declaration->method('__destruct') === null)
					|| ($immediate && $list && $layouts[$record_element]->composed_range))) {
				$reader = null;
			} elseif ($reader === null || (!$list && !in_array($storage, ['i64', 'bool', 'string', 'vector', 'vector_string'], true))) {
				Scalar_Lowering::unsupported($field);
			}
			$default = $sequence_default = null;
			$initializer = $field->initializer;
			if ($immediate && $list && $initializer instanceof ast_collection_expression && $initializer->record_call !== null) {
				$sequence_default = $initializer;
			} elseif ($initializer !== null
				&& !($nullable_owner && $initializer->type_def() === type_null::instance())) {
				if ($initializer instanceof ast_string_expression && $field->conversion === value_conversion::identity) {
					$default = $initializer->bytes();
				} else {
					$default = $input->evaluate_constant($field->conversion, $initializer);
					if ($default instanceof constant_evaluation || is_float($default)) Scalar_Lowering::unsupported($field);
				}
			}
			$buffer = null;
			if ($list && $source_json)
			{
				$container = $layouts[$storage] ?? null;
				$member = $list->values;
				$provider = $container?->buffer_slot($member);
				$slot = $owner_record ? 'shared' : ($record_element ?? Scalar_Function_Lowering::dense_scalar_slot($leaf));
				if (($provider !== null) && (compact_buffer::child($provider) === $slot)) {
					$buffer = new lowered_decode_buffer($provider, $container->indices[$member]);
				}
			}
			$fields[] = new lowered_decode_field($name, $storage, $reader, $sequence,
				$field->required_data_input(), $default, $record_element, $owner_record, $nullable_owner, $list?->values, $buffer,
				$contract?->sequences[$input::class] ?? null, $sequence_default);
			$input_fields[$name] = $storage;
			if ($record_element !== null) $input_sequences[$name] = $record_element;
		}
		if ($stage_inputs) {
			$name = self::inputs_name($type);
			$staging = $layouts[$name] = new lowered_layout($name, $input_fields, sequence_elements: $input_sequences, managed_value: true);
			return new lowered_record_decoder($staging, $layouts, $fields, false);
		}
		$source_fields = array_diff_key($layout->fields, array_flip($layout->owned_subobjects));
		if (array_keys($source_fields) !== array_keys($input_fields)) {
			Scalar_Lowering::unsupported($record);
		}
		return new lowered_record_decoder($layout, $layouts, $fields, $record->method('__destruct') !== null);
	}
}
