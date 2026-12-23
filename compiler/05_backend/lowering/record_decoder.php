<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Decode text into initialized payload, presence and error storage. */
final class lowered_json_record_decode implements lowered_operation
{
	/** @param array<string,lowered_record_decoder> $schemas @param array<string,lowered_destructor> $drops @param array<string,scalar_signature> $factories */
	public function __construct(public private(set) string $record, public private(set) array $schemas,
		public private(set) array $drops, public private(set) scalar_place $text, public private(set) scalar_place $payload,
		public private(set) scalar_place $present, public private(set) scalar_place $error,
		public private(set) array $factories = [])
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

/** Only a qualified compact owner can build, grow, roll back and transfer a staged list. */
final class lowered_decode_buffer
{
	public function __construct(public private(set) string $owner, public private(set) int $index /** uint32 */)
	{
	}
}

/** Prepared input for one field of a native structural decoder. */
final class lowered_decode_field
{
	public private(set) string $name;
	public private(set) string $storage;
	public private(set) ?string $reader;
	public private(set) bool $sequence;
	public private(set) ?string $record_element;
	public private(set) bool $required;
	public private(set) int|bool|string|null $default;
	public private(set) ?string $owner_record;
	public private(set) bool $nullable_owner;

	/** Capture the field's native reader and missing-input policy. */
	public function __construct(string $name, string $storage, ?string $reader, bool $sequence, bool $required,
		int|bool|string|null $default, ?string $record_element, ?string $owner_record, bool $nullable_owner,
		public private(set) ?string $projection = null, public private(set) ?lowered_decode_buffer $buffer = null)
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
	public static function inputs_name(record_type_definition $type): string
	{
		return 'json_inputs_r_' . Lowered_Declarations::symbol($type->declaration->name());
	}

	/** Check that the data schema can be staged and construct the field contracts in storage order.
	 * @param array<string,structural_collection> $lists */
	public static function publish(record_type_definition $type, Lowered_Declarations $declarations,
		bool $stage_inputs = false, bool $source_json = false, array $lists /** array<string,structural_collection> */ = []): lowered_record_decoder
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
			$reader = $leaf->structural_reader();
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
				&& !$layouts[$record_element]->subobject_drops && $leaf->declaration->method('__destruct') === null && $field->initializer === null) {
				$reader = null;
			} elseif ($reader === null || (!$list && !in_array($storage, ['i64', 'bool', 'string', 'vector', 'vector_string'], true))) {
				Scalar_Lowering::unsupported($field);
			}
			$default = null;
			if (($initializer = $field->initializer) !== null
				&& !($nullable_owner && $initializer->type_def() === type_null::instance())) {
				if ($initializer instanceof ast_string_expression && $field->conversion === value_conversion::identity) {
					$default = $initializer->bytes();
				} else {
					$default = $input->evaluate_constant($field->conversion, $initializer);
					if ($default instanceof constant_evaluation || is_float($default)) Scalar_Lowering::unsupported($field);
				}
			}
			$buffer = null;
			if ($sequence && $source_json && $declarations->independent_llvm)
			{
				$container = $layouts[$storage] ?? null;
				$member = $list?->values;
				$provider = $member === null ? null : $container?->buffer_slot($member);
				$slot = $owner_record ? 'shared' : ($record_element ?? Scalar_Function_Lowering::dense_scalar_slot($leaf));
				if (($provider === null) || (compact_buffer::child($provider) !== $slot)) {
					throw new \RuntimeException("No independent JSON construction and rollback provider for $type->name::$name");
				}
				$buffer = new lowered_decode_buffer($provider, $container->indices[$member]);
			}
			$fields[] = new lowered_decode_field($name, $storage, $reader, $sequence,
				$field->required_data_input(), $default, $record_element, $owner_record, $nullable_owner, $list?->values, $buffer);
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
