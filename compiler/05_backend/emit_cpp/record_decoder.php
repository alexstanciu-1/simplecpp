<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../cpp_support/record_fields.php';

/** Render an ordered structural read into native staging storage and publish only completed records. */
trait Scalar_Cpp_Record_Decoder
{
	/** @var array<string,bool> Structural readers emitted in this translation unit. */
	private array $decoded_records = [];
	/** @var array<string,bool> Source JSON entry points emitted in this translation unit. */
	private array $json_record_bridges = [];

	/** Emit staging, validation and cleanup for the requested native decoder.
	 * @param array<string,string> $external_elements
	 */
	public function record_decoder(lowered_record_decoder $schema, ?string $authored_cleanup = null, array $external_elements = []): void
	{
		$this->layouts += $schema->layouts;
		$this->module_headers['decoded_record'] ??= file_get_contents(__DIR__ . '/../native/decoded_record.hpp');
		$name = $schema->layout->name;
		if (isset($this->decoded_records[$name])) return;
		$this->decoded_records[$name] = true;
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
			if ($field->projection !== null) {
				$items = $slot . '.' . self::field_name($field->projection);
				if ($child = $field->owner_record) {
					$read = "auto child = decode_$child(d, factories); scpp_ir::json_owner_input owner; "
						. "owner.owner = scpp_ir::construct_json_owner(factories, \"$child\", &child.value); $items.append(owner.owner);";
				} else {
					$element = $field->record_element === null ? "d.{$field->reader}()" : "decode_{$field->record_element}(d, factories).take()";
					$read = "$items.append($element);";
				}
				$locals[] = $default_locals[] = "$type $slot{};";
				$cases[] = "    case $index: {$mark}d.begin_array(); while (d.next_element()) { $read } break;";
				$members[] = $defaults[] = "std::move($slot)";
				$cleanup[] = 'value.' . self::field_name($field->name) . ' = {};';
			} elseif ($field->owner_record !== null) {
				$child = $field->owner_record;
				$locals[] = "scpp_ir::json_owner_input $slot;";
				$null = $field->nullable_owner ? 'if (d.take_null()) break; ' : '';
				$cases[] = "    case $index: { $mark{$null}auto child = decode_$child(d, factories); "
					. "$slot.owner = scpp_ir::construct_json_owner(factories, \"$child\", &child.value); break; }";
				$members[] = "$slot.take()";
				$defaults[] = 'nullptr';
				$cleanup[] = 'scpp_ir::release_json_owner(value.' . self::field_name($field->name) . ');';
			} elseif ($field->record_element !== null) {
				$child = $field->record_element;
				$descriptor = $external_elements[$child] ?? "scpp::detail::vector_element_layout<$child>";
				$init = "scpp_ir::sequence {$slot}{{$descriptor}};";
				$locals[] = $default_locals[] = $init;
				$cases[] = "    case $index: { {$mark}d.begin_array(); while (d.next_element()) { auto element = decode_$child(d, factories); $slot.append_copy(&element.value); } break; }";
				$members[] = $defaults[] = "std::move($slot)";
			} elseif ($field->reader === null) {
				$child = $field->storage;
				$locals[] = "std::optional<decoded_$child> $slot;";
				$cases[] = "    case $index: $mark$slot.emplace(decode_$child(d, factories)); break;";
				if (!$field->required) $finish[] = "if (!$slot) $slot.emplace(default_$child());";
				$members[] = "{$slot}->take()";
				$default_locals[] = "auto $slot = default_$child();";
				$defaults[] = "$slot.take()";
				$cleanup[] = "drop_decoded_$child(value." . self::field_name($field->name) . ');';
			} else {
				$locals[] = "$type $slot{};";
				$read = "d.{$field->reader}()";
				$cases[] = match (true) {
					$field->bulk_reader !== null => "    case $index: {$mark}d.{$field->bulk_reader}($slot); break;",
					$field->sequence => "    case $index: {$mark}d.begin_array(); while (d.next_element()) $slot.append($read); break;",
					default => "    case $index: $mark$slot = $read; break;",
				};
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
		if ($schema->authored_drop) array_unshift($cleanup, $authored_cleanup ?? "cleanup_$name::drop(&value);");
		$default_body = implode("\n    ", $default_locals);
		$body = implode("\n    ", [...$locals, ...Record_Field_Loop::emit($lookup, $cases), ...$checks, ...$finish]);
		$this->definitions .= "inline void drop_decoded_$name([[maybe_unused]] $name& value) noexcept {\n    "
			. implode("\n    ", $cleanup) . "\n}\n"
			. "using decoded_$name = scpp_ir::decoded_record<$name, drop_decoded_$name>;\n"
			. ($checks ? '' : "inline decoded_$name default_$name() {\n    $default_body\n"
				. "    return decoded_$name($name{" . implode(', ', $defaults) . "});\n}\n")
			. "inline decoded_$name decode_$name(scpp::Decoder& d, [[maybe_unused]] scpp_ir::json_owner_factories factories = {}) {\n    $body\n"
			. "    return decoded_$name($name{" . implode(', ', $members) . "});\n}\n";
	}

	/** Publish full-record JSON entry points over the same nominal storage as the structural decoder. */
	public function nominal_json_codec(lowered_record_decoder $schema): void
	{
		$this->module_headers['nominal_json'] = "#include <expected>\n" . $this->header('scpp/json/encode_fields.hpp') . $this->header('scpp/json/decode_record.hpp');
		$name = $schema->layout->name;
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
			. "        write_json_$name(out, *static_cast<const $name*>(input));\n    });\n}\n";
		$this->nominal_json_reader($schema);
	}

	/** A complete document is required before the source bridge can publish success. */
	private function nominal_json_reader(lowered_record_decoder $schema): void
	{
		$this->module_headers['nominal_json_read'] ??= "#include <expected>\n" . $this->header('scpp/json/decode_record.hpp');
		$name = $schema->layout->name;
		$reader = $schema->borrows_input() ? 'read_leaf_record' : 'read_record';
		$this->definitions .= "inline std::expected<decoded_$name, scpp::exception> decode_json_$name(const scpp::string& text, scpp_ir::json_owner_factories factories = {}) {\n"
			. "    struct decode_state { std::optional<decoded_$name> record; scpp_ir::json_owner_factories factories; };\n"
			. "    decode_state state{{}, factories};\n"
			. "    auto error = scpp::json::$reader(text, &state, [](void* output, scpp::Decoder& fields) {\n"
			. "        auto& state = *static_cast<decode_state*>(output);\n"
			. "        state.record.emplace(decode_$name(fields, state.factories));\n    });\n"
			. "    if (error.has_error()) return std::unexpected(std::move(error));\n"
			. "    return std::move(*state.record);\n}\n";
	}

	/** Emit each nested reader before its users and publish the selected Result state. */
	public function json_record_bridge(lowered_json_record_decode $decode, bool $llvm = false): void
	{
		$name = $decode->record;
		if (isset($this->json_record_bridges[$decode->symbol()])) return;
		$this->json_record_bridges[$decode->symbol()] = true;
		$parameters = $bindings = [];
		foreach ($decode->factories as $child => $factory) {
			$parameter = 'factory_' . count($parameters);
			$parameters[] = "scpp_ir::json_owner_factory $parameter";
			$bindings[] = "{\"$child\", $parameter}";
			if (isset($this->decoded_records[$child])) continue;
			$this->definitions .= "inline void drop_decoded_$child($child&) noexcept;\n"
				. "using decoded_$child = scpp_ir::decoded_record<$child, drop_decoded_$child>;\n"
				. "inline decoded_$child decode_$child(scpp::Decoder&, scpp_ir::json_owner_factories);\n";
		}
		$external = $llvm ? Llvm_Native_Record_Layout::decoder_elements($decode) : [];
		foreach ($external as $symbol) $this->definitions .= "extern \"C\" const scpp_ir::sequence_layout $symbol;\n";
		$pending = $decode->schemas;
		while ($pending) {
			$previous_count = count($pending);
			foreach ($pending as $schema_name => $schema) {
				foreach ($schema->fields as $field) {
					if ($field->reader === null && $field->owner_record === null
						&& !isset($this->decoded_records[$field->record_element ?? $field->storage])) continue 2;
				}
				$drop = $decode->drops[$schema_name] ?? null;
				if ($drop !== null && !$llvm) $this->destructor($drop);
				$cleanup = $drop === null ? null : ($llvm ? $this->llvm_json_drop($drop)
					: "cleanup_$schema_name::drop(" . ($drop->needs_receiver() ? '&value' : '') . ");");
				$this->record_decoder($schema, $cleanup, $external);
				unset($pending[$schema_name]);
			}
			if (count($pending) === $previous_count) throw new \LogicException('Unresolved embedded structural decoder');
		}
		if (!$decode->cursor) $this->nominal_json_reader($decode->schemas[$name]);
		$linkage = $llvm ? 'extern "C"' : 'inline';
		$signature = $parameters ? ', ' . implode(', ', $parameters) : '';
		$context = $bindings ? '    const scpp_ir::json_owner_binding factories[] = {' . implode(', ', $bindings) . "};\n" : '';
		if ($decode->cursor) {
			$reader = type_json_pull_reader::instance();
			$this->module_headers['json_cursor'] = $this->header($reader->cpp_headers()[0]);
			$owners = $bindings ? 'factories' : '{}';
			$this->definitions .= "$linkage void {$decode->symbol()}(const {$reader->cpp_type()}* reader, $name* out, int64_t* present, scpp::exception*$signature) {\n"
				. $context . "    struct request { $name* out; scpp_ir::json_owner_factories owners; } state{out, $owners};\n"
				. "    reader->with_decoder(&state, [](void* p, scpp::Decoder& d) {\n"
				. "        auto& work = *static_cast<request*>(p);\n"
				. "        *work.out = decode_$name(d, work.owners).take();\n    });\n    *present = 1;\n}\n";
			return;
		}
		$this->definitions .= "$linkage void {$decode->symbol()}(const scpp::string* text, $name* out, int64_t* present, scpp::exception* error$signature) {\n"
			. $context . "    auto decoded = decode_json_$name(*text" . ($bindings ? ', factories' : '') . ");\n"
			. "    if (!decoded) { *error = std::move(decoded.error()); return; }\n"
			. "    *out = decoded->take();\n    *present = 1;\n}\n";
	}

	/** Reuse the authored destructor symbol published by the LLVM unit. */
	private function llvm_json_drop(lowered_destructor $drop): string
	{
		$body = '';
		$this->module_headers['decoder_cleanup'] ??= $this->header('scpp/output.hpp');
		if ($drop->callable !== null) {
			$name = 'fn_' . $drop->callable->name;
			$this->definitions .= "extern \"C\" void $name(void*);\n";
			$body .= "$name(&value); ";
		}
		foreach ($drop->outputs as $out) {
			$this->requirements->need($out instanceof lowered_drop_field ? 'integer-output' : 'text-output', 'C++ decoder cleanup');
			$body .= $out instanceof lowered_drop_field ? 'scpp::echo_int(value.' . self::field_name($out->field) . '); '
				: 'scpp::echo_bytes(' . self::literal($out) . ', ' . strlen($out) . '); ';
		}
		return $body;
	}

	/** Assemble the LLVM adapter using LLVM's companion C++ record layouts.
	 * @param array<string,string> $headers
	 */
	public function finish_json_adapter(lowered_json_record_decode $decode, array &$headers): string
	{
		$this->json_record_bridge($decode, llvm: true);
		$symbol = $decode->symbol();
		$headers += $this->module_headers;
		Llvm_Native_Record_Layout::publish($headers, array_keys($decode->schemas), $this->layouts);
		return "namespace {$symbol}_abi {\nusing namespace scpp_stored_types;\n" . $this->definitions . "}\n";
	}
}
