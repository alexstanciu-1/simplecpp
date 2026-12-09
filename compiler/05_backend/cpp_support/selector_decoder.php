<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit one owned JSON projection type and reader per interned selection subtree. */
final class Selector_Decoder
{
	/** Share projected readers between catalog entries with the same subtree.
	 * @param array<int,array{string,array<string,int>}> $entries
	 * @param array<string,array{type:record_type_definition,fields:array}> $models
	 * @param array<string,int> $roots
	 */
	public static function emit(array $entries, array $models, array $roots): string
	{
		$lines = [];
		foreach ($entries as $id => [$model,$selected]) {
			$schema = $leaves = [];
			foreach (selector_fields_in_order($models[$model]['type']) as $name => $field) {
				if ($field->is_private || $field->is_protected) continue;
				$schema[$name] = $field->required_data_input();
				if (!isset($selected[$name])) continue;
				$node = $models[$model]['fields'][$name];
				$type = $node['type'];
				$optional = $type instanceof carrier_type_definition || ($node['handle'] && !$node['handle']->required);
				$child = $selected[$name];
				[$cpp, $read] = $child >= 0 ? ["projection_$child", "read_$child(d)"]
					: self::leaf($type instanceof carrier_type_definition ? $type->payload_type : $type);
				$leaves[$name] = [$cpp, $read, $optional, $node['storage'] instanceof native_sequence_type];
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

	/** Project numeric values in the declared integer width and reject narrowing overflow.
	 * @return array{string,string} Native type and reader expression.
	 */
	private static function leaf(type_definition $type): array
	{
		$shape = $type->structural_encoding();
		if ($shape === encoding_shape::signed_integer || $shape === encoding_shape::unsigned_integer) {
			$reader = $shape === encoding_shape::signed_integer ? 'read_integer' : 'read_unsigned';
			$cpp = $type->cpp_type();
			return [$cpp,"detail::projection_integer<$cpp>(d,d.$reader())"];
		}
		if ($shape === encoding_shape::null_value) return ['std::nullptr_t', 'detail::read_null(d)'];
		return match ($type->scalar_kind()?->name) {
			'boolean', 'bool_t', 'bool' => ['bool', 'd.read_boolean()'],
			'float64', 'float', 'floating' => ['double','d.read_floating()'],
			'integer', 'int64', 'int' => ['::scpp::int64','d.read_integer()'],
			'string' => ['::scpp::string','d.read_string()'],
			default => throw new \LogicException('Unclassified projected JSON leaf ' . $type->name),
		};
	}
}
