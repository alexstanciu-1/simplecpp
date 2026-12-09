<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../cpp_support/selector_decoder.php';
require_once __DIR__ . '/../cpp_support/record_fields.php';

/** Native visitor adapter. Only target-generated field accessors know model storage offsets. */
final class Selector_Handle_Header
{
	/** Generate the native selector header from the published field projections. */
	public static function emit(Lowered_Selector $selection): string
	{
		$support = file_get_contents(__DIR__ . '/../cpp_support/selector_reflection.hpp') . file_get_contents(__DIR__ . '/selector_batch.hpp') . file_get_contents(__DIR__ . '/selector_json.hpp');
		$header = "#pragma once\n$support\n#include <cstdint>\n#include <stdexcept>\n#include <scpp/owner_access.hpp>\nnamespace scpp_ir::selectors::catalog_$selection->catalog {\nstruct model;\n";
		$borrow = 'scpp_select_' . $selection->catalog . '_borrow';
		$types = array_column($selection->projections(), 'type');
		if (array_intersect(['vector', 'vector_string'], $types)) $header = "#include <scpp/vectors.hpp>\n" . $header;
		if (in_array('nullable_string', $types, true)) $header = "#include <scpp/carriers.hpp>\n" . $header;
		$header .= "extern \"C\" const void* $borrow(scpp::application_control*);\n"
			. "inline const model* borrow(scpp::application_control* owner) { return static_cast<const model*>($borrow(owner)); }\n";
		foreach ($selection->projections() as $field) {
			$type = match ($field->type) {
				'i64' => 'std::int64_t', 'u64' => 'std::uint64_t', default => 'const void*'
			};
			$header .= "extern \"C\" $type $field->symbol(const void*);\n";
			if ($field->sequence_element !== null) $header .= "extern \"C\" std::int64_t {$field->symbol}_size(const void*);\nextern \"C\" const void* {$field->symbol}_at(const void*, std::int64_t);\n";
		}
		foreach ($selection->projections() as $field) {
			$labels = array_map(Cpp_String_Literals::bytes(...), [$field->model, $field->name, $field->declared_type, in_array($field->type, ['sequence', 'vector', 'vector_string'], true) ? $field->selected_type : '']);
			$args = implode(', ', $labels) . ', false, ' . ($field->optional ? 'true' : 'false') . ", $field->slot";
			$header .= "inline constexpr ::App::selected::property property_$field->symbol{{$args}};\n";
		}
		$model = Cpp_String_Literals::bytes($selection->model);
		$header .= "inline void visit(const model* root, ::App::selected::visitor& visitor) {\n    if (!root) throw std::invalid_argument(\"empty selector handle\");\n";
		$header .= "    visitor.begin_object({}, $model, root);\n" . self::fields($selection->fields, 'root', '    ');
		return $header . "    visitor.end_object();\n}\n"
			. "#if __has_include(<scpp/json/encode_fields.hpp>)\ninline auto encode_selected(const model* root) {\n"
			. "    return scpp::json::encode_fields(root, [](const void* input, scpp::Encoder& out) {\n"
			. "        ::App::selected::detail::JsonConsumer consumer(out); visit(static_cast<const model*>(input), consumer);\n    });\n}\n#endif\n"
			. self::decoder($selection)
			. "inline void bind_rows(const model* root, scpp::int64 id, ::App::selected::row_batch& batch, ::App::selected::identity_reader identity = {}) {\n"
			. "    ::App::selected::detail::append_rows(batch, id, identity, [&](auto& out) { visit(root, out); });\n}\n}\n";
	}

	/** The projected result owns its selected fields independently of the borrowed native model. */
	private static function decoder(Lowered_Selector $selection): string
	{
		$shapes = $definitions = [];
		$root = self::projection($selection, $selection->model, $selection->fields, $shapes, $definitions);
		return "#if __has_include(<scpp/json/decode_record.hpp>)\nnamespace internal {\n" . implode("\n", $definitions) . "\n}\n"
			. "inline auto decode_selected(const scpp::string& text) {\n"
			. "    return ::App::selected::detail::decode_projection<internal::projection_$root, internal::read_$root>(text);\n}\n#endif\n";
	}

	/**
	 * Intern a projection shape and emit its nested decoder definitions.
	 * @param lowered_selector_field[] $fields
	 * @param array<string,int> $shapes
	 * @param string[] $definitions
	 */
	private static function projection(Lowered_Selector $selection, string $model, array $fields, array &$shapes, array &$definitions): int
	{
		$leaves = [];
		foreach ($fields as $field) {
			if ($field->boolean || $field->type === 'ir_nullable_bool_t') $leaves[$field->name] = ['bool', 'd.read_boolean()', $field->nullable_scalar, false];
			elseif ($field->type === 'ir_nullable_float64' || $field->type === 'f64') $leaves[$field->name] = ['double', 'd.read_floating()', $field->nullable_scalar, false];
			elseif ($field->type === 'ir_nullable_int64') $leaves[$field->name] = ['::scpp::int64', 'd.read_integer()', true, false];
			elseif (in_array($field->type, ['string', 'nullable_string', 'vector_string'], true)) $leaves[$field->name] = ['::scpp::string', 'd.read_string()', $field->type === 'nullable_string', $field->type === 'vector_string'];
			elseif ($field->integer_width !== null) {
				$type = "std::{$field->integer_width}_t";
				$reader = str_starts_with($field->integer_width, 'u') ? 'read_unsigned' : 'read_integer';
				$leaves[$field->name] = [$type, "::App::selected::detail::projection_integer<$type>(d,d.$reader())", $field->nullable_scalar, false];
			}
			elseif ($field->type === 'i64' || $field->type === 'vector') $leaves[$field->name] = ['::scpp::int64', 'd.read_integer()', false, $field->type === 'vector'];
			else {
				$id = self::projection($selection, $field->selected_type, $field->children, $shapes, $definitions);
				$leaves[$field->name] = ["projection_$id", "read_$id(d)", $field->optional, $field->sequence_element !== null];
			}
		}
		$key = serialize([$model, $leaves]);
		if (isset($shapes[$key])) return $shapes[$key];
		$id = count($definitions);
		$definitions[] = Selector_Decoder::shape($id, $selection->input_fields[$model], $leaves);
		return $shapes[$key] = $id;
	}

	/**
	 * Emit visitor actions for the selected fields of the current native object.
	 * @param lowered_selector_field[] $fields
	 */
	private static function fields(array $fields, string $object, string $indent): string
	{
		$text = '';
		// The initializer reads its parent, whose name must stay visible.
		$child = $object === 'child' ? 'nested' : 'child';
		foreach ($fields as $field) {
			$read = "$field->symbol($object)";
			$at = "{&property_$field->symbol, -1}";
			$model = Cpp_String_Literals::bytes($field->selected_type);
			if ($field->nullable_scalar) {
				$pointer = $field->integer_width === null ? '::scpp::int64' : "std::{$field->integer_width}_t";
				$value = match ($field->type) {
					'ir_nullable_bool_t' => 'bool(*p)',
					'ir_nullable_float64' => '__builtin_bit_cast(double, *p)',
					'ir_nullable_int64' => '*p',
					default => str_starts_with($field->integer_width, 'u') ? 'static_cast<std::uint64_t>(*p)' : 'static_cast<std::int64_t>(*p)',
				};
				$text .= "{$indent}if (auto* p = static_cast<const $pointer*>($read)) visitor.scalar($at, $value); else visitor.absent($at);\n";
			} elseif ($field->boolean) $text .= "$indent" . "visitor.scalar($at, bool($read));\n";
			elseif ($field->integer_width !== null && str_starts_with($field->integer_width, 'u')) $text .= "{$indent}visitor.scalar($at, static_cast<std::uint64_t>($read));\n";
			elseif ($field->type === 'f64') $text .= "{$indent}visitor.scalar($at, *static_cast<const double*>($read));\n";
			elseif ($field->type === 'nullable_string') $text .= "{$indent}if (auto* p = static_cast<const ::scpp::nullable_string*>($read); p->has_value()) visitor.scalar($at, p->checked_ref()); else visitor.absent($at);\n";
			elseif ($field->type === 'string') $text .= "{$indent}visitor.scalar($at, *static_cast<const ::scpp::string*>($read));\n";
			elseif ($field->sequence_element !== null) {
				$index = "{&property_$field->symbol, i}";
				$text .= "$indent{\n$indent    const void* values = $read;\n$indent    const auto size = {$field->symbol}_size(values); visitor.begin_sequence($at, size);\n"
					. "$indent    for (::scpp::int64 i = 0; i < size; ++i) {\n$indent        const void* $child = {$field->symbol}_at(values, i);\n";
				if ($field->optional) $text .= "$indent        if (!$child) { visitor.absent($index); continue; }\n";
				$text .= "$indent        visitor.begin_object($index, $model, $child);\n" . self::fields($field->children, $child, $indent . '        ')
					. "$indent        visitor.end_object();\n$indent    }\n$indent    visitor.end_sequence();\n$indent}\n";
			} elseif ($field->type === 'vector' || $field->type === 'vector_string') {
				$vector = $field->type === 'vector' ? 'vector_int64' : 'vector_string';
				$text .= "$indent{\n$indent    const auto& values = *static_cast<const ::scpp::{$vector}*>($read);\n"
					. "$indent    const auto size = values.size(); visitor.begin_sequence($at, size);\n"
					. "$indent    for (::scpp::int64 i = 0; i < size; ++i) visitor.scalar({&property_$field->symbol, i}, values.at(i));\n"
					. "$indent    visitor.end_sequence();\n$indent}\n";
			}
			elseif ($field->type === 'i64') $text .= "$indent" . "visitor.scalar($at, $read);\n";
			else {
				$text .= "$indent{\n$indent    const void* $child = $read;\n";
				if ($field->optional) $text .= "$indent    if (!$child) visitor.absent($at); else {\n";
				$text .= "$indent    visitor.begin_object($at, $model, $child);\n";
				$text .= self::fields($field->children, $child, $indent . '    ');
				$text .= "$indent    visitor.end_object();\n";
				if ($field->optional) $text .= "$indent    }\n";
				$text .= "$indent}\n";
			}
		}
		return $text;
	}
}
