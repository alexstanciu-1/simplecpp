<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline byte storage, e.g. fixed_array<fixed_array<byte,5>,3>. Each dimension keeps its logical bound. */
final class fixed_array_type extends type_definition implements iterable_type, container_type, subset_source, map_source,
	indexed_collection_type, index_write_type, counted_collection_type, default_construction_provider
{
	use copyable_value_type;
	use stored_value_type;

	use indexed_entry_read;
	use positional_subset;
	use positional_entry_key;

	/** CONSTANTS */
	public const int PAYLOAD_LIMIT /** uint32 */ = 4294967295;
	public const int FRAME_LIMIT /** uint32 */ = 65536;

	/** STATIC PROPERTIES */
	/** @var array<string,\WeakReference<self>> Shapes retire with their last prepared AST fact. */
	private static array $shapes /** array<string,\WeakReference> */ = [];

	/** PROPERTIES */
	public private(set) type_definition $element;
	public private(set) int $extent /** int64 */;
	public private(set) int $bytes /** uint32 */;

	/** CONSTRUCTOR */
	/** Validate native storage before multiplying, including the physical slot of an empty dimension. */
	private function __construct(type_definition $element, ast_extent_reference $bound, int $extent /** int64 */)
	{
		$this->element = $element;
		$this->extent = $extent;
		$width = $element instanceof self ? $element->bytes : 1;
		// Standard C++ needs an addressable placeholder for an empty dimension.
		$physical = max(1, $this->extent);
		if ($physical > intdiv(self::PAYLOAD_LIMIT, $width)) {
			throw new diagnostic($bound->source(), $bound->byte_start(), 'Fixed array exceeds uint32 inline payload capacity');
		}
		$this->bytes = $width * $physical;
		parent::__construct('fixed_array<' . $element->name . ',' . $this->extent . '>');
	}

	/** DESTRUCTOR */
	public function __destruct()
	{
		unset(self::$shapes[$this->name]);
	}

	/** METHODS */
	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function supports_selection_result(): bool
	{
		return false;
	}

	public function default_construction(): default_construction
	{
		return default_construction::elements;
	}

	/** Inline rows cannot be passed to a mapped callback by value. */
	public function mapped_result_type(type_definition $element): ?type_definition
	{
		return $this->element instanceof self ? null : type_registry::mapped_sequence($element);
	}

	public function cpp_type(): string
	{
		return $this->declarator('');
	}

	public function declarator(string $name): string
	{
		$name .= '[' . max(1, $this->extent) . ']';
		return $this->element instanceof self ? $this->element->declarator($name) : trim($this->element->cpp_type() . ' ' . $name);
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		$headers = $this->element->cpp_headers();
		if (!$this->element instanceof self) $headers[] = 'scpp/fixed_array.hpp';
		return $headers;
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function supports_static_property(): bool
	{
		return false;
	}

	public function lower_cpp_empty(): string
	{
		return '{}';
	}

	public function write_type(): type_definition
	{
		return $this->element;
	}

	public function iteration_value_type(): type_definition
	{
		return $this->element;
	}

	public function iteration_method(): ?ast_function_declaration
	{
		return null;
	}

	public function iteration_key_type(): ?type_definition
	{
		return type_int64::instance();
	}

	public function lower_cpp_iteration_storage(bool $keyed): string
	{
		return 'scpp::int64 iteration_position{}; ';
	}

	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string
	{
		return $prefix . 'iteration_position = 0;';
	}

	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string
	{
		$position = $prefix . 'iteration_position';
		$slot = "($receiver)[$position]";
		$copy = $this->element instanceof self ? "__builtin_memmove($value, $slot, sizeof($value))" : "$value = $slot";
		$publish_key = $key === null ? '' : "$key = $position, ";
		return "$position < $this->extent && ($copy, $publish_key++$position, true)";
	}

	public function lower_cpp_value_cursor(string $receiver): string
	{
		$slot = $receiver . '[position++]';
		$copy = $this->element instanceof self ? "__builtin_memmove(item, $slot, sizeof(item))" : "item = $slot";
		return "[&$receiver, position = scpp::int64{}](auto& item) mutable { if (position == {$this->extent}) return false; "
			. "$copy; return true; }";
	}

	public function lower_cpp_entry_cursor(string $receiver): string
	{
		$values = $this->lower_cpp_value_cursor($receiver);
		return "[values = $values, position = scpp::int64{}](auto& key, auto& item) mutable { "
			. 'if (!values(item)) return false; key = position++; return true; }';
	}

	public function cardinality_result(collection_cardinality $operation): type_definition
	{
		return $operation === collection_cardinality::count ? type_int64::instance() : type_bool::instance();
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		// A selected row can have a checked, effectful index even though its extent is known.
		$result = $operation === collection_cardinality::count ? $this->extent . 'LL' : ($this->extent === 0 ? 'true' : 'false');
		return '(static_cast<void>(' . $receiver . '), ' . $result . ')';
	}

	public function prepare_key(ast_expression $key): void
	{
		if ($key->type_def() !== $this->iteration_key_type()) {
			throw new diagnostic($key->source(), $key->byte_start(), 'Fixed-array index requires int64');
		}
	}

	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		return '(' . $receiver . ')[scpp::fixed_array_index(' . $index . ', ' . $this->extent . ')]';
	}

	public function lower_cpp_store(ast_index_assignment $write, string $receiver, string $key, string $value, ?string $rhs_steps = null): string
	{
		$target = $this->lower_cpp_index($write->index, $receiver, $key);
		$operand = $this->element->lower_cpp_exact_argument($write->value, $write->conversion(), $value);
		// Select and bounds-check the destination before evaluating a possibly effectful RHS.
		return '{ auto& fixed_element = ' . $target . '; ' . ($rhs_steps === null ? '' : $rhs_steps . ' ') . 'fixed_element = ' . $operand . '; }';
	}

	/** Admit exact shape copies only where lowering has an explicit array destination. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$parent = $value->parent;
		$storage_copy = ($parent instanceof ast_local_declaration && !($parent->parent instanceof ast_for_statement))
			|| ($parent instanceof ast_assignment_statement && !$parent->calculates_value())
			|| ($parent instanceof ast_field_assignment && $parent->target instanceof ast_field_expression
				&& $parent->target->is_restricted_union_member());
		if ($value->type_def() === $this && ($value instanceof ast_struct_default || $value instanceof ast_collection_expression
			|| ($parent instanceof ast_foreach_statement && $parent->value === $value)
			|| ($storage_copy && ($value instanceof ast_name_expression || $value instanceof ast_index_expression || $value instanceof ast_field_expression)))) {
			return value_conversion::identity;
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Fixed-array value requires initialization in inline storage');
	}

	/** STATIC METHODS */
	/** Intern one shape by its resolved element and normalized extent. */
	public static function resolve(type_definition $element, ast_extent_reference $bound, int $extent /** int64 */): self
	{
		$name = 'fixed_array<' . $element->name . ',' . $extent . '>';
		$shape = (self::$shapes[$name] ?? null)?->get();
		if ($shape !== null) return $shape;
		$shape = new self($element, $bound, $extent);
		self::$shapes[$name] = \WeakReference::create($shape);
		return $shape;
	}
}

/** Immutable member table of enum cases or string literals. Its extent and values are fixed at declaration time. */
final class constant_table_type extends type_definition implements indexed_collection_type, iterable_type, counted_collection_type
{
	use indexed_entry_read;

	public function __construct(public private(set) type_definition $element, public private(set) int $extent /** uint32 */)
	{
		parent::__construct('fixed_array<' . $element->name . ',' . $extent . '>');
	}

	public function cpp_type(): string
	{
		$stored = $this->element->scalar_kind() === value_kind::string ? 'std::string_view' : $this->element->cpp_type();
		return 'std::array<' . $stored . ', ' . $this->extent . '>';
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return $this->element->scalar_kind() === value_kind::string ? ['array', 'string_view', 'scpp/fixed_array.hpp'] : ['array', 'scpp/fixed_array.hpp'];
	}

	public function lower_cpp_empty(): string
	{
		return '{}';
	}

	public function iteration_method(): ?ast_function_declaration
	{
		return null;
	}

	public function iteration_value_type(): type_definition
	{
		return $this->element;
	}

	public function iteration_key_type(): type_definition
	{
		return type_int64::instance();
	}

	public function lower_cpp_iteration_storage(bool $keyed): string
	{
		return 'scpp::int64 iteration_position{};';
	}

	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string
	{
		return '';
	}

	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string
	{
		$position = $prefix . 'iteration_position';
		$save_key = $key === null ? '' : "$key = $position, ";
		$read = $this->element_value("{$receiver}[{$position}++]");
		return "($position < {$this->extent} && ($save_key$value = $read, true))";
	}

	public function cardinality_result(collection_cardinality $operation): type_definition
	{
		return $operation === collection_cardinality::count ? type_int64::instance() : type_bool::instance();
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		return $operation === collection_cardinality::count ? 'static_cast<scpp::int64>((' . $receiver . ').size())' : '(' . $receiver . ').empty()';
	}

	public function prepare_key(ast_expression $key): void
	{
		if ($key->type_def() !== $this->iteration_key_type()) throw new diagnostic($key->source(), $key->byte_start(), 'Constant table index requires int64');
	}

	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		$read = '(' . $receiver . ')[scpp::fixed_array_index(' . $index . ', ' . $this->extent . ')]';
		return $this->element_value($read);
	}

	/** Each source read materializes its owned text from the immutable byte span. */
	private function element_value(string $read): string
	{
		if ($this->element->scalar_kind() !== value_kind::string) return $read;
		return '[](std::string_view text) { return scpp::string{text.data(), static_cast<scpp::int64>(text.size())}; }(' . $read . ')';
	}
}
