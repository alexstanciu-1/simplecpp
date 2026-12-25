<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Emit a qualified call using the original C declarations. Source operands are already captured. */
trait Cpp_Native_Abi
{
	/** A view is consumed in the statement that projects it. @return array{string,string} */
	private function byte_span(string|scalar_place $input): array
	{
		if (is_string($input)) return [self::literal($input), 'INT64_C(' . strlen($input) . ')'];
		$value = $this->value($input);
		return ["($value).data()", "($value).size()"];
	}

	/** Compare only the common bytes. An equality test can reject differing lengths immediately. */
	private function literal_comparison(lowered_literal_comparison $step): string
	{
		$this->uses_string_library = true;
		$this->module_headers['cstring'] = "#include <cstring>\n";
		[$data, $length] = $this->byte_span($step->owner);
		[$literal, $n] = $this->byte_span($step->bytes);
		$args = $step->literal_left ? "$literal, $data" : "$data, $literal";
		$delta = $step->literal_left ? "$n - size" : "size - $n";
		$text = "    [[maybe_unused]] const int64_t $step->result = [&]() -> int64_t {\n        const int64_t size = $length;\n";
		if ($step->bytes === '') return $text . "        return $delta;\n    }();\n";
		if (!$step->ordered) return $text . "        return size != $n || std::memcmp($args, $n) != 0;\n    }();\n";
		return $text . "        const auto count = size < $n ? size : $n;\n"
			. "        const int order = count ? std::memcmp($args, count) : 0;\n"
			. "        return order ? order : $delta;\n    }();\n";
	}

	/** Adapt a synchronous closure or a retained table slot to the SDK renderer signature.
	 * @param list<string> $args
	 * @param list<string> $types */
	private function renderer_arguments(lowered_runtime_argument $arg, array &$args, array &$types): string
	{
		$this->module_headers['new'] = "#include <new>\n";
		$this->module_headers['cstring'] = "#include <cstring>\n";
		$types[] = 'const void*';
		$types[] = 'void (*)(void*, void*, const void*)';
		$body = '';
		if ($arg->row) {
			// Start a real application object. Move only the initialized compact headers
			// from the provider, so either side can unwind independently.
			$body .= "        {$arg->row->name} row{};\n        scpp_ir::buffer_header empty{};\n";
			foreach (array_keys($arg->row->fields) as $i => $field) {
				$member = self::field_name($field);
				$body .= "        auto* src$i = static_cast<unsigned char*>(raw) + $i * sizeof(empty);\n"
					. "        std::memcpy(static_cast<scpp_ir::buffer_header*>(&row.$member), src$i, sizeof(empty));\n"
					. "        std::memcpy(src$i, &empty, sizeof(empty));\n";
			}
		} else $body .= "        auto& row = *static_cast<scpp::mixed*>(raw);\n";
		$table = $arg->kind === 'render_entry';
		if ($table) {
			$body .= "        scpp_ir::control* selected;\n        std::memcpy(&selected, ctx, sizeof(selected));\n";
			$args[] = 'static_cast<const scpp_ir::buffer_header*>(&(' . $this->value($arg->captures[0]) . '))';
			$actuals = ['row', 'selected'];
		} else {
			$args[] = '&render';
			$actuals = ['row', ...array_map($this->value(...), $arg->captures)];
		}
		$body .= '        ::new (out) scpp::string(fn_' . $arg->value->name . '(' . implode(', ', $actuals) . "));\n";
		$signature = '+[](void* out, void* raw, const void* ctx)';
		$args[] = $table ? "$signature {\n$body    }"
			: "$signature { (*static_cast<const decltype(render)*>(ctx))(out, raw); }";
		return $table ? '' : "    auto render = [&](void* out, void* raw) {\n$body    };\n";
	}

	/** Publish an owned string only after the SDK procedure has completed. */
	private function output_slot_call(lowered_runtime_call $step): string
	{
		$symbol = $step->operation;
		$out = $this->value($step->result);
		$types = ['void*'];
		$setup = '';
		$args = [match ($step->result->type) {
			'sequence' => "static_cast<scpp_ir::buffer_header*>(&($out))",
			'string' => "storage_$out",
			default => "&($out)",
		}];
		foreach ($step->arguments as $argument)
		{
			if ($argument->kind === 'render' || $argument->kind === 'render_entry') {
				$setup = $this->renderer_arguments($argument, $args, $types);
				continue;
			}
			$value = $this->value($argument->value);
			$types[] = match ($argument->kind) {
				'int' => 'int64_t',
				'sequence_ref', 'error_out', 'payload_out', 'omitted_out' => 'void*',
				default => 'const void*',
			};
			$args[] = match ($argument->kind) {
				'int' => $value,
				'omitted', 'omitted_out' => 'nullptr',
				'sequence_layout' => '&' . self::buffer_layout($argument->value),
				'sequence_ref' => "static_cast<scpp_ir::buffer_header*>(&($value))",
				'error_out', 'payload_out' => "&($value)",
				'sequence' => "static_cast<const scpp_ir::buffer_header*>(&($value))",
				default => "&($value)",
			};
		}
		if (in_array('int64_t', $types, true)) {
			$this->module_headers['stdint.h'] = "#include <stdint.h>\n";
		}
		$this->module_headers[$symbol] = 'extern "C" void ' . $symbol . '(' . implode(', ', $types) . ");\n";
		if ($step->result->type !== 'string') {
			$invoke = "    $symbol(" . implode(', ', $args) . ");\n";
			return $setup === '' ? $invoke : "    {\n$setup$invoke    }\n";
		}
		return $this->string_slot_call($out, $symbol, $args, true);
	}

	/** Move the completed value out only on the normal edge. @param list<string> $args */
	private function string_slot_call(string $out, string $symbol, array $args, bool $declare): string
	{
		$this->uses_string_library = true;
		$target = $declare ? "scpp::string $out" : $out;
		return "    alignas(scpp::string) unsigned char storage_$out" . "[sizeof(scpp::string)];\n"
			. "    $symbol(" . implode(', ', $args) . ");\n"
			. "    auto* live_$out = static_cast<scpp::string*>(static_cast<void*>(storage_$out));\n"
			. "    $target = static_cast<scpp::string&&>(*live_$out);\n    live_$out->~string();\n";
	}

	/** Project current storage once. Inline headers are snapshots and must be published through their owner. */
	private function byte_header(scalar_place $place, bool $read): string
	{
		$this->uses_sequences = true;
		$base = $place->type === 'sequence' ? "&$place->name" : $place->name;
		if ($n = $place->inline_slots) {
			$this->uses_inline_buffers = true;
			$count = $place->wide_header ? 'uint64_t' : 'uint32_t';
			$layout = self::buffer_layout($place->buffer);
			return "        scpp_ir::inline_access<$count> owner($layout, $base, $n);\n        auto bytes = owner.view();\n";
		}
		$header = $place->wide_header ? 'wide_buffer_header' : 'buffer_header';
		if ($read) return "        const auto& bytes = *static_cast<const scpp_ir::{$header}*>(static_cast<const void*>($base));\n";
		return "        auto& bytes = *static_cast<scpp_ir::{$header}*>(const_cast<void*>(static_cast<const void*>($base)));\n";
	}

	/** Project only fresh bytes. Native writers can report a partial result. */
	private function writable_bytes(scalar_place $place, ?string $requested, int $failure = 1): string
	{
		$text = $this->byte_header($place, false);
		$text .= "        const uint64_t room = bytes.limit - bytes.live;\n";
		if ($requested === null) return $text . "        const auto limit = room;\n";
		return $text . "        const auto limit = static_cast<uint64_t>($requested);\n        if (limit > room) scpp_ir::buffer_failure($failure);\n";
	}

	/** An initialized slice cannot overlap the fresh suffix, even on self-append. */
	private function append_bytes(scalar_place $place, string $view): string
	{
		$text = "    {\n" . $this->writable_bytes($place, "$view.size()", 0)
			. "        if (limit) {\n            std::memcpy(bytes.data + bytes.live, $view.data(), limit);\n"
			. "            bytes.live += static_cast<decltype(bytes.live)>(limit);\n";
		if ($place->inline_slots) $text .= "            owner.publish(bytes);\n";
		return $text . "        }\n    }\n";
	}

	/** Materialize each native projection from one completed source operand. */
	private function native_abi(lowered_runtime_call $step): string
	{
		$plan = $step->abi;
		foreach ($plan['headers'] as $header) $this->module_headers[$header] = $this->header($header);
		$text = "    {\n";
		$values = [];
		foreach ($step->arguments as $i => $argument) {
			if ($argument->kind === 'static_bytes' || $argument->kind === 'string') {
				[$values["data:$i"], $length] = $this->byte_span($argument->value);
				$values["length:$i"] = "static_cast<size_t>($length)";
			} elseif ($argument->kind === 'float64_bits') {
				$word = $this->value($argument->value);
				$values[$i] = "__builtin_bit_cast(double, static_cast<int64_t>($word))";
			} else $values[$i] = $this->value($argument->value);
		}
		if ($output = $plan['output'] ?? null) {
			$i = $output['parameter'];
			$place = $step->arguments[$i]->value;
			$text .= $this->writable_bytes($place, $output['limit'] === 'available' ? null : $values[$output['limit']]);
			$values["output_data:$i"] = 'reinterpret_cast<char*>(bytes.live ? bytes.data + bytes.live : bytes.data)';
			$values["output_limit:$i"] = 'limit';
		}
		if ($record = $plan['record']) {
			$text .= "        ::{$record['name']} native_record{};\n";
			foreach ($plan['write'] as $field => $input) $text .= "        native_record.$field = {$values[$input]};\n";
		}
		$values['record'] = '&native_record';
		$values['null'] = 'nullptr';
		$args = [];
		foreach ($plan['args'] as [, $from]) $args[] = is_array($from) ? $from['constant'] : $values[$from];
		$text .= "        [[maybe_unused]] auto native_result = ::$step->operation(" . implode(', ', $args) . ");\n";
		if ($output) {
			$text .= "        if (native_result >= 0) {\n            if (static_cast<uint64_t>(native_result) > limit) scpp_ir::buffer_failure(1);\n"
				. "            bytes.live += native_result;\n";
			if ($place->inline_slots) $text .= "            owner.publish(bytes);\n";
			$text .= "        }\n";
		}
		$result = 'native_result';
		if ($field = $plan['read']) $result = "(native_result == 0 ? native_record.$field : -1)";
		if ($drop = $plan['release']) {
			$text .= "        const bool acquired = native_result != nullptr;\n        if (acquired) ::$drop(native_result);\n";
			$result = 'acquired';
		}
		if ($step->result) $text .= "        {$step->result->name} = static_cast<int64_t>($result);\n";
		return $text . "    }\n";
	}
}
