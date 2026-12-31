<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../cpp_support/restricted_union.php';

/** Mirror the lowered record ABI for a native C++ adapter. */
final class Llvm_Native_Record_Layout
{
	/**
	 * @param list<string> $names
	 * @param array<string,lowered_layout> $layouts
	 */
	public static function declarations(array $names, array $layouts): string
	{
		return implode('', self::rows($names, $layouts));
	}

	/** Publish one physical record type across the native adapters in a module.
	 * Sequence replacement checks descriptor identity, including the C++ element type.
	 * @param array<string,string> $headers
	 * @param list<string> $names
	 * @param array<string,lowered_layout> $layouts
	 */
	public static function publish(array &$headers, array $names, array $layouts): void
	{
		foreach (self::rows($names, $layouts) as $name => $row)
			$headers["stored:$name"] ??= "namespace scpp_stored_types {\n$row}\n";
	}

	/** Plain record vectors use the LLVM unit's layout constant, not a C++ template.
	 * @return array<string,string> Element name to external layout symbol.
	 */
	public static function decoder_elements(lowered_json_record_decode $decode): array
	{
		$symbols = [];
		foreach ($decode->schemas as $schema) {
			foreach ($schema->fields as $field) {
				$child = $field->record_element;
				if ($field->projection !== null || $child === null) continue;
				if (!$decode->schemas[$child]->layout->uses_native_sequence_policy()) $symbols[$child] = "elements_$child";
			}
		}
		return $symbols;
	}

	/** Return children before parents for deduplication across retained source units.
	 * @param list<string> $names
	 * @param array<string,lowered_layout> $layouts
	 * @return array<string,string>
	 */
	public static function rows(array $names, array $layouts): array
	{
		$rows = [];
		foreach ($names as $name) self::collect($name, $layouts, $rows);
		return $rows;
	}

	/**
	 * Define embedded member layouts before defining the containing record.
	 * @param array<string,lowered_layout> $layouts
	 * @param array<string,string> $rows
	 */
	private static function collect(string $name, array $layouts, array &$rows): void
	{
		if (isset($rows[$name])) return;
		$layout = $layouts[$name];
		foreach ($layout->fields as $field => $kind) {
			if ($owner = $layout->buffer_slot($field)) $kind = compact_buffer::child($owner);
			if (isset($layouts[$kind])) self::collect($kind, $layouts, $rows);
		}
		if ($layout->union_words !== 0) {
			$rows[$name] = Cpp_Restricted_Union::declaration($layout, static fn(string $kind): string => self::member_type($kind, $layouts));
			return;
		}
		$text = "struct $name {\n";
		foreach ($layout->fields as $field => $kind) {
			$member = lowered_stored_value::NATIVE_MEMBERS[$kind] ?? null;
			if ($owner = $layout->buffer_slot($field)) {
				require_once __DIR__ . '/../emit_cpp/unit.php';
				$type = Scalar_Cpp::owner_type($owner, $layout->sparse_field($field));
			} else $type = self::member_type($kind, $layouts);
			$member_name = self::field_name($field);
			$text .= "    $type $member_name;\n";
			// LLVM reserves four aligned words for a vector field. Padding is never a copied member.
			if ($kind === 'string') {
				$text .= "    static_assert(sizeof($type) == " . lowered_slot_layout::TEXT_STRIDE . " && alignof($type) == " . lowered_slot_layout::TEXT_ALIGNMENT . ");\n";
			} elseif ($member !== null) {
				$text .= "    static_assert(sizeof($type) == 24 && alignof($type) == 8);\n";
			}
			if ($kind !== 'string' && ($member[1] ?? 3) === 4) $text .= "    uint64_t : 64;\n";
		}
		$rows[$name] = $text . "};\n";
	}

	/** Use identical projections in the record declaration and its synchronous visitors. */
	public static function field_name(string $field): string
	{
		if ($field === lowered_layout::BASE) return 'base';
		return str_starts_with($field, lowered_layout::COMPLETE) ? substr($field, 1) : 'f_' . $field;
	}

	/** Spell each lowered member as the native type used by the adapter. @param array<string,lowered_layout> $layouts */
	private static function member_type(string $kind, array $layouts): string
	{
		if (isset(type_registry::OPTIONAL_COLLECTION_HEADERS[$kind]) || isset(type_registry::BOXED_STORAGE[$kind])) return 'scpp::' . $kind;
		return lowered_stored_value::NATIVE_MEMBERS[$kind][0] ?? match ($kind) {
			'i8', 'bool' => 'int8_t', 'u8' => 'uint8_t', 'i16' => 'int16_t', 'u16' => 'uint16_t',
			'i32' => 'int32_t', 'u32' => 'uint32_t', 'i64' => 'int64_t', 'u64' => 'uint64_t', 'f64' => 'double',
			'weak', 'shared' => 'scpp::application_control*', 'sequence' => 'scpp_ir::sequence',
			'exception', 'nullable_string', 'hash_string_int64', 'hash_string_string' => 'scpp::' . $kind,
			'hash_int64' => 'scpp::hash_int64_int64', 'hash_string' => 'scpp::hash_int64_string', 'hash_byte' => 'scpp::hash_uint8_int64',
			'hash_record' => 'scpp_ir::record_hash', 'hash_record_string' => 'scpp_ir::string_record_hash',
			default => $layouts[$kind]->name,
		};
	}
}
