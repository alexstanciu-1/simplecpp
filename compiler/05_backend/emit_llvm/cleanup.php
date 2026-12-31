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
	/** @var array<string,string> Identical cleanup-only exits within this function share a landing pad. */
	private array $resume_pads = [];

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
		if (($local->destructor === builtin_drop::sequence || $local->destructor === inline_member_reset::buffer) && $local->receiver->buffer !== null) {
			if ($local->receiver->sparse) {
				return '  call ' . $this->unit->owner_operation($local->receiver->buffer, 'drop', "ptr %$local->name", true) . "\n";
			}
			if ($local->receiver->inline_slots) return '  call ' . $this->unit->inline_drop($local->receiver->buffer, "%$local->name") . "\n";
			$kind = compact_buffer::provider($local->receiver->buffer);
			$args = "ptr @g_buffer_$kind, ptr %$local->name";
			return '  call ' . $this->buffer_call($local->receiver, 'drop', $args) . "\n";
		}
		if ($local->destructor instanceof lowered_descriptor_drop) {
			return Llvm_Generic_Lifetime::drop($this->unit, $local, $local->activate_result ? $this->name('drop.result') : '');
		}
		if ($local->destructor instanceof native_destructor) {
			if ($local->receiver->aggregate !== null && field_lifetime::guarded($local->receiver->type)) {
				$live = $this->field_live($local->name);
				if ($live === false) return '';
				if ($live === null) return "  call void @scpp_{$local->receiver->type}_slot_drop(ptr %$local->name)\n";
			}
			return "  call void @{$this->unit->binding($local->destructor->llvm_binding)}(ptr %$local->name)\n";
		}
		if ($local->destructor === inline_member_reset::slot) {
			return "  call void @scpp_{$local->receiver->type}_slot_drop(ptr %$local->name)\n";
		}
		if ($local->destructor instanceof inline_member_reset) {
			$this->unit->binding("scpp_member_reset_{$local->destructor->value}");
			return "  call void @scpp_member_reset_{$local->destructor->value}(ptr %$local->name)\n";
		}
		if ($local->destructor instanceof lowered_cursor_contract) return "  call void @cursor_close_{$local->destructor->name}(ptr %$local->name)\n";
		if ($local->destructor instanceof lowered_destructor) {
			return "  call void @" . ($local->finish_members ? 'finish_' : 'drop_') . "{$local->destructor->record}(" . ($local->destructor->needs_receiver() ? "ptr %$local->name" : "") . ")\n";
		}
		$kind = $local->destructor;
		if ($local->receiver->exact_owner) {
			$release = $this->unit::exact_release($local->receiver);
			return "  call void @{$this->unit->owner('exact_drop_' . $kind->value)}(ptr %$local->name$release)\n";
		}
		$binding = $kind->is_owner() ? $this->unit->owner('drop_' . $kind->value) : match ($kind) {
			builtin_drop::hash_record, builtin_drop::hash_record_string => "scpp_{$local->receiver->type}_drop",
			builtin_drop::file_invocation, builtin_drop::file_attempt => "scpp_{$kind->value}",
			builtin_drop::construction => 'scpp_end_construction',
			builtin_drop::sequence => 'scpp_seq_drop',
			builtin_drop::vector => 'scpp_vec_drop',
			default => "scpp_{$kind->value}_drop",
		};
		if (!$kind->is_owner()) $this->unit->binding($binding);
		return "  call void @$binding(ptr %$local->name)\n";
	}

	/** Skip absent storage on both normal and exceptional exits. */
	private function drop_optional_record(lowered_cleanup_local $local): string
	{
		$label = $this->name('drop.optional');
		$present = $local->present->name;
		$reset = $local->clear_presence ? "  store i64 0, ptr %$present\n" : '';
		$receiver = $local->destructor->needs_receiver() ? "ptr %$local->name" : '';
		return "  %$label.flag = load i64, ptr %$present\n"
			. "  %$label.live = icmp ne i64 %$label.flag, 0\n"
			. "  br i1 %$label.live, label %$label, label %$label.done\n"
			. "$label:\n$reset"
			. "  call void @drop_{$local->destructor->record}($receiver)\n"
			. "  br label %$label.done\n$label.done:\n";
	}

	/** Form a cleanup-only landing pad when a call can unwind across live destructors. @param lowered_cleanup_local[] $actions */
	public function call(string $invocation, string $result, array $actions): string
	{
		$prefix = $result === '' ? '  ' : "  %$result = ";
		$target = end($this->handlers);
		$drops = $target ? $this->unwind($target->handler, $actions) : $this->drops($actions);
		if ($drops === '' && !$this->in_task && !$target) return $prefix . "call $invocation\n";
		$this->has_landing_pad = true;
		$edge = $this->name('unwind');
		if ($target) {
			$handler = "catch ptr null\n" . $drops . "  %$edge.object = extractvalue {ptr, i32} %$edge.ex, 0\n"
				. "  call void @scpp_pending_capture(ptr %{$target->pending->name}, ptr %$edge.object)\n  br label %{$target->handler->name}\n";
		} elseif ($this->in_task) {
			$handler = "catch ptr null\n" . $drops . "  %$edge.object = extractvalue {ptr, i32} %$edge.ex, 0\n"
				. "  call void @scpp_task_failure(ptr %promise, ptr %$edge.object)\n  br label %complete\n";
		} else {
			// Compare actual releases including their SSA operands and completion decisions.
			if (isset($this->resume_pads[$drops])) {
				$pad = $this->resume_pads[$drops];
				return $prefix . "invoke $invocation to label %$edge.ok unwind label %$pad\n$edge.ok:\n";
			}
			$this->resume_pads[$drops] = $edge;
			$handler = "cleanup\n" . $drops . "  resume { ptr, i32 } %$edge.ex\n";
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
	/** @var array<string,string> Private native declarations used by scalar output and checked byte operations. */
	private array $scalar_helpers = [];
	private bool $uses_output = false;
	private bool $uses_echo = false;
	private bool $uses_throw = false;
	private bool $uses_personality = false;

	/** Generic scratch can own a private range even when collection storage uses native vectors. */
	public function declare_private_discard(): string
	{
		$binding = $this->binding('scpp_buffer_discard_one', 'compact-buffers');
		$this->scalar_helpers[$binding] = "declare void @$binding(ptr, ptr) nounwind\n";
		return $binding;
	}

	/** Declare a generated native destructor once in this unit. */
	private function declare_native_drop(native_destructor $drop, ?string $storage = null): string
	{
		$binding = $drop->llvm_binding;
		$this->scalar_helpers[$storage ?? $binding] = "declare void @$binding(ptr) nounwind\n";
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
			$this->binding('scpp_destructor_call', 'destructor-call');
			$this->scalar_helpers['destructor_call'] = "declare void @scpp_destructor_call(ptr, ptr) nounwind\n";
			$this->definitions .= "  call void @scpp_destructor_call(ptr @fn_{$drop->callable->name}, ptr %self)\n";
		}
		foreach ($drop->outputs as $i => $bytes) {
			if ($bytes instanceof lowered_drop_field) {
				$this->binding('scpp_output_int', 'integer-output');
				$this->scalar_helpers['int'] = "declare void @scpp_output_int(i64)\n";
				$this->definitions .= "  %field$i = getelementptr %$drop->record, ptr %self, i32 0, i32 $bytes->index\n"
					. "  %value$i = load i64, ptr %field$i\n  call void @scpp_output_int(i64 %value$i)\n";
				continue;
			}
			$this->binding('scpp_cleanup_echo', 'text-output');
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
			$reset = $this->binding("scpp_member_reset_$kind");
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
			. ($this->uses_string_storage ? "declare i64 @scpp_string_size(ptr) nounwind\ndeclare i64 @scpp_string_compare(ptr, ptr) nounwind\ndeclare void @scpp_string_format_int64(ptr, i64)\ndeclare void @scpp_string_format_uint8(ptr, i64)\ndeclare void @scpp_string_format_bool(ptr, i64)\ndeclare void @scpp_string_copy(ptr, ptr)\ndeclare void @scpp_string_move(ptr, ptr) nounwind\ndeclare void @scpp_string_replace(ptr, ptr)\ndeclare void @scpp_string_append(ptr, ptr)\ndeclare void @scpp_string_bytes(ptr, ptr, i64)\ndeclare void @scpp_string_echo(ptr)\n" : '')
			. ($this->uses_output ? "declare void @scpp_output_bytes(ptr, i64)\n" : '')
			. implode('', $this->scalar_helpers)
			. ($this->uses_throw ? "declare void @$this->literal_failure(ptr, i64, i64, ptr) noreturn\n" : '')
			. ($this->uses_personality ? "declare i32 @__gxx_personality_v0(...)\n" : '');
	}
}
