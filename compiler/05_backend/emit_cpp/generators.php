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
template<class T>
T* cursor_parameter(void* storage, size_t offset) noexcept {
    auto* address = static_cast<unsigned char*>(storage) + offset * sizeof(int64_t);
    return std::launder(reinterpret_cast<T*>(address));
}
union cursor_cell {
    int64_t word;
    alignas(int64_t) unsigned char storage[sizeof(int64_t)];
};
struct cursor_state {
    int64_t resume = -1, live{};
    union {
        void* capture{};
        scpp_ir::control* owner_capture;
    };
    int64_t scalar{};
    void* iteration_owner{};
    void* vector{};
    int64_t position{}, limit{};
    cursor_cell* words{};
    void* strings{};
    scpp_ir::control** owners{};
    void** records{};
};
struct cursor_frame : cursor_state {
    using close_fn = void (*)(cursor_frame&) noexcept;
    close_fn close{};
    cursor_frame() = default;
    cursor_frame(cursor_frame&& other) noexcept { take(other); }
    void take(cursor_frame& other) noexcept {
        reset();
        static_cast<cursor_state&>(*this) = other;
        close = other.close;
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
    void open_owner(close_fn cleanup, scpp_ir::control* captured) noexcept {
        open(cleanup, nullptr);
        owner_capture = captured;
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
		$this->module_headers['new'] = "#include <new>\n";
		if (in_array('string', $contract->capture_types, true) || $contract->value_type === 'string' || $contract->key_type === 'string') $this->uses_string_storage = true;
		if (in_array($contract->capture_type, ['mixed', 'dynamic'], true)) $this->uses_box_cursor = true;
		if ($contract->capture_type === 'hash') $this->uses_hash_cursor = true;
		if ($contract->capture_type === 'vector') $this->uses_vector_cursor = true;
		if (($collection = $contract->record_collection) !== null) {
			$this->uses_sequences = $this->uses_sequences || $collection->hash === null;
			$this->uses_application_hashes = $this->uses_application_hashes || $collection->hash !== null;
			if ($collection->table !== null) $this->record_tables[$collection->table->name] = $collection->table;
		}
		$this->declarations['cursor_close_' . $contract->name] = "void cursor_close_{$contract->name}(cursor_frame&) noexcept;\n";
	}

	private static function cursor_collection_storage(generator_record_collection $collection): string
	{
		return $collection->table?->name ?? self::result_type($collection->hash?->value ?? 'sequence');
	}

	/** Render a suspended scalar operand and append any required intermediate instructions. */
	private function cursor_word(int|generator_word $value, string &$text, int &$serial): string
	{
		if ($value instanceof generator_operation) {
			$expression = $this->cursor_operation($value, $text, $serial);
			$result = 'word' . ++$serial;
			$text .= "            const int64_t $result = $expression;\n";
			return $result;
		}
		if ($value instanceof generator_record_word) {
			$record = $value->slot === null ? 'frame.vector' : "frame.records[$value->slot]";
			return "static_cast<$value->layout*>($record)->" . self::field_name($value->field);
		}
		if ($value instanceof generator_vector_read) {
			$values = 'static_cast<scpp_ir::generator_vector*>(frame.capture)->values';
			if (($field = $value->field) !== null) {
				$this->uses_pack = true;
				$member = $this->projected_field($field->layout->name, $field->field);
				$values = "static_cast<{$field->layout->name}*>(scpp_ir::require(frame.owners[{$field->owner->index}]))->$member";
			}
			return $value->index === null ? "$values.size()" : "$values.at(" . $this->cursor_word($value->index, $text, $serial) . ')';
		}
		if ($value instanceof generator_word_slot && $value->parameter)
			return "*cursor_parameter<int64_t>(frame.capture, $value->index)";
		if ($value instanceof generator_word_slot) return $value->index === null ? 'frame.scalar' : "frame.words[$value->index].word";
		if (is_int($value)) return $value === PHP_INT_MIN ? 'INT64_MIN' : "INT64_C($value)";
		if ($value instanceof generator_box_integer) {
			$result = 'converted' . ++$serial;
			$source = $value->temporary ? 'frame.vector' : 'frame.capture';
			$op = $value->assignment ? 'assignment' : 'explicit_cast';
			$text .= "            const int64_t $result = scpp::boxed_{$value->kind}_{$op}_int64(static_cast<scpp_ir::generator_{$value->kind}*>($source)->current);\n";
			return $result;
		}
		if ($value instanceof generator_word_call) return $this->cursor_call($value, $text, $serial);
		if ($value instanceof generator_integer_division) {
			$this->module_headers['scpp/arithmetic.hpp'] = $this->header('scpp/arithmetic.hpp');
			[$left, $right] = $this->cursor_word_pair($value->left, $value->right, $text, $serial);
			$name = $value->remainder ? 'remainder' : 'divide';
			return "scpp::int64_$name($left, $right)";
		}
		$op = match ($value->op) {
			scalar_opcode::add => '+', scalar_opcode::subtract => '-', scalar_opcode::multiply => '*'
		};
		[$left, $right] = $this->cursor_word_pair($value->left, $value->right, $text, $serial);
		return "($left $op $right)";
	}

	/** Preserve the left value before any statements emitted for the right operand.
	 * @return array{string,string}
	 */
	private function cursor_word_pair(int|generator_word $left, int|generator_word $right, string &$text, int &$serial): array
	{
		$first = $this->cursor_word($left, $text, $serial);
		$later = '';
		$second = $this->cursor_word($right, $later, $serial);
		if ($later !== '' && !is_int($left)) {
			$saved = 'word' . ++$serial;
			$text .= "            const int64_t $saved = $first;\n";
			$first = $saved;
		}
		$text .= $later;
		return [$first, $second];
	}

	/** Materialize arguments in source order before calling with parameter order. */
	private function cursor_call(generator_word_call $call, string &$text, int &$serial, bool $discard = false): string
	{
		$fn = $call->signature;
		$this->declarations[$fn->name] = self::signature($fn) . ";\n";
		$args = [];
		foreach ($call->arguments as $position => $arg) {
			$value = $this->cursor_word($arg, $text, $serial);
			$args[$position] = $temporary = 'argument' . ++$serial;
			$text .= "            const int64_t $temporary = $value;\n";
		}
		ksort($args);
		$result = $discard ? '' : 'call' . ++$serial;
		$text .= '            ' . ($discard ? '(void)' : "const int64_t $result = ")
			. "fn_$fn->name(" . implode(', ', $args) . ");\n";
		return $result;
	}

	/** Store a string value into initialized frame or output storage. */
	private function cursor_text_write(generator_string_value $value, string $dest, string &$text, int &$serial): void
	{
		if ($value->operation !== null) {
			$call = $this->cursor_operation($value->operation, $text, $serial, $dest);
			$text .= "            $call;\n";
			return;
		}
		$source = match (true) {
			$value->slot !== null => self::cursor_text_slot($value->slot),
			$value->bytes === null => '*static_cast<scpp::string*>(frame.capture)',
			default => 'scpp::string{' . self::literal($value->bytes) . ', ' . strlen($value->bytes) . '}',
		};
		$text .= "            $dest = $source;\n";
	}

	/** Address a string in initialized frame storage. */
	private static function cursor_text_slot(generator_text_slot $slot): string
	{
		return $slot->parameter ? "*cursor_parameter<scpp::string>(frame.capture, $slot->index)"
			: "static_cast<scpp::string*>(frame.strings)[$slot->index]";
	}

	/** Address a named owner in the frame or its leading captured parameter. */
	private static function cursor_owner_slot(?generator_owner_slot $slot): string
	{
		if ($slot === null) return 'frame.owner_capture';
		return $slot->parameter ? "*cursor_parameter<scpp_ir::control*>(frame.capture, $slot->index)" : "frame.owners[{$slot->index}]";
	}

	/** Borrow frame slots while the synchronous helper evaluates the expression. */
	private function cursor_operation(generator_operation $source, string &$text, int &$serial, ?string $destination = null): string
	{
		$fn = $source->signature;
		$this->declarations[$fn->name] = self::signature($fn) . ";\n";
		$args = $destination === null ? [] : [$destination];
		foreach ($source->arguments as $i => $argument) $args[] = match (true) {
			$argument instanceof generator_word_slot && $argument->storage !== 'i64' => '*cursor_parameter<' . self::result_type($argument->storage)
				. '>(' . ($argument->parameter ? 'frame.capture' : 'frame.words') . ", $argument->index)",
			$argument instanceof generator_word_slot => $this->cursor_word($argument, $text, $serial),
			$argument instanceof generator_handle_slot => '*' . self::cursor_handle($argument),
			$argument instanceof generator_text_slot => self::cursor_text_slot($argument),
			$fn->parameter_types[$i + (int)($destination !== null)] === 'vector' => 'static_cast<scpp_ir::generator_vector*>(frame.capture)->values',
			$fn->parameter_types[$i + (int)($destination !== null)] === 'hash_string' => 'static_cast<scpp_ir::generator_hash*>(frame.capture)->values',
			$fn->parameter_types[$i + (int)($destination !== null)] === 'string' => '*static_cast<scpp::string*>(frame.capture)',
			$fn->parameter_types[$i + (int)($destination !== null)] === 'i64' => 'frame.scalar',
			default => self::cursor_owner_slot($argument),
		};
		return "fn_$fn->name(" . implode(', ', $args) . ')';
	}

	private static function cursor_handle(generator_handle_slot $slot): string
	{
		return "std::launder(reinterpret_cast<scpp::$slot->storage*>(frame.words[{$slot->word->index}].storage))";
	}

	/** Release the live frame slot selected by a generator cleanup edge. */
	private static function cursor_drop(lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot|generator_handle_slot $drop): string
	{
		if ($drop instanceof generator_record_range) {
			$release = "delete static_cast<{$drop->collection->element}*>(frame.vector); frame.vector = nullptr;";
			return $drop->receiver === null ? $release : $release . ' scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.iteration_owner)); frame.iteration_owner = nullptr;';
		}
		if ($drop instanceof generator_handle_slot)
			return self::cursor_handle($drop) . "->~$drop->storage();";
		if ($drop instanceof generator_record_local)
			return "delete static_cast<{$drop->layout->name}*>(frame.records[$drop->slot]); frame.records[$drop->slot] = nullptr;";
		if ($drop instanceof generator_collection_temporary) {
			$type = $drop->factory->output === 'vector' ? 'scpp::vector_int64' : ($drop->factory->output === 'hash_string' ? 'scpp_ir::generator_hash' : 'scpp_ir::generator_' . $drop->factory->output);
			return "delete static_cast<$type*>(frame.vector); frame.vector = nullptr;";
		}
		if ($drop instanceof generator_iteration_pin) return 'scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.iteration_owner)); frame.iteration_owner = nullptr;';
		if ($drop instanceof generator_owner_slot) return "scpp_ir::drop_{$drop->kind->value}(scpp_ir::take(frame.owners[$drop->index]));";
		if ($drop instanceof generator_text_slot) return "static_cast<scpp::string*>(frame.strings)[$drop->index] = scpp::string{};";
		return "cleanup_{$drop->record}::drop();";
	}

	/** A jump can cross several regions. Pop each finalizer before running its body. */
	private function cursor_transfer(generator_jump|generator_backedge $step, string &$text, int &$serial): void
	{
		foreach ($step->drops as $drop) {
			if ($drop instanceof generator_finalizer) {
				$call = $this->cursor_operation($drop->operation, $text, $serial);
				$text .= "            frame.live = $drop->parent; $call;\n";
			} else $text .= '            ' . self::cursor_drop($drop) . "\n";
		}
	}

	/** Emit the producer resume dispatch and its idempotent close operation. */
	public function generator(lowered_generator $generator): void
	{
		$this->cursor_contract($generator->contract);
		$this->layouts += $generator->layouts;
		$name = $generator->contract->name;
		if ($generator->has_finalizers) $this->module_headers['exception'] = "#include <exception>\n";
		$finish = $generator->has_finalizers ? "cursor_finish_$name" : "cursor_close_$name";
		$serial = 0;
		$text = $generator->has_finalizers
			? "static void $finish(cursor_frame& frame) {\n    if (frame.resume == -1) return;\n    std::exception_ptr pending;\n"
			: "void $finish(cursor_frame& frame) noexcept {\n";
		$text .= "    frame.resume = -1;\n";
		foreach (array_reverse($generator->locals, true) as $index => $drop) {
			if ($drop instanceof generator_finalizer) {
				$call = $this->cursor_operation($drop->operation, $text, $serial);
				$text .= "    if (frame.live == $drop->live) { frame.live = $drop->parent;\n"
					. "        try { $call; } catch (...) { pending = std::current_exception(); }\n    }\n";
				continue;
			}
			if ($drop instanceof lowered_destructor) $this->destructor($drop);
			$release_local = self::cursor_drop($drop);
			$parent = $generator->parents[$index];
			$text .= "    if (frame.live == " . ($index + 1) . ") { $release_local frame.live = $parent; }\n";
		}
		$capture = $generator->contract->capture_type;
		$owner = $generator->contract->owner_capture();
		$packed = $generator->contract->packed_captures();
		$leading_owner = $packed ? '*cursor_parameter<scpp_ir::control*>(frame.capture, 0)' : 'frame.owner_capture';
		$release = match (true) {
			$packed => '',
			$owner !== null => "scpp_ir::drop_{$owner->value}(scpp_ir::take(frame.owner_capture))",
			$capture === 'record' => 'scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.capture))',
			in_array($capture, ['vector', 'hash', 'mixed', 'dynamic'], true) => "delete static_cast<scpp_ir::generator_$capture*>(frame.capture)",
			$capture === 'string' => 'delete static_cast<scpp::string*>(frame.capture)',
			default => '',
		};
		if ($release !== '') {
			$text .= "    $release;\n";
			if ($owner === null) $text .= "    frame.capture = nullptr;\n";
		}
		if ($generator->contract->record_collection !== null) {
			$storage = self::cursor_collection_storage($generator->contract->record_collection);
			$text .= "    delete static_cast<$storage*>(frame.capture); frame.capture = nullptr;\n";
		}
		if ($generator->text_count()) {
			$this->uses_string_storage = true;
			$text .= "    delete[] static_cast<scpp::string*>(frame.strings); frame.strings = nullptr;\n";
		}
		if ($generator->owner_count()) $text .= "    delete[] frame.owners; frame.owners = nullptr;\n";
		if ($generator->record_count()) $text .= "    delete[] frame.records; frame.records = nullptr;\n";
		if ($packed) {
			$text .= "    if (frame.capture) {\n";
			foreach (array_reverse($generator->contract->capture_types, true) as $position => $type) {
				$offset = $generator->contract->capture_offsets[$position];
				if (($kind = $generator->contract->owner_capture($position)) !== null)
					$text .= "        scpp_ir::drop_{$kind->value}(*cursor_parameter<scpp_ir::control*>(frame.capture, $offset));\n";
				elseif ($type === 'string') $text .= "        cursor_parameter<scpp::string>(frame.capture, $offset)->~string();\n";
			}
			$text .= "        delete[] static_cast<unsigned char*>(frame.capture);\n        frame.capture = nullptr;\n    }\n";
		}
		if ($generator->word_count()) $text .= "    delete[] frame.words; frame.words = nullptr;\n";
		if ($generator->has_finalizers) $text .= "    if (pending) std::rethrow_exception(pending);\n}\n"
			. "void cursor_close_$name(cursor_frame& frame) noexcept {\n    $finish(frame);\n";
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
			if ($i === 0 && $generator->word_count()) {
				$text .= '            if (!frame.words) {' . "\n                frame.words = new cursor_cell[{$generator->word_count()}];\n";
				foreach ($generator->typed_slots() as $index => $kind) {
					$text .= "                ::new (frame.words[$index].storage) " . self::result_type($kind) . "();\n";
				}
				$text .= "            }\n";
			}
			if ($i === 0 && $generator->owner_count()) $text .= '            if (!frame.owners) frame.owners = new scpp_ir::control*[' . $generator->owner_count() . "]{};\n";
			if ($i === 0 && $generator->record_count()) $text .= '            if (!frame.records) frame.records = new void*[' . $generator->record_count() . "]{};\n";
			if ($i === 0 && $generator->text_count()) $text .= '            if (!frame.strings) frame.strings = new scpp::string[' . $generator->text_count() . "];\n";
			foreach ($state as $step) {
				if ($step instanceof generator_finalizer) {
					$active = $step->live;
					$text .= "            frame.live = $step->live;\n";
				} elseif ($step instanceof generator_jump) {
					$this->cursor_transfer($step, $text, $serial);
					$text .= "            frame.live = {$step->target->live}; frame.resume = {$step->target->state}; continue;\n";
				} elseif ($step instanceof generator_test) {
					$op = match ($step->predicate) {
						'eq' => '==', 'ne' => '!=', 'slt' => '<', 'sle' => '<=', 'sgt' => '>', 'sge' => '>='
					};
					[$left, $right] = $this->cursor_word_pair($step->left, $step->right, $text, $serial);
					$text .= "            frame.resume = $left $op $right"
						. " ? {$step->yes->state} : {$step->no->state}; continue;\n";
				} elseif ($step === generator_exit::complete) $text .= "            $finish(frame); return 0;\n";
				elseif ($step instanceof generator_handle_slot) {
					$header = lowered_layout::NATIVE_POINTER_FIELDS[$step->storage];
					$this->module_headers[$header] = $this->header($header);
					++$active;
					$bytes = "frame.words[{$step->word->index}].storage";
					$text .= "            static_assert(sizeof(scpp::$step->storage) <= sizeof(cursor_cell) && alignof(scpp::$step->storage) <= alignof(cursor_cell));\n"
						. "            {$bytes}[0] = 0;\n            ::new ($bytes) scpp::$step->storage{}; frame.live = $step->live;\n";
				} elseif ($step instanceof generator_text_write) {
					$target = self::cursor_text_slot($step->target);
					$this->cursor_text_write($step->value, $target, $text, $serial);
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
				} elseif ($step instanceof generator_call_statement) {
					$this->cursor_call($step->call, $text, $serial, discard: true);
				} elseif ($step instanceof generator_operation && $step->signature->void) {
					$call = $this->cursor_operation($step, $text, $serial);
					$text .= "            $call;\n";
				} elseif ($step instanceof generator_word_write) {
					$value = $this->cursor_word($step->value, $text, $serial);
					$text .= '            ' . $this->cursor_word($step->slot, $text, $serial) . ' = ' . $value . ";\n";
				} elseif ($step instanceof generator_owner_write || $step instanceof generator_owner_yield) {
					$write = $step instanceof generator_owner_write;
					$source = $step->source;
					$kind = $write ? ($step->target?->kind ?? $generator->contract->owner_capture())->value : $generator->contract->value_type;
					$acquired = 'nullptr';
					if ($source instanceof generator_operation) {
						$acquired = $this->cursor_operation($source, $text, $serial);
					} elseif ($source instanceof generator_owner_value) {
						$slot = self::cursor_owner_slot($source->slot);
						if ($source->require) $text .= "            scpp_ir::require($slot);\n";
						$acquired = $kind === 'unique' ? "scpp_ir::take($slot)" : "scpp_ir::retain_$kind($slot)";
					}
					$slot = $write ? self::cursor_owner_slot($step->target) : 'value';
					if ($write && $step->activate !== null) {
						++$active;
						$text .= "            $slot = $acquired;\n            frame.live = $step->activate;\n";
					} else $text .= "            scpp_ir::replace($slot, $acquired, scpp_ir::drop_$kind);\n";
					if (!$write) $text .= "            frame.resume = " . ($i + 1) . ";\n            return 1;\n";
				} elseif ($step instanceof lowered_output) {
					$text .= $this->output('text-output', '            scpp::echo_bytes(' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . ");\n");
				} elseif ($step instanceof generator_guard_activation) {
					$active = $step->live;
					$text .= "            frame.live = $active;\n";
				}
				elseif ($step instanceof generator_key) {
					if ($step->value instanceof generator_string_value) {
						$this->cursor_text_write($step->value, 'key', $text, $serial);
						continue;
					}
					if ($step->value instanceof generator_box_key) {
						$source = $step->value->temporary ? 'frame.vector' : 'frame.capture';
						$key_value = "scpp::boxed_mixed_explicit_cast_string(static_cast<scpp_ir::generator_{$step->value->kind}*>($source)->key)";
					} else $key_value = match ($step->value) {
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
				} elseif ($step instanceof generator_record_range) {
					$text .= self::cursor_record_start($step, $leading_owner);
				} elseif ($step instanceof generator_record_local) {
					$text .= $this->cursor_record_local($step, $serial);
				} elseif ($step instanceof generator_field_end) {
					$text .= '            ' . self::cursor_drop($step->loop) . " frame.live = {$step->loop->parent};\n";
				} elseif ($step instanceof generator_advance && $step->method !== null) {
					$fn = $step->method;
					$this->declarations[$fn->name] = self::signature($fn) . ";\n";
					$receiver = $fn->parameter_types[array_key_last($fn->inputs)];
					$receiver_slot = $step->field_loop instanceof generator_record_temporary ? 'frame.iteration_owner'
						: ($owner === null ? 'frame.capture' : $leading_owner);
					$key_arg = count($fn->inputs) === 3 ? 'frame.position, ' : '';
					$text .= "            frame.resume = fn_$fn->name(frame.scalar, $key_arg*static_cast<$receiver*>(scpp_ir::require(static_cast<scpp_ir::control*>($receiver_slot)))) ? "
						. ($i + 1) . " : $step->exhausted; continue;\n";
				} elseif ($step instanceof generator_advance && $step->field_loop instanceof generator_record_range) {
					$text .= self::cursor_record_next($step, $i + 1);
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
					$this->cursor_transfer($step, $text, $serial);
					$text .= "            frame.live = $step->live; frame.resume = $step->target; continue;\n";
				} elseif ($step === generator_vector_step::temporary_hash_key) {
					$text .= "            value = static_cast<scpp_ir::generator_hash*>(frame.vector)->key; frame.resume = " . ($i+1) . "; return 1;\n";
				} elseif ($step instanceof generator_string_value) {
					$this->cursor_text_write($step, 'value', $text, $serial);
					$text .= "            frame.resume = " . ($i + 1) . "; return 1;\n";
				} else {
					$value = match (true) {
						$step instanceof generator_word => $this->cursor_word($step, $text, $serial),
						$step === generator_vector_step::yield_current => $current,
						$step === generator_scalar_step::capture => 'frame.scalar',
						$step instanceof generator_inline_capture_field => "static_cast<{$step->layout->name}*>(scpp_ir::require(static_cast<scpp_ir::control*>(frame.capture)))->" . $this->projected_field($step->layout->name, $step->field),
						default => $step,
					};
					if ($generator->contract->value_type === 'u8') {
						$value = $this->checked_word((string)$value, 8, false);
					}
					$text .= "            value = $value; frame.resume = " . ($i + 1) . "; return 1;\n";
				}
			}
			$text .= "        }\n";
		}
		$this->definitions .= $text . "            $finish(frame);\n        default: return 0;\n        }\n    } catch (...) { $finish(frame); throw; }\n}\n";
	}

	/** The local becomes live only after all constructor arguments and the call succeed. */
	private function cursor_record_local(generator_record_local $local, int &$serial): string
	{
		$this->module_headers['memory'] = "#include <memory>\n";
		$constructor = $local->constructor;
		$this->declarations[$constructor->name] = self::signature($constructor) . ";\n";
		$text = '';
		$arguments = [];
		foreach ($local->arguments as $slot => $argument) {
			$value = $this->cursor_word($argument, $text, $serial);
			$arguments[$slot] = 'ctor_arg' . ++$serial;
			$text .= "            const int64_t $arguments[$slot] = $value;\n";
		}
		ksort($arguments);
		$arguments[] = '*row';
		return $text . "            auto row = std::make_unique<{$local->layout->name}>();\n"
			. "            fn_$constructor->name(" . implode(', ', $arguments) . ");\n"
			. "            frame.records[$local->slot] = row.release(); frame.live = $local->live;\n";
	}

	/** Activate the record only after allocation and retain any selected receiver. */
	private static function cursor_record_start(generator_record_range $range, string $owner): string
	{
		$text = '';
		if ($range->receiver !== null) {
			$field = self::field_name($range->field);
			$text .= "            auto* owner = $owner;\n"
				. "            auto& collection = static_cast<{$range->receiver->name}*>(scpp_ir::require(owner))->$field;\n";
		}
		$text .= "            frame.vector = new {$range->collection->element}{}; frame.live = $range->live;\n";
		if ($range->receiver !== null) $text .= "            frame.iteration_owner = scpp_ir::retain_shared(owner);\n";
		else {
			$storage = self::cursor_collection_storage($range->collection);
			$text .= "            auto& collection = *static_cast<$storage*>(frame.capture);\n";
		}
		$limit = $range->collection->hash === null ? 'size' : 'iteration_limit';
		return $text . "            frame.position = 0; frame.limit = collection.$limit();\n";
	}

	/** Publish one copy in the current record slot before resuming the body. */
	private static function cursor_record_next(generator_advance $step, int $body): string
	{
		$loop = $step->field_loop;
		$range = $loop->collection;
		$storage = self::cursor_collection_storage($range);
		$out = "static_cast<{$range->element}*>(frame.vector)";
		$field = $loop->receiver === null ? "*static_cast<$storage*>(frame.capture)"
			: "static_cast<{$loop->receiver->name}*>(scpp_ir::require(static_cast<scpp_ir::control*>(frame.iteration_owner)))->" . self::field_name($loop->field);
		$text = "            auto& collection = $field;\n";
		if ($range->hash !== null) {
			$key = $range->hash === builtin_drop::hash_record_string ? 'scpp::string' : 'int64_t';
			$text .= "            if (!collection.advance(frame.position, frame.limit, static_cast<$key*>(nullptr), $out)) { frame.resume = $step->exhausted; continue; }\n";
		} else {
			$text .= "            if (frame.position >= frame.limit || static_cast<size_t>(frame.position) >= collection.size()) { frame.resume = $step->exhausted; continue; }\n"
				. "            *$out = scpp_ir::sequence_slot<{$range->element}>(collection, frame.position);\n"
				. "            ++frame.position;\n";
		}
		if ($loop->destination !== null)
			$text .= "            *static_cast<{$range->element}*>(frame.records[{$loop->destination->slot}]) = *$out;\n";
		return $text . "            frame.resume = $body; continue;\n";
	}
}
