<?php

declare(strict_types=1);
namespace scpp\compiler;

/** C++ scalar type and decoder expression for one selected field. */
final class cpp_decoder_leaf
{
	public private(set) string $cpp_type;
	public private(set) string $read_expression;

	public function __construct(string $cpp_type, string $read_expression)
	{
		$this->cpp_type = $cpp_type;
		$this->read_expression = $read_expression;
	}
}

/** Emit one owned JSON projection type and reader per interned selection subtree. */
final class Selector_Decoder
{
	/** Share projected readers between catalog entries with the same subtree.
	 * @param array<int,selector_plan_entry> $entries
	 * @param array<string,selector_model> $models
	 * @param array<string,int> $roots
	 */
	public static function emit(array $entries /** array<int,selector_plan_entry> */, array $models /** array<string,selector_model> */, array $roots /** array<string,int> */): string
	{
		$lines = [];
		foreach ($entries as $id => $entry) {
			$model = $models[$entry->model_name];
			$selected = $entry->members;
			$schema = $leaves = [];
			foreach (selector_fields_in_order($model->type) as $name => $field) {
				if ($field->is_private || $field->is_protected) continue;
				$schema[$name] = $field->required_data_input();
				if (!isset($selected[$name])) continue;
				$node = $model->fields[$name];
				$type = $node->type;
				$optional = $type instanceof carrier_type_definition || ($node->shared_handle && !$node->shared_handle->required);
				$child = $selected[$name];
				$leaf = $child >= 0 ? new cpp_decoder_leaf("projection_$child", "read_$child(d)")
					: self::leaf($type instanceof carrier_type_definition ? $type->payload_type : $type);
				$leaves[$name] = [$leaf->cpp_type, $leaf->read_expression, $optional, $node->storage_type instanceof native_sequence_reader_type];
			}
			$lines[] = self::shape($id, $schema, $leaves);
		}
		$lines[] = 'template<selection S> struct projection;';
		foreach (array_unique($roots) as $alias => $id) {
			$lines[] = "template<> struct projection<selection::use_$alias> { using type = projection_$id; static constexpr auto read = read_$id; };";
		}
		return implode("\n", $lines);
	}

	/**
	 * Emit a layout-independent projection reader from the model's public keys and selected wire types.
	 * @param array<string,bool> $schema
	 * @param array<string,array{string,string,bool,bool}> $leaves
	 */
	public static function shape(int $id, array $schema, array $leaves): string
	{
		$fields = $lookup = $cases = $finish = [];
		foreach ($schema as $name => $required) {
			$slot = count($lookup);
			$spelling = Cpp_String_Literals::bytes($name);
			$lookup[] = "    if (key == $spelling) return $slot;";
			if (!isset($leaves[$name])) {
				$cases[] = "    case $slot: d.skip_value(); break;";
				continue;
			}
			[$cpp, $read, $optional, $sequence] = $leaves[$name];
			if ($optional) {
				$cpp = "std::optional<$cpp>";
				$read = "(d.take_null() ? $cpp{} : $cpp{std::in_place,$read})";
			}
			$member = Cpp_Identifier::source($name);
			if ($sequence) {
				$cpp = "std::vector<$cpp>";
				$store = "d.begin_array(); auto& values = result.$member.emplace(); while (d.next_element()) values.emplace_back($read);";
			} else $store = "result.$member.emplace($read);";
			$fields[] = "    std::optional<$cpp> $member;";
			$cases[] = "    case $slot: { $store break; }";
			if ($required) $finish[] = "if (!result.$member) d.reject(\"missing required field: $name\");";
		}
		$text = "struct projection_$id {\n" . implode("\n", $fields) . "\n};";
		return $text . "\ninline projection_$id read_$id(::scpp::json::projection_decoder& d) {\n    projection_$id result;\n    "
			. implode("\n    ", [...Record_Field_Loop::emit($lookup,$cases), ...$finish, 'return result;']) . "\n}";
	}

	/** Project numeric values in the declared integer width and reject narrowing overflow. */
	private static function leaf(type_definition $type): cpp_decoder_leaf
	{
		$shape = $type->structural_encoding();
		if ($shape === encoding_shape::signed_integer || $shape === encoding_shape::unsigned_integer) {
			$reader = $shape === encoding_shape::signed_integer ? 'read_integer' : 'read_unsigned';
			$cpp = $type->cpp_type();
			return new cpp_decoder_leaf($cpp,"detail::projection_integer<$cpp>(d,d.$reader())");
		}
		if ($shape === encoding_shape::null_value) return new cpp_decoder_leaf('std::nullptr_t', 'detail::read_null(d)');
		return match ($type->scalar_kind()?->name) {
			'boolean', 'bool_t', 'bool' => new cpp_decoder_leaf('bool', 'd.read_boolean()'),
			'float64', 'float', 'floating' => new cpp_decoder_leaf('double','d.read_floating()'),
			'integer', 'int64', 'int' => new cpp_decoder_leaf('::scpp::int64','d.read_integer()'),
			'string' => new cpp_decoder_leaf('::scpp::string','d.read_string()'),
			default => throw new \LogicException('Unclassified projected JSON leaf ' . $type->name),
		};
	}
}
