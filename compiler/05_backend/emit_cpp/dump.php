<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Generate synchronous Encoder visits over the lowered layouts, including recursive owner paths. */
trait Cpp_Dumps
{
	/** Declare record visitors once per unit, then render the observation in operand order. */
	private function structural_dump(lowered_dump $dump): string
	{
		$this->declare_dump_visitors($dump);
		$value = $this->value($dump->value);
		$type = $dump->shape->storage === 'bool' ? 'bool' : self::result_type($dump->shape->storage);
		if ($dump->shape->storage === 'f64' && !$dump->value instanceof scalar_place) $value = "__builtin_bit_cast(double, static_cast<int64_t>($value))";
		return $this->dump_call($dump->shape, $type, $value);
	}

	/** The LLVM adapter receives scalar bits or borrows the lowered slot for this visit. @param array<string,lowered_layout> $layouts */
	public function finish_dump_adapter(lowered_dump $dump, array $layouts, string $symbol): string
	{
		$this->declare_dump_visitors($dump);
		$storage = $dump->shape->storage;
		$type = self::result_type($storage);
		$borrow = $dump->value instanceof scalar_place;
		$input = $borrow ? "$type const* input" : 'int64_t input';
		$value = $borrow ? '*input' : match ($storage) {
			'f64' => '__builtin_bit_cast(double, input)',
			'i64' => 'input',
			default => "static_cast<$type>(input)",
		};
		$call = $this->dump_call($dump->shape, $type, $value);
		$names = array_keys($dump->records);
		if (isset($layouts[$storage])) $names[] = $storage;
		$records = Llvm_Native_Record_Layout::declarations($names, $layouts);
		$native = __DIR__ . '/../native/';
		return implode('', $this->module_headers)
			. ($this->uses_errors ? file_get_contents($native . 'errors.hpp') : '')
			. ($this->uses_repeat ? "#include <scpp/string/type.hpp>\n" : '')
			. ($this->uses_carriers ? "#include <scpp/carriers.hpp>\n" : '')
			. ($this->uses_pack ? "#include <scpp/vectors.hpp>\n" : '')
			. ($this->box_types ? "#include <scpp/boxed.hpp>\n" : '')
			. ($this->uses_owners ? file_get_contents($native . 'owner_support.hpp') : '')
			. ($this->uses_sequences ? file_get_contents($native . 'sequence.hpp') : '')
			. ($this->uses_sequences && Generic_Policy::compact_buffers() ? file_get_contents($native . 'compact_buffer.hpp') : '')
			. ($this->uses_hashes ? "#include <scpp/hashes.hpp>\n" : '')
			. ($this->uses_application_hashes ? file_get_contents($native . 'application_hash.hpp') : '')
			. "namespace {$symbol}_abi {\n" . $records . implode('', $this->declarations) . implode('', $this->dump_visitors)
			. "extern \"C\" void $symbol($input) {\n$call}\n}\n";
	}

	/** Publish one visitor for each reachable record, including shared recursive records. */
	private function declare_dump_visitors(lowered_dump $dump): void
	{
		$this->module_headers['scpp/encoder.hpp'] = "#include <scpp/encoder.hpp>\n";
		foreach ($dump->records as $name => $record) {
			$this->declarations["dump:$name"] = "inline void dump_$name(const void*, scpp::Encoder&);\n";
		}
		foreach ($dump->records as $name => $record) {
			if (isset($this->dump_visitors[$name])) continue;
			$label = self::literal($record->name);
			$count = count($record->fields);
			$body = "    out.record($label, $count);\n";
			foreach ($record->fields as $field => $shape) {
				$body .= '    out.field(' . self::literal($field) . '); ' . $this->dump_visit($shape, Native_Structural_Export::access($record, $name, $field, $this->projected_field(...))) . "\n";
			}
			$type = self::result_type($name);
			$this->dump_visitors[$name] = "inline void dump_$name(const void* raw, scpp::Encoder& out) {\n"
				. "    [[maybe_unused]] const auto& item = *static_cast<const $type*>(raw);\n$body    out.end_object();\n}\n";
		}
	}

	/** Give both native callers the same encoder traversal over a borrowed operand. */
	private function dump_call(lowered_structural_shape $shape, string $type, string $value): string
	{
		$body = $this->dump_visit($shape, 'item');
		return "    scpp::dump_value($value, +[]([[maybe_unused]] $type const& item, scpp::Encoder& out) { $body });\n";
	}

	/** Produce one visit with a type-correct input. Only the diagnostic encoder invokes it. */
	private function dump_visit(lowered_structural_shape $shape, string $input, int $depth = 0): string
	{
		if ($shape->projection !== null) {
			$this->uses_sequences = true;
			if ($shape->keys === null) $input .= '.' . self::field_name($shape->projection);
		}
		if ($shape->storage === 'string' || $shape->text_key) $this->uses_repeat = true;
		if (in_array($shape->storage, ['mixed', 'dynamic'], true)) $this->box_types[$shape->storage] = true;
		if ($shape->storage === 'shared') $this->uses_owners = true;
		if (in_array($shape->storage, ['vector', 'vector_string'], true)) $this->uses_pack = true;
		if ($shape->storage === 'sequence') $this->uses_sequences = true;
		return match ($shape->shape) {
			encoding_shape::null_value => 'out.write_null();',
			encoding_shape::signed_integer => "out.write(static_cast<scpp::int64>($input));",
			encoding_shape::unsigned_integer => "out.write_unsigned($input);",
			encoding_shape::leaf => $shape->storage === 'bool' ? "out.write(static_cast<scpp::bool_t>($input));" : "out.write($input);",
			encoding_shape::owner => "out.owned($input ? scpp_ir::require($input) : nullptr, dump_{$shape->record});",
			encoding_shape::record => "dump_{$shape->record}(&$input, out);",
			encoding_shape::optional => $this->dump_optional($shape, $input, $depth),
			encoding_shape::sequence => $this->dump_sequence($shape, $input, $depth),
			encoding_shape::mapping => $this->dump_mapping($shape, $input, $depth),
			encoding_shape::result => $this->dump_result($shape, $input, $depth),
		};
	}

	/** Visit only the active Result branch while borrowing its stored value. */
	private function dump_result(lowered_structural_shape $shape, string $input, int $depth): string
	{
		$this->uses_errors = true;
		$inline = str_starts_with($shape->storage, Lowered_Declarations::RESULT_RECORD_PREFIX);
		$present = $inline ? "$input.f_present" : "$input.has_value()";
		$payload = $inline ? "$input.f_payload" : "$input.checked_ref()";
		$error = $inline ? "$input.f_error" : "$input.error()";
		return "out.record(\"result\", 1); if ($present) { out.field(\"success\"); "
			. $this->dump_visit($shape->element, $payload, $depth + 1)
			. " } else { out.field(\"failure\"); const auto& error = $error; "
			. 'out.record(scpp_ir::exception_source_name(error), 3); '
			. 'out.field("message"); out.write(error.get_message()); '
			. 'out.field("file"); out.write(error.get_file()); '
			. 'out.field("line"); out.write(error.get_line()); out.end_object(); } out.end_object();';
	}

	/** Visit only a present carrier. Lowered scalar carriers expose presence and word payload separately. */
	private function dump_optional(lowered_structural_shape $shape, string $input, int $depth): string
	{
		$this->uses_carriers = true;
		$inline = str_starts_with($shape->storage, 'ir_');
		$present = $inline ? "$input.f_present" : "$input.has_value()";
		$value = $inline ? "$input.f_payload" : "$input.value()";
		if ($inline && $shape->element->storage === 'bool') $value = "static_cast<bool>($value)";
		if ($inline && $shape->element->storage === 'f64') $value = "__builtin_bit_cast(double, $value)";
		return "if ($present) { " . $this->dump_visit($shape->element, $value, $depth + 1) . " } else out.write_null();";
	}

	/** Traverse exactly the currently live ordered elements. */
	private function dump_sequence(lowered_structural_shape $shape, string $input, int $depth): string
	{
		$values = "values_$depth";
		$index = "i_$depth";
		$value = $shape->storage === 'sequence'
			? "scpp_ir::sequence_slot<{$shape->element->storage}>($values, $index)" : "$values.at($index)";
		return "{ const auto& $values = $input; out.sequence($values.size()); for (int64_t $index = 0; $index < static_cast<int64_t>($values.size()); ++$index) { "
			. $this->dump_visit($shape->element, $value, $depth + 1) . ' } out.end_array(); }';
	}

	/** Iterate keys and copied scalar or trivial-record values in table order. */
	private function dump_mapping(lowered_structural_shape $shape, string $input, int $depth): string
	{
		if ($shape->keys !== null) {
			$keys = $input . '.' . self::field_name($shape->keys);
			$values = $input . '.' . self::field_name($shape->projection);
			$index = "i_$depth";
			$key = "key_$depth";
			$label = $shape->text_key ? "out.field({{$key}.data(), static_cast<size_t>({$key}.size())});" : "out.integer_key($key);";
			return "{ out.mapping($values.size()); for (uint64_t $index = 0; $index < $values.size(); ++$index) { "
				. "const auto& $key = $keys.at($index); $label "
				. $this->dump_visit($shape->element, "$values.at($index)", $depth + 1) . ' } out.end_object(); }';
		}
		$this->uses_hashes = true;
		$record = in_array($shape->storage, ['hash_record', 'hash_record_string'], true);
		if ($record) $this->uses_application_hashes = true;
		$values = "values_$depth";
		$key = "key_$depth";
		$entry = "entry_$depth";
		$key_type = $shape->text_key ? 'scpp::string' : 'scpp::int64';
		$entry_type = self::result_type($shape->element->storage);
		$next = $record ? "advance(position, limit, &$key, &$entry)" : "iteration_next(position, limit, $key, $entry)";
		$label = $shape->text_key ? "out.field({{$key}.data(), static_cast<size_t>({$key}.size())});" : "out.integer_key($key);";
		return "{ const auto& $values = $input; out.mapping($values.size()); int64_t position = 0; const auto limit = $values.iteration_limit(); "
			. "$key_type $key{}; $entry_type $entry{}; while ($values.$next) { $label "
			. $this->dump_visit($shape->element, $entry, $depth + 1) . ' } out.end_object(); }';
	}
}
