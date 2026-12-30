<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Resume and close are ordinary functions; unwind closes the same initialized frame. */
trait Llvm_Generators
{
	private bool $uses_cursors = false;
	/** @var array<string,bool> Referenced close functions, including imported producers. */
	private array $cursor_closes = [];

	private function cursor_declarations(): string
	{
		if (!$this->uses_cursors) return '';
		$text = "%cursor_frame = type { i64, i64, ptr, i64, ptr, ptr, i64, i64, ptr, ptr, ptr }\n";
		foreach ($this->cursor_closes as $name => $defined) if (!$defined) $text .= "declare void @cursor_close_$name(ptr) nounwind\n";
		return $text;
	}

	private function cursor_word_slot(generator_word_slot $slot, string &$text, int &$serial): string
	{
		if ($slot->index === null) return '%word.capture';
		$ptr = '%word.ptr' . ++$serial;
		$base = $slot->parameter ? '%parameters' : '%words';
		$text .= "  $ptr = getelementptr i64, ptr $base, i64 $slot->index\n";
		return $ptr;
	}

	/** Route failed integer operations through the suspended frame's finalizers. */
	private function cursor_integer_failure(string $id, int $code): string
	{
		$this->binding('scpp_generic_integer_error', 'checked-word');
		$this->scalar_helpers['integer_error'] = "declare void @scpp_generic_integer_error(i32) cold noreturn\n";
		return "  invoke void @scpp_generic_integer_error(i32 $code) to label %$id.unreachable unwind label %failure\n$id.unreachable:\n";
	}

	/** Render a suspended scalar operand and append any required intermediate instructions. */
	private function cursor_word(int|generator_word $value, string &$text, int &$serial): string
	{
		if (is_int($value)) return (string)$value;
		$result = '%word' . ++$serial;
		if ($value instanceof generator_integer_division) {
			$id = 'word' . $serial;
			$left = $this->cursor_word($value->left, $text, $serial);
			$right = $this->cursor_word($value->right, $text, $serial);
			$error = $this->cursor_integer_failure($id, $value->remainder ? 2 : 1);
			$text .= self::checked_quotient($id, $value->remainder ? 'srem' : 'sdiv', $left, $right, $error);
			return $result;
		}
		if ($value instanceof generator_operation) {
			$this->cursor_operation($value, $text, $serial, $result);
			return $result;
		}
		if ($value instanceof generator_vector_read) {
			if (($field = $value->field) !== null) {
				$id = ++$serial;
				$index = $field->layout->indices[$field->field];
				$text .= "  %field.owner$id = call ptr @scpp_cursor_owner_at(ptr %owners.slot, i64 {$field->owner->index})\n"
					. "  %field.base$id = invoke ptr @{$this->owner('require')}(ptr %field.owner$id) to label %field.ready$id unwind label %failure\nfield.ready$id:\n"
					. "  %vector.field$id = getelementptr %{$field->layout->name}, ptr %field.base$id, i32 0, i32 $index\n";
				if ($value->index === null) {
					$this->scalar_helpers['vec_size'] = "declare i64 @scpp_vec_size(ptr)\n";
					$text .= "  $result = invoke i64 @scpp_vec_size(ptr %vector.field$id) to label %field.read$id unwind label %failure\n";
				} else {
					$item = $this->cursor_word($value->index, $text, $serial);
					$this->scalar_helpers['vec_at'] = "declare i64 @scpp_vec_at(ptr, i64)\n";
					$text .= "  $result = invoke i64 @scpp_vec_at(ptr %vector.field$id, i64 $item) to label %field.read$id unwind label %failure\n";
				}
				$text .= "field.read$id:\n";
				return $result;
			}
			if ($value->index === null) {
				$this->scalar_helpers['cursor_vec_size'] = "declare i64 @scpp_cursor_vec_size(ptr) nounwind
";
				$text .= "  $result = call i64 @scpp_cursor_vec_size(ptr %buffer)
";
			} else {
				$index = $this->cursor_word($value->index, $text, $serial);
				$ok = 'read_vector' . ++$serial;
				$this->scalar_helpers['cursor_vec_at'] = "declare i64 @scpp_cursor_vec_at(ptr, i64)
";
				$text .= "  $result = invoke i64 @scpp_cursor_vec_at(ptr %buffer, i64 $index) to label %$ok unwind label %failure
$ok:
";
			}
			return $result;
		}
		if ($value instanceof generator_box_integer) {
			$helper = 'scpp_cursor_' . ($value->assignment ? 'assign_' : 'cast_') . $value->kind;
			$this->scalar_helpers[$helper] = "declare i64 @$helper(ptr)\n";
			$ok = 'converted' . ++$serial;
			$source = '%buffer';
			if ($value->temporary) {
				$source = '%box' . ++$serial;
				$text .= "  $source = load ptr, ptr %field.slot\n";
			}
			$text .= "  $result = invoke i64 @$helper(ptr $source) to label %$ok unwind label %failure\n$ok:\n";
			return $result;
		}
		if ($value instanceof generator_word_call) return $this->cursor_call($value, $text, $serial, $result);
		if ($value instanceof generator_word_slot) {
			$ptr = $this->cursor_word_slot($value, $text, $serial);
			$text .= "  $result = load i64, ptr $ptr\n";
		} else {
			$lhs = $this->cursor_word($value->left, $text, $serial);
			$rhs = $this->cursor_word($value->right, $text, $serial);
			$op = match ($value->op) {
				scalar_opcode::add => 'add', scalar_opcode::subtract => 'sub', scalar_opcode::multiply => 'mul'
			};
			$text .= "  $result = $op nsw i64 $lhs, $rhs\n";
		}
		return $result;
	}

	/** A resumed call uses the generator's common exception cleanup edge. */
	private function cursor_call(generator_word_call $call, string &$text, int &$serial, string $result = ''): string
	{
		$fn = $call->signature;
		$this->called[$fn->name] = $fn;
		$args = [];
		foreach ($call->arguments as $position => $arg) $args[$position] = 'i64 ' . $this->cursor_word($arg, $text, $serial);
		ksort($args);
		$ok = 'returned' . ++$serial;
		$text .= '  ' . ($result === '' ? '' : "$result = ") . 'invoke ' . ($fn->void ? 'void' : 'i64')
			. " @fn_$fn->name(" . implode(', ', $args) . ") to label %$ok unwind label %failure\n$ok:\n";
		return $result;
	}

	/** Address an owner parameter or local slot without acquiring its contents. */
	private function cursor_owner_slot(?generator_owner_slot $source, string &$text, int &$serial): string
	{
		if ($source === null) return '%capture.slot';
		$slot = '%owner.ptr' . ++$serial;
		$text .= $source->parameter ? "  $slot = getelementptr i64, ptr %parameters, i64 $source->index\n"
			: "  $slot = call ptr @scpp_cursor_owner_at(ptr %owners.slot, i64 $source->index)\n";
		return $slot;
	}

	/** Address a string in initialized frame storage. */
	private static function cursor_text_slot(generator_text_slot $source, string &$text, int &$serial): string
	{
		$slot = '%text.ptr' . ++$serial;
		$text .= $source->parameter ? "  $slot = getelementptr i64, ptr %parameters, i64 $source->index\n"
			: "  $slot = call ptr @scpp_cursor_text_at(ptr %texts.slot, i64 $source->index)\n";
		return $slot;
	}

	/** Borrow frame slots while the synchronous helper evaluates the expression. */
	private function cursor_operation(generator_operation $source, string &$text, int &$serial, string $result = '', ?string $destination = null, bool $closing = false): void
	{
		$fn = $source->signature;
		$this->called[$fn->name] = $fn;
		$args = $destination === null ? [] : ["ptr $destination"];
		foreach ($source->arguments as $i => $argument) {
			if ($argument instanceof generator_word_slot) $slot = $this->cursor_word_slot($argument, $text, $serial);
			elseif ($argument instanceof generator_handle_slot) $slot = $this->cursor_word_slot($argument->word, $text, $serial);
			elseif ($argument instanceof generator_owner_slot) $slot = $this->cursor_owner_slot($argument, $text, $serial);
			elseif ($argument instanceof generator_text_slot) $slot = self::cursor_text_slot($argument, $text, $serial);
			else {
				$kind = $fn->parameter_types[$i + (int)($destination !== null)];
				if ($kind === 'vector' || $kind === 'hash_string') {
					$borrow = $kind === 'vector' ? 'scpp_cursor_vector_values' : 'scpp_cursor_hash_values';
					$this->scalar_helpers[$borrow] = "declare ptr @$borrow(ptr) nounwind\n";
					$slot = '%cursor.values' . ++$serial;
					$text .= "  $slot = call ptr @$borrow(ptr %buffer)\n";
				} else $slot = match ($kind) {
					'i64' => '%word.capture', 'string' => '%buffer', default => '%capture.slot',
				};
			}
			$args[] = "ptr $slot";
		}
		if ($closing) {
			$text .= "  call void @fn_$fn->name(" . implode(', ', $args) . ")\n";
			return;
		}
		$ready = 'evaluated' . ++$serial;
		$text .= '  ' . ($result === '' ? '' : "$result = ") . 'invoke ' . self::result_type($fn) . " @fn_$fn->name(" . implode(', ', $args) . ") to label %$ready unwind label %failure\n$ready:\n";
	}

	/** Release the live frame slot selected by a generator cleanup edge. */
	private function cursor_drop(lowered_destructor|generator_text_slot|generator_iteration_pin|generator_owner_slot $drop): string
	{
		if ($drop instanceof generator_collection_temporary && $drop->item === null) return "call void @scpp_cursor_release_{$drop->factory->output}_result(ptr %field.slot)";
		if ($drop instanceof generator_collection_temporary) return $drop->factory->output === 'hash_string'
			? "call void @scpp_cursor_release_hash_result(ptr %field.slot)" : "call void @scpp_cursor_release_vector_result(ptr %field.slot)";
		if ($drop instanceof generator_iteration_pin) return "call void @{$this->owner('replace_shared')}(ptr %pin.slot, ptr null)";
		if ($drop instanceof generator_owner_slot) return "call void @scpp_cursor_clear_owner(ptr %owners.slot, i64 $drop->index, ptr @{$this->owner('replace_' . $drop->kind->value, false)})";
		if ($drop instanceof generator_text_slot) return "call void @scpp_cursor_clear_text(ptr %texts.slot, i64 $drop->index)";
		return "call void @drop_{$drop->record}()";
	}

	/** Write the selected string into its destination in the resumed frame. */
	private function cursor_text_write(generator_string_value $value, string $dest, string &$text, int &$serial): void
	{
		if ($value->operation !== null) {
			$this->cursor_operation($value->operation, $text, $serial, destination: $dest);
			return;
		}
		$this->uses_string_storage = true;
		$id = ++$serial;
		if ($value->bytes !== null) {
			$this->scalar_helpers['key_bytes'] = "declare void @scpp_string_assign_bytes(ptr, ptr, i64)\n";
			$call = "scpp_string_assign_bytes(ptr $dest, ptr " . $this->literal($value->bytes) . ', i64 ' . strlen($value->bytes) . ')';
		} else {
			$source = $value->slot === null ? '%buffer' : self::cursor_text_slot($value->slot, $text, $serial);
			$call = "scpp_string_replace(ptr $dest, ptr $source)";
		}
		$text .= "  invoke void @$call to label %written$id unwind label %failure\nwritten$id:\n";
	}

	/** A jump may cross several regions. A failed finalizer resumes cleanup at its parent. */
	private function cursor_transfer(generator_jump|generator_backedge $step, string &$text, int &$serial): void
	{
		foreach ($step->drops as $drop) {
			if ($drop instanceof generator_finalizer) {
				$text .= "  store i64 $drop->parent, ptr %live\n";
				$this->cursor_operation($drop->operation, $text, $serial);
			} elseif ($drop instanceof generator_handle_slot) {
				$ptr = $this->cursor_word_slot($drop->word, $text, $serial);
				$text .= "  call void @scpp_{$drop->storage}_drop(ptr $ptr)\n";
			} else $text .= '  ' . $this->cursor_drop($drop) . "\n";
		}
	}

	/** Expose the same borrowed addresses on close as on resume, without allocating a frame. */
	private function finalizer_frame(lowered_generator $generator): string
	{
		$text = "  %word.capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 3\n"
			. "  %capture.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n";
		if ($generator->contract->packed_captures()) $text .= "  %parameters = load ptr, ptr %capture.slot\n";
		elseif (in_array($generator->contract->capture_type, ['string', 'vector', 'hash'], true)) $text .= "  %buffer = load ptr, ptr %capture.slot\n";
		if ($generator->word_count()) $text .= "  %saved.words = getelementptr %cursor_frame, ptr %frame, i32 0, i32 8\n  %words = load ptr, ptr %saved.words\n";
		return $text;
	}

	/** Only destruction enforces the nonthrowing cursor boundary. */
	private function protected_close(string $name): string
	{
		$this->scalar_helpers['destructor_call'] = "declare void @scpp_destructor_call(ptr, ptr) nounwind\n";
		$this->scalar_helpers['cursor_finish'] = "declare void @scpp_cursor_finish(ptr, ptr, ptr)\n";
		return "define void @cursor_close_$name(ptr %frame) nounwind {\n"
			. "  call void @scpp_destructor_call(ptr @cursor_finish_$name, ptr %frame)\n  ret void\n}\n"
			. "define internal void @cursor_finish_$name(ptr %frame) {\n"
			. "  call void @scpp_cursor_finish(ptr %frame, ptr @cursor_drain_$name, ptr null)\n  ret void\n}\n"
			. "define internal void @cursor_drain_$name(ptr %frame) {\n";
	}

	/** Emit the producer resume dispatch and its idempotent close operation. */
	public function generator(lowered_generator $generator): void
	{
		if ($generator->contract->record_collection !== null) throw new \LogicException('LLVM generator record collection capture is unsupported');
		foreach ($generator->locals as $local) if ($local instanceof generator_record_range || $local instanceof generator_record_local) {
			throw new \LogicException('LLVM generator record traversal is unsupported');
		}
		$this->uses_cursors = true;
		$this->layouts += $generator->layouts;
		$name = $generator->contract->name;
		$this->defined['Q_cursor_next_' . $name] = $this->cursor_closes[$name] = true;
		$finish = $generator->has_finalizers ? "cursor_finish_$name" : "cursor_close_$name";
		$text = $generator->has_finalizers ? $this->protected_close($name) : "define void @cursor_close_$name(ptr %frame) nounwind {\n";
		$text .= "  %resume = load i64, ptr %frame\n  %closed = icmp eq i64 %resume, -1\n"
			. "  br i1 %closed, label %done, label %close\nclose:\n"
			. ($generator->has_finalizers ? '' : "  store i64 -1, ptr %frame\n")
			. ($generator->has_finalizers || $generator->has_handles() ? $this->finalizer_frame($generator) : '')
			. "  %live = getelementptr %cursor_frame, ptr %frame, i32 0, i32 1\n";
		if ($generator->text_count()) {
			$this->scalar_helpers['cursor_text'] = "declare void @scpp_cursor_init_text(ptr, i64)\ndeclare ptr @scpp_cursor_text_at(ptr, i64) nounwind\ndeclare void @scpp_cursor_clear_text(ptr, i64) nounwind\ndeclare void @scpp_cursor_drop_text(ptr) nounwind\n";
			$text .= "  %texts.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 9\n";
		}
		$owner_address = "  %owners.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 10\n";
		if ($generator->owner_count()) {
			$this->scalar_helpers['cursor_owners'] = "declare void @scpp_cursor_init_owners(ptr, i64)\ndeclare ptr @scpp_cursor_owner_at(ptr, i64) nounwind\ndeclare void @scpp_cursor_clear_owner(ptr, i64, ptr) nounwind\ndeclare void @scpp_cursor_drop_owners(ptr) nounwind\n";
			$text .= $owner_address;
		}
		$has_vector_result = false;
		$has_hash_result = false;
		$box_types = [];
		foreach ($generator->locals as $local) if ($local instanceof generator_collection_temporary) {
			$has_vector_result = true;
			if ($local->item === null) {
				$kind = $local->factory->output;
				$box_types[$kind] = true;
				$this->scalar_helpers[$kind . '_result_cursor'] = "declare ptr @scpp_cursor_{$kind}_result(ptr)\ndeclare void @scpp_cursor_release_{$kind}_result(ptr) nounwind\n";
			}
			if ($local->factory->output === 'hash_string') $has_hash_result = true;
		}
		if ($has_hash_result) $this->scalar_helpers['hash_result_cursor'] = "declare ptr @scpp_cursor_hash_result(ptr)\ndeclare void @scpp_cursor_release_hash_result(ptr) nounwind\n";
		if ($has_vector_result) {
			$this->scalar_helpers['vector_result_cursor'] = "declare ptr @scpp_cursor_vector_result(ptr)\ndeclare void @scpp_cursor_release_vector_result(ptr) nounwind\n";
			$text .= "  %field.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 5\n";
		}
		$serial = 0;
		foreach (array_reverse($generator->locals, true) as $i => $drop) {
			if ($drop instanceof generator_finalizer) {
				$drop_action = '';
				$this->cursor_operation($drop->operation, $drop_action, $serial, closing: true);
			} elseif ($drop instanceof generator_handle_slot) {
				$drop_action = '';
				$ptr = $this->cursor_word_slot($drop->word, $drop_action, $serial);
				$drop_action .= "  call void @scpp_{$drop->storage}_drop(ptr $ptr)";
			} elseif ($drop instanceof generator_collection_temporary) $drop_action = $this->cursor_drop($drop);
			elseif ($drop instanceof generator_iteration_pin) {
				$drop_action = "%pin$i = getelementptr %cursor_frame, ptr %frame, i32 0, i32 4\n  call void @{$this->owner('replace_shared')}(ptr %pin$i, ptr null)";
			} elseif ($drop instanceof generator_text_slot || $drop instanceof generator_owner_slot) $drop_action = $this->cursor_drop($drop);
			else {
				$this->destructor($drop);
				$drop_action = "call void @drop_{$drop->record}()";
			}
			$parent = $generator->parents[$i];
			$text .= "  %count$i = load i64, ptr %live\n  %active$i = icmp eq i64 %count$i, " . ($i + 1) . "\n  br i1 %active$i, label %drop$i, label %after$i\ndrop$i:\n"
				. "  store i64 $parent, ptr %live\n  $drop_action\n  br label %after$i\nafter$i:\n";
		}
		if ($generator->has_finalizers) $text .= "  store i64 -1, ptr %frame\n";
		$owner = $generator->contract->owner_capture();
		$packed = $generator->contract->packed_captures();
		$release = !$packed && ($owner !== null || $generator->contract->capture_type === 'record')
			? '  call void @' . $this->owner('drop_' . ($owner?->value ?? 'shared')) . "(ptr %capture)\n" : '';
		$collection = (isset(type_registry::BOXED_STORAGE[$generator->contract->capture_type]) || $generator->contract->capture_type === 'hash') ? $generator->contract->capture_type : 'vector';
		if (isset(type_registry::BOXED_STORAGE[$collection])) $box_types[$collection] = true;
		foreach ($box_types as $kind => $_) {
			$this->scalar_helpers[$kind . '_cursor'] = "declare void @scpp_cursor_drop_{$kind}(ptr) nounwind\ndeclare void @scpp_cursor_start_{$kind}(ptr)\ndeclare zeroext i1 @scpp_cursor_next_{$kind}(ptr, i1 zeroext)\ndeclare void @scpp_cursor_key_{$kind}(ptr, ptr)\n";
			if ($kind === $collection) $release = "  %buffer = load ptr, ptr %capture\n  call void @scpp_cursor_drop_{$collection}(ptr %buffer)\n";
		}
		if ($collection === 'hash' || $has_hash_result) {
			$this->scalar_helpers['hash_cursor'] = "declare void @scpp_cursor_drop_hash(ptr) nounwind\ndeclare void @scpp_cursor_start_hash(ptr)\ndeclare i1 @scpp_cursor_next_hash(ptr, i1 zeroext)\ndeclare i64 @scpp_cursor_current_hash(ptr) nounwind\ndeclare void @scpp_cursor_key_hash(ptr, ptr)\n";
			if ($collection === 'hash') $release = ($generator->has_finalizers ? "" : "  %buffer = load ptr, ptr %capture\n") . "  call void @scpp_cursor_drop_hash(ptr %buffer)\n";
		}
		if ($generator->contract->capture_type === 'vector') {
			$this->scalar_helpers['vector_cursor'] = "declare void @scpp_cursor_drop_vector(ptr) nounwind\ndeclare void @scpp_cursor_start_vector(ptr)\ndeclare i1 @scpp_cursor_next_vector(ptr)\ndeclare i64 @scpp_cursor_current_vector(ptr) nounwind\n";
			$release = ($generator->has_finalizers ? "" : "  %buffer = load ptr, ptr %capture\n") . "  call void @scpp_cursor_drop_vector(ptr %buffer)\n";
		}
		if ($generator->contract->capture_type === 'string') {
			$this->scalar_helpers['scpp_cursor_drop_string'] = "declare void @scpp_cursor_drop_string(ptr) nounwind\n";
			$release = ($generator->has_finalizers ? "" : "  %buffer = load ptr, ptr %capture\n") . "  call void @scpp_cursor_drop_string(ptr %buffer)\n";
		}
		if ($packed) {
			$this->scalar_helpers['cursor_words'] = "declare ptr @scpp_cursor_words(ptr, i64)\ndeclare void @scpp_cursor_drop_words(ptr) nounwind\n";
			$release = $generator->has_finalizers ? "" : "  %parameters = load ptr, ptr %capture\n";
			foreach (array_reverse($generator->contract->capture_types, true) as $position => $type) {
				$offset = $generator->contract->capture_offsets[$position];
				$slot = "%parameter$position";
				if (($kind = $generator->contract->owner_capture($position)) !== null)
					$drop = $this->owner('drop_' . $kind->value);
				elseif ($type === 'string') $drop = $this->declare_native_drop(type_registry::native_destructor('string'));
				else continue;
				$release .= "  $slot = getelementptr i64, ptr %parameters, i64 $offset\n  call void @$drop(ptr $slot)\n";
			}
			$release .= "  call void @scpp_cursor_drop_words(ptr %capture)\n";
		}
		if ($generator->word_count()) {
			$this->scalar_helpers['cursor_words'] = "declare ptr @scpp_cursor_words(ptr, i64)\ndeclare void @scpp_cursor_drop_words(ptr) nounwind\n";
			$text .= "  %words.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 8\n  call void @scpp_cursor_drop_words(ptr %words.slot)\n";
		}
		if ($generator->owner_count()) $text .= "  call void @scpp_cursor_drop_owners(ptr %owners.slot)\n";
		if ($generator->text_count()) $text .= "  call void @scpp_cursor_drop_text(ptr %texts.slot)\n";
		$text .= "  %capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n" . $release . "  store ptr null, ptr %capture\n  br label %done\ndone:\n  ret void\n}\n";
		$vector = !$packed && (isset(type_registry::BOXED_STORAGE[$generator->contract->capture_type]) || in_array($generator->contract->capture_type, ['vector', 'hash', 'string'], true))
			? "  %capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n  %buffer = load ptr, ptr %capture\n" : '';
		if ($packed) $vector .= "  %parameters.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n  %parameters = load ptr, ptr %parameters.slot\n";
		if ($has_vector_result || $owner !== null || $generator->contract->capture_type === 'record') {
			$vector .= $packed ? "  %capture.slot = getelementptr i64, ptr %parameters, i64 0\n"
				: "  %capture.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n";
			foreach (['current.slot' => 3, 'pin.slot' => 4, 'field.slot' => 5, 'pos.slot' => 6, 'limit.slot' => 7] as $slot => $index) {
				$vector .= "  %$slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 $index\n";
			}
		}
		foreach ($generator->states as $i => $state) {
			foreach ($state as $step) if ($step instanceof generator_record_temporary) $vector .= "  %temp$i = alloca %{$step->factory->output}\n";
		}
		$vector .= "  %word.capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 3\n";
		if ($generator->word_count()) {
			$vector .= "  %state = load i64, ptr %frame\n  %closed = icmp eq i64 %state, -1\n  br i1 %closed, label %done, label %ensure.words\nensure.words:\n"
				. "  %words.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 8\n  %words = invoke ptr @scpp_cursor_words(ptr %words.slot, i64 " . $generator->word_count() . ") to label %dispatch unwind label %failure\ndispatch:\n";
		}
		if ($generator->owner_count()) $vector .= $owner_address;
		if ($generator->text_count()) $vector .= "  %texts.slot = getelementptr %cursor_frame, ptr %frame, i32 0, i32 9\n";
		$key = $generator->contract->key_type !== null ? ', ptr %key' : '';
		$text .= "define i64 @fn_Q_cursor_next_$name(ptr %frame, ptr %out$key) personality ptr @__gxx_personality_v0 {\n"
			. $vector . "  %pc = load i64, ptr %frame\n  %live = getelementptr %cursor_frame, ptr %frame, i32 0, i32 1\n  switch i64 %pc, label %done [";
		foreach ($generator->states as $i => $_) $text .= " i64 $i, label %state$i";
		$text .= " ]\n";
		$live = $echo = $serial = 0;
		foreach ($generator->states as $i => $state) {
			$text .= "state$i:\n";
			if ($i === 0 && $generator->owner_count()) $text .= '  invoke void @scpp_cursor_init_owners(ptr %owners.slot, i64 ' . $generator->owner_count() . ") to label %owners.ready unwind label %failure\nowners.ready:\n";
			if ($i === 0 && $generator->text_count()) $text .= '  invoke void @scpp_cursor_init_text(ptr %texts.slot, i64 ' . $generator->text_count() . ") to label %texts.ready unwind label %failure\ntexts.ready:\n";
			foreach ($state as $step) {
				if ($step instanceof generator_finalizer) {
					$live = $step->live;
					$text .= "  store i64 $step->live, ptr %live\n";
				} elseif ($step instanceof generator_jump) {
					$this->cursor_transfer($step, $text, $serial);
					$text .= "  store i64 {$step->target->live}, ptr %live\n  br label %state{$step->target->state}\n";
				} elseif ($step instanceof generator_test) {
					$left = $this->cursor_word($step->left, $text, $serial);
					$right = $this->cursor_word($step->right, $text, $serial);
					$text .= "  %test$i = icmp $step->predicate i64 $left, $right\n  br i1 %test$i, label %state{$step->yes->state}, label %state{$step->no->state}\n";
				} elseif ($step === generator_exit::complete) $text .= "  call void @$finish(ptr %frame)\n  ret i64 0\n";
				elseif ($step instanceof generator_handle_slot) {
					$type = $step->storage;
					$init = 'scpp_field_init_' . $type;
					$this->runtime_calls[$init] = new lowered_runtime_call("scpp::$type", lowered_layout::NATIVE_POINTER_FIELDS[$type], [], new scalar_place('field', $type), native_access::construct);
					$this->scalar_helpers[$init] = "declare void @$init(ptr) nounwind\n";
					$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
					$ptr = $this->cursor_word_slot($step->word, $text, $serial);
					++$live;
					$text .= "  call void @$init(ptr $ptr)\n  store i64 $step->live, ptr %live\n";
				} elseif ($step instanceof generator_text_write) {
					$target = self::cursor_text_slot($step->target, $text, $serial);
					$this->cursor_text_write($step->value, $target, $text, $serial);
					if ($step->activate !== null) {
						++$live;
						$text .= "  store i64 $step->activate, ptr %live\n";
					}
				} elseif ($step instanceof generator_capture_replace) {
					$fn = $step->factory;
					$this->called[$fn->name] = $fn;
					$helper = 'scpp_cursor_replace_' . $collection;
					$this->scalar_helpers[$helper] = "declare void @$helper(ptr, ptr)\n";
					$ok = 'replaced' . ++$serial;
					$text .= "  invoke void @$helper(ptr %buffer, ptr @fn_$fn->name) to label %$ok unwind label %failure\n$ok:\n";
				} elseif ($step instanceof generator_iteration_write) {
					$ptr = $this->cursor_word_slot($step->slot, $text, $serial);
					$text .= in_array($generator->contract->capture_type, ['shared', 'record'], true) ? "  %item$i = load i64, ptr %current.slot\n" : "  %item$i = call i64 @scpp_cursor_current_{$collection}(ptr %buffer)\n";
					$text .= "  store i64 %item$i, ptr $ptr\n";
				} elseif ($step instanceof generator_call_statement) {
					$this->cursor_call($step->call, $text, $serial);
				} elseif ($step instanceof generator_operation && $step->signature->void) {
					$this->cursor_operation($step, $text, $serial);
				} elseif ($step instanceof generator_word_write) {
					$value = $this->cursor_word($step->value, $text, $serial);
					$ptr = $this->cursor_word_slot($step->slot, $text, $serial);
					$text .= "  store i64 $value, ptr $ptr\n";
				} elseif ($step instanceof generator_owner_write || $step instanceof generator_owner_yield) {
					$write = $step instanceof generator_owner_write;
					$source = $step->source;
					$kind = $write ? ($step->target?->kind ?? $generator->contract->owner_capture())->value : $generator->contract->value_type;
					$n = ++$serial;
					$acquired = 'null';
					if ($source instanceof generator_operation) {
						$acquired = "%acquired$n";
						$this->cursor_operation($source, $text, $serial, $acquired);
					} elseif ($source instanceof generator_owner_value) {
						$slot = $this->cursor_owner_slot($source->slot, $text, $serial);
						if ($source->require) $text .= "  invoke ptr @{$this->owner('require')}(ptr $slot) to label %present$n unwind label %failure\npresent$n:\n";
						$acquired = "%acquired$n";
						if ($kind === 'unique') $text .= "  $acquired = call ptr @{$this->owner('take')}(ptr $slot)\n";
						else $text .= "  %owner$n = load ptr, ptr $slot\n  $acquired = call ptr @{$this->owner('retain_' . $kind)}(ptr %owner$n)\n";
					}
					$dest = $write ? $this->cursor_owner_slot($step->target, $text, $serial) : '%out';
					if ($write && $step->activate !== null) {
						++$live;
						$text .= "  store ptr $acquired, ptr $dest\n  store i64 $step->activate, ptr %live\n";
					} else $text .= "  call void @{$this->owner('replace_' . $kind)}(ptr $dest, ptr $acquired)\n";
					if (!$write) $text .= "  store i64 " . ($i + 1) . ", ptr %frame\n  ret i64 1\n";
				} elseif ($step instanceof lowered_output) {
					$this->uses_output = true;
					++$echo;
					$text .= '  invoke void @scpp_output_bytes(ptr ' . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes)
						. ") to label %echo$echo unwind label %failure\necho$echo:\n";
				} elseif ($step instanceof generator_guard_activation) {
					$live = $step->live;
					$text .= "  store i64 $live, ptr %live\n";
				}
				elseif ($step instanceof generator_key) {
					if ($step->value instanceof generator_string_value) {
						$this->cursor_text_write($step->value, '%key', $text, $serial);
					} elseif ($step->value instanceof generator_box_key) {
						$source = '%buffer';
						if ($step->value->temporary) {
							$source = "%keytable$i";
							$text .= "  $source = load ptr, ptr %field.slot\n";
						}
						$text .= "  invoke void @scpp_cursor_key_{$step->value->kind}(ptr $source, ptr %key) to label %key$i unwind label %failure\nkey$i:\n";
					} elseif ($step->value === generator_vector_step::temporary_hash_key) {
						$text .= "  %keytable$i = load ptr, ptr %field.slot\n  invoke void @scpp_cursor_key_hash(ptr %keytable$i, ptr %key) to label %key$i unwind label %failure\nkey$i:\n";
					} elseif ($step->value === generator_vector_step::current_key && $collection === 'hash') {
						$text .= "  invoke void @scpp_cursor_key_{$collection}(ptr %buffer, ptr %key) to label %key$i unwind label %failure\nkey$i:\n";
					} elseif ($step->value === generator_vector_step::current_key) {
						$text .= "  %keyvalue$i = load i64, ptr %pos.slot\n  store i64 %keyvalue$i, ptr %key\n";
					} elseif ($step->value === generator_vector_step::yield_current) {
						$text .= in_array($generator->contract->capture_type, ['shared', 'record'], true) ? "  %keyvalue$i = load i64, ptr %current.slot\n" : "  %keyvalue$i = call i64 @scpp_cursor_current_{$collection}(ptr %buffer)\n";
						$text .= "  store i64 %keyvalue$i, ptr %key\n";
					} else {
						$key_value = $this->cursor_word($step->value, $text, $serial);
						if ($step->format_integer) {
							$this->scalar_helpers['cursor_decimal_key'] = "declare void @scpp_cursor_decimal_key(ptr, i64)\n";
							$text .= "  invoke void @scpp_cursor_decimal_key(ptr %key, i64 $key_value) to label %key$i unwind label %failure\nkey$i:\n";
						} else $text .= "  store i64 $key_value, ptr %key\n";
					}
				}
				elseif ($step instanceof generator_record_temporary) {
					++$live;
					$fn = $step->factory;
					$this->called[$fn->name] = $fn;
					$text .= "  %factory$i = invoke %$fn->output @fn_$fn->name() to label %created$i unwind label %failure\ncreated$i:\n"
						. "  store %$fn->output %factory$i, ptr %temp$i\n"
						. "  %held$i = invoke ptr @{$this->owner('value')}(ptr %temp$i, i64 ptrtoint (ptr getelementptr (%$fn->output, ptr null, i32 1) to i64)) to label %held$i.ok unwind label %failure\nheld$i.ok:\n"
						. "  store ptr %held$i, ptr %pin.slot\n  store i64 $step->live, ptr %live\n  br label %state" . ($i+1) . "\n";
				} elseif ($step instanceof generator_collection_temporary) {
					++$live;
					$fn = $step->factory;
					$this->called[$fn->name] = $fn;
					if ($fn->output === 'hash_string' || $step->item === null) {
						$kind = $fn->output === 'hash_string' ? 'hash' : $fn->output;
						$text .= "  %selected$i = invoke ptr @scpp_cursor_{$kind}_result(ptr @fn_$fn->name) to label %open$i unwind label %failure\nopen$i:\n"
							. "  store ptr %selected$i, ptr %field.slot\n  store i64 $step->live, ptr %live\n  invoke void @scpp_cursor_start_{$kind}(ptr %selected$i) to label %state" . ($i+1) . " unwind label %failure\n";
						continue;
					}
					$this->scalar_helpers['vec_size'] = "declare i64 @scpp_vec_size(ptr)\n";
					$text .= "  %selected$i = invoke ptr @scpp_cursor_vector_result(ptr @fn_$fn->name) to label %open$i unwind label %failure\nopen$i:\n"
						. "  store ptr %selected$i, ptr %field.slot\n  store i64 $step->live, ptr %live\n  store i64 0, ptr %pos.slot\n"
						. "  %limit$i = invoke i64 @scpp_vec_size(ptr %selected$i) to label %opened$i unwind label %failure\nopened$i:\n"
						. "  store i64 %limit$i, ptr %limit.slot\n  br label %state" . ($i+1) . "\n";
				} elseif ($step instanceof generator_field_end) {
					$text .= '  ' . $this->cursor_drop($step->loop) . "\n  store i64 {$step->loop->parent}, ptr %live\n";
				} elseif ($step instanceof generator_advance && $step->method !== null) {
					$fn = $step->method;
					$this->called[$fn->name] = $fn;
					$source = $step->field_loop instanceof generator_record_temporary ? '%pin.slot' : '%capture.slot';
					$key_arg = count($fn->inputs) === 3 ? 'ptr %pos.slot, ' : '';
					$text .= "  %receiver$i = invoke ptr @{$this->owner('require')}(ptr $source) to label %next$i unwind label %failure\nnext$i:\n"
						. "  %ready$i = invoke i64 @fn_$fn->name(ptr %current.slot, {$key_arg}ptr %receiver$i) to label %check$i unwind label %failure\n"
						. "check$i:\n  %produced$i = icmp ne i64 %ready$i, 0\n  br i1 %produced$i, label %state" . ($i+1) . ", label %state$step->exhausted\n";
				} elseif ($step instanceof generator_advance && $step->field_loop !== null) {
					$this->scalar_helpers['vec_next'] = "declare zeroext i1 @scpp_vec_next(ptr, ptr, i64, ptr)\n";
					if ($step->field_loop instanceof generator_collection_temporary && $step->field_loop->item === null) {
						$kind = $step->field_loop->factory->output;
						$keyed = $step->keyed ? 'true' : 'false';
						$text .= "  %src$i = load ptr, ptr %field.slot\n  %ready$i = invoke zeroext i1 @scpp_cursor_next_{$kind}(ptr %src$i, i1 zeroext $keyed) to label %check$i unwind label %failure\ncheck$i:\n  br i1 %ready$i, label %state" . ($i+1) . ", label %state$step->exhausted\n";
						continue;
					}
					$out = $step->field_loop instanceof generator_collection_temporary ? $this->cursor_word_slot($step->field_loop->item, $text, $serial) : '%current.slot';
					if ($step->field_loop instanceof generator_collection_temporary && $step->field_loop->factory->output === 'hash_string') {
						$keyed = $step->keyed ? 'true' : 'false';
						$text .= "  %src$i = load ptr, ptr %field.slot\n  %ready$i = invoke i1 @scpp_cursor_next_hash(ptr %src$i, i1 zeroext $keyed) to label %check$i unwind label %failure\ncheck$i:\n"
							. "  br i1 %ready$i, label %item$i, label %state$step->exhausted\nitem$i:\n  %item.word$i = call i64 @scpp_cursor_current_hash(ptr %src$i)\n  store i64 %item.word$i, ptr $out\n  br label %state" . ($i+1) . "\n";
						continue;
					}
					$text .= "  %src$i = load ptr, ptr %field.slot\n  %end$i = load i64, ptr %limit.slot\n"
						. "  %ready$i = invoke zeroext i1 @scpp_vec_next(ptr %src$i, ptr %pos.slot, i64 %end$i, ptr $out) to label %check$i unwind label %failure\n"
						. "check$i:\n  br i1 %ready$i, label %state" . ($i+1) . ", label %state$step->exhausted\n";
				} elseif ($step === generator_vector_step::clear_capture) {
					$this->scalar_helpers['cursor_clear_' . $collection] = "declare void @scpp_cursor_clear_{$collection}(ptr)\n";
					$label = 'cleared' . ++$serial;
					$text .= "  invoke void @scpp_cursor_clear_{$collection}(ptr %buffer) to label %$label unwind label %failure\n$label:\n";
				} elseif ($step === generator_vector_step::start) $text .= "  invoke void @scpp_cursor_start_{$collection}(ptr %buffer) to label %state" . ($i + 1) . " unwind label %failure\n";
				elseif ($step instanceof generator_advance) {
					$keyed = $collection !== 'vector' ? ', i1 zeroext ' . ($step->keyed ? 'true' : 'false') : '';
					$text .= "  %ready$i = invoke i1 @scpp_cursor_next_{$collection}(ptr %buffer$keyed) to label %check$i unwind label %failure\n"
					. "check$i:\n  br i1 %ready$i, label %state" . ($i+1) . ", label %state$step->exhausted\n";
				} elseif ($step instanceof generator_backedge) {
					$this->cursor_transfer($step, $text, $serial);
					$text .= "  store i64 $step->live, ptr %live\n  br label %state$step->target\n";
				} elseif ($step === generator_vector_step::temporary_hash_key) {
					$text .= "  %yield.table$i = load ptr, ptr %field.slot\n  invoke void @scpp_cursor_key_hash(ptr %yield.table$i, ptr %out) to label %yield$i unwind label %failure\nyield$i:\n"
						. "  store i64 " . ($i+1) . ", ptr %frame\n  ret i64 1\n";
				} elseif ($step instanceof generator_string_value) {
					$this->cursor_text_write($step, '%out', $text, $serial);
					$text .= "  store i64 " . ($i + 1) . ", ptr %frame\n  ret i64 1\n";
				} else {
					$value = $step;
					if ($step instanceof generator_word) $value = $this->cursor_word($step, $text, $serial);
					elseif ($step instanceof generator_inline_capture_field) {
						$value = "%value$i";
						$index = $step->layout->indices[$step->field];
						$text .= "  %slot$i = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n"
							. "  %owner$i = invoke ptr @{$this->owner('require')}(ptr %slot$i) to label %payload$i unwind label %failure\npayload$i:\n"
							. "  %field$i = getelementptr %{$step->layout->name}, ptr %owner$i, i32 0, i32 $index\n  $value = load i64, ptr %field$i\n";
					} elseif ($step === generator_scalar_step::capture) {
						$value = "%value$i";
						$text .= "  %scalar$i = getelementptr %cursor_frame, ptr %frame, i32 0, i32 3\n  $value = load i64, ptr %scalar$i\n";
					} elseif ($step === generator_vector_step::yield_current) {
						$value = "%value$i";
						$text .= in_array($generator->contract->capture_type, ['shared', 'record'], true) ? "  $value = load i64, ptr %current.slot\n" : "  $value = call i64 @scpp_cursor_current_{$collection}(ptr %buffer)\n";
					}
					if ($generator->contract->value_type === 'u8') {
						$id = "yield.byte$i";
						$text .= Llvm_Control::integer_range($id, $value, '0', '255', $this->cursor_integer_failure($id, 0));
						$text .= "  %byte$i = trunc i64 $value to i8\n  store i8 %byte$i, ptr %out\n";
					} else $text .= "  store i64 $value, ptr %out\n";
					$text .= "  store i64 " . ($i + 1) . ", ptr %frame\n  ret i64 1\n";
				}
			}
		}
		$this->uses_personality = true;
		$text .= "  call void @$finish(ptr %frame)\n  br label %done\ndone:\n  ret i64 0\nfailure:\n";
		$this->definitions .= $text . ($generator->has_finalizers
			? "  %exception = landingpad {ptr, i32} catch ptr null\n  %object = extractvalue {ptr, i32} %exception, 0\n"
				. "  call void @scpp_cursor_finish(ptr %frame, ptr @cursor_drain_$name, ptr %object)\n  unreachable\n}\n"
			: "  %exception = landingpad {ptr, i32} cleanup\n  call void @cursor_close_$name(ptr %frame)\n  resume {ptr, i32} %exception\n}\n");
	}
}
