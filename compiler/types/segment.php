<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Both borrow modes address the same logical slots and expose the same worker types. */
interface segment_source
{
	public function iteration_value_type(): type_definition;
	public function segment_key_type(): ?type_definition;
}

/** Provider lends stable read-only slots through join. */
interface read_segment_source extends segment_source
{
	public function read_segment_borrow(): string;
}

/** Provider lends the selected original values for in-place writes through join. */
interface write_segment_source extends segment_source
{
	public function write_segment_borrow(): string;
}

/** Borrowed worker parameter. Only the joined launch can create a view over collection slots. */
final class segment_type extends type_definition implements python_index_read_type, index_write_type, counted_collection_type
{
	use stored_value_type;

	/** CONSTRUCTOR */
	public function __construct(public private(set) type_definition $element, public private(set) bool $read_only, public private(set) ?type_definition $key = null)
	{
		$family = ($read_only ? 'read_' : '') . ($key === null ? 'segment' : 'hash_segment');
		parent::__construct($family . '<' . $element->name . ($key === null ? '' : ',' . $key->name) . '>');
	}

	/** METHODS */
	public function cpp_type(): string
	{
		return 'scpp::mt::segment';
	}

	/** This borrowed text surface is limited to dense read-only vectors. */
	public function reads_vector_text(): bool
	{
		return $this->read_only && $this->key === null && $this->element === type_string::instance();
	}

	/** The installed pool lends qualified hash and vector layouts. */
	public function is_caller_grant(bool $worker_pool = false): bool
	{
		if ($this->key !== null && (!$worker_pool || !self::supports_key($this->key))) return false;
		return self::caller_vector_element($this->element, $worker_pool)
			|| ($worker_pool && ($this->reads_vector_text() || thread_access::transferable($this->element) || self::caller_payload_enum($this->element)
				|| (thread_access::segment_element($this->element) && Element_Provider::scalar_union_slot($this->element) !== null)));
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return ['scpp/mt_segment.hpp', ...$this->element->cpp_headers(), ...($this->key?->cpp_headers() ?? [])];
	}

	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		if ($context === conversion_context::assignment)
			throw new diagnostic($value->source(), $value->byte_start(), 'Cannot rebind a segment parameter');
		if ($value->type_def() instanceof self && $value->type_def()->element === $this->element
			&& $value->type_def()->key === $this->key && ($this->read_only || !$value->type_def()->read_only)) return value_conversion::identity;
		return parent::prepare_scalar_conversion($value, $context);
	}

	public function prepare_key(ast_expression $key): void
	{
		if ($this->key !== null) throw new diagnostic($key->source(), $key->byte_start(), 'Traverse hash segments with foreach');
		if ($key->type_def() !== type_int64::instance()) throw new diagnostic($key->source(), $key->byte_start(), 'Segment index requires int');
	}

	public function prepare_index(ast_index_expression $value): void
	{
		$this->prepare_key($value->index);
		$value->settle_element($this->element);
	}

	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		$method = $this->read_only ? 'read_at' : 'at';
		return '(*static_cast<' . ($this->read_only ? 'const ' : '') . $this->element->cpp_type() . '*>((' . $receiver . ').' . $method . '(' . $index . ')))';
	}

	public function write_type(): type_definition
	{
		return $this->element;
	}

	public function lower_cpp_store(ast_index_assignment $write, string $receiver, string $key, string $value, ?string $rhs_steps = null): string
	{
		$operand = $this->element->lower_cpp_exact_argument($write->value, $write->conversion(), $value);
		return '{ auto& slot = ' . $this->lower_cpp_index($write->index, $receiver, $key) . '; ' . $rhs_steps . ' slot = ' . $operand . '; }';
	}

	public function cardinality_result(collection_cardinality $operation): type_definition
	{
		return $operation === collection_cardinality::count ? type_int64::instance() : type_bool::instance();
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		$length = '(' . $receiver . ').count()';
		return $operation === collection_cardinality::count ? $length : '(' . $length . ' == 0)';
	}

	/** STATIC METHODS */
	/** Only word and text keys have a published worker segment view. */
	public static function supports_key(?type_definition $key): bool
	{
		return $key === type_int64::instance() || $key === type_string::instance();
	}

	public static function caller_vector_element(type_definition $element, bool $inline_records): bool
	{
		return $element === type_int64::instance()
			|| ($inline_records && $element instanceof record_type_definition && self::caller_record($element));
	}

	/** Borrow a scalar-only payload enum from its existing canonical layout. */
	private static function caller_payload_enum(type_definition $type): bool
	{
		if (!$type instanceof record_type_definition || !$type->declaration instanceof ast_payload_enum_declaration
			|| !thread_access::segment_element($type) || !Element_Provider::composed_record($type)) return false;
		foreach ($type->declaration->variants as $variant) {
			foreach ($variant->payloads as $payload) {
				if (!thread_access::transferable($payload->type)) return false;
			}
		}
		return true;
	}

	/** Require closed inline record storage whose fields can cross the caller segment boundary. */
	private static function caller_record(record_type_definition $type): bool
	{
		$record = $type->declaration;
		return $record->kind === record_kind::structure && !$record instanceof ast_payload_enum_declaration
			&& !$record->is_restricted_union && $type->base() === null && $type->supports_inline_layout()
			&& $record->methods === [] && ($record->fields !== [] || Element_Provider::composed_record($type))
			&& array_all($record->fields, static function (ast_instance_field $field): bool {
				$child = $field->type_def();
				return $child instanceof record_type_definition
					? (self::caller_record($child) || self::caller_payload_enum($child))
					: $child instanceof type_definition && $child !== type_uint64::instance() && thread_access::transferable($child);
			});
	}
}

/** Two owned coordinates returned by balanced_range; no collection or grant is retained. */
final class type_segment_range extends type_definition
{
	use copyable_value_type;
	use stored_value_type;

	private function __construct()
	{
		parent::__construct('segment_range');
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function cpp_type(): string
	{
		return 'scpp::mt::segment_range';
	}

	/** @return list<string> */
	public function cpp_headers(): array /** list<string> */
	{
		return ['scpp/mt_segment.hpp'];
	}

	public static function instance(): self
	{
		static $type = null;
		return $type ??= new self();
	}
}
