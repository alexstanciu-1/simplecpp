<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A private owner with independently live elements and no dense-prefix operations. */
final class sparse_buffer_type_definition extends type_definition
{
	/** PROPERTIES */
	public private(set) type_definition $element_type;

	/** CONSTRUCTOR */
	public function __construct(type_definition $element)
	{
		parent::__construct('sparse_buffer<' . $element->name . '>');
		$this->element_type = $element;
	}

	/** METHODS */
	public function cpp_type(): string
	{
		return 'sparse::Header';
	}

	/** Only transparent products support individual projections. Other Elements travel whole.
	 * @return list<type_definition> */
	public function components(): array
	{
		if (!$this->element_type instanceof record_type_definition) return [];
		$record = $this->element_type->declaration;
		if (!$record->is_data || $record->method('__destruct') || $record->base_reference || $record->is_restricted_union) return [];
		$types = [];
		foreach ($record->fields as $field) {
			if ($field->is_private || $field->is_protected || $field->is_readonly || $field->is_private_set || $field->initializer) return [];
			$types[] = $field->type_def();
		}
		return $types;
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function supports_value_copy(): bool
	{
		return true;
	}

	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::MANAGED;
	}
}

/** Common dense storage identity. Only vectors publish collection syntax. */
abstract class dense_storage_type extends type_definition
{
	/** Retains the canonical element of this collection generation. */
	public private(set) type_definition $element_type;

	protected function __construct(string $name, type_definition $element)
	{
		parent::__construct($name);
		$this->element_type = $element;
	}
}

/** Intrinsic operations use ordinary member binding and one canonical child. */
final class buffer_type_definition extends dense_storage_type implements private_value_transfer_type
{
	/** PROPERTIES */
	/** @var array<string,runtime_function> */
	private array $methods = [];

	/** CONSTRUCTOR */
	public function __construct(type_definition $element, public private(set) bool $wide = false, public private(set) int $inline = 0)
	{
		parent::__construct('buffer<' . $element->name . ($inline || $wide ? ",$inline," . ($wide ? 64 : 32) : '') . '>', $element);
	}

	/** METHODS */
	/** Bound inline owner storage once the element has a physical layout. */
	public function storage_bound(): int
	{
		return Physical_Storage::owner($this);
	}

	public function supports_value_copy(): bool
	{
		return true;
	}

	public function storage_facts(): int /** uint32 */
	{
		// Compact storage starts empty and can be retired by transferring an empty owner.
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::MANAGED
			| (Generic_Policy::compact_buffers() ? Value_Storage::CARRIER : 0);
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function cpp_type(): string
	{
		return 'scpp_ir::sequence';
	}

	/** Dense unsigned octets have a valid value for every initialized byte pattern. */
	public function byte_storage(): bool
	{
		$element = $this->element_type;
		return $element->scalar_kind() === value_kind::integer && $element->integer_value_bits() === 8
			&& !$element->integer_is_signed() && type_registry::is_numeric_scalar($element);
	}

	/** Bind the intrinsic through the ordinary call and reference contracts. */
	public function runtime_method(string $name): ?published_runtime_call
	{
		if (isset($this->methods[$name])) return $this->methods[$name];
		$int = type_int64::instance();
		$void = type_void::instance();
		$element = $this->element_type;
		$signature = match ($name) {
			'capacity', 'initialized_count' => [[$this], $int],
			'grow_to', 'compact', 'truncate', 'erase' => [[$this, $int], $void],
			'construct_next' => [[$this, $element], $void],
			'compare_range' => $this->byte_storage() ? [[$this, $int, $this, $int, $int], $int] : null,
			'copy_from' => [[$this, $int, $this, $int, $int], $void],
			'grow_and_copy_from' => [[$this, $int, $int, $this, $int, $int], $void],
			'read_initialized' => [[$this, $int], $element],
			'construct_repeated' => !$this->inline && Generic_Policy::compact_buffers() ? [[$this, $int, $element], $void] : null,
			'replace_initialized' => [[$this, $int, $element], $void],
			'clear', 'reset' => [[$this], $void],
			default => null,
		};
		if (!$signature) return null;
		[$inputs, $result] = $signature;
		return $this->methods[$name] = new runtime_function($name, $inputs, $result, $name, 'sequence.hpp',
			reference_mask: $result === $void ? 1 : 0, const_reference_mask: match ($name) {
				'compare_range' => 1 | (1 << 2), 'copy_from' => 1 << 2, 'grow_and_copy_from' => 1 << 3, default => $result === $void ? 0 : 1,
			},
			receiver_method: true, retains_receiver: false);
	}

}

/** Python uses value equality for numeric and text elements and identity for shared handles. */
enum vector_membership
{
	case word;
	case floating;
	case mixed_numeric;
	case text;
	case identity;
	case absent;
	case incompatible;
}

/**
 * Resolved vector<T> identity supplied by runtime publication, with checked element access and mutation.
 * Copies and by-value calls use the common conversion path; instance fields default to empty.
 */
abstract class vector_type_definition extends dense_storage_type implements native_index_storage_type, appendable_collection_type, native_sequence_type, iterable_type, element_membership_type, retained_element_provider
{
	use indexed_entry_read;
	use checked_indexed_mutation;
	use collection_specializations;

	public function collection_family(): string
	{
		return 'vector';
	}

	public function collection_element(): type_definition
	{
		return $this->element_type;
	}

	public function collection_key(): ?type_definition
	{
		return null;
	}

	public function supports_element_arguments(): bool
	{
		return Generic_Capabilities::supports_element($this->element_type);
	}

	public function supports_value_copy(): bool
	{
		return $this->element_type->supports_value_copy();
	}

	/** Lexical field transfer requires either a native vector move or a supported sequence element. */
	public function storage_facts(): int /** uint32 */
	{
		$facts = Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::MANAGED;
		$element = $this->element_type;
		if ($element instanceof generic_parameter_type) return Value_Storage::STORABLE | Value_Storage::MANAGED;
		if (in_array($element->scalar_kind(), [value_kind::integer, value_kind::string, value_kind::boolean], true)
			|| $element instanceof enum_type_definition || $element instanceof record_type_definition
			|| ($element instanceof record_owner_type && $element->supports_value_copy())) return $facts | Value_Storage::CARRIER | Value_Storage::OPTIONAL_ELEMENT;
		return $facts;
	}

	public function lower_cpp_empty_local(string $name): string
	{
		return $this->cpp_type() . " $name{}";
	}

	public function structural_encoding(): ?encoding_shape
	{
		return encoding_shape::sequence;
	}

	/** Admit the scalar and shared-owner equality domains that have Python representations. */
	public function membership_error(type_definition $needle): ?string
	{
		foreach ([$this->element_type, $needle] as $type) {
			if (!type_registry::is_numeric_scalar($type) && $type !== type_bool::instance()
				&& $type !== type_string::instance() && $type !== type_null::instance() && !($type instanceof shared_record_type_definition)) {
				return 'Python vector membership requires scalar or shared-handle values';
			}
		}
		return null;
	}

	/** Select once after checking that both operands belong to the supported comparison domains. */
	public function membership(type_definition $needle): vector_membership
	{
		$element = $this->element_type;
		if ($element instanceof shared_record_type_definition) {
			if ($needle instanceof shared_record_type_definition) return vector_membership::identity;
			if ($needle === type_null::instance()) return vector_membership::absent;
		}
		if ($needle === type_string::instance() && $needle === $element) return vector_membership::text;
		if ((!type_registry::is_numeric_scalar($element) && $element !== type_bool::instance())
			|| (!type_registry::is_numeric_scalar($needle) && $needle !== type_bool::instance())) return vector_membership::incompatible;
		if ($element !== type_float64::instance() && $needle !== type_float64::instance()) return vector_membership::word;
		return $needle === $element ? vector_membership::floating : vector_membership::mixed_numeric;
	}

	/** Python numeric equality is exact even across integer and floating representations. */
	public function numeric_membership_test(type_definition $type, string $key, string $item): string
	{
		$element = $this->element_type;
		if ($type === $element) return "$key == $item";
		if ($type === type_float64::instance() || $element === type_float64::instance()) {
			// Compare without rounding the integer to float or converting an out-of-range float to int.
			[$floating, $integer] = $type === type_float64::instance() ? [$key, $item] : [$item, $key];
			return "$floating >= -0x1p63 && $floating < 0x1p63 && static_cast<scpp::int64>($floating) == $integer"
				. " && static_cast<double>(static_cast<scpp::int64>($floating)) == $floating";
		} else return "static_cast<scpp::int64>($key) == static_cast<scpp::int64>($item)";
	}

	/**
	 * Use the same cursor as foreach and return on the first match.
	 * @param array<string,bool> $headers
	 */
	public function lower_cpp_membership(ast_expression $needle, string $key, string $receiver, array &$headers /** array<string,bool> */): string
	{
		$slot = $this->iteration_output_type();
		$item = $slot === null ? 'item' : 'item.value';
		$type = $needle->type_def();
		$element = $this->element_type;
		if ($type instanceof shared_record_type_definition && $element instanceof shared_record_type_definition) {
			$match = "($key).ptr == $item.ptr";
		} elseif ($type === type_null::instance() && $element instanceof shared_record_type_definition) {
			$match = "((void)($key), $item.ptr == nullptr)";
		} elseif ($type instanceof shared_record_type_definition && $element === type_null::instance()) {
			$match = "($key).ptr == nullptr";
		} elseif ($type === $element) {
			$match = "$key == $item";
		} elseif ((type_registry::is_numeric_scalar($element) || $element === type_bool::instance())
			&& (type_registry::is_numeric_scalar($type) || $type === type_bool::instance())) {
			$match = $this->numeric_membership_test($type, $key, $item);
		} else {
			return '((void)(' . $key . '), (void)(' . $receiver . '), false)';
		}
		$output = $slot ?? $element->cpp_type();
		$next = $this->lower_cpp_iteration_next('sequence', 'item', null);
		return '([&]() { const auto& sequence = ' . $receiver . '; ' . $output . ' item{}; '
			. $this->lower_cpp_iteration_storage(false) . $this->lower_cpp_iteration_initialize('sequence')
			. ' while (' . $next . ') { if (' . $match . ') return true; } return false; }())';
	}
}
