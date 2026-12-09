<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stack frame with an explicit continuation and an initialized prefix of locals. */
trait Cpp_Generators
{
	private bool $uses_cursors = false;
	private bool $uses_vector_cursor = false;
	private bool $uses_box_cursor = false;
	private bool $uses_hash_cursor = false;

	/** The state transfers as one unit. The moved-from cursor has no continuation or owned captures. */
	private static function cursor_frame(): string
	{
		return <<<'CPP'
struct cursor_state {
    int64_t resume = -1, live{};
    void* capture{};
    int64_t scalar{};
    void* iteration_owner{};
    void* vector{};
    int64_t position{}, limit{};
    int64_t* words{};
    void* strings{};
    scpp_ir::control** owners{};
};
struct cursor_frame : cursor_state {
    using close_fn = void (*)(cursor_frame&) noexcept;
    close_fn close{};
    cursor_frame() = default;
    cursor_frame(cursor_frame&& other) noexcept : cursor_state(other), close(other.close) {
        static_cast<cursor_state&>(other) = {};
        other.close = nullptr;
    }
    void open(close_fn cleanup, void* captured, int64_t word = 0) noexcept {
        reset();
        resume = 0;
        scalar = word;
        capture = captured;
        close = cleanup;
    }
    void reset() noexcept {
        if (close) { close(*this); close = nullptr; }
        static_cast<cursor_state&>(*this) = {};
    }
    ~cursor_frame() { reset(); }
};

CPP;
	}

	/** Publish cursor entry points shared by callers and the generator definition. */
	private function cursor_contract(lowered_cursor_contract $contract): void
	{
		$this->uses_cursors = $this->uses_owners = true;
		if ($contract->capture_type === 'string' || $contract->value_type === 'string') $this->uses_repeat = true;
		if (in_array($contract->capture_type, ['mixed', 'dynamic'], true)) $this->uses_box_cursor = true;
		if ($contract->capture_type === 'hash') $this->uses_hash_cursor = true;
		if ($contract->capture_type === 'vector') $this->uses_vector_cursor = true;
		$this->declarations['cursor_close_' . $contract->name] = "void cursor_close_{$contract->name}(cursor_frame&) noexcept;\n";
	}

	/** Render a suspended scalar operand and append any required intermediate instructions. */
	private function cursor_word(int|generator_word $value, string &$text, int &$serial): string
	{
		if ($value instanceof generator_checked_byte) {
			$this->uses_byte_conversion = true;
			return 'scpp::checked_int64_to_uint8(' . $this->cursor_word($value->operand, $text, $serial) . ')';
		}
		if ($value instanceof generator_vector_read) {
			$values = 'static_cast<scpp_ir::generator_vector*>(frame.capture)->values';
			return $value->index === null ? "$values.size()" : "$values.at(" . $this->cursor_word($value->index, $text, $serial) . ')';
		}
		if ($value instanceof generator_word_slot && $value->parameter) return "static_cast<int64_t*>(frame.capture)[$value->index]";
		if ($value instanceof generator_word_slot) return $value->index === null ? 'frame.scalar' : "frame.words[$value->index]";
		if (is_int($value)) return $value === PHP_INT_MIN ? 'INT64_MIN' : "INT64_C($value)";
		if ($value instanceof generator_box_integer) {
			$result = 'converted' . ++$serial;
			$source = $value->temporary ? 'frame.vector' : 'frame.capture';
			$op = $value->assignment ? 'assignment' : 'explicit_cast';
			$text .= "            const int64_t $result = scpp::boxed_{$value->kind}_{$op}_int64(static_cast<scpp_ir::generator_{$value->kind}*>($source)->current);\n";
			return $result;
		}
		if ($value instanceof generator_word_call) {
			$fn = $value->signature;
			$this->declarations[$fn->name] = self::signature($fn) . ";\n";
			$args = [];
			foreach ($value->arguments as $position => $arg) $args[$position] = $this->cursor_word($arg, $text, $serial);
			ksort($args);
			$result = 'call' . ++$serial;
			$text .= "            const int64_t $result = fn_$fn->name(" . implode(', ', $args) . ");\n";
			return $result;
		}
		$op = match ($value->op) {
			scalar_opcode::add => '+', scalar_opcode::subtract => '-', scalar_opcode::multiply => '*'
		};
		return '(' . $this->cursor_word($value->left, $text, $serial) . " $op " . $this->cursor_word($value->right, $text, $serial) . ')';
	}

	private static function cursor_text(generator_string_value $value): string
	{
		if ($value->slot !== null) return "static_cast<scpp::string*>(frame.strings)[{$value->slot->index}]";
		return $value->bytes === null ? '*static_cast<scpp::string*>(frame.capture)' : 'scpp::string{' . self::literal($value->bytes) . ', ' . strlen($value->bytes) . '}';
	}

	/** Release the live frame slot selected by a generator cleanup edge. */
	private static function cursor_drop(lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot $drop): string
	{
		if ($drop instanceof generator_collection_temporary) {
			$type = $drop->factory->output === 'vector' ? 'scpp::vector_int64' : ($drop->factory->output === 'hash_string' ? 'scpp_ir::generator_hash' : 'scpp_ir::generator_' . $drop->factory->output);
			return "delete static_cast<$type*>(frame.vector); frame.vector = nullptr;";
		}
		if ($drop instanceof generator_iteration_pin) return 'scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.iteration_owner)); frame.iteration_owner = nullptr;';
		if ($drop instanceof generator_owner_slot) return "scpp_ir::drop_shared(scpp_ir::take(frame.owners[$drop->index]));";
		if ($drop instanceof generator_text_slot) return "static_cast<scpp::string*>(frame.strings)[$drop->index] = scpp::string{};";
		return "{$drop->record}::drop();";
	}

	/** Emit the producer resume dispatch and its idempotent close operation. */
	public function generator(lowered_generator $generator): void
	{
		$this->cursor_contract($generator->contract);
		$this->layouts += $generator->layouts;
		$name = $generator->contract->name;
		$text = "void cursor_close_$name(cursor_frame& frame) noexcept {\n    frame.resume = -1;\n";
		foreach (array_reverse($generator->locals, true) as $index => $drop) {
			if ($drop instanceof lowered_destructor) $this->destructor($drop);
			$release_local = self::cursor_drop($drop);
			$parent = $generator->parents[$index];
			$text .= "    if (frame.live == " . ($index + 1) . ") { $release_local frame.live = $parent; }\n";
		}
		$release = $generator->contract->capture_type === 'vector' ? 'delete static_cast<scpp_ir::generator_vector*>(frame.capture)' : 'scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.capture))';
		if (in_array($generator->contract->capture_type, ['hash', 'mixed', 'dynamic'], true)) $release = "delete static_cast<scpp_ir::generator_{$generator->contract->capture_type}*>(frame.capture)";
		if ($generator->contract->capture_type === 'string') $release = 'delete static_cast<scpp::string*>(frame.capture)';
		if (in_array($generator->contract->capture_type, ['shared', 'record', 'vector', 'hash', 'mixed', 'dynamic', 'string'], true)) $text .= "    $release;\n    frame.capture = nullptr;\n";
		if ($generator->text_count()) {
			$this->uses_repeat = true;
			$text .= "    delete[] static_cast<scpp::string*>(frame.strings); frame.strings = nullptr;\n";
		}
		if ($generator->owner_count()) $text .= "    delete[] frame.owners; frame.owners = nullptr;\n";
		if (count($generator->contract->capture_types) > 1) $text .= "    delete[] static_cast<int64_t*>(frame.capture); frame.capture = nullptr;\n";
		if ($generator->word_count()) $text .= "    delete[] frame.words; frame.words = nullptr;\n";
		$text .= "}\n";
		$collection = in_array($generator->contract->capture_type, ['hash', 'mixed', 'dynamic'], true) ? $generator->contract->capture_type : 'vector';
		$vector = "static_cast<scpp_ir::generator_$collection*>(frame.capture)";
		$key = match ($generator->contract->key_type) {
			'string' => ', scpp::string& key', 'i64' => ', int64_t& key', default => ''
		};
		$output = match ($generator->contract->value_type) {
			'string' => 'scpp::string', 'shared', 'weak' => 'scpp_ir::control*', 'u8' => 'uint8_t', default => 'int64_t'
		};
		$text .= "int64_t fn_Q_cursor_next_$name(cursor_frame& frame, $output& value$key) {\n    try {\n        for (;;) switch (frame.resume) {\n";
		$active = $serial = 0;
		$current = in_array($generator->contract->capture_type, ['shared', 'record'], true) ? 'frame.scalar' : "{$vector}->current";
		foreach ($generator->states as $i => $state) {
			$text .= "        case $i: {\n";
			if ($i === 0 && $generator->word_count()) $text .= '            if (!frame.words) frame.words = new int64_t[' . $generator->word_count() . "];\n";
			if ($i === 0 && $generator->owner_count()) $text .= '            if (!frame.owners) frame.owners = new scpp_ir::control*[' . $generator->owner_count() . "]{};\n";
			if ($i === 0 && $generator->text_count()) $text .= '            if (!frame.strings) frame.strings = new scpp::string[' . $generator->text_count() . "];\n";
			foreach ($state as $step) {
				if ($step instanceof generator_jump) {
					foreach ($step->drops as $drop) $text .= '            ' . self::cursor_drop($drop) . "\n";
					$text .= "            frame.live = {$step->target->live}; frame.resume = {$step->target->state}; continue;\n";
				} elseif ($step instanceof generator_test) {
					$op = match ($step->predicate) {
						'eq' => '==', 'ne' => '!=', 'slt' => '<', 'sle' => '<=', 'sgt' => '>', 'sge' => '>='
					};
					$left = $this->cursor_word($step->left, $text, $serial);
					$right = $this->cursor_word($step->right, $text, $serial);
					$text .= "            frame.resume = $left $op $right"
						. " ? {$step->yes->state} : {$step->no->state}; continue;\n";
				} elseif ($step === generator_exit::complete) $text .= "            cursor_close_$name(frame); return 0;\n";
				elseif ($step instanceof generator_text_write) {
					$text .= "            static_cast<scpp::string*>(frame.strings)[{$step->target->index}] = " . self::cursor_text($step->value) . ";\n";
					if ($step->activate !== null) {
						++$active;
						$text .= "            frame.live = $step->activate;\n";
					}
				} elseif ($step instanceof generator_capture_replace) {
					$fn = $step->factory;
					$this->declarations[$fn->name] = self::signature($fn) . ";\n";
					$text .= "            {$vector}->values = fn_$fn->name();\n";
				} elseif ($step instanceof generator_iteration_write) {
					$text .= '            ' . $this->cursor_word($step->slot, $text, $serial) . " = $current;\n";
				} elseif ($step instanceof generator_word_write) {
					$value = $this->cursor_word($step->value, $text, $serial);
					$text .= '            ' . $this->cursor_word($step->slot, $text, $serial) . ' = ' . $value . ";\n";
				} elseif ($step instanceof generator_weak_value) {
					$source = $step->source;
					if ($source instanceof scalar_signature) {
						$this->declarations[$source->name] = self::signature($source) . ";\n";
						$text .= "            auto* temporary = fn_$source->name();\n";
						$owner = 'temporary';
					} else $owner = $source->slot === null ? 'static_cast<scpp_ir::control*>(frame.capture)' : "frame.owners[{$source->slot->index}]";
					$text .= "            scpp_ir::replace(value, scpp_ir::retain_weak($owner), scpp_ir::drop_weak);\n";
					if ($source instanceof scalar_signature) $text .= "            scpp_ir::drop_shared(temporary);\n";
					$text .= "            frame.resume = " . ($i + 1) . "; return 1;\n";
				} elseif ($step instanceof generator_owner_write && $step->source instanceof scalar_signature) {
					$factory = $step->source;
					$this->declarations[$factory->name] = self::signature($factory) . ";\n";
					++$active;
					$text .= "            frame.owners[{$step->target->index}] = fn_$factory->name();\n            frame.live = $step->live;\n";
				} elseif ($step instanceof generator_owner_value || $step instanceof generator_owner_write) {
					$source = $step instanceof generator_owner_write ? $step->source : $step;
					$owner = $source->slot === null ? 'static_cast<scpp_ir::control*>(frame.capture)' : "frame.owners[{$source->slot->index}]";
					if ($source->require) $text .= "            scpp_ir::require($owner);\n";
					if ($step instanceof generator_owner_write) {
						++$active;
						$text .= "            frame.owners[{$step->target->index}] = scpp_ir::retain_shared($owner);\n            frame.live = $step->live;\n";
					} else $text .= "            scpp_ir::replace(value, scpp_ir::retain_shared($owner), scpp_ir::drop_shared);\n            frame.resume = " . ($i+1) . ";\n            return 1;\n";
				} elseif ($step instanceof lowered_output) {
					$this->uses_output = true;
					$text .= '            scpp::echo_bytes(' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . ");\n";
				} elseif ($step instanceof lowered_destructor) $text .= "            frame.live = " . ++$active . ";\n";
				elseif ($step instanceof generator_key) {
					if (is_string($step->value)) $this->uses_repeat = true;
					if ($step->value instanceof generator_box_key) {
						$source = $step->value->temporary ? 'frame.vector' : 'frame.capture';
						$key_value = "scpp::boxed_mixed_explicit_cast_string(static_cast<scpp_ir::generator_{$step->value->kind}*>($source)->key)";
					} else $key_value = is_string($step->value) ? 'scpp::string{' . self::literal($step->value) . ', ' . strlen($step->value) . '}' : match ($step->value) {
						generator_vector_step::yield_current => $current, generator_vector_step::temporary_hash_key => 'static_cast<scpp_ir::generator_hash*>(frame.vector)->key', generator_vector_step::current_key => $collection === 'hash' ? "{$vector}->key" : 'frame.position', default => $this->cursor_word($step->value, $text, $serial)
					};
					if ($step->format_integer) {
						$this->uses_string_library = true;
						$key_value = "scpp::str::format_int64($key_value)";
					}
					$text .= "            key = $key_value;\n";
				}
				elseif ($step instanceof generator_record_temporary) {
					++$active;
					$fn = $step->factory;
					$this->declarations[$fn->name] = self::signature($fn) . ";\n";
					$text .= "            frame.iteration_owner = scpp_ir::own_record<$fn->output>(fn_$fn->name()); frame.live = $step->live;\n";
				} elseif ($step instanceof generator_collection_temporary) {
					++$active;
					$this->uses_pack = true;
					$fn = $step->factory;
					$this->declarations[$fn->name] = self::signature($fn) . ";\n";
					if (in_array($fn->output, ['mixed', 'dynamic'], true)) {
						$this->uses_box_cursor = true;
						$text .= "            frame.vector = new scpp_ir::generator_{$fn->output}(fn_$fn->name()); frame.live = $step->live;\n            static_cast<scpp_ir::generator_{$fn->output}*>(frame.vector)->start();\n";
					} elseif ($fn->output === 'hash_string') {
						$this->uses_hash_cursor = true;
						$text .= "            frame.vector = new scpp_ir::generator_hash(fn_$fn->name()); frame.live = $step->live;\n            static_cast<scpp_ir::generator_hash*>(frame.vector)->start();\n";
					} else $text .= "            frame.vector = new scpp::vector_int64(fn_$fn->name()); frame.live = $step->live;\n"
						. "            frame.position = 0; frame.limit = static_cast<scpp::vector_int64*>(frame.vector)->iteration_limit();\n";
				} elseif ($step instanceof generator_field_loop) {
					++$active;
					$this->uses_pack = true;
					$field = $this->projected_field($step->layout->name, $step->field);
					$text .= "            frame.vector = &static_cast<{$step->layout->name}*>(scpp_ir::require(static_cast<scpp_ir::control*>(frame.capture)))->$field;\n"
						. "            frame.iteration_owner = scpp_ir::retain_shared(static_cast<scpp_ir::control*>(frame.capture)); frame.live = $step->live;\n"
						. "            frame.position = 0; frame.limit = static_cast<scpp::vector_int64*>(frame.vector)->iteration_limit();\n";
				} elseif ($step instanceof generator_field_end) {
					$text .= '            ' . self::cursor_drop($step->loop) . " frame.live = {$step->loop->parent};\n";
				} elseif ($step === generator_scalar_step::clear_owner) {
					$text .= "            scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.capture)); frame.capture = nullptr;\n";
				} elseif ($step instanceof generator_advance && $step->method !== null) {
					$fn = $step->method;
					$this->declarations[$fn->name] = self::signature($fn) . ";\n";
					$receiver = $fn->parameter_types[array_key_last($fn->inputs)];
					$owner = $step->field_loop instanceof generator_record_temporary ? 'frame.iteration_owner' : 'frame.capture';
					$key_arg = count($fn->inputs) === 3 ? 'frame.position, ' : '';
					$text .= "            frame.resume = fn_$fn->name(frame.scalar, $key_arg*static_cast<$receiver*>(scpp_ir::require(static_cast<scpp_ir::control*>($owner)))) ? "
						. ($i + 1) . " : $step->exhausted; continue;\n";
				} elseif ($step instanceof generator_advance && $step->field_loop !== null) {
					if ($step->field_loop instanceof generator_collection_temporary && $step->field_loop->item === null) {
						$kind = $step->field_loop->factory->output;
						$keyed = $step->keyed ? 'true' : 'false';
						$text .= "            frame.resume = static_cast<scpp_ir::generator_$kind*>(frame.vector)->advance($keyed) ? " . ($i+1) . " : $step->exhausted; continue;\n";
						continue;
					}
					$out = $step->field_loop instanceof generator_collection_temporary ? $this->cursor_word($step->field_loop->item, $text, $serial) : 'frame.scalar';
					if ($step->field_loop instanceof generator_collection_temporary && $step->field_loop->factory->output === 'hash_string') {
						$keyed = $step->keyed ? 'true' : 'false';
						$text .= "            auto* table = static_cast<scpp_ir::generator_hash*>(frame.vector);\n            if (table->advance($keyed)) { $out = table->current; frame.resume = " . ($i+1) . "; } else frame.resume = $step->exhausted; continue;\n";
					} else $text .= "            frame.resume = static_cast<scpp::vector_int64*>(frame.vector)->iteration_next(frame.position, frame.limit, $out) ? " . ($i+1) . " : $step->exhausted; continue;\n";
				} elseif ($step === generator_vector_step::clear_capture) $text .= "            {$vector}->values.clear();\n";
				elseif ($step === generator_vector_step::start) $text .= "            {$vector}->start();\n";
				elseif ($step instanceof generator_advance) {
					$keyed = $collection !== 'vector' ? ($step->keyed ? 'true' : 'false') : '';
					$text .= "            frame.resume = {$vector}->advance($keyed) ? " . ($i+1) . " : $step->exhausted; continue;\n";
				}
				elseif ($step instanceof generator_backedge) {
					foreach ($step->drops as $drop) $text .= '            ' . self::cursor_drop($drop) . "\n";
					$text .= "            frame.live = $step->live; frame.resume = $step->target; continue;\n";
				} elseif ($step === generator_vector_step::temporary_hash_key) {
					$text .= "            value = static_cast<scpp_ir::generator_hash*>(frame.vector)->key; frame.resume = " . ($i+1) . "; return 1;\n";
				} elseif ($step instanceof generator_string_value) {
					$value = self::cursor_text($step);
					$text .= "            value = $value; frame.resume = " . ($i + 1) . "; return 1;\n";
				} else {
					$value = match (true) {
						$step instanceof generator_word => $this->cursor_word($step, $text, $serial),
						$step === generator_vector_step::yield_current => $current,
						$step === generator_scalar_step::capture => 'frame.scalar',
						$step instanceof generator_capture_field => "static_cast<{$step->layout->name}*>(scpp_ir::require(static_cast<scpp_ir::control*>(frame.capture)))->" . $this->projected_field($step->layout->name, $step->field),
						default => $step,
					};
					if ($generator->contract->value_type === 'u8') {
						$this->uses_byte_conversion = true;
						$value = "scpp::checked_int64_to_uint8($value)";
					}
					$text .= "            value = $value; frame.resume = " . ($i + 1) . "; return 1;\n";
				}
			}
			$text .= "        }\n";
		}
		$this->definitions .= $text . "            cursor_close_$name(frame);\n        default: return 0;\n        }\n    } catch (...) { cursor_close_$name(frame); throw; }\n}\n";
	}
}
