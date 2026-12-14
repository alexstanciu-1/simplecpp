<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A synchronous Encoder visit reads a settled value without extending its lifetime. */
final readonly class lowered_dump implements lowered_operation
{
	/** @param array<string,lowered_structural_record> $records */
	public function __construct(public int|string|scalar_place $value, public lowered_structural_shape $shape, public array $records)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Storage and traversal selected from a prepared structural encoding capability. */
final readonly class lowered_structural_shape
{
	public function __construct(public encoding_shape $shape, public string $storage,
		public ?self $element = null, public ?string $record = null, public bool $text_key = false)
	{
	}
}

/** Ordered fields and source label of one layout visited by the encoder. */
final readonly class lowered_structural_record
{
	/** @param array<string,lowered_structural_shape> $fields */
	public function __construct(public string $name, public array $fields)
	{
	}
}

/** Freeze the diagnostic traversal contract with the operand and its actual lowered storage. */
trait Lowered_Dumps
{
	/** Resolve the source-level observation in a full expression with ordinary cleanup. */
	private function dump_operand(ast_expression $source): void
	{
		$this->scoped(function () use ($source) {
			$type = $source->type_def();
			$records = $visited = [];
			if ($type instanceof carrier_type_definition && $type->family === 'result') {
				$payload = $this->structural_shape($type->payload_type, $source, $records, $visited);
				$value = $type instanceof record_result_type_definition ? $this->optional_record_operand($source)->storage
					: $this->runtime_carrier_operand($source);
				$this->function->instructions[] = new lowered_dump($value,
					new lowered_structural_shape(encoding_shape::result, $value->type, $payload), $records);
				return;
			}
			$shape = $this->structural_shape($type, $source, $records, $visited);
			$value = match ($shape->storage) {
				'string' => $this->string_operand($source),
				'mixed', 'dynamic' => $this->box_operand($source),
				'f64' => $this->float_operand($source),
				'vector' => $this->scalar_collection_operand($source),
				'vector_string' => $this->string_vector_operand($source, false),
				'sequence' => $this->sequence_source($source),
				'shared' => $this->owner_snapshot(builtin_drop::shared, $source),
				'nullable_string' => $this->nullable_string_operand($source),
				'nullable_vector_string' => $this->runtime_carrier_operand($source),
				default => match ($shape->shape) {
					encoding_shape::record => $this->record_source($source),
					encoding_shape::mapping => $this->scalar_collection_operand($source),
					encoding_shape::optional => $this->carrier_operand($source),
					default => $this->value($source),
				},
			};
			$this->function->instructions[] = new lowered_dump($value, $shape, $records);
		});
	}

	/** Freeze recursive shapes by record identity, including cycles reached through owners.
	 * @param array<string,lowered_structural_record> $records
	 * @param array<string,bool> $visited
	 */
	private function structural_shape(type_definition $type, ast_expression $site, array &$records, array &$visited): lowered_structural_shape
	{
		$shape = $type->structural_encoding() ?? Scalar_Lowering::unsupported($site);
		if ($shape === encoding_shape::record || $shape === encoding_shape::owner) {
			$payload = $shape === encoding_shape::owner ? $type->payload : $type;
			$layout = $this->declarations->layout($payload, $this->function, true);
			if (!isset($visited[$layout->name])) {
				$visited[$layout->name] = true;
				$fields = [];
				foreach ($payload->declaration->data_constructor->parameters as $field) {
					$fields[$field->short_name] = $this->structural_shape($field->type_def(), $site, $records, $visited);
				}
				$records[$layout->name] = new lowered_structural_record($payload->name, $fields);
			}
			return new lowered_structural_shape($shape, $shape === encoding_shape::owner ? 'shared' : $layout->name, record: $layout->name);
		}
		if ($shape === encoding_shape::optional || ($type instanceof carrier_type_definition && $type->family === 'nullable')) {
			$storage = self::carrier_name($type);
			$storage ??= $type instanceof type_nullable_string ? 'nullable_string'
				: ($type instanceof type_nullable_vector_string ? 'nullable_vector_string' : Scalar_Lowering::unsupported($site));
			return new lowered_structural_shape(encoding_shape::optional, $storage, $this->structural_shape($type->payload_type, $site, $records, $visited));
		}
		if ($shape === encoding_shape::sequence || $shape === encoding_shape::mapping) {
			$element = $this->structural_shape($type->write_type(), $site, $records, $visited);
			if ($shape === encoding_shape::sequence) {
				$storage = match ($type) {
					type_vector_int64::instance() => 'vector', type_vector_string::instance() => 'vector_string',
					default => $element->shape === encoding_shape::record ? 'sequence' : Scalar_Lowering::unsupported($site),
				};
				return new lowered_structural_shape($shape, $storage, $element);
			}
			$kind = self::native_integer_hash($type) ?? self::record_hash($type);
			if ($kind === null || lowered_record_table::from($type) !== null) Scalar_Lowering::unsupported($site);
			return new lowered_structural_shape($shape, $kind->value, $element, text_key: $type->key_type === type_string::instance());
		}
		$storage = match ($type) {
			type_string::instance() => 'string', type_mixed::instance() => 'mixed', type_dynamic::instance() => 'dynamic',
			type_float64::instance() => 'f64', type_bool::instance() => 'bool', type_uint64::instance() => 'u64', default => 'i64',
		};
		return new lowered_structural_shape($shape, $storage);
	}
}
