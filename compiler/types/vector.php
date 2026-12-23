<?php

declare(strict_types=1);
namespace scpp\compiler;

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
		if (!$this->inline) return $this->wide ? 24 : 16;
		$type = $this->element_type;
		if ($type instanceof generic_parameter_type) return 0; // Charged when bound.
		$stride = 8;
		if ($type instanceof self) $stride = $type->storage_bound();
		elseif (type_exception::uses_handle($type)) $stride = type_registry::NATIVE_STORAGE['exception']['size'];
		elseif ($type instanceof native_snapshot_value) $stride = type_registry::NATIVE_STORAGE[$type->name]['size'] ?? 8;
		elseif ($type instanceof nullable_record_type_definition) $stride = 8 + self::record_bound($type->payload_type);
		elseif ($type instanceof record_type_definition) $stride = self::record_bound($type);
		elseif ($type instanceof nullable_type_definition) $stride = 16;
		elseif ($type->scalar_kind() === value_kind::string) $stride = type_registry::STRING_PROVIDER['size'];
		elseif ($bits = $type->integer_value_bits()) $stride = intdiv($bits + 7, 8);
		if ($stride > intdiv(Generic_Capabilities::FRAME_BYTES, $this->inline)) return Generic_Capabilities::FRAME_BYTES + 1;
		$count = $this->inline > 127 ? ($this->wide ? 8 : 4) : 0;
		return max(24, ($this->inline * $stride + $count + 8) & -8);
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
			'compare_range' => $element->scalar_kind() === value_kind::integer
				&& $element->integer_value_bits() === 8 && !$element->integer_is_signed()
				&& type_registry::is_numeric_scalar($element) ? [[$this, $int, $this, $int, $int], $int] : null,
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

	/** STATIC METHODS */
	/** Include the guard and tail padding of an inactive-capable native member. */
	private static function native_field_bound(type_definition $field): int /** uint32 */
	{
		$profile = type_registry::NATIVE_STORAGE[$field->name];
		return ($profile['size'] + (int)!$profile['inert_default'] + 7) & -8;
	}

	/** Conservatively charge field padding without creating synthetic buffer types. */
	private static function record_bound(record_type_definition $type): int
	{
		if ($type->declaration instanceof ast_payload_enum_declaration) {
			// Bound the tag and all positional slots, conservatively counting shared slots twice.
			$bytes = 8;
			foreach ($type->declaration->variants as $variant) {
				foreach ($variant->payloads as $payload) {
					$bytes += $payload->type->scalar_kind() === value_kind::string ? type_registry::STRING_PROVIDER['size'] : 8;
					if ($bytes > Generic_Capabilities::FRAME_BYTES) return $bytes;
				}
			}
			return $bytes;
		}
		$bytes = 0;
		foreach ($type->declaration->fields as $field) {
			$t = $field->type_def();
			$bytes += match (true) {
				$t instanceof native_snapshot_value => self::native_field_bound($t),
				$t instanceof self => $t->storage_bound(),
				$t instanceof record_type_definition => self::record_bound($t),
				$t instanceof nullable_record_type_definition => 8 + self::record_bound($t->payload_type),
				$t instanceof nullable_type_definition => 16,
				$t->scalar_kind() === value_kind::string => type_registry::STRING_PROVIDER['size'],
				default => 8,
			};
			if ($bytes > Generic_Capabilities::FRAME_BYTES) break;
		}
		return max(8, $bytes);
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
abstract class vector_type_definition extends dense_storage_type implements readonly_index_lookup_type, appendable_collection_type, indexed_mutation_type, native_sequence_type, iterable_type, membership_type
{
	use indexed_entry_read;
	use checked_indexed_mutation;
	use collection_specializations;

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
