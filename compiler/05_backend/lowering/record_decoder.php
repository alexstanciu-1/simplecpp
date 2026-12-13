<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Decode text into initialized payload, presence and error storage. */
final class lowered_json_record_decode implements lowered_operation
{
	/** @param array<string,lowered_record_decoder> $schemas @param array<string,lowered_destructor> $drops */
	public function __construct(public private(set) string $record, public private(set) array $schemas,
		public private(set) array $drops, public private(set) scalar_place $text, public private(set) scalar_place $payload,
		public private(set) scalar_place $present, public private(set) scalar_place $error)
	{
	}

	public function symbol(): string
	{
		return 'scpp_json_decode_' . $this->record;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Prepared input for one field of a native structural decoder. */
final readonly class lowered_decode_field
{
	public string $name;
	public string $storage;
	public ?string $reader;
	public bool $sequence;
	public ?string $record_element;
	public bool $required;
	public int|bool|string|null $default;

	/** Capture the field's native reader and missing-input policy. */
	public function __construct(string $name, string $storage, ?string $reader, bool $sequence, bool $required,
		int|bool|string|null $default, ?string $record_element = null)
	{
		$this->name = $name;
		$this->storage = $storage;
		$this->reader = $reader;
		$this->sequence = $sequence;
		$this->record_element = $record_element;
		$this->required = $required;
		$this->default = $default;
	}
}

/** An ordered schema and its lowered storage for a synchronous native Decoder consumer. */
final readonly class lowered_record_decoder
{
	public lowered_layout $layout;
	/** @var lowered_layout[] */
	public array $layouts;
	/** @var lowered_decode_field[] */
	public array $fields;
	public bool $authored_drop;

	/** @param lowered_layout[] $layouts @param lowered_decode_field[] $fields */
	public function __construct(lowered_layout $layout, array $layouts, array $fields, bool $authored_drop)
	{
		$this->layout = $layout;
		$this->layouts = $layouts;
		$this->fields = $fields;
		$this->authored_drop = $authored_drop;
	}
}

/** Read the checked source schema while its prepared types and defaults are available. */
final class Record_Decode_Publication
{
	/** Check that the data schema can be staged and construct the field contracts in storage order. */
	public static function publish(record_type_definition $type, Lowered_Declarations $declarations,
		bool $stage_inherited_inputs = false): lowered_record_decoder
	{
		$record = $type->declaration;
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)
			|| ($type->base() !== null && !$stage_inherited_inputs) || $record->data_constructor === null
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
			$sequence = $input instanceof native_sequence_type;
			$leaf = $sequence ? $input->write_type() : $input;
			$reader = $leaf->structural_reader();
			$record_element = $owner->sequence_elements[$name] ?? null;
			if ($leaf instanceof record_type_definition && !$sequence && str_starts_with($storage, 'r_')) {
				$reader = null;
			} elseif ($leaf instanceof record_type_definition && $sequence && $storage === 'sequence' && $record_element !== null
				&& !$layouts[$record_element]->has_raw_owner_members($layouts)
				&& !$layouts[$record_element]->subobject_drops && $leaf->declaration->method('__destruct') === null && $field->initializer === null) {
				$reader = null;
			} elseif ($reader === null || !in_array($storage, ['i64', 'bool', 'string', 'vector', 'vector_string'], true)) {
				Scalar_Lowering::unsupported($field);
			}
			$default = null;
			if (($initializer = $field->initializer) !== null) {
				if ($initializer instanceof ast_string_expression && $field->conversion === value_conversion::identity) {
					$default = $initializer->bytes();
				} else {
					$default = $input->evaluate_constant($field->conversion, $initializer);
					if ($default instanceof constant_evaluation || is_float($default)) Scalar_Lowering::unsupported($field);
				}
			}
			$fields[] = new lowered_decode_field($name, $storage, $reader, $sequence,
				$field->required_data_input(), $default, $record_element);
			$input_fields[$name] = $storage;
			if ($record_element !== null) $input_sequences[$name] = $record_element;
		}
		if ($stage_inherited_inputs) {
			$name = 'json_inputs_' . $layout->name;
			$staging = $layouts[$name] = new lowered_layout($name, $input_fields, sequence_elements: $input_sequences, managed_value: true);
			return new lowered_record_decoder($staging, $layouts, $fields, false);
		}
		if (array_keys($layout->fields) !== array_keys($input_fields)) {
			Scalar_Lowering::unsupported($record);
		}
		return new lowered_record_decoder($layout, $layouts, $fields, $record->method('__destruct') !== null);
	}
}
