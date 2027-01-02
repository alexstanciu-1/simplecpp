<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Publish a box or encoded result after a synchronous visit over the entire borrowed source.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
final class lowered_structural_export implements lowered_operation
{
	/** @param array<string,lowered_structural_record> $records */
	public function __construct(public private(set) scalar_place $destination, public private(set) scalar_place $source,
		public private(set) lowered_structural_shape $shape, public private(set) array $records,
		public private(set) string $encoder, public private(set) string $header)
	{
	}

	/** Name the export using the observed physical shape of the source and destination. */
	public function symbol(): string
	{
		$source = match ($this->shape->shape) {
			encoding_shape::sequence => 'sequence_' . ($this->shape->projection === null ? $this->shape->element->record : $this->shape->storage),
			encoding_shape::owner => 'shared_' . $this->shape->record,
			default => $this->shape->storage,
		};
		return "scpp_export_{$this->destination->type}_$source";
	}

	/** Owner fields require a retained handle while walking the exported schema. */
	public function uses_owners(): bool
	{
		if ($this->shape->shape === encoding_shape::owner) return true;
		foreach ($this->records as $record) {
			foreach ($record->fields as $field) {
				if ($field->shape === encoding_shape::owner || $field->element?->shape === encoding_shape::owner) return true;
			}
		}
		return false;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * A synchronous Encoder visit reads a settled value without extending its lifetime.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
final class lowered_dump implements lowered_operation
{
	/** @param array<string,lowered_structural_record> $records */
	public function __construct(public private(set) int|string|scalar_place $value, public private(set) lowered_structural_shape $shape,
		public private(set) array $records, public private(set) bool $recursive = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Storage and traversal selected from a prepared structural encoding capability.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
final class lowered_structural_shape
{
	public function __construct(public private(set) encoding_shape $shape, public private(set) string $storage,
		public private(set) ?self $element = null, public private(set) ?string $record = null, public private(set) bool $text_key = false, public private(set) ?string $projection = null,
		public private(set) ?string $keys = null, public private(set) ?string $slot = null)
	{
	}
}

/**
 * Ordered fields and source label of one layout visited by the encoder.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
final class lowered_structural_record
{
	/** @param array<string,lowered_structural_shape> $fields
	 * @param array<string,list<string>> $bases Embedded bases traversed for inherited fields. */
	public function __construct(public private(set) string $name, public private(set) array $fields, public private(set) array $bases)
	{
	}
}

/**
 * Freeze the diagnostic traversal contract with the operand and its actual lowered storage.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
trait Lowered_Dumps
{
	/**
	 * Both native sinks consume the same borrowed source and ordered structural visitor.
	 * @param array<string,structural_collection> $lists
	 * @param string[] $leaves Lowered encoder storage names keyed by source type.
	 */
	private function structural_export(ast_expression $source, scalar_place $out, string $encoder, string $header, array $lists = [], array $leaves = []): lowered_structural_export
	{
		$records = $visited = [];
		$shape = $this->structural_shape($source->type_def(), $source, $records, $visited, $lists, $leaves);
		foreach ($records as $name => $record) {
			$layout = $this->function->layouts[$name];
			if (array_diff_key($layout->fields, $record->fields, [lowered_layout::BASE => true])) Scalar_Lowering::unsupported($source);
			foreach ($record->fields as $field => $member) {
				$path = $record->bases[$field] ?? [];
				$owner = $path ? $this->function->layouts[end($path)] : $layout;
				$storage = $owner->fields[$field] ?? null;
				$matches = match ($member->shape) {
					encoding_shape::record, encoding_shape::sequence, encoding_shape::optional, encoding_shape::owner => $member->storage === $storage,
					encoding_shape::leaf => $storage === ($member->storage === 'bool' ? 'i64' : $member->storage),
					encoding_shape::signed_integer, encoding_shape::unsigned_integer => in_array($storage, ['i64', 'u64', ...lowered_layout::NARROW_WORDS], true),
					default => false,
				};
				if (!$matches) Scalar_Lowering::unsupported($source);
			}
		}
		$value = match ($shape->shape) {
			encoding_shape::record => $this->record_source($source),
			encoding_shape::sequence => $shape->projection === null ? $this->sequence_source($source) : $this->record_source($source),
			encoding_shape::owner => $this->owner_read_place($source, builtin_drop::shared),
			encoding_shape::optional => $this->optional_record_operand($source)->storage,
			default => Scalar_Lowering::unsupported($source),
		};
		return new lowered_structural_export($out, $value, $shape, $records, $encoder, $header);
	}

	/** Resolve the source-level observation in a full expression with ordinary cleanup. */
	private function dump_operand(ast_expression $source, dump_function $binding): void
	{
		$this->scoped(function () use ($source, $binding) {
			$type = $source->type_def();
			$records = $visited = [];
			if ($type instanceof carrier_type_definition && $type->result_protocol()?->has_error_alternative()) {
				$payload = $this->structural_shape($type->payload_type, $source, $records, $visited, $binding->collections);
				$value = $type instanceof aggregate_result_type_definition ? $this->optional_record_operand($source)->storage
					: $this->runtime_carrier_operand($source);
				$this->function->instructions[] = new lowered_dump($value,
					new lowered_structural_shape(encoding_shape::result, $value->type, $payload), $records);
				return;
			}
			$shape = $this->structural_shape($type, $source, $records, $visited, $binding->collections);
			$value = $shape->projection !== null ? $this->record_source($source) : match ($type instanceof published_collection_optional ? 'native_optional' : $shape->storage) {
				'string' => $this->string_operand($source),
				'mixed', 'dynamic' => $this->box_operand($source),
				'f64' => $this->float_operand($source),
				'shared' => $this->owner_snapshot(builtin_drop::shared, $source),
				'nullable_string' => $this->nullable_string_operand($source),
				'native_optional' => $this->runtime_carrier_operand($source),
				default => match ($shape->shape) {
					encoding_shape::record => $this->record_source($source),
					encoding_shape::sequence => $this->vector_address($source, vector_storage_kind::of($type)),
					encoding_shape::mapping => $this->scalar_collection_operand($source),
					encoding_shape::optional => $type instanceof nullable_record_type_definition
						? $this->optional_record_operand($source)->storage : $this->carrier_operand($source),
					default => $this->value($source),
				},
			};
			$this->function->instructions[] = new lowered_dump($value, $shape, $records, $binding->recursive);
		});
	}

	/**
	 * Freeze recursive shapes by record identity, including cycles reached through owners.
	 * @param array<string,lowered_structural_record> $records
	 * @param array<string,bool> $visited
	 * @param array<string,structural_collection> $lists
	 * @param string[] $leaves Lowered encoder storage names keyed by source type.
	 */
	private function structural_shape(type_definition $type, ast_expression $site, array &$records, array &$visited, array $lists = [], array $leaves = []): lowered_structural_shape
	{
		if (isset($leaves[$type->name])) {
			$shape = $type instanceof nullable_type_definition ? encoding_shape::optional : encoding_shape::leaf;
			return new lowered_structural_shape($shape, $leaves[$type->name]);
		}
		if ($field = $lists[$type->name] ?? null) {
			$layout = $this->declarations->layout($type, $this->function, true);
			$element = $this->structural_shape($field->element, $site, $records, $visited, $lists, $leaves);
			$buffer = $layout->buffer_slot($field->values);
			$slot = $buffer === null ? $layout->sequence_element($field->values) : compact_buffer::child($buffer);
			return new lowered_structural_shape($field->keys === null ? encoding_shape::sequence : encoding_shape::mapping,
				$layout->name, $element, text_key: $field->text_key, projection: $field->values, keys: $field->keys, slot: $slot);
		}
		$shape = $type->structural_encoding() ?? Scalar_Lowering::unsupported($site);
		if ($shape === encoding_shape::record || $shape === encoding_shape::owner) {
			$payload = $shape === encoding_shape::owner ? $type->payload : $type;
			$layout = $this->declarations->layout($payload, $this->function, true);
			if (!isset($visited[$layout->name])) {
				$visited[$layout->name] = true;
				$fields = $bases = [];
				foreach ($payload->declaration->data_constructor->parameters as $field) {
					$owner = $layout;
					while (!isset($owner->fields[$field->short_name]) && isset($owner->fields[lowered_layout::BASE])) {
						$owner = $this->function->layouts[$owner->fields[lowered_layout::BASE]];
						$bases[$field->short_name][] = $owner->name;
					}
					$fields[$field->short_name] = $this->structural_shape($field->type_def(), $site, $records, $visited, $lists, $leaves);
				}
				$records[$layout->name] = new lowered_structural_record($payload->name, $fields, $bases);
			}
			return new lowered_structural_shape($shape, $shape === encoding_shape::owner ? 'shared' : $layout->name, record: $layout->name);
		}
		if ($shape === encoding_shape::optional || ($type instanceof nullable_type_definition)) {
			$storage = $type instanceof nullable_record_type_definition
				? Lowered_Declarations::optional_record_name($type) : $this->carrier_name($type);
			$storage ??= $type instanceof type_nullable_string ? 'nullable_string'
				: (self::optional_text_vector($type) ? $type->storage : Scalar_Lowering::unsupported($site));
			return new lowered_structural_shape(encoding_shape::optional, $storage, $this->structural_shape($type->payload_type, $site, $records, $visited, $lists, $leaves));
		}
		if ($shape === encoding_shape::sequence || $shape === encoding_shape::mapping) {
			$value = $type->collection_element();
			$element = $this->structural_shape($value, $site, $records, $visited, $lists, $leaves);
			$slot = self::dense_scalar_slot($value) ?? $element->storage;
			if ($shape === encoding_shape::sequence) {
				$kind = vector_storage_kind::of($type);
				$storage = match (true) {
					$kind?->scalar_wrapper(), $kind === vector_storage_kind::integers, $kind === vector_storage_kind::strings => $kind->value,
					default => $element->shape === encoding_shape::record ? 'sequence' : Scalar_Lowering::unsupported($site),
				};
				return new lowered_structural_shape($shape, $storage, $element, slot: $slot);
			}
			$kind = self::native_integer_hash($type) ?? self::record_hash($type);
			if ($kind === null || lowered_record_table::from($type) !== null) Scalar_Lowering::unsupported($site);
			return new lowered_structural_shape($shape, $kind->value, $element, text_key: $type->key_type === type_string::instance(), slot: $slot);
		}
		$storage = $type instanceof boxed_type_definition ? $type->name : match ($type) {
			type_string::instance() => 'string',
			type_float64::instance() => 'f64', type_bool::instance() => 'bool', type_uint64::instance() => 'u64', default => 'i64',
		};
		return new lowered_structural_shape($shape, $storage);
	}
}
