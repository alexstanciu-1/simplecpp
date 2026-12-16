<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render the ordered actions supplied by lowering on a normal or exceptional edge. */
trait Llvm_Cleanup
{
	/** @var list<lowered_protection> */
	public array $handlers = [];
	public bool $in_task = false;
	public bool $has_landing_pad = false;

	/** @param lowered_cleanup_local[] $actions */
	public function drops(array $actions): string
	{
		$text = '';
		foreach ($actions as $local) $text .= $local->present === null
			? $this->drop_local($local) : $this->drop_optional_record($local);
		return $text;
	}

	/** Destroy live storage that has no presence condition. */
	private function drop_local(lowered_cleanup_local $local): string
	{
		if ($local->destructor instanceof native_destructor) {
			return "  call void @{$local->destructor->llvm_binding}(ptr %$local->name)\n";
		}
		if ($local->destructor instanceof inline_member_reset) {
			return "  call void @scpp_member_reset_{$local->destructor->value}(ptr %$local->name)\n";
		}
		return match ($local->destructor) {
			builtin_drop::result_vector_borrow, builtin_drop::result_vector_writable_borrow => "  call void @scpp_{$local->destructor->value}_drop(ptr %$local->name)\n",
			builtin_drop::fragment_session, builtin_drop::function_fragment, builtin_drop::process_channel, builtin_drop::nullable_process_channel, builtin_drop::process_handle, builtin_drop::process_output, builtin_drop::result_process_handle, builtin_drop::result_process_output, builtin_drop::mysqli_transaction_state, builtin_drop::mysqli_result, builtin_drop::result_or_bool_mysqli_result, builtin_drop::result_or_false_mysqli_result, builtin_drop::mysqli_stmt, builtin_drop::result_or_false_mysqli_stmt, builtin_drop::mysqli_cursor, builtin_drop::result_or_false_mysqli_cursor, builtin_drop::vector_bool_t, builtin_drop::vector_float64, builtin_drop::mysqli_batch, builtin_drop::mysqli_layout, builtin_drop::mysqli, builtin_drop::result_mysqli, builtin_drop::ui_app, builtin_drop::ui_window, builtin_drop::ui_event, builtin_drop::webview, builtin_drop::result_ui_app, builtin_drop::result_ui_window, builtin_drop::result_webview, builtin_drop::nullable_ui_window, builtin_drop::nullable_ui_event, builtin_drop::nullable_webview, builtin_drop::fcgi_listener, builtin_drop::fcgi_request, builtin_drop::fcgi_exchange, builtin_drop::nullable_fcgi_exchange, builtin_drop::curl_handle, builtin_drop::curl_response, builtin_drop::result_curl_handle, builtin_drop::result_or_false_curl_handle, builtin_drop::result_curl_response, builtin_drop::file_stream, builtin_drop::result_or_false_file_stream, builtin_drop::text_builder, builtin_drop::string_parts_builder, builtin_drop::unix_listener, builtin_drop::unix_connection, builtin_drop::file_stamp, builtin_drop::result_file_stamp, builtin_drop::file_pin_handle, builtin_drop::file_lock_handle, builtin_drop::result_file_pin_handle, builtin_drop::result_file_lock_handle, builtin_drop::json_parse_error, builtin_drop::json_document, builtin_drop::json_node, builtin_drop::result_json_document, builtin_drop::result_json_node, builtin_drop::nullable_json_parse_error, builtin_drop::json_pull_reader, builtin_drop::result_bool_t, builtin_drop::result_float64, builtin_drop::result_or_false_float64, builtin_drop::nullable_string, builtin_drop::exception, builtin_drop::result_int64, builtin_drop::result_dynamic, builtin_drop::result_mixed, builtin_drop::result_or_bool_vector_string, builtin_drop::result_string, builtin_drop::regex_nullable_offset_capture, builtin_drop::vector_vector_nullable_string, builtin_drop::vector_hash_nullable_string_string, builtin_drop::vector_vector_regex_offset_capture, builtin_drop::vector_hash_regex_offset_capture_string, builtin_drop::vector_vector_regex_nullable_offset_capture, builtin_drop::vector_hash_regex_nullable_offset_capture_string, builtin_drop::hash_vector_nullable_string_string, builtin_drop::hash_vector_regex_offset_capture_string, builtin_drop::hash_vector_regex_nullable_offset_capture_string, builtin_drop::vector_nullable_string, builtin_drop::vector_regex_nullable_offset_capture, builtin_drop::hash_nullable_string_string, builtin_drop::hash_regex_nullable_offset_capture_string, builtin_drop::hash_regex_offset_capture_string, builtin_drop::hash_mysqli_stmt_string, builtin_drop::regex_offset_capture, builtin_drop::vector_regex_offset_capture, builtin_drop::result_or_false_vector_regex_offset_capture, builtin_drop::result_or_false_mixed, builtin_drop::result_or_false_vector_string, builtin_drop::hash_string_int64, builtin_drop::hash_string_string, builtin_drop::result_or_false_hash_string_int64, builtin_drop::result_or_false_hash_string_string, builtin_drop::vector_vector_string, builtin_drop::vector_hash_string_string, builtin_drop::hash_vector_string_string, builtin_drop::result_or_false_vector_vector_string, builtin_drop::result_or_false_vector_hash_string_string, builtin_drop::result_vector_string, builtin_drop::vector_string, builtin_drop::result_or_bool_string, builtin_drop::nullable_hash_bool_t_string, builtin_drop::nullable_hash_uint16_string, builtin_drop::nullable_hash_int64_string, builtin_drop::nullable_hash_string_string, builtin_drop::nullable_vector_int64, builtin_drop::nullable_vector_string, builtin_drop::result_or_false_string, builtin_drop::pending, builtin_drop::mixed, builtin_drop::dynamic, builtin_drop::hash_string_vector, builtin_drop::hash_string_vector_string, builtin_drop::hash_integer_sequence, builtin_drop::hash_string_sequence, builtin_drop::hash_nested_string, builtin_drop::hash_nested_integer, builtin_drop::hash_string_integer_table_map, builtin_drop::hash_string_text_table, builtin_drop::hash_optional_text, builtin_drop::hash_integer_optional_text, builtin_drop::hash_integer_optional_vector, builtin_drop::hash_string_optional_vector, builtin_drop::hash_optional_word, builtin_drop::hash_string_optional_word, builtin_drop::hash_optional_text_table, builtin_drop::hash_string_observer_table, builtin_drop::hash_string_integer_owner_table, builtin_drop::hash_integer_observer_table, builtin_drop::hash_integer_grouped_owner_table, builtin_drop::hash_integer_name_owner_table, builtin_drop::hash_integer_flag_table, builtin_drop::optional_sequence, builtin_drop::optional_owner_hash, builtin_drop::hash_identity_cursor, builtin_drop::weak_identity_flags, builtin_drop::weak_identity_owners, builtin_drop::hash_string_owner_table, builtin_drop::hash_string_vector_table, builtin_drop::hash_nested, builtin_drop::hash_identity_owner, builtin_drop::hash_integer_owner, builtin_drop::hash_callable, builtin_drop::hash_owner, builtin_drop::hash_vector, builtin_drop::hash_string, builtin_drop::hash_byte, builtin_drop::hash_int64 => "  call void @scpp_{$local->destructor->value}_drop(ptr %$local->name)\n",
			builtin_drop::hash_weak_string, builtin_drop::hash_weak_integer, builtin_drop::hash_live_weak_string, builtin_drop::hash_live_weak_integer, builtin_drop::hash_weak_owner, builtin_drop::hash_live_weak_owner => "  call void @scpp_{$local->destructor->value}_drop(ptr %$local->name)\n",
			builtin_drop::hash_record, builtin_drop::hash_record_string => "  call void @scpp_{$local->receiver->type}_drop(ptr %$local->name)\n",
			builtin_drop::file_invocation, builtin_drop::file_attempt => "  call void @scpp_{$local->destructor->value}(ptr %$local->name)\n",
			builtin_drop::construction => "  call void @scpp_end_construction(ptr %$local->name)\n",
			builtin_drop::job_batch => "  call void @scpp_job_batch_drop(ptr %$local->name)\n",
			builtin_drop::sequence => "  call void @scpp_seq_drop(ptr %$local->name)\n",
			builtin_drop::vector => "  call void @scpp_vec_drop(ptr %$local->name)\n",
			builtin_drop::weak, builtin_drop::shared, builtin_drop::unique => "  call void @scpp_owner_drop_{$local->destructor->value}(ptr %$local->name)\n",
			default => $local->destructor instanceof lowered_cursor_contract ? "  call void @cursor_close_{$local->destructor->name}(ptr %$local->name)\n" : "  call void @" . ($local->finish_members ? 'finish_' : 'drop_') . "{$local->destructor->record}(" . ($local->destructor->needs_receiver() ? "ptr %$local->name" : "") . ")\n",
		};
	}

	/** Skip absent storage on both normal and exceptional exits. */
	private function drop_optional_record(lowered_cleanup_local $local): string
	{
		$label = $this->name('drop.optional');
		$present = $local->present->name;
		$receiver = $local->destructor->needs_receiver() ? "ptr %$local->name" : '';
		return "  %$label.flag = load i64, ptr %$present\n"
			. "  %$label.live = icmp ne i64 %$label.flag, 0\n"
			. "  br i1 %$label.live, label %$label, label %$label.done\n"
			. "$label:\n  store i64 0, ptr %$present\n"
			. "  call void @drop_{$local->destructor->record}($receiver)\n"
			. "  br label %$label.done\n$label.done:\n";
	}

	/** Form a cleanup-only landing pad when a call can unwind across live destructors. @param lowered_cleanup_local[] $actions */
	public function call(string $invocation, string $result, array $actions): string
	{
		$prefix = $result === '' ? '  ' : "  %$result = ";
		$drops = $this->drops($actions);
		if ($drops === '' && !$this->in_task && !$this->handlers) return $prefix . "call $invocation\n";
		$this->has_landing_pad = true;
		$edge = $this->name('unwind');
		$handler = $this->in_task ? "catch ptr null\n" . $drops . "  %$edge.object = extractvalue {ptr, i32} %$edge.ex, 0\n"
			. "  call void @scpp_task_failure(ptr %promise, ptr %$edge.object)\n  br label %complete\n"
			: "cleanup\n" . $drops . "  resume { ptr, i32 } %$edge.ex\n";
		if ($this->handlers) {
			$target = end($this->handlers);
			$drops = $this->unwind($target->handler, $actions);
			$handler = "catch ptr null\n" . $drops . "  %$edge.object = extractvalue {ptr, i32} %$edge.ex, 0\n"
				. "  call void @scpp_pending_capture(ptr %{$target->pending->name}, ptr %$edge.object)\n  br label %{$target->handler->name}\n";
		}
		return $prefix . "invoke $invocation to label %$edge.ok unwind label %$edge\n"
			. "$edge:\n  %$edge.ex = landingpad { ptr, i32 } $handler" . "$edge.ok:\n";
	}
}

/** Unit-local bytes for authored destructor output and source exception construction. */
trait Llvm_Cleanup_Unit
{
	private string $literal_definitions = '';
	private int $next_literal /** uint32 */ = 0;
	private bool $uses_string_storage = false;
	private bool $uses_repeat = false;
	/** @var array<string,string> Private native declarations used by scalar output and checked byte operations. */
	private array $scalar_helpers = [];
	private bool $uses_output = false;
	private bool $uses_echo = false;
	private bool $uses_throw = false;
	private bool $uses_personality = false;

	/** Declare a generated native destructor once in this unit. */
	private function declare_native_drop(native_destructor $drop): string
	{
		$binding = $drop->llvm_binding;
		$this->scalar_helpers[$binding] = "declare void @$binding(ptr) nounwind\n";
		return $binding;
	}

	private function literal(string $bytes): string
	{
		$name = '@literal.' . $this->next_literal++;
		$data = preg_replace_callback('/[^a-zA-Z0-9 ._\/-]/s', static fn($m) => sprintf('\\%02X', ord($m[0])), $bytes);
		$this->literal_definitions .= "$name = private unnamed_addr constant [" . (strlen($bytes) + 1) . " x i8] c\"$data\\00\"\n";
		return $name;
	}

	/** Define the nonthrowing cleanup target shared by all exits of this type. */
	public function destructor(lowered_destructor $drop): void
	{
		if (isset($this->defined_drops[$drop->record])) return;
		$this->defined_drops[$drop->record] = $drop;
		$this->layouts += $drop->receiver_layouts;
		$this->definitions .= "define internal void @drop_$drop->record(" . ($drop->needs_receiver() ? "ptr %self" : "") . ") nounwind {\n";
		if ($drop->callable !== null) {
			$this->called[$drop->callable->name] = $drop->callable;
			$this->scalar_helpers['destructor_call'] = "declare void @scpp_destructor_call(ptr, ptr) nounwind\n";
			$this->definitions .= "  call void @scpp_destructor_call(ptr @fn_{$drop->callable->name}, ptr %self)\n";
		}
		foreach ($drop->outputs as $i => $bytes) {
			if ($bytes instanceof lowered_drop_field) {
				$this->scalar_helpers['int'] = "declare void @scpp_output_int(i64)\n";
				$this->definitions .= "  %field$i = getelementptr %$drop->record, ptr %self, i32 0, i32 $bytes->index\n"
					. "  %value$i = load i64, ptr %field$i\n  call void @scpp_output_int(i64 %value$i)\n";
				continue;
			}
			$this->uses_echo = true;
			$this->definitions .= '  call void @scpp_cleanup_echo(ptr ' . $this->literal($bytes) . ', i64 ' . strlen($bytes) . ")\n";
		}
		$this->definitions .= "  ret void\n}\n";
	}

	/**
	 * Release a completed subobject's resources now. Its backing slots remain empty
	 * and valid for the ordinary storage guards, including partial-construction paths.
	 * @param array<string,string> $members
	 */
	private function completed_record(lowered_layout $layout, array $members): void
	{
		$name = $layout->name;
		if (isset($this->finished_records[$name])) return;
		$this->finished_records[$name] = true;
		$text = "define internal void @finish_$name(ptr %row) nounwind {\n  call void @drop_$name(ptr %row)\n";
		foreach ($members as $field => $kind) {
			$index = $layout->indices[$field];
			$reset = "scpp_member_reset_$kind";
			$this->scalar_helpers[$reset] = "declare void @$reset(ptr) nounwind\n";
			$text .= "  %f$index = getelementptr %$name, ptr %row, i32 0, i32 $index\n  call void @$reset(ptr %f$index)\n";
		}
		$this->definitions .= $text . "  ret void\n}\n";
	}

	private array $finished_records = [];

	/** Declare the native operations used by this unit’s cleanup and string expressions. */
	private function cleanup_declarations(): string
	{
		return $this->literal_definitions . ($this->uses_echo ? "declare void @scpp_cleanup_echo(ptr, i64) nounwind\n" : '')
			. ($this->uses_string_storage ? "declare i64 @scpp_string_size(ptr) nounwind\ndeclare i64 @scpp_string_compare(ptr, ptr) nounwind\ndeclare void @scpp_string_format_int64(ptr, i64)\ndeclare void @scpp_string_format_uint8(ptr, i64)\ndeclare void @scpp_string_format_bool(ptr, i64)\ndeclare void @scpp_string_copy(ptr, ptr)\ndeclare void @scpp_string_move(ptr, ptr) nounwind\ndeclare void @scpp_string_replace(ptr, ptr)\ndeclare void @scpp_string_append(ptr, ptr)\ndeclare void @scpp_string_bytes(ptr, ptr, i64)\ndeclare void @scpp_string_repeat(ptr, ptr, i64, i64)\ndeclare void @scpp_string_echo(ptr)\n" : '')
			. ($this->uses_repeat ? "declare void @scpp_output_repeat(ptr, i64, i64)\n" : '')
			. ($this->uses_output ? "declare void @scpp_output_bytes(ptr, i64)\n" : '')
			. implode('', $this->scalar_helpers)
			. ($this->uses_throw ? "declare void @scpp_cleanup_throw(ptr, i64, i64, ptr) noreturn\n" : '')
			. ($this->uses_personality ? "declare i32 @__gxx_personality_v0(...)\n" : '');
	}
}
