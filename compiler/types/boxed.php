<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Checked C++ path to a boxed leaf and statements to publish modified children. */
final class cpp_boxed_path_lookup
{
	public private(set) string $lookup_statements;
	public private(set) string $leaf_container;
	public private(set) string $publish_statements;

	public function __construct(string $lookup_statements, string $leaf_container, string $publish_statements)
	{
		$this->lookup_statements = $lookup_statements;
		$this->leaf_container = $leaf_container;
		$this->publish_statements = $publish_statements;
	}
}

/** Nested writes retain the parent keys and publish the modified children back to the root. */
interface indexed_path_storage
{
	/** @param string[] $parent_keys */
	public function lower_cpp_path_presence(string $root, array $parent_keys /** list<string> */, string $key): string;
	/** @param string[] $parent_keys */
	public function lower_cpp_path_read(string $root, array $parent_keys /** list<string> */, string $key): string;
	/** @param string[] $parent_keys */
	public function lower_cpp_path_store(string $root, array $parent_keys /** list<string> */, ?string $key, string $value, bool $require_leaf = false): string;
}

/** Canonical tagged scalar family. Runtime checks consume the actual payload, e.g. (int)$boxed. */
abstract class boxed_type_definition extends type_definition implements bracket_cast_syntax, indexed_collection_type, indexed_mutation_type, conditional_index_store_type, membership_type, indexed_path_storage
{
	use copyable_value_type;
	use same_type_subset;
	use keyed_entry_insert;

	use collection_keyed_store;

	use managed_value_storage;

	public function requires_intact_compound_operands(): bool
	{
		return true;
	}

	public function structural_encoding(): ?encoding_shape
	{
		return encoding_shape::leaf;
	}

	/** PHP echo renders the stored kind without applying a string cast. */
	public function text_output(flavor $flavor): ?text_output_transport
	{
		return $flavor === flavor::php ? text_output_transport::tagged : null;
	}

	/** The full publication permits contextual table and tuple construction. */
	public function supports_box_literals(): bool
	{
		return true;
	}

	public function null_static_syntax(): bool
	{
		return $this->supports_default_static_property();
	}

	/** Scalar interpolation is independent of literal-key interpolation. */
	abstract public function supports_box_interpolation(flavor $flavor): bool;

	protected function boxes_scalar(type_definition $source): bool
	{
		return $this->accepts_scalar($source);
	}

	/** Check the provider grant before reading through an optional payload. */
	protected function prepare_carrier_input(type_definition $source, ast_expression $value): ?int /** ?uint16 */
	{
		if (!$this->supports_box_carrier_input($source, $value->source()->flavor)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Boxing a carrier requires a box carrier-input provider');
		}
		$payload = Resolved_Value::implicit_nullable_payload($source);
		return $value->source()->flavor === flavor::php && $payload !== null && $this->accepts_scalar($payload)
			? value_conversion::box_nullable : null;
	}

	/** A value argument preserves a nullable destination. Other crossings use their own checked operation. */
	protected function prepare_unboxing(type_definition $target, ast_expression $value, conversion_context $context,
		int $transport /** uint16 */): ?int /** ?uint16 */
	{
		if ($target instanceof self && $transport === 0 && $context === conversion_context::explicit_cast
			&& $target->admits_scalar_crossing($value, $this)) return value_conversion::box_family_scalar;
		$argument = $context === conversion_context::value_argument;
		$destination = $argument ? $target->operand_payload() : $target;
		if (!$this->admits_extraction($destination, $argument ? conversion_context::typed_destination : $context)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported boxed conversion to ' . $target->name);
		}
		return $transport | match ($context) {
			conversion_context::value_argument => value_conversion::boxed_nullable_argument,
			conversion_context::typed_destination => value_conversion::unbox_typed,
			conversion_context::explicit_cast => value_conversion::unbox_explicit,
			conversion_context::assignment => value_conversion::unbox_assignment,
		};
	}

	/** The full publication can normalize a carrier before boxing its active scalar value. */
	public function supports_box_carrier_input(type_definition $source, flavor $flavor): bool
	{
		return true;
	}

	/** @return string[] */
	public function output_headers(): array /** list<string> */
	{
		return ['scpp/output.hpp', ...$this->cpp_headers(), ...type_string::instance()->cpp_headers()];
	}

	abstract protected function container_output_label(): string;
	abstract protected function bootstraps_null_write(): bool;

	/** Use the shared scalar writers and the label for this boxed family. */
	public function lower_cpp_output(ast_expression $value, ?string $operand): string
	{
		$label = $this->container_output_label();
		return "switch (($operand).kind()) {\n"
			. "case scpp::boxed_kind::null: scpp::echo_null(nullptr); break;\n"
			. "case scpp::boxed_kind::boolean: scpp::echo_php_bool(($operand).get_boolean()); break;\n"
			. "case scpp::boxed_kind::integer: scpp::echo_int(($operand).get_integer()); break;\n"
			. "case scpp::boxed_kind::floating: scpp::echo_float(($operand).get_floating()); break;\n"
			. "case scpp::boxed_kind::string: scpp::echo_string(($operand).get_string()); break;\n"
			. "case scpp::boxed_kind::tuple:\n"
			. 'case scpp::boxed_kind::container: scpp::echo_bytes("' . $label . '", ' . strlen($label) . '); break; }';
	}

	public function possible_kinds(): int /** uint16 */
	{
		return value_kind::ALL;
	}

	public function mapped_result_type(type_definition $element): ?type_definition
	{
		return $element === $this ? $this : null;
	}

	public function membership_error(type_definition $needle): ?string
	{
		if ($needle !== $this && !$this->accepts_scalar($needle)) {
			return 'Unsupported boxed membership operand';
		}
		return null;
	}

	public function prepare_key(ast_expression $key): void
	{
		$type = $key->type_def();
		if (!$type->signed_word_scalar() && $type->scalar_kind() !== value_kind::string) {
			throw new diagnostic($key->source(), $key->byte_start(), 'Boxed container key requires int or string');
		}
	}

	/** Each bracket returns a value of the receiver family. */
	public function prepare_index(ast_index_expression $value): void
	{
		$this->prepare_key($value->index);
		$value->settle_element($this);
	}

	public function cpp_entry_key_type(): string
	{
		return 'scpp::boxed_text_key';
	}

	public function write_type(): type_definition
	{
		return $this;
	}

	public function lower_cpp_empty(): string
	{
		return $this->cpp_type() . '::container()';
	}

	/** Keep the selected Python receiver alive across an effectful index expression. */
	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		if ($key->source()->flavor === flavor::python) {
			$index = $key->type_def()->lower_cpp_exact_argument($key, value_conversion::identity, $index);
			if (!($key instanceof ast_integer_expression || $key instanceof ast_string_expression || $key instanceof ast_name_expression)) {
				$receiver = $this->cpp_type() . '(' . $receiver . ')';
			}
			return '(' . $receiver . ').python_read(' . $index . ')';
		}
		return $receiver . '.source_read(scpp::boxed_key(' . $index . '))';
	}

	/** Probe an assignable entry. Only a null mixed receiver can create its table on the later store. */
	public function lower_cpp_entry_presence(string $receiver, string $key): string
	{
		$probe = "($receiver.source_check_container(), $receiver.source_read($key).kind() != scpp::boxed_kind::null)";
		return $this->bootstraps_null_write() ? "($receiver.kind() != scpp::boxed_kind::null && $probe)" : $probe;
	}

	/** Generated source_has applies the same source-key normalization as indexed reads. */
	public function lower_cpp_key_presence(string $receiver, string $key): string
	{
		return '(' . $receiver . ').source_has(' . $key . ')';
	}

	public function lower_cpp_mutation_read(ast_expression $key, string $receiver, string $index): string
	{
		return $receiver . '.source_require(scpp::boxed_key(' . $index . '))';
	}

	public function lower_cpp_key(ast_expression $syntax, string $key): string
	{
		return 'scpp::boxed_key(' . $key . ')';
	}

	public function lower_cpp_write(string $receiver, string $key, string $value): string
	{
		return $receiver . '.source_set(' . $key . ', ' . $value . ')';
	}

	/** Emit checked container selections and optional mixed child publication, in reverse order.
	 * @param string[] $parent_keys
	 */
	private function lower_cpp_path_lookup(string $root, array $parent_keys /** list<string> */, bool $write): cpp_boxed_path_lookup
	{
		$place = $root;
		$lookup = $parent_keys === [] ? '' : "$root.source_check_container(); ";
		$publish = [];
		foreach ($parent_keys as $i => $parent_key) {
			$child = 'boxed_child_' . $i;
			$lookup .= "auto $child = $place.source_require($parent_key); $child.source_check_container(); ";
			if ($write && !$this->mutates_referenced_value()) $publish[] = $this->lower_cpp_write($place, $parent_key, $child) . ';';
			$place = $child;
		}
		return new cpp_boxed_path_lookup($lookup, $place, implode(' ', array_reverse($publish)));
	}

	/** A missing intermediate throws. Only the final entry may be missing or null.
	 * @param string[] $parent_keys
	 */
	public function lower_cpp_path_presence(string $root, array $parent_keys /** list<string> */, string $key): string
	{
		$path = $this->lower_cpp_path_lookup($root, $parent_keys, false);
		$present = $this->lower_cpp_entry_presence($path->leaf_container, $key);
		return "([&]() { {$path->lookup_statements} return $present; }())";
	}

	/** Copy the existing leaf before any RHS effects.
	 * @param string[] $parent_keys
	 */
	public function lower_cpp_path_read(string $root, array $parent_keys /** list<string> */, string $key): string
	{
		$path = $this->lower_cpp_path_lookup($root, $parent_keys, false);
		return "([&]() { {$path->lookup_statements} return {$path->leaf_container}.source_require($key); }())";
	}

	/** Resolve the path after operand effects. Publish mixed children back from leaf to root.
	 * @param string[] $parent_keys Saved C++ key names in source order.
	 */
	public function lower_cpp_path_store(string $root, array $parent_keys /** list<string> */, ?string $key, string $value, bool $require_leaf = false): string
	{
		$path = $this->lower_cpp_path_lookup($root, $parent_keys, true);
		$store = $path->lookup_statements;
		if ($require_leaf) $store .= "(void){$path->leaf_container}.source_require($key); ";
		$store .= ($key === null ? $this->lower_cpp_append_value($path->leaf_container, $value) : $this->lower_cpp_write($path->leaf_container, $key, $value)) . ';';
		return $path->publish_statements === '' ? $store : $store . ' ' . $path->publish_statements;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function cpp_type(): string
	{
		return 'scpp::' . $this->name;
	}

	abstract public function accepts_scalar(type_definition $source): bool;
	abstract public function admits_extraction(type_definition $target, conversion_context $context): bool;
	abstract public function box_cpp(ast_expression $syntax, string $value): string;
	/** Compare possible payloads only after checking static family and source permissions. */
	private function operation_kinds(binary_operator $operator, type_definition $peer, bool $box_left, ?ast_node $site = null): int /** uint16 */
	{
		if ($peer !== $this) {
			if (!$this->accepts_scalar($peer) || $operator === binary_operator::equal || $operator === binary_operator::not_equal) return 0;
			if ($operator === binary_operator::power && $peer !== type_registry::integer()) return 0;
		}
		if ($operator === binary_operator::not_equal) $operator = binary_operator::equal;
		$domain = $this->possible_kinds();
		$other = kind_support::possible($peer);
		$left = $site instanceof ast_binary_expression ? kind_support::expression($site->left) : ($box_left ? $domain : $other);
		$right = match (true) {
			$site instanceof ast_binary_expression => kind_support::expression($site->right),
			$site instanceof ast_assignment_statement => kind_support::expression($site->value),
			default => $box_left ? $other : $domain,
		};
		$mask = $site === null ? 7 : $this->flavor_mask($site);
		$kinds = 0;
		foreach (boxed_operations::PAIRS[$operator->name] ?? [] as [$flavors, $result, $rows]) {
			if (($mask & $flavors) && kind_support::pair($left, $right, $rows) !== kind_support::unsupported) $kinds |= $result;
		}
		return $kinds;
	}

	public function binary_result(binary_operator $operator, type_definition $right): ?type_definition
	{
		return $this->operation_kinds($operator, $right, true) ? $this->boxed_result($operator) : null;
	}

	/** Fixed scalar results are independent of the runtime family. */
	protected function boxed_result(binary_operator $operator): type_definition
	{
		return match ($operator) {
			binary_operator::equal, binary_operator::not_equal, binary_operator::less, binary_operator::less_equal,
			binary_operator::greater, binary_operator::greater_equal => type_bool::instance(),
			binary_operator::bit_and, binary_operator::bit_or, binary_operator::bit_xor,
			binary_operator::shift_left, binary_operator::shift_right => type_registry::integer(),
			binary_operator::concatenate => type_string::instance(),
			default => $this,
		};
	}


	/** The provider may publish an explicit scalar-only conversion from the other family. */
	protected function scalar_crossing_factory(boxed_type_definition $source): ?string
	{
		return null;
	}

	protected function supports_scalar_crossing_from(boxed_type_definition $source): bool
	{
		return $this->scalar_crossing_factory($source) !== null;
	}

	/** Reject a known container before requesting checked conversion of an unknown boxed kind. */
	public function admits_scalar_crossing(ast_expression $value, boxed_type_definition $source): bool
	{
		if (!$this->supports_scalar_crossing_from($source)) return false;
		$operand = $value;
		while ($operand instanceof ast_cast_expression && $operand->conversion() === value_conversion::identity) $operand = $operand->operand;
		if ($operand instanceof ast_collection_literal || ($operand instanceof ast_cast_expression
			&& in_array($operand->conversion(), [value_conversion::export_list, value_conversion::export_record], true))) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Cannot convert a boxed container to ' . $this->name);
		}
		return true;
	}

	/** Selected from the intersection of structural writes and this family's scalar factories. */
	protected function export_factory(type_definition $element): ?string
	{
		return null;
	}

	public function supports_record_export(): bool
	{
		return false;
	}

	public function exports_scalar(type_definition $element): bool
	{
		return $this->export_factory($element) !== null;
	}

	/** Adapt a selected boxed conversion at the native boundary. */
	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		if ($conversion === value_conversion::box_family_scalar && $source instanceof boxed_type_definition) {
			$factory = $this->scalar_crossing_factory($source) ?? throw new \LogicException('Scalar crossing factory was not published');
			return new cpp_inline_adapter('box_family_scalar', [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::const_reference)],
				$this, "return $factory(source);", false, headers: $this->cpp_headers());
		}
		if ($conversion === value_conversion::export_record && $source instanceof record_type_definition) {
			$body = "\treturn " . $this->cpp_type() . '::from_record(&source, &' . $source->cpp_type() . "::scpp_escape_encode_fields);\n";
			return new cpp_inline_adapter('export_record', [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::const_reference)],
				$this, $body, false);
		}
		if ($conversion === value_conversion::export_record && $source instanceof native_sequence_reader_type) {
			$body = "\treturn " . $this->cpp_type() . "::from_record(&source, [](const void* raw, ::scpp::Encoder& out) {\n"
				. "\t    const auto& items = *static_cast<const " . $source->cpp_type() . "*>(raw);\n"
				. "\t    " . Cpp_Record_Encoding::vector_walk($source, 'items') . "\n\t});\n";
			return new cpp_inline_adapter('export_record_vector', [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::const_reference)],
				$this, $body, false, headers: ['scpp/encoder.hpp']);
		}
		if ($conversion !== value_conversion::export_list) return null;
		if (!($source instanceof native_sequence_reader_type)) throw new \LogicException('Unprepared list export');
		$factory = $this->export_factory($source->collection_element()) ?? throw new \LogicException('Missing list element factory');
		$count = $source->lower_cpp_cardinality(collection_cardinality::count, 'source');
		$element = $source->lower_cpp_element_read('source', 'i');
		$body = "\tauto list = " . $this->lower_cpp_empty() . ";\n"
			. "\tfor (::scpp::int64 i = 0, count = $count; i < count; ++i) list.append($factory($element));\n"
			. "\treturn list;\n";
		return new cpp_inline_adapter('export_list', [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::const_reference)],
			$this, $body, false, headers: $this->cpp_headers());
	}

	/** Admit copies within this family and box scalar values through the generated bindings. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($context === conversion_context::explicit_cast && $source instanceof native_sequence_reader_type) {
			if ($this->export_factory($source->collection_element()) === null) {
				throw new diagnostic($value->source(), $value->byte_start(), 'Cannot export element type ' . $source->collection_element()->name . ' to ' . $this->name);
			}
			return value_conversion::export_list;
		}
		if ($source === $this) {
			return value_conversion::identity;
		}
		if ($this->accepts_scalar($value->type_def())) {
			return value_conversion::box_scalar;
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported boxing into ' . $this->name);
	}

	/** Select the box execution type once and attach the scalar or boxed result to the operator. */
	public function prepare_binary(ast_binary_expression $value): void
	{
		$box_left = $value->left->type_def() === $this;
		$peer = $box_left ? $value->right->type_def() : $value->left->type_def();
		if ($this->python_equality($value) && ($peer === $this || $this->accepts_scalar($peer))) {
			$value->settle_binary(type_bool::instance(), $this,
				$this->prepare_scalar_conversion($value->left, conversion_context::typed_destination),
				$this->prepare_scalar_conversion($value->right, conversion_context::typed_destination));
			return;
		}
		if ($this->prepare_boxed_null_comparison($value)) return;
		$kinds = $this->operation_kinds($value->operator, $peer, $box_left, $value);
		if (!$kinds) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported boxed binary operands or operator');
		}
		$value->settle_binary($this->boxed_result($value->operator), $this, result_kinds: $kinds);
	}

	/** Strict comparison with the literal null observes the stored kind. */
	protected function prepare_boxed_null_comparison(ast_binary_expression $value): bool
	{
		$peer = $value->left->type_def() === $this ? $value->right : $value->left;
		if ($peer->type_def() !== type_null::instance() || !$peer instanceof ast_keyword_expression
			|| ($value->operator !== binary_operator::identical && $value->operator !== binary_operator::not_identical)) return false;
		$value->settle_binary(type_bool::instance(), $this);
		return true;
	}

	/** Complement produces an integer after checking the stored kind. */
	public function unary_result(unary_operator $operator): ?type_definition
	{
		return $operator === unary_operator::bit_not ? type_int64::instance() : null;
	}

	private function python_equality(ast_binary_expression $value): bool
	{
		return ($value->operator === binary_operator::equal || $value->operator === binary_operator::not_equal)
			&& $value->source()->flavor === flavor::python;
	}

	/** Emit Python value equality and literal null identity directly, or call the published boxed operator. */
	public function lower_prepared_binary(ast_binary_expression $expr, string $left, string $right, bool $typed_initializer = false,
		bool $bare_comparison = false): string
	{
		if ($this->python_equality($expr)) {
			return ($expr->operator === binary_operator::not_equal ? '!' : '') . '(' . $left . ').python_equal(' . $right . ')';
		}
		if ($expr->operator === binary_operator::identical || $expr->operator === binary_operator::not_identical) {
			$other = $expr->left->type_def() === $this ? $expr->right : $expr->left;
			if ($other->type_def() === type_null::instance() && $other instanceof ast_keyword_expression) {
				$operand = $expr->left->type_def() === $this ? $left : $right;
				return '((' . $operand . ').kind() ' . ($expr->operator === binary_operator::identical ? '==' : '!=') . ' scpp::boxed_kind::null)';
			}
		}
		return $this->binary_call($expr, $this->binary_symbol($expr), $left, $right, (string)$this->flavor_mask($expr));
	}

	/** One canonical native binding per operand order. Integer peers widen losslessly. */
	public function binary_symbol(ast_binary_expression $expr): ?string
	{
		if ($this->python_equality($expr) || $expr->operator === binary_operator::identical
			|| $expr->operator === binary_operator::not_identical) return null;
		$operator = $expr->operator === binary_operator::not_equal ? binary_operator::equal : $expr->operator;
		$lhs = $expr->left->type_def();
		$rhs = $expr->right->type_def();
		return 'boxed_' . $operator->name . '_' . (self::integer_input($lhs) ? type_registry::integer() : $lhs)->name
			. '_' . (self::integer_input($rhs) ? type_registry::integer() : $rhs)->name;
	}

	/** The C entry negates a successful equality when bit 3 is set. */
	public function binary_flags(ast_binary_expression $expr): int /** uint8 */
	{
		return $this->flavor_mask($expr) | ($expr->operator === binary_operator::not_equal ? 8 : 0);
	}

	/** The C++ provider exposes fixed scalar results alongside the original whole-box signatures. */
	public function binary_call(ast_binary_expression $expr, string $symbol, string $left, string $right, string $flags): string
	{
		$direct = $expr->type_def() === type_registry::integer() || $expr->type_def() === type_string::instance();
		$call = 'scpp::' . $symbol . ($direct ? '_value' : '') . '(' . $left . ', ' . $right . ', ' . $flags . ')';
		return $expr->operator === binary_operator::not_equal ? '!' . $call : $call;
	}

	abstract protected function flavor_mask(ast_node $site): int /** uint8 */;

	public function prepare_compound(ast_assignment_statement $value, type_definition $right): void
	{
		if (!$this->supports_compound($value->operator) || !$this->operation_kinds($value->operator, $right, true, $value)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported compound operands or write-back type');
		}
		$conversion = $this->prepare_scalar_conversion($value->value, conversion_context::typed_destination);
		$value->settle_compound($this, value_conversion::identity, $conversion, value_conversion::identity);
	}

	public function compound_flags(ast_assignment_statement $site): int /** uint8 */
	{
		return $this->flavor_mask($site);
	}

	private function compound_call(binary_operator $operator, string $left, string $right, string $flags): string
	{
		return "scpp::boxed_{$operator->name}_{$this->name}_{$this->name}($left, $right, $flags)";
	}

	public function lower_prepared_compound(ast_assignment_statement $site, string $left, string $right): string
	{
		return $this->compound_call($site->operator, $left, $right, (string)$this->compound_flags($site));
	}

	/** The stored kind check precedes publication. The flavor travels as data to the same SDK operation. */
	public function compound_adapter(binary_operator $operator): cpp_inline_adapter
	{
		$body = 'auto result = ' . $this->compound_call($operator, 'left', 'right', 'flags') . '; '
			. 'if (result.kind() != left.kind()) throw std::runtime_error("boxed_scalar_kind"); return result;';
		return new cpp_inline_adapter('box_compound_' . $operator->name, [
			new cpp_adapter_parameter($this, 'left', cpp_adapter_mode::const_reference),
			new cpp_adapter_parameter($this, 'right', cpp_adapter_mode::const_reference),
			new cpp_adapter_parameter(type_registry::integer(), 'flags', cpp_adapter_mode::value),
		], $this, $body, false, headers: [...$this->cpp_headers(), ...$this->binary_headers($operator), 'stdexcept']);
	}

	public function lower_cpp_update(update_operator $operator, string $target, bool $postfix): string
	{
		return $target . ' = scpp::boxed_' . $operator->name . '_' . $this->name . '(' . $target . ')';
	}

	/** Only published scalar integers whose full domain fits the canonical payload can be boxed. */
	public static function integer_input(type_definition $source): bool
	{
		return $source->integer_fits_int64() && type_registry::is_numeric_scalar($source);
	}
}

/** Scalar calculation cases selected for a boxed expression or compound. */
final class inline_box_calculation_plan
{
	public function __construct(public private(set) binary_operator $operator, public private(set) bool $integer,
		public private(set) bool $floating, public private(set) bool $text)
	{
	}
}

/** A standalone slot carrying one of the Runtime 2 inline scalar kinds. */
abstract class inline_box_type_definition extends boxed_type_definition
{
	protected function container_output_label(): string
	{
		throw new \LogicException('Unpublished box container');
	}

	protected function bootstraps_null_write(): bool
	{
		return self::has_private_tables() && type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['null_write'] === 'bootstrap';
	}

	public function supports_cooperative_parameter(): bool
	{
		return self::has_private_packed_history();
	}

	public function supports_callback_component(passing_mode $mode): bool
	{
		return false;
	}

	/** A packed dynamic alias may change its container through a readonly binding. */
	public function mutates_referenced_value(): bool
	{
		return self::has_private_packed_history() && type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['copy'] === 'shared_container_identity';
	}

	public function supports_record_export(): bool
	{
		return self::has_private_packed_history();
	}

	/** Match the published structural list's scalar factories and the selected box domain. */
	public function exports_scalar(type_definition $element): bool
	{
		return self::direct_scalar($element) && $this->accepts_scalar($element);
	}

	protected function flavor_mask(ast_node $site): int /** uint8 */
	{
		return 0;
	}

	/** Materialized slots have complete range lifetime independent of payload kind. */
	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | (self::has_private_materialized() ? Value_Storage::MANAGED | Value_Storage::NATIVE : 0);
	}

	public function supports_generic_binding(): bool
	{
		return self::has_private_materialized();
	}

	/** Transfer an owned slot to its canonical null state when the provider supports it. */
	public function supports_value_move(): bool
	{
		$move = type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['move'];
		return $move === 'scalar' || ($move === 'packed' && self::has_private_packed_history());
	}

	public function supports_box_literals(): bool
	{
		return self::has_private_tables();
	}

	public function supports_box_carrier_input(type_definition $source, flavor $flavor): bool
	{
		$payload = Resolved_Value::implicit_nullable_payload($source);
		return $flavor === flavor::php && self::has_private_packed_history()
			&& $payload !== null && $this->accepts_scalar($payload);
	}

	public function structural_encoding(): ?encoding_shape
	{
		return self::has_private_packed_history() ? encoding_shape::leaf : null;
	}

	public function text_output(flavor $flavor): ?text_output_transport
	{
		return in_array($flavor->name, type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['echo'], true)
			? text_output_transport::tagged : null;
	}

	public function supports_box_interpolation(flavor $flavor): bool
	{
		return in_array($flavor->name, type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['interpolation'], true);
	}

	public function accepts_scalar(type_definition $source): bool
	{
		$kind = $source->scalar_kind();
		return self::integer_input($source) || ($kind !== null && $kind !== value_kind::integer
			&& ($this->possible_kinds() & $kind->value) !== 0);
	}

	protected function supports_scalar_crossing_from(boxed_type_definition $source): bool
	{
		return self::has_private_packed_history() && $source instanceof self && $source !== $this;
	}

	protected function accepts_result_extraction(type_definition $source, conversion_context $context): bool
	{
		$result = $source->result_protocol();
		return $result !== null && self::has_private_json_probe()
			&& (($context === conversion_context::explicit_cast && $result->has_error_alternative())
				|| ($result->success_payload() === $this && aggregate_result_type_definition::authored_boxed_sentinel($result->family, $this)));
	}

	/** Apply the packed-history extraction permissions before consulting the general matrix. */
	public function admits_extraction(type_definition $target, conversion_context $context): bool
	{
		if (self::has_private_packed_history()
			&& in_array($context, [conversion_context::typed_destination, conversion_context::assignment, conversion_context::explicit_cast], true)) {
			if (self::direct_scalar($target)) return true;
			if (self::integer_input($target)) return $context !== conversion_context::assignment;
		}
		return in_array($target->name, type_registry::INLINE_BOXED_SCALARS['extraction'][$context->name] ?? [], true);
	}

	public function possible_kinds(): int /** uint16 */
	{
		return type_registry::INLINE_BOXED_SCALARS['domain']
			| (self::has_private_materialized() ? value_kind::container->value : 0);
	}

	/** Check the key against the selected boxed table profile and source flavor. */
	public function prepare_key(ast_expression $key): void
	{
		if (!self::has_private_tables()) throw new diagnostic($key->source(), $key->byte_start(), 'Boxed indexing requires a container provider');
		if (self::has_cpp_js_tables($key->source()->flavor)) {
			parent::prepare_key($key);
			return;
		}
		$type = $key->type_def();
		if ($key->source()->flavor === flavor::php
			&& ($type->signed_word_scalar() || (self::has_private_string_keys() && $type->scalar_kind() === value_kind::string))) return;
		$accepted = self::has_private_string_keys() ? 'integer or string key' : 'integer key';
		throw new diagnostic($key->source(), $key->byte_start(), "Private boxed table indexing requires a PHP-flavor $accepted");
	}

	public function cardinality_result(collection_cardinality $operation): type_definition
	{
		return $operation === collection_cardinality::count ? type_int64::instance() : type_bool::instance();
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		throw new \LogicException('Inline scalar profile requires LLVM 2');
	}

	public function membership_error(type_definition $needle): ?string
	{
		return 'Boxed membership requires a container provider';
	}

	public function supports_instance_field(): bool
	{
		return self::has_private_materialized();
	}

	/** A record descriptor can acquire, relocate and retire this field under the v5 profile. */
	public function supports_composed_element_field(): bool
	{
		return self::has_private_materialized();
	}

	public function supports_static_property(): bool
	{
		return false;
	}

	public function null_static_syntax(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['null_static'];
	}

	public function supports_empty_object_literal(): bool
	{
		return self::has_private_packed_history() && type_registry::INLINE_BOXED_SCALARS['families'][$this->name]['empty_object'];
	}

	/** The packed PHP static declaration starts with one inert null box. */
	public function supports_default_static_property(): bool
	{
		return self::has_private_packed_history() && $this->null_static_syntax();
	}

	public function supports_update(update_operator $operator): bool
	{
		return self::has_private_packed_history() && (type_registry::integer()->supports_update($operator)
			|| type_float64::instance()->supports_update($operator));
	}

	public function unary_result(unary_operator $operator): ?type_definition
	{
		return self::has_private_packed_history() ? parent::unary_result($operator) : null;
	}

	public function binary_result(binary_operator $operator, type_definition $right): ?type_definition
	{
		return null;
	}

	/** Eager indexed write-back keeps the old tag and uses the ordinary scalar calculations. */
	public function prepare_compound(ast_assignment_statement $value, type_definition $right): void
	{
		if ($value instanceof ast_index_compound && self::has_private_materialized()) {
			$operator = $value->operator;
			$flavor = $value->source()->flavor;
			$possible = kind_support::expression($value->value);
			$numeric = value_kind::integer->value | value_kind::floating->value;
			$word = type_registry::integer();
			$text_type = type_string::instance();
			$integer = $operator !== null && ($possible & value_kind::integer->value)
				&& $word->calculation($operator, $word, $flavor, true) === $word;
			// The boxed provider does not publish floating remainder or power.
			$floating = ($possible & $numeric) !== 0 && in_array($operator, [binary_operator::add,
				binary_operator::subtract, binary_operator::multiply, binary_operator::divide], true);
			$text = $operator !== null && ($possible & value_kind::string->value)
				&& $text_type->calculation($operator, $text_type, $flavor, true) === $text_type;
			if ($integer || $floating || $text) {
				$value->settle_inline_box($this, new inline_box_calculation_plan($operator, $integer, $floating, $text),
					$this->prepare_scalar_conversion($value->value, conversion_context::typed_destination));
				return;
			}
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported compound operands or write-back type');
	}

	/** Prepare permitted boxed comparisons and arithmetic before falling back to ordinary scalar rules. */
	public function prepare_binary(ast_binary_expression $value): void
	{
		if (self::has_private_packed_history()) {
			if ($this->prepare_boxed_null_comparison($value)) return;
			$word = type_registry::integer();
			$peer = $value->left->type_def() === $this ? $value->right->type_def() : $value->left->type_def();
			$equal = $value->operator === binary_operator::equal || $value->operator === binary_operator::not_equal;
			$comparison = type_registry::INLINE_BOXED_SCALARS['comparisons'][$equal ? 'equal' : $value->operator->name] ?? null;
			if ($comparison !== null && ($peer === $this || (!$equal && $this->accepts_scalar($peer)))
				&& $value->source()->flavor !== flavor::python
				&& kind_support::pair(kind_support::expression($value->left), kind_support::expression($value->right),
					$comparison['rows']) !== kind_support::unsupported) {
				$value->settle_binary(type_bool::instance(), $this);
				return;
			}
			if ($this->prepare_boxed_arithmetic($value, $peer)) return;
			if ($this->boxed_result($value->operator) === $word && ($peer === $this || self::integer_input($peer))
				&& $word->calculation($value->operator, $word, $value->source()->flavor) === $word) {
				$value->settle_binary($word, $this, result_kinds: value_kind::integer->value);
				return;
			}
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Boxed operators are unavailable in the inline scalar profile');
	}

	/** Use the published result type and retain the possible payload kinds selected by the scalar table. */
	private function prepare_boxed_arithmetic(ast_binary_expression $value, type_definition $peer): bool
	{
		if ($peer !== $this && (!$this->accepts_scalar($peer)
			|| ($value->operator === binary_operator::power && $peer !== type_registry::integer()))) return false;
		$flavor = $value->source()->flavor->name;
		$left = kind_support::expression($value->left);
		$right = kind_support::expression($value->right);
		$possible = 0;
		foreach (type_registry::INLINE_BOXED_SCALARS['arithmetic'][$value->operator->name][$flavor] ?? [] as $kind => $rows) {
			if (kind_support::pair($left, $right, $rows) !== kind_support::unsupported) $possible |= $kind;
		}
		if (!$possible) return false;
		$value->settle_binary($this->boxed_result($value->operator), $this, result_kinds: $possible);
		return true;
	}

	public function box_cpp(ast_expression $syntax, string $value): string
	{
		throw new \LogicException('Inline scalar profile requires LLVM 2');
	}

	/** A packed scalar crosses unchanged only when its kind has a direct payload slot. */
	private static function direct_scalar(type_definition $type): bool
	{
		return match ($type->scalar_kind()) {
			value_kind::boolean, value_kind::floating, value_kind::string => true,
			value_kind::integer => $type->signed_word_scalar(),
			default => false,
		};
	}

	public static function has_private_tables(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['private_tables'] ?? false;
	}

	public static function has_private_string_keys(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['private_string_keys'] ?? false;
	}

	public static function has_private_owned_text(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['owned_text'] ?? false;
	}

	public static function has_private_materialized(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['private_materialized'] ?? false;
	}

	public static function has_private_packed_history(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['private_packed_history'] ?? false;
	}

	public static function has_cpp_js_tables(flavor $flavor): bool
	{
		return self::has_private_materialized() && in_array($flavor, [flavor::cpp, flavor::js], true);
	}

	/** The packed-history catalog also publishes PHP positional table literals. */
	public static function supports_positional_table(flavor $flavor): bool
	{
		return self::has_cpp_js_tables($flavor) || ($flavor === flavor::php && self::has_private_packed_history());
	}

	/** The packed-history catalog also admits JavaScript keyed literals. */
	public static function supports_keyed_table(flavor $flavor): bool
	{
		return ($flavor === flavor::php && self::has_private_materialized())
			|| ($flavor === flavor::js && self::has_private_packed_history());
	}

	public static function has_private_json_probe(): bool
	{
		return type_registry::INLINE_BOXED_SCALARS['private_json_probe'] ?? false;
	}
}
