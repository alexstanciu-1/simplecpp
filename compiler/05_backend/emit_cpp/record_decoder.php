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
			if ($field->reader === null) {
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
}
