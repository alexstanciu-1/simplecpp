<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Emit normalized scalar instructions.
 * Stage 3 M06 separate scalar emission from the specialized provider dispatch.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_INTRINSICS)]
#[MigrationPending('M06')]
trait Llvm2_Instructions
{
	/** METHODS */
	/** Emit owner operations and checked arithmetic with the current cleanup edge. */
	private function operation(object $step): string
	{
		if ($step instanceof lowered_dump) return $this->structural_dump($step);
		if ($step instanceof lowered_root_result_error) return $this->root_result_error($step);
		if ($step instanceof lowered_runtime_call && $step->operation === 'worker.balanced_range') {
			return $this->balanced_segment_range($step);
		}
		if ($step instanceof lowered_segment_slot) return $this->caller_segment_slot($step);
		if ($step instanceof lowered_segment_value_slot && $this->function->signature->caller_vector_segment) {
			$id = self::operand($step->slot);
			return $this->caller_hash_item_address(self::operand($step->segment), self::operand($step->position), $id, $id, $step->key, $step->slot->type);
		}
		if ($step instanceof lowered_batch_create) return $this->each_batch_create($step);
		if ($step instanceof lowered_batch_entry) return $this->each_batch_entry($step);
		if ($step instanceof lowered_batch_finish) return $this->each_batch_finish($step);
		if ($step instanceof lowered_parallel_join) {
			return $step->batch ? $this->each_batch_snapshot($step) : $this->caller_vector_join($step);
		}
		if ($step instanceof lowered_cursor_open) {
			if ($step->contract->owned_word_capture || $step->contract->packed_typed_capture) return $this->cursor_open_owned_captures($step);
			if ($step->contract->owned_text_capture && $step->arguments) return $this->cursor_open_mixed_capture($step);
			$owner_capture = $step->contract->direct_owner_capture();
			if ($step->arguments || !in_array($step->contract->capture_types, $owner_capture ? [['shared'], ['weak']] : [[], ['i64'], ['string']], true)) {
				throw new \LogicException('Unsupported cursor capture');
			}
			if ($step->frame->cursor_producer !== $step->contract->name) throw new \LogicException('Mismatched cursor open plan');
			$type = $this->cursor_frame($step->frame->cursor_producer);
			$frame = self::operand($step->frame);
			$open = "  store $type zeroinitializer, ptr $frame\n";
			if ($step->capture === null) return $open;
			$id = '%capture.' . $this->next++;
			$value = self::operand($step->capture);
			$open .= "  $id = getelementptr $type, ptr $frame, i32 0, i32 2\n";
			if ($step->contract->owned_text_capture) {
				if (!$step->capture instanceof scalar_place || $step->capture->type !== 'string') throw new \LogicException('Invalid text capture');
				$ops = $this->text_ops();
				return $open . "  call void $ops.init(ptr $id)\n"
					. $this->encode_transfer($this->elements->text->move, $value, $id, "$id.move");
			}
			if (!$owner_capture) return $open . "  store i64 $value, ptr $id\n";
			if (!$step->capture instanceof scalar_place || $step->capture->type !== $step->contract->capture_type) {
				throw new \LogicException('Invalid owned cursor capture');
			}
			return $open . "  $id.owner = load ptr, ptr $value\n  store ptr $id.owner, ptr $id\n  store ptr null, ptr $value\n";
		}
		if ($step instanceof lowered_cursor_move) {
			if ($step->source->cursor_producer !== $step->destination->cursor_producer) throw new \LogicException('Mismatched cursor move plan');
			$type = $this->cursor_frame($step->source->cursor_producer);
			$closed = array_column($this->cursor_plan($step->source->cursor_producer)->slots, 'kind');
			foreach ($closed as $index => &$kind) {
				$kind = $this->cursor_slot_type($kind) . ($index === 0 ? ' -1' : ' zeroinitializer');
			}
			unset($kind);
			$closed = implode(', ', $closed);
			$id = '%cursor.move.' . $this->next++;
			return "  $id = load $type, ptr %{$step->source->name}\n  store $type $id, ptr %{$step->destination->name}\n"
				. "  store $type { $closed }, ptr %{$step->source->name}\n";
		}
		$id = '%op.' . $this->next++;
		if ($step instanceof lowered_derived_exception) return $this->allocate_derived_error($step, $id);
		if ($step instanceof lowered_exception_fields) return $this->derived_error_fields($step, $id);
		if ($step instanceof lowered_owner_construct && !$step->source && $step->to->type === 'sequence') {
			return $this->local_buffer($step->to, 'init');
		}
		if ($step instanceof lowered_owner_member) {
			$offset = $step->offset;
			$prefix = '';
			if (is_string($offset)) {
				$prefix = "  $id.offset = load i64, ptr %$offset\n";
				$offset = "$id.offset";
			}
			return $prefix . "  %{$step->address->name} = getelementptr i8, ptr %{$step->owner->name}, i64 $offset\n";
		}
		if ($step instanceof lowered_owner_construct && ($step->width !== null || $this->function->signature->shared?->record?->initializes_owner())) {
			// Only compact dense owners have a zero empty state and bytewise consuming transfer.
			$this->globals['memset'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
			$width = $step->width ?? "$id.width";
			$text = $step->width === null ? "  $width = load i64, ptr %init\n" : '';
			$empty = $step->to->name;
			if ($step->source) {
				$this->globals['memcpy'] = "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				$empty = $step->source->name;
				$text .= "  call void @llvm.memcpy.p0.p0.i64(ptr %{$step->to->name}, ptr %$empty, i64 $width, i1 false)\n";
				if ($step->terminal && $step->width !== null) return $text;
			}
			return $text . "  call void @llvm.memset.p0.i64(ptr %$empty, i8 0, i64 $width, i1 false)\n";
		}
		if ($step instanceof lowered_nullable_string_write) return $this->nullable_write($step, $id);
		if ($step instanceof lowered_field_lifetime && in_array($step->slot->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->builder_lifetime($step, $id);
		}
		if ($step instanceof lowered_member_init && in_array($step->slot->type, ['text_builder', 'string_parts_builder'], true)) {
			return $this->builder_init($step->slot->type, "%{$step->slot->name}");
		}
		if ($step instanceof lowered_member_init && isset(type_registry::NULLABLE_STORAGE[$step->slot->type])) {
			return '  call void ' . $this->nullable_ops($step->slot->type) . ".init(ptr %{$step->slot->name})\n";
		}
		if ($step instanceof lowered_field_commit) {
			return $this->commit_element($step->target, $step->source, $step->binding, $step->commit_word, $id);
		}
		if ($step instanceof lowered_layout_query) return $this->layout_query($step);
		if ($step instanceof lowered_string_format) return $this->format_word($step, $id);
		if ($step instanceof lowered_runtime_call && $step->abi !== null) {
			$plan = $step->abi;
			if ($plan['inputs'] === ['WritableRecord']) return $this->native_record_output($step, $id);
			if ($plan['output'] !== null) return $this->native_byte_output($step, $id);
			if ($step->arguments || ($step->result && $step->result->type !== 'i64') || $plan['args'] !== [] || $plan['result'] !== 'i64'
				|| $step->operation !== $plan['symbol'] || $plan['release'] || $plan['read'] || $plan['output'] || $plan['record']) {
				throw new \LogicException('Unsupported native observation projection');
			}
			$host = $this->external('call', ['call'=>[$step->operation, 'i64', []]]);
			return "  $id = call $host()\n" . ($step->result ? "  store i64 $id, ptr " . self::operand($step->result) . "\n" : '');
		}
		if ($step instanceof lowered_runtime_call && $step->constant_table) return $this->constant_read($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'entry.arguments') return $this->entry_arguments($step->result, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'entry.environment') return $this->entry_environment($step->result, $step->arguments[0]->value, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'process.current_rss_pages') return $this->process_current_rss_pages($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->declaration[0] ?? null,
			[Runtime_Requirements::PROCESS_CHILD, Runtime_Requirements::PROCESS_CHANNEL, Runtime_Requirements::PROCESS_FRAGMENT], true)) {
			return $this->process_child($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::PROCESS_SHELL) {
			return $this->process_shell($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'process.peak_rss_kib') return $this->process_peak_rss_kib($step, $id);
		if ($step instanceof lowered_runtime_call
			&& in_array($step->operation, [
				'regex.require_plain_match_flags', 'regex.require_named_rows_order', 'regex.require_named_columns_order',
				'regex.require_capture_output_flags',
				'regex.require_capture_rows_order', 'regex.require_capture_columns_order', 'regex.require_boxed_callback_flags',
				'regex.require_limit', 'regex.require_split_flags',
				'regex.require_filter_pattern', 'regex.require_filter_match', 'regex.require_callback_flags',
			], true)) {
			return $this->regex_validate_option($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'regex.pcre2_jit_available') {
			return $this->regex_jit_available($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'regex.pcre2_search') return $this->regex_search($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['regex.pcre2_numbered', 'regex.pcre2_named'], true)) {
			return $this->regex_captures($step, $id);
		}
		if ($step instanceof lowered_runtime_call && str_starts_with($step->operation, 'regex.pcre2_repeat_')) {
			return $this->regex_repeat($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'cooperative.resume_frame') return $this->cooperative_resume_frame($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === mysqli_id_slice_binding::SERVICE) {
			return $this->mysqli_id_slice($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === mysqli_retained_binding::SERVICE) {
			return $this->mysqli_retained_slots($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::MYSQLI_CURSOR) {
			return $this->mysqli_cursor_check($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'mysqli-connector-companion') {
			return $this->mysqli_connector($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'curl-lifecycle-companion') {
			return $this->curl_lifecycle($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.sleep_chunk') return $this->datetime_sleep_chunk($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.strtotime') return $this->datetime_strtotime($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.date_calendar') return $this->datetime_date_calendar($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'datetime-clock') return $this->datetime_clock($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'datetime.mktime') return $this->datetime_mktime($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['datetime.utc_calendar', 'datetime.local_calendar'], true)) {
			return $this->datetime_calendar($step, $id);
		}
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['filesystem.realpath', 'filesystem.stage', 'filesystem.read', 'filesystem.snapshot'], true)) {
			return $this->filesystem_owned_text($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::IO_UNIX) {
			return $this->io_unix($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::FCGI_HOST) {
			return $this->fcgi($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::UI_GTK) {
			return $this->ui_gtk($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::WEBVIEW_HOST) {
			return $this->webview_host($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'form.stderr_warning') return $this->form_stderr_warning($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'query.nan_warning') {
			$warning = "Warning: unexpected NAN value was coerced to string\n";
			$literal = $this->literal($warning);
			$write = $this->external('write');
			return "  call $write(i32 2, ptr $literal, i64 " . strlen($warning) . ")\n";
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'io.stdout_write') return $this->io_stdout_write($step, $id);
		if ($step instanceof lowered_runtime_call && in_array($step->declaration[0] ?? null, ['io-stream-owner-proof', Runtime_Requirements::IO_STREAM, Runtime_Requirements::IO_STDIO], true)) {
			return $this->io_stream_owner($step, $id);
		}
		if ($step instanceof lowered_runtime_call && in_array($step->operation, ['io.stdout_flush', 'io.stdout_error'], true)) {
			return $this->io_stdout_flag($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-scan-bridge') {
			return $this->filesystem_scan_call($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'filesystem.write') return $this->filesystem_write($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-status') return $this->filesystem_status($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::FILE_LOCK) {
			return $this->filesystem_lock($step, $id);
		}
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === Runtime_Requirements::FILE_PIN) {
			return $this->filesystem_pin($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'filesystem.stat_words') return $this->filesystem_stat_words($step, $id);
		if ($step instanceof lowered_runtime_call && ($step->declaration[0] ?? null) === 'filesystem-mutation') return $this->filesystem_mutation($step, $id);
		if ($step instanceof lowered_runtime_call && $step->operation === 'numeric.word_fingerprint') return $this->published_word_fingerprint($step, $id);
		if ($step instanceof lowered_inline_keyed_box) return $this->private_boxed_initializer($step, $id);
		if ($step instanceof lowered_inline_box_path_read) return $this->private_boxed_path_read($step, $id);
		if ($step instanceof lowered_inline_box_calculation) return $this->private_boxed_calculation($step, $id);
		if ($step instanceof lowered_inline_box_path_store) return $this->private_boxed_path_store($step, $id);
		if ($step instanceof lowered_runtime_call && str_starts_with($step->operation, 'boxed.json.')) {
			return $this->private_boxed_json_call($step, $id);
		}
		if ($step instanceof lowered_runtime_call && $step->operation === 'boxed.compare') {
			return $this->private_boxed_comparison($step, $id);
		}
		if ($step instanceof lowered_runtime_call && inline_box_type_definition::has_private_tables()
			&& ($text = $this->private_boxed_call($step, $id)) !== null) return $text;
		if ($step instanceof lowered_runtime_call && ($text = $this->published_builder($step, $id)) !== null) return $text;
		if ($step instanceof lowered_runtime_call && ($text = $this->published_text($step, $id)) !== null) return $text;
		if ($step instanceof lowered_runtime_call && $step->enum_cases !== null) return $this->enum_projection($step, $id);
		if ($step instanceof lowered_element) return $this->element($step, $id);
		if ($step instanceof collection_word_result) return "  store i64 " . self::operand($step->word) . ", ptr %out\n";
		if ($step instanceof lowered_slot_input) return $this->slot_input($step, $id);
		if ($step instanceof lowered_output || $step instanceof lowered_string_init || $step instanceof lowered_string_echo
			|| $step instanceof lowered_string_result || $step instanceof lowered_string_transfer || $step instanceof lowered_string_bytes
			|| $step instanceof lowered_literal_comparison || ($step instanceof lowered_member_init && $step->slot->type === 'string'))
			return $this->text_operation($step, $id);
		if ($step instanceof lowered_record_begin) return '';
		if ($step instanceof lowered_record_reset) return $this->cleanup_actions([$step->cleanup]);
		if ($step instanceof lowered_member_init && isset(type_registry::BOXED_STORAGE[$step->slot->type])) {
			$type = $this->inline_box_type($step->slot->type);
			return "  store $type zeroinitializer, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_member_init && $step->element !== null) {
			if ($step->slot->sparse) return "  store " . self::SPARSE . " zeroinitializer, ptr %{$step->slot->name}\n";
			$ops = $this->buffer_ops($step->element);
			return "  call void $ops.init(ptr %{$step->slot->name})\n";
		}
		if ($step instanceof lowered_sequence_assignment) {
			$plan = $this->elements->transfers($step->source)->for_operation($step->mode);
			return $this->encode_transfer($plan, '%' . $step->source->name, self::operand($step->destination), $id);
		}
		if ($step instanceof lowered_buffer_range) return $this->dense_range($step, $id);
		if ($step instanceof append_window) return $this->append_window($step);
		if ($step instanceof runtime_word_operation) return $this->word_operation($step, substr($id, 1));
		if ($step instanceof element_observation || $step instanceof element_comparison) {
			$args = $step instanceof element_observation ? "ptr %{$step->input->name}" : "ptr %{$step->left->name}, ptr %{$step->right->name}";
			return "  $id = call i64 %{$step->provider}($args) nounwind\n  store i64 $id, ptr %{$step->out->name}\n";
		}
		if ($step instanceof sparse_mutation) return $this->sparse_mutation($step, $id);
		if ($step instanceof collection_leaf) {
			return str_starts_with($step->op, 'sparse_') ? $this->sparse_leaf($step, $id) : $this->leaf($step, $id);
		}
		if ($step instanceof lowered_sequence_op) return $this->sequence($step, $id);
		if ($step instanceof lowered_union_init) {
			$type = $this->record_type($this->records[$step->slot->type]);
			return "  store $type zeroinitializer, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_projection) {
			$task = $this->function->task_frame;
			if (isset($task?->projections[$step->result->name]) || isset($task?->output_projections[$step->result->name])) return '';
			return $this->record_projection($step);
		}
		if ($step instanceof lowered_capture_descriptor) {
			return $step->load ? "  %$step->descriptor = load ptr, ptr %{$step->slot->name}\n"
				: "  store ptr %$step->descriptor, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_method_binding) {
			$this->imports[$step->target->link_identity()] = $step->target;
			$target = $this->function_address($step->target);
			return "  store ptr $target, ptr %{$step->slot->name}\n";
		}
		if ($step instanceof lowered_empty_field) return "  store ptr null, ptr %{$step->field->name}\n";
		if ($step instanceof lowered_callback_invoke) return $this->invoke_shared_callback($step, $id);
		if ($step instanceof lowered_owner_write) return $this->write_owner($step, $id);
		if ($step instanceof lowered_weak_control_word) return $this->weak_identity_word($step, $id);
		if ($step instanceof lowered_interface_lookup) return $this->interface_lookup($step, $id);
		if ($step instanceof lowered_object_access && $step->target !== null) return $this->typed_owner_access($step, $id);
		if ($step instanceof lowered_owner_require && $step->owner->exact_owner?->direct) {
			return "  $id = load ptr, ptr %{$step->owner->name}\n  $id.ok = icmp ne ptr $id, null\n"
				. $this->guard("$id.ok", 'ownership_empty_access')
				. ($step->result ? "  %{$step->result->name} = getelementptr i8, ptr $id, i64 0\n" : '');
		}
		if ($step instanceof lowered_owner_require || ($step instanceof lowered_object_access && $step->target === null)) {
			$this->ownership();
			$access = $step instanceof lowered_object_access;
			$diagnostic = match (true) {
				$access => 'invalid_object_cast',
				$step->callable => 'empty_owner',
				default => 'ownership_empty_access',
			};
			return "  $id = load ptr, ptr %{$step->owner->name}\n  $id.ok = icmp ne ptr $id, null\n"
				. $this->guard("$id.ok", $diagnostic)
				. (!$access && $step->result ? "  %{$step->result->name} = getelementptr %control, ptr $id, i32 1\n" : '');
		}
		if ($step instanceof lowered_owner_constructed) {
			if ($step->owner->exact_owner?->direct) return '';
			$this->ownership();
			return "  $id = load ptr, ptr %{$step->owner->name}\n"
				. "  $id.flag = getelementptr %control, ptr $id, i32 0, i32 2\n  store i32 1, ptr $id.flag\n";
		}
		if ($step instanceof integer_quotient) {
			return $this->quotient($id, self::operand($step->left), self::operand($step->right), $step->remainder, false)
				. "  store i64 $id, ptr %{$step->out->name}\n";
		}
		throw new \RuntimeException('runtime_2 unsupported operation ' . $step::class);
	}

	/** An owned capture field points into the control's tail. All other fields are inline. */
	private function record_projection(lowered_projection $step): string
	{
		$type = $this->record_type($step->layout);
		$place = '%' . $step->result->name;
		$address = "getelementptr $type, ptr %{$step->base->name}, i32 0, i32 $step->index";
		if (isset($step->layout->element_captures[$step->field])) {
			return "  $place.slot = $address\n  $place = load ptr, ptr $place.slot\n";
		}
		return "  $place = $address\n";
	}

	/**
	 * Split fallible calls before exposing their ordinary result.
	 * Stage 3 M06 route ordinary and generic scalar opcodes through shared instruction actions.
	 */
	#[Migrated('M06')]
	#[Action('instruction')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	private function instruction(scalar_instruction $step): string
	{
		$id = '%' . $step->result;
		$args = $step->arguments;
		if (in_array($step->op, [scalar_opcode::wait_child, scalar_opcode::await_child, scalar_opcode::timer], true)) return $this->word_frame_operation($step);
		if ($step->op->is_boxed()) return $this->inline_box_instruction($step);
		if ($this->function->signature->caller_vector_segment
			&& in_array($step->op, [scalar_opcode::segment_read, scalar_opcode::segment_size, scalar_opcode::segment_write], true)) {
			return $this->caller_segment_access($step, $id);
		}
		if ($this->function->signature->caller_vector_segment
			&& in_array($step->op, [scalar_opcode::segment_next, scalar_opcode::segment_key, scalar_opcode::segment_value], true)) {
			return $this->caller_hash_segment_access($step, $id);
		}
		if (in_array($step->op, [scalar_opcode::worker_limit, scalar_opcode::each_bound], true)) {
			$cap = self::operand($args[0]);
			[$comparison, $diagnostic] = $step->op === scalar_opcode::worker_limit
				? ['sgt', 'Group workers must be positive'] : ['sge', 'each bound must be nonnegative'];
			return "  $id = add i64 $cap, 0\n  $id.valid = icmp $comparison i64 $id, 0\n"
				. $this->checked("$id.valid", $diagnostic);
		}
		if (in_array($step->op, [scalar_opcode::error_assign, scalar_opcode::collection_assign, scalar_opcode::collection_move_replace], true)
			&& in_array($args[0]->type, ['text_builder', 'string_parts_builder'], true)) {
			$plan = $this->elements->transfers($args[1])->for_operation($step->op);
			return $this->encode_transfer($plan, '%' . $args[1]->name, self::operand($args[0]), '%builder.' . $this->next++);
		}
		if ($step->op === scalar_opcode::call) return $this->emit_call($step, $id);
		if (($nullable = $this->nullable_instruction($step, $id)) !== null) return $nullable;
		if (($result = $this->indirect_result_instruction($step, $id)) !== null) return $result;
		if (($result = $this->word_result_instruction($step, $id)) !== null) return $result;
		if (($error = $this->root_error_instruction($step, $id)) !== null) return $error;
		$a = self::operand($args[0] ?? 0);
		$b = self::operand($args[1] ?? 0);
		switch ($step->op) {
			case scalar_opcode::file_enter:
				$this->globals['file_states'] = "@r2.files = hidden thread_local(localexec) global ptr null\n";
				$prior = '%invocation.' . $this->next++;
				return "  $prior = load ptr, ptr @r2.files\n  store ptr $prior, ptr $a\n  store ptr $b, ptr @r2.files\n";
			case scalar_opcode::file_try:
				$this->globals['file_states'] ??= "@r2.files = external hidden thread_local(localexec) global ptr\n";
				// Claim before argument evaluation. State 2 skips both arguments and body.
				return "  $id.table = load ptr, ptr @r2.files\n  $id.slot = getelementptr i8, ptr $id.table, i64 $b\n"
					. "  $id.state = load i8, ptr $id.slot\n  $id.valid = icmp ne i8 $id.state, 1\n"
					. $this->checked("$id.valid", 'Recursive require_once')
					. "  $id.run = icmp eq i8 $id.state, 0\n  $id.claim = select i1 $id.run, i8 1, i8 2\n"
					. "  store i8 $id.claim, ptr $id.slot\n  store ptr $id.slot, ptr $a\n  $id = zext i1 $id.run to i64\n";
			case scalar_opcode::file_finish:
				$slot = '%attempt.' . $this->next++;
				return "  $slot = load ptr, ptr $a\n  store i8 2, ptr $slot\n";
			case scalar_opcode::union_require:
				$active = '%active.' . $this->next++;
				return "  $active = icmp eq i64 $a, $b\n" . $this->checked($active, 'inactive_union_member');
			case scalar_opcode::bytes_index:
				// Logical extent is independent of row stride, including the backing byte for an empty row.
				return "  $id.valid = icmp ult i64 $b, $args[2]\n" . $this->checked("$id.valid", 'sequence_index_out_of_range')
					. "  $id.offset = mul nuw i64 $b, $args[3]\n  $id = getelementptr i8, ptr $a, i64 $id.offset\n";
			case scalar_opcode::byte_load:
				return "  $id.byte = load i8, ptr $a\n  $id = zext i8 $id.byte to i64\n";
			case scalar_opcode::byte_store:
				$byte = '%byte.' . $this->next++;
				return "  $byte = trunc i64 $b to i8\n  store i8 $byte, ptr $a\n";
			case scalar_opcode::bytes_zero:
				$this->globals['memset'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
				return "  call void @llvm.memset.p0.i64(ptr $a, i8 0, i64 $b, i1 false)\n";
			case scalar_opcode::bytes_copy:
				$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				return "  call void @llvm.memmove.p0.p0.i64(ptr $a, ptr $b, i64 $args[2], i1 false)\n";
			case scalar_opcode::carrier_checked:
			case scalar_opcode::coalesce_checked:
				return "  $id.live = icmp ne i64 $a, 0\n" . $this->guard("$id.live", $step->op === scalar_opcode::coalesce_checked
						? 'coalesce_selected_branch_has_no_usable_value_domain' : 'carrier_no_value')
					. "  $id = add i64 $b, 0\n";
			case scalar_opcode::owner_present:
				return "  $id.handle = load ptr, ptr $a\n  $id.live = icmp ne ptr $id.handle, null\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::owner_same:
			case scalar_opcode::error_owner_same:
				return "  $id.left = load ptr, ptr $a\n  $id.right = load ptr, ptr $b\n"
					. "  $id.equal = icmp eq ptr $id.left, $id.right\n  $id = zext i1 $id.equal to i64\n";
			case scalar_opcode::string_set:
				return $this->text_call('write_at', [$a, $b, self::operand($args[2])]);
			case scalar_opcode::string_at:
				return $this->text_call('read_at', [$a, $b], $step->result);
			case scalar_opcode::string_compare:
				return $this->text_call('compare_bytes', [$a, $b], $step->result);
			case scalar_opcode::string_truth:
				return $this->text_call('truth', [$a], $step->result);
			case scalar_opcode::string_size:
				return $this->text_call('size_of', [$a], $step->result);
			case scalar_opcode::checked_integer:
			case scalar_opcode::float_to_integer:
			case scalar_opcode::truncate_integer:
			case scalar_opcode::shift_left:
			case scalar_opcode::shift_right:
				return $this->integer_width_operation($step, $id, $a);
			case scalar_opcode::exit_check:
				return $this->bounds($a) . "  $id = add i64 $a, 0\n";
			case scalar_opcode::echo_php_bool:
				$id = '%bool.' . $this->next++;
				$yes = $this->literal('true');
				$no = $this->literal('false');
				return "  $id.truth = icmp ne i64 $a, 0\n  $id.data = select i1 $id.truth, ptr $yes, ptr $no\n"
					. "  $id.length = select i1 $id.truth, i64 4, i64 5\n" . $this->output_bytes("$id.data", "$id.length", $id);
			case scalar_opcode::echo_int:
				return $this->print_word($a);
			case scalar_opcode::echo_uint:
				return $this->print_word($a, unsigned: true);
			case scalar_opcode::error_init:
				return "  store i64 0, ptr $a\n";
			case scalar_opcode::pending_matches:
				return $this->match_language_error($args[0], $args[1], $args[2] ?? null, $id);
			case scalar_opcode::pending_rethrow:
				$state = '%resume.' . $this->next++;
				return "  $state = load i64, ptr $a\n  store i64 0, ptr $a\n" . $this->propagate($state);
			case scalar_opcode::is_zero:
				return "  $id.test = icmp eq i64 $a, 0\n  $id = zext i1 $id.test to i64\n";
			case scalar_opcode::argument_count:
				$this->requirements->need('entry');
				$this->globals['argc'] ??= "@r2.argc = external hidden global i32\n";
				return "  $id.argc = load i32, ptr @r2.argc, align 4\n  $id = sext i32 $id.argc to i64\n";
			case scalar_opcode::sign:
				return "  $id.pos = icmp sgt i64 $a, $b\n  $id.neg = icmp slt i64 $a, $b\n"
					. "  $id.base = select i1 $id.pos, i64 1, i64 0\n  $id = select i1 $id.neg, i64 -1, i64 $id.base\n";
			case scalar_opcode::integer_true_divide:
				return $this->real_quotient($id, $a, $b);
			case scalar_opcode::integer_floor_divide:
			case scalar_opcode::integer_floor_remainder:
				return $this->quotient($id, $a, $b, $step->op === scalar_opcode::integer_floor_remainder, true);
			case scalar_opcode::integer_power:
				return $this->integer_power($id, $a, $b);
			case scalar_opcode::float_power:
				return $this->float_power($id, $a, $b, $args[2] === 1);
			case scalar_opcode::float_remainder:
			case scalar_opcode::float_floor_remainder:
				return $this->float_remainder($id, $a, $b, $step->op === scalar_opcode::float_floor_remainder);
			case scalar_opcode::float_compare:
				return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
					. "  $id.ordered = fcmp ord double $id.a, $id.b\n" . $this->guard("$id.ordered", 'unordered_comparison')
					. "  $id.gt = fcmp ogt double $id.a, $id.b\n  $id.lt = fcmp olt double $id.a, $id.b\n"
					. "  $id.pos = zext i1 $id.gt to i64\n  $id.neg = zext i1 $id.lt to i64\n  $id = sub i64 $id.pos, $id.neg\n";
			case scalar_opcode::float_divide:
			case scalar_opcode::float_add:
			case scalar_opcode::float_subtract:
			case scalar_opcode::float_multiply:
				return $this->float_binary($step->op, $id, $a, $b);
			case scalar_opcode::integer_to_float:
				return $this->integer_to_float($id, $a);
		}
		return $this->integer_binary($step->op, $id, $a, $b);
	}

	/** Encode the selected overflow convention for ordinary, boxed and resumed word operands. */
	private function integer_binary(scalar_opcode $operation, string $id, string $a, string $b): string
	{
		$op = match ($operation) {
			scalar_opcode::add => 'add nsw',
			scalar_opcode::subtract => 'sub nsw',
			scalar_opcode::multiply => 'mul nsw',
			scalar_opcode::wrapping_add => 'add',
			scalar_opcode::wrapping_subtract => 'sub',
			scalar_opcode::wrapping_multiply => 'mul',
			scalar_opcode::bit_xor => 'xor',
			scalar_opcode::bit_and => 'and',
			scalar_opcode::bit_or => 'or',
			default => throw new \RuntimeException("runtime_2 unsupported instruction {$operation->name}"),
		};
		return "  $id = $op i64 $a, $b\n";
	}

	/** Decode normalized binary64 words only on the active arithmetic edge. */
	private function float_binary(scalar_opcode $operation, string $id, string $a, string $b): string
	{
		$op = match ($operation) {
			scalar_opcode::float_add => 'fadd',
			scalar_opcode::float_subtract => 'fsub',
			scalar_opcode::float_multiply => 'fmul',
			scalar_opcode::float_divide => 'fdiv',
		};
		// Both signed zeros fail. An unordered comparison permits a NaN divisor.
		$check = $operation === scalar_opcode::float_divide
			? "  $id.valid = fcmp une double $id.b, 0.0\n" . $this->guard("$id.valid", 'division_by_zero') : '';
		return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n" . $check
			. "  $id.fp = $op double $id.a, $id.b\n  $id = bitcast double $id.fp to i64\n";
	}

	private function integer_to_float(string $id, string $a): string
	{
		return "  $id.fp = sitofp i64 $a to double\n  $id = bitcast double $id.fp to i64\n";
	}

	/** Stage 3 M06 use the same signed or unsigned extension for ordinary and generic loads. */
	#[Migrated('M06')]
	#[Action('integer_widen')]
	#[Consumes(Contract::PHYSICAL_CONVERSION)]
	#[Produces(Contract::LLVM_IR)]
	private static function integer_widen(scalar_load $step): string
	{
		$width = 'i' . $step->narrow_bits;
		if ($width !== self::narrow($step->place->type)) throw new \LogicException('Mismatched integer load width');
		$extend = $step->sign_extend ? 'sext' : 'zext';
		return "  %$step->result.raw = load $width, ptr %{$step->place->name}\n  %$step->result = $extend $width %$step->result.raw to i64\n";
	}
}
