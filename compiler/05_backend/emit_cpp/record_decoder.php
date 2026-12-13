<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../cpp_support/record_fields.php';

/** Render an ordered structural read into native staging storage and publish only completed records. */
trait Scalar_Cpp_Record_Decoder
{
	/** Emit staging, validation and cleanup for the requested native decoder. */
	public function record_decoder(lowered_record_decoder $schema): void
	{
		$this->layouts += $schema->layouts;
		$this->module_headers['decoded_record'] ??= file_get_contents(__DIR__ . '/../native/decoded_record.hpp');
		$name = $schema->layout->name;
		$lookup = $cases = $locals = $checks = $finish = $members = $defaults = $default_locals = $cleanup = [];
		foreach ($schema->fields as $index => $field) {
			$key = Cpp_String_Literals::bytes($field->name);
			$lookup[] = "    if (key == $key) return $index;";
			$slot = "input_$index";
			$type = self::result_type($field->storage);
			$default = match (true) {
				is_string($field->default) => "scpp::string{" . self::literal($field->default) . ', ' . strlen($field->default) . '}',
				is_bool($field->default) => $field->default ? 'true' : 'false',
				is_int($field->default) => self::operand($field->default),
				default => "$type{}",
			};
			$present = "present_$index";
			$observe = $field->required || $field->default !== null;
			if ($observe) $locals[] = "bool $present = false;";
			$mark = $observe ? "$present = true; " : '';
			if ($field->record_element !== null) {
				$child = $field->record_element;
				$init = "scpp_ir::sequence $slot{scpp::detail::vector_element_layout<$child>};";
				$locals[] = $default_locals[] = $init;
				$cases[] = "    case $index: { {$mark}d.begin_array(); while (d.next_element()) { auto element = decode_$child(d); $slot.append_copy(&element.value); } break; }";
				$members[] = $defaults[] = "std::move($slot)";
			} elseif ($field->reader === null) {
				$child = $field->storage;
				$locals[] = "std::optional<decoded_$child> $slot;";
				$cases[] = "    case $index: $mark$slot.emplace(decode_$child(d)); break;";
				if (!$field->required) $finish[] = "if (!$slot) $slot.emplace(default_$child());";
				$members[] = "{$slot}->take()";
				$default_locals[] = "auto $slot = default_$child();";
				$defaults[] = "$slot.take()";
				$cleanup[] = "drop_decoded_$child(value." . self::field_name($field->name) . ');';
			} else {
				$locals[] = "$type $slot{};";
				$read = "d.{$field->reader}()";
				$cases[] = $field->sequence
					? "    case $index: {$mark}d.begin_array(); while (d.next_element()) $slot.append($read); break;"
					: "    case $index: $mark$slot = $read; break;";
				$members[] = "std::move($slot)";
				if ($field->sequence || $field->storage === 'string') {
					$cleanup[] = 'value.' . self::field_name($field->name) . ' = {};';
				}
				if ($field->default !== null) $finish[] = "if (!$present) $slot = $default;";
				$default_locals[] = "$type $slot = $default;";
				$defaults[] = "std::move($slot)";
			}
			if ($field->required) {
				$diagnostic = Cpp_String_Literals::bytes('missing required field: ' . $field->name);
				$checks[] = "if (!$present) d.reject($diagnostic);";
			}
		}
		$cleanup = array_reverse($cleanup);
		if ($schema->authored_drop) array_unshift($cleanup, "cleanup_$name::drop(&value);");
		$default_body = implode("\n    ", $default_locals);
		$body = implode("\n    ", [...$locals, ...Record_Field_Loop::emit($lookup, $cases), ...$checks, ...$finish]);
		$this->definitions .= "void drop_decoded_$name([[maybe_unused]] $name& value) noexcept {\n    "
			. implode("\n    ", $cleanup) . "\n}\n"
			. "using decoded_$name = scpp_ir::decoded_record<$name, drop_decoded_$name>;\n"
			. ($checks ? '' : "decoded_$name default_$name() {\n    $default_body\n"
				. "    return decoded_$name($name{" . implode(', ', $defaults) . "});\n}\n")
			. "decoded_$name decode_$name(scpp::Decoder& d) {\n    $body\n"
			. "    return decoded_$name($name{" . implode(', ', $members) . "});\n}\n";
	}

	/** Publish full-record JSON entry points over the same nominal storage as the structural decoder. */
	public function nominal_json_codec(lowered_record_decoder $schema): void
	{
		$this->module_headers['nominal_json'] = "#include <expected>\n#include <scpp/json/encode_fields.hpp>\n#include <scpp/json/decode_record.hpp>\n";
		$name = $schema->layout->name;
		$reader = $schema->authored_drop ? 'read_record' : 'read_leaf_record';
		if (!$schema->authored_drop) {
			foreach ($schema->fields as $field) {
				if ($field->reader !== null) continue;
				$reader = 'read_record';
				break;
			}
		}
		$body = "    out.begin_object();\n";
		foreach ($schema->fields as $field) {
			$member = 'value.' . self::field_name($field->name);
			$body .= '    out.field(' . Cpp_String_Literals::bytes($field->name) . ");\n";
			if ($field->sequence) {
				$body .= "    out.sequence($member.size());\n    for (scpp::int64 i = 0, size = $member.size(); i < size; ++i) {\n";
				$child = $field->record_element;
				$body .= $child === null ? "        out.write($member.at(i));\n"
					: "        write_json_$child(out, scpp_ir::sequence_slot<$child>($member, i));\n";
				$body .= "    }\n    out.end_array();\n";
			} elseif ($field->reader === null) {
				$body .= "    write_json_{$field->storage}(out, $member);\n";
			} else {
				$value = $field->reader === 'read_boolean' ? "static_cast<bool>($member)" : $member;
				$body .= "    out.write($value);\n";
			}
		}
		$this->definitions .= "inline void write_json_$name(scpp::Encoder& out, [[maybe_unused]] const $name& value) {\n$body    out.end_object();\n}\n"
			. "inline auto encode_json_$name(const $name& value) {\n"
			. "    return scpp::json::encode_fields(&value, [](const void* input, scpp::Encoder& out) {\n"
			. "        write_json_$name(out, *static_cast<const $name*>(input));\n    });\n}\n"
			. "inline std::expected<decoded_$name, scpp::exception> decode_json_$name(const scpp::string& text) {\n"
			. "    std::optional<decoded_$name> record;\n"
			. "    auto error = scpp::json::$reader(text, &record, [](void* output, scpp::Decoder& fields) {\n"
			. "        static_cast<std::optional<decoded_$name>*>(output)->emplace(decode_$name(fields));\n    });\n"
			. "    if (error.has_error()) return std::unexpected(std::move(error));\n"
			. "    return std::move(*record);\n}\n";
	}
}
