<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolved vector<T> identity supplied by runtime publication, with checked element access and mutation.
 * Copies and by-value calls use the common conversion path; instance fields default to empty.
 */
abstract class vector_type_definition extends type_definition implements readonly_index_lookup_type, appendable_collection_type, indexed_mutation_type, native_sequence_type, iterable_type, membership_type
{
	use indexed_entry_read;
	use checked_indexed_mutation;
	use collection_specializations;
	use concrete_value_storage;

	/** PROPERTIES */
	/** Native non-owning canonical element definition, shared by all occurrences. */
	public readonly type_definition $element_type;

	/** CONSTRUCTOR */
	protected function __construct(string $name, type_definition $element)
	{
		parent::__construct($name);
		$this->element_type = $element;
	}

	/** METHODS */
	public function lower_cpp_empty_local(string $name): string
	{
		return $this->cpp_type() . " $name{}";
	}

	public function structural_encoding(): ?encoding_shape
	{
		return encoding_shape::sequence;
	}

	/** Admit the scalar and shared-owner equality domains that have Python representations. */
	public function prepare_membership(ast_binary_expression $site): void
	{
		foreach ([$this->element_type, $site->left->type_def()] as $type) {
			if (!type_registry::is_numeric_scalar($type) && $type !== type_bool::instance()
				&& $type !== type_string::instance() && $type !== type_null::instance() && !($type instanceof shared_record_type_definition)) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Python vector membership requires scalar or shared-handle values');
			}
		}
		$site->settle_binary(type_bool::instance(), $this);
	}

	/** A disjoint needle still evaluates both operands, but requires no scan. */
	public function membership_can_match(type_definition $needle): bool
	{
		$element = $this->element_type;
		if ($element === $needle) return true;
		if ($element instanceof shared_record_type_definition || $element === type_null::instance()) {
			return $needle instanceof shared_record_type_definition || $needle === type_null::instance();
		}
		return (type_registry::is_numeric_scalar($element) || $element === type_bool::instance())
			&& (type_registry::is_numeric_scalar($needle) || $needle === type_bool::instance());
	}

	/**
	 * Use the same cursor as foreach and return on the first match.
	 * @param array<string,bool> $headers
	 */
	public function lower_cpp_membership(ast_expression $needle, string $key, string $receiver, array &$headers): string
	{
		$slot = $this->iteration_output_type();
		$item = $slot === null ? 'item' : 'item.value';
		$type = $needle->type_def();
		$element = $this->element_type;
		if (!$this->membership_can_match($type)) return '((void)(' . $key . '), (void)(' . $receiver . '), false)';
		if ($type instanceof shared_record_type_definition && $element instanceof shared_record_type_definition) {
			$match = "($key).ptr == $item.ptr";
		} elseif ($type === type_null::instance() && $element instanceof shared_record_type_definition) {
			$match = "((void)($key), $item.ptr == nullptr)";
		} elseif ($type instanceof shared_record_type_definition && $element === type_null::instance()) {
			$match = "($key).ptr == nullptr";
		} elseif ($type === $element) {
			$match = "$key == $item";
		} else {
			if ($type === type_float64::instance() || $element === type_float64::instance()) {
				// Compare without rounding the integer to float or converting an out-of-range float to int.
				[$floating, $integer] = $type === type_float64::instance() ? [$key, $item] : [$item, $key];
				$match = "$floating >= -0x1p63 && $floating < 0x1p63 && static_cast<scpp::int64>($floating) == $integer"
					. " && static_cast<double>(static_cast<scpp::int64>($floating)) == $floating";
			} else $match = "static_cast<scpp::int64>($key) == static_cast<scpp::int64>($item)";
		}
		$output = $slot ?? $element->cpp_type();
		$next = $this->lower_cpp_iteration_next('sequence', 'item', null);
		return '([&](const ' . $this->cpp_type() . '& sequence) { ' . $output . ' item{}; '
			. $this->lower_cpp_iteration_storage(false) . $this->lower_cpp_iteration_initialize('sequence')
			. ' while (' . $next . ') { if (' . $match . ') return true; } return false; }(' . $receiver . '))';
	}
}
