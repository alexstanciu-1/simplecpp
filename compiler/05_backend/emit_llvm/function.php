<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/structured.php';

/** Render individual function definitions and their operands. */
trait Scalar_Llvm_Function
{
	use Llvm_Boxes;

	/** Emit the prepared operations and terminator for one function. */
	private function definition(scalar_function $fn): string
	{
		$signature = $fn->signature->name === '@entry' ? 'i32 @scpp_scalar_entry'
			: ($this->cross_unit ? '' : 'internal ') . self::result_type($fn->signature) . ' @fn_' . $fn->signature->name;
		$header = "define $signature(" . self::parameters($fn->signature) . ")";
		$task = $fn->signature->async;
		if ($task) $this->uses_tasks = $this->uses_personality = true;
		$text = $task ? "entry:\n" : '';
		foreach ($fn->places as $place) $text .= "  %$place->name = alloca " . self::storage_type($place) . "\n";
		// CoroSplit needs fixed allocas in the entry block, before the first suspend.
		if ($task) $text .= self::task_start();
		$flow = new Llvm_Control();
		$flow->in_task = $task;
		foreach ($fn->structured_control ? Llvm_Structured::instructions($fn->instructions) : $fn->instructions as $step) {
			$edge = $step instanceof lowered_cleanup_edge ? $step : null;
			$step = $edge?->step ?? $step;
			$actions = $edge?->actions ?? [];
			if ($step instanceof lowered_protection) {
				if ($step->enter) $flow->handlers[] = $step;
				else array_pop($flow->handlers);
				$this->scalar_helpers['capture'] = "declare void @scpp_pending_capture(ptr, ptr) nounwind\n";
				continue;
			}
			if ($step instanceof structured_continue || $step instanceof lowered_scope || $step instanceof lowered_region || $step instanceof lowered_label || $step instanceof lowered_jump || $step instanceof lowered_branch) {
				$text .= $flow->instruction($step, $actions, $edge?->otherwise ?? []);
				continue;
			}
			if (!$flow->open) continue;
			if ($step instanceof lowered_cleanup_local || $step instanceof lowered_string_result) continue;
			if ($step instanceof lowered_vector_binding) {
				$source = self::operand($step->source);
				if ($step->source instanceof scalar_place) {
					$this->scalar_helpers['vec_slot'] = "declare ptr @scpp_vec_slot(ptr, i64)\n";
					$call = "ptr @scpp_vec_slot(ptr $source, i64 %$step->index)";
				} else {
					$id = $step->slot->name;
					$text .= "  %$id.data = extractvalue %pack $source, 0\n  %$id.size = extractvalue %pack $source, 1\n";
					$call = "ptr @scpp_scalar_element(ptr %$id.data, i64 %$id.size, i64 %$step->index)";
				}
				$text .= $flow->call($call, $step->slot->name, $actions);
				continue;
			}
			if ($step instanceof lowered_hash_binding) {
				$name = 'scpp_' . $step->table->type . '_current';
				$this->scalar_helpers[$name] = "declare ptr @$name(ptr, ptr)\n";
				$text .= $flow->call("ptr @$name(ptr %{$step->table->name}, ptr %{$step->position->name})", $step->slot->name, $actions);
				continue;
			}
			if ($step instanceof lowered_sequence_op) {
				$text .= $this->sequence_instruction($step, $flow, $actions);
				continue;
			}
			if ($step instanceof lowered_cursor_open) {
				$this->uses_cursors = $this->uses_owners = true;
				$this->cursor_closes[$step->contract->name] ??= false;
				$frame = $step->frame->name;
				$acquire = $step->contract->vector_capture ? 'scpp_cursor_copy_vector' : 'scpp_owner_take';
				if ($step->contract->vector_capture) $this->scalar_helpers[$acquire] = "declare ptr @$acquire(ptr)\n";
				$text .= "  store %cursor_frame zeroinitializer, ptr %$frame\n  %capture_$frame = getelementptr %cursor_frame, ptr %$frame, i32 0, i32 2\n"
					. $flow->call("ptr @$acquire(ptr %{$step->capture->name})", "owned_$frame", $actions) . "  store ptr %owned_$frame, ptr %capture_$frame\n";
				continue;
			}
			if ($step instanceof lowered_interface_lookup) {
				$text .= $flow->call("ptr @scpp_owner_method(ptr %{$step->owner->name}, ptr @slot_{$step->contract->name})", $step->result->name, $actions);
				continue;
			}
			if ($step instanceof lowered_object_access) {
				$args = "ptr %{$step->owner->name}, ptr @type_{$step->target}";
				if ($step->test_result === null) $text .= $flow->call("void @scpp_owner_check_type($args)", '', $actions);
				else {
					$value = $flow->name('matches');
					$text .= "  %$value = call i64 @scpp_owner_is_type($args)\n  store i64 %$value, ptr %{$step->test_result->name}\n";
				}
				continue;
			}
			if ($step instanceof lowered_method_binding) {
				$text .= "  store ptr @fn_{$step->target->name}, ptr %{$step->slot->name}\n";
				continue;
			}
			if ($step instanceof lowered_empty_field) {
				$text .= "  store ptr null, ptr %{$step->field->name}\n";
				continue;
			}
			if ($step instanceof lowered_owner_require) {
				$this->uses_owners = true;
				$text .= $flow->call("ptr @scpp_owner_" . ($step->callable ? 'require_callable' : 'require') . "(ptr %{$step->owner->name})", $step->result?->name ?? '', $actions);
				continue;
			}
			if ($step instanceof lowered_owner_write) {
				$text .= $this->owner_write($step, $flow, $actions);
				continue;
			}
			if ($step instanceof lowered_string_init) {
				$this->uses_string_storage = true;
				$args = "ptr %{$step->place->name}, ptr " . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes);
				$call = $step->count === null ? "void @scpp_string_bytes($args)" : "void @scpp_string_repeat($args, i64 " . self::operand($step->count) . ')';
				$text .= $flow->call($call, '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_format) {
				$this->uses_string_storage = true;
				$text .= $flow->call("void @scpp_string_format_{$step->formatter}(ptr %{$step->place->name}, i64 " . self::operand($step->value) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_transfer) {
				$this->uses_string_storage = true;
				$text .= $flow->call("void @scpp_string_{$step->op->value}(ptr %{$step->destination->name}, ptr %{$step->source->name})", '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_echo) {
				$text .= $flow->call("void @scpp_string_echo(ptr %{$step->place->name})", '', $actions);
				continue;
			}
			if ($step instanceof lowered_repeat_output) {
				$this->uses_repeat = true;
				$call = 'void @scpp_output_repeat(ptr ' . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes)
					. ', i64 ' . self::operand($step->count) . ')';
				$text .= $flow->call($call, '', $actions);
				continue;
			}
			if ($step instanceof lowered_output) {
				$this->uses_output = true;
				$text .= $flow->call('void @scpp_output_bytes(ptr ' . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_throw) {
				$this->uses_throw = true;
				$call = 'void @scpp_cleanup_throw(ptr ' . $this->literal($step->message) . ', i64 ' . strlen($step->message)
					. ", i64 $step->line, ptr " . $this->literal($step->file) . ')';
				$text .= $flow->call($call, '', $actions) . "  unreachable\n";
				$flow->open = false;
				continue;
			}
			if ($step instanceof lowered_exit) {
				$on_failure = $edge?->unwind !== null ? $edge->otherwise : $actions;
				if ($step->kind === scalar_return::owner) {
					$this->uses_owners = true;
					$source = $flow->name('owner');
					$result = $flow->name('returned');
					if ($step->value->type === 'unique') $text .= "  %$result = call ptr @scpp_owner_take(ptr %{$step->value->name})\n";
					else $text .= "  %$source = load ptr, ptr %{$step->value->name}\n"
						. "  %$result = call ptr @scpp_owner_retain_{$step->value->type}(ptr %$source)\n";
					$text .= $flow->drops($actions) . "  ret ptr %$result\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::result) {
					$symbol = 'scpp_' . $fn->signature->output . '_assign';
					$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, ptr)\n";
					$text .= $flow->call("void @$symbol(ptr %result, ptr " . self::operand($step->value) . ')', '', $on_failure)
						. $flow->drops($actions) . "  ret void\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::string) {
					$this->uses_string_storage = true;
					$text .= $flow->call('void @scpp_string_copy(ptr %result, ptr ' . self::operand($step->value) . ')', '', $on_failure)
						. $flow->drops($actions) . "  ret void\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::checked) {
					$result = $flow->name('exit');
					$text .= $flow->call('i32 @scpp_scalar_exit(i64 ' . self::operand($step->value) . ')', $result, $on_failure)
						. $flow->drops($actions) . "  ret i32 %$result\n";
					$flow->open = false;
					continue;
				}
				$text .= $flow->drops($actions);
				$text .= self::exit_code($fn, $step->kind, $step->value, $flow->name('exit'));
				$flow->open = false;
				continue;
			}
			if ($step instanceof lowered_projection) {
				$text .= "  %{$step->result->name} = getelementptr %{$step->layout->name}, ptr " . self::operand($step->base) . ", i32 0, i32 $step->index\n";
				continue;
			}
			if ($step instanceof scalar_store) {
				$text .= "  store " . self::storage_type($step->place) . " " . self::operand($step->value) . ", ptr " . self::operand($step->place) . "\n";
				continue;
			}
			if ($step instanceof scalar_load) {
				$text .= "  %$step->result = load " . self::storage_type($step->place) . ", ptr " . self::operand($step->place) . "\n";
				continue;
			}

			if (in_array($step->op, [scalar_opcode::bytes_index, scalar_opcode::byte_load, scalar_opcode::byte_store, scalar_opcode::bytes_copy, scalar_opcode::bytes_zero], true)) {
				$args = array_map(self::operand(...), $step->arguments);
				$text .= $this->fixed_instruction($step, $args, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::exit_check) {
				$v = $flow->name('checked');
				$text .= $flow->call('i32 @scpp_scalar_exit(i64 ' . self::operand($step->arguments[0]) . ')', $v, $actions)
					. "  %$step->result = sext i32 %$v to i64\n";
				continue;
			}
			if ($step->op->is_error_operation()) {
				$type = $step->arguments[0]->type;
				$symbol = 'scpp_' . match ($step->op) {
					scalar_opcode::error_init => $type . '_init',
					scalar_opcode::error_assign => $type . '_assign',
					default => $step->op->name,
				};
				$ret = $step->result === '' ? 'void' : 'i64';
				$args = $types = [];
				foreach ($step->arguments as $v) {
					$types[] = $t = $v instanceof scalar_place ? 'ptr' : 'i64';
					$args[] = $t . ' ' . self::operand($v);
				}
				$this->scalar_helpers[$symbol] = "declare $ret @$symbol(" . implode(', ', $types) . ")\n";
				if ($step->op === scalar_opcode::error_init) $this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
				$text .= $flow->call("$ret @$symbol(" . implode(', ', $args) . ')', $step->result, $actions);
				continue;
			}
			if ($step->op->is_boxed()) {
				$text .= $this->box_instruction($step, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::carrier_checked) {
				$this->scalar_helpers['carrier_checked'] = "declare i64 @scpp_carrier_checked(i64, i64)\n";
				$args = array_map(static fn($v) => 'i64 ' . self::operand($v), $step->arguments);
				$text .= $flow->call('i64 @scpp_carrier_checked(' . implode(', ', $args) . ')', $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::collection_assign) {
				[$dst, $src] = $step->arguments;
				$name = 'scpp_' . $dst->type . '_assign';
				$this->scalar_helpers[$name] = "declare void @$name(ptr, ptr)\n";
				$text .= $flow->call("void @$name(ptr %$dst->name, ptr %$src->name)", '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::sequence_size) {
				$this->scalar_helpers['sequence_size'] = "declare i64 @scpp_seq_size(ptr) nounwind\n";
				$text .= "  %$step->result = call i64 @scpp_seq_size(ptr " . self::operand($step->arguments[0]) . ")\n";
				continue;
			}
			if ($step->op->is_hash()) {
				$text .= $this->hash_instruction($step, $flow, $actions);
				continue;
			}
			if (in_array($step->op, [scalar_opcode::vector_init, scalar_opcode::vector_copy, scalar_opcode::vector_pack, scalar_opcode::vector_append, scalar_opcode::vector_size, scalar_opcode::vector_at, scalar_opcode::vector_set, scalar_opcode::vector_next, scalar_opcode::pack, scalar_opcode::pack_copy, scalar_opcode::pack_at, scalar_opcode::pack_set, scalar_opcode::pack_size], true)) {
				$this->uses_pack = true;
				$text .= $this->pack_instruction($step, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::echo_int || $step->op === scalar_opcode::echo_php_bool) {
				$symbol = $step->op === scalar_opcode::echo_int ? 'int' : 'php_bool';
				$this->scalar_helpers[$symbol] = "declare void @scpp_output_$symbol(i64)\n";
				$text .= $flow->call("void @scpp_output_$symbol(i64 " . self::operand($step->arguments[0]) . ')', '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::owner_present) {
				$ptr = $flow->name('owner');
				$flag = $flow->name('present');
				$text .= "  %$ptr = load ptr, ptr " . self::operand($step->arguments[0]) . "\n  %$flag = icmp ne ptr %$ptr, null\n"
					. "  %$step->result = zext i1 %$flag to i64\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::string_at, scalar_opcode::string_set, scalar_opcode::checked_byte], true)) {
				$args = implode(', ', array_map(static fn($v) => ($v instanceof scalar_place ? 'ptr ' : 'i64 ') . self::operand($v), $step->arguments));
				$callee = match ($step->op) {
					scalar_opcode::string_at => 'i64 @scpp_string_at',
					scalar_opcode::string_set => 'void @scpp_string_set',
					scalar_opcode::checked_byte => 'i64 @scpp_checked_byte',
				};
				$types = match ($step->op) {
					scalar_opcode::string_at => 'ptr, i64',
					scalar_opcode::string_set => 'ptr, i64, i64',
					scalar_opcode::checked_byte => 'i64',
				};
				$this->scalar_helpers[$callee] = "declare $callee($types)\n";
				$text .= $flow->call("$callee($args)", $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::string_size || $step->op === scalar_opcode::string_compare) {
				$this->uses_string_storage = true;
				$name = $step->op === scalar_opcode::string_size ? 'size' : 'compare';
				$args = implode(', ', array_map(static fn($v) => 'ptr ' . self::operand($v), $step->arguments));
				$text .= $flow->call("i64 @scpp_string_$name($args)", $step->result, $actions);
				continue;
			}
			if ($step->callee?->owner_result()) {
				$result = $flow->name('returned');
				$text .= $flow->call(self::call($step), $result, $actions) . "  store ptr %$result, ptr %$step->result\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::wait_child, scalar_opcode::await_child, scalar_opcode::timer], true)) {
				$text .= $this->task_operation($step, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::call || $step->op === scalar_opcode::argument_count) {
				if ($step->indirect?->type === 'method') $text .= "  %target_{$step->indirect->name} = load ptr, ptr %{$step->indirect->name}\n";
				$text .= $flow->call($step->op === scalar_opcode::call ? self::call($step) : 'i64 @scpp_scalar_argc()', $step->callee?->indirect_result() ? '' : $step->result, $actions);
				continue;
			}
			$rhs = match ($step->op) {
				scalar_opcode::add => 'add nsw i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::subtract => 'sub nsw i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::multiply => 'mul nsw i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
			};
			$text .= $step->result === '' ? "  $rhs\n" : "  %$step->result = $rhs\n";
		}
		$this->uses_stack_scopes = $this->uses_stack_scopes || $flow->uses_stack;
		$this->uses_personality = $this->uses_personality || $flow->has_landing_pad;
		return $header . ($task ? ' presplitcoroutine' : '') . ($flow->has_landing_pad || $task ? ' personality ptr @__gxx_personality_v0' : '') . " {\n" . $text . ($flow->open ? self::exit_code($fn, $fn->return_kind, $fn->return_value ?? 0, 'exit') : '') . ($task ? self::task_end() : '') . "}\n";
	}

	/** STATIC METHODS */
	/** Each early return has an independent checked-exit result. */
	private static function exit_code(scalar_function $fn, scalar_return $kind, int|string|scalar_place $operand, string $exit): string
	{
		$value = self::operand($operand);
		return match ($kind) {
			scalar_return::absent => "  ret void\n",
			scalar_return::unreachable => "  unreachable\n",
			scalar_return::reference => "  ret ptr $value\n",
			scalar_return::integer => $fn->signature->async ? "  call void @scpp_task_return(ptr %promise, i64 $value)\n  br label %complete\n" : '  ret ' . self::result_type($fn->signature) . " $value\n",
			scalar_return::proven => "  %$exit = trunc i64 $value to i32\n  ret i32 %$exit\n",
			scalar_return::checked => "  %$exit = call i32 @scpp_scalar_exit(i64 $value)\n  ret i32 %$exit\n",
		};
	}

	private static function result_type(scalar_signature $signature): string
	{
		if ($signature->async) return 'ptr';
		return $signature->void || $signature->indirect_result() ? 'void' : ($signature->return_origin !== null || $signature->owner_result() ? 'ptr' : ($signature->output === 'i64' ? 'i64' : '%' . $signature->output));
	}

	/** Spell the positional call using the already evaluated actuals. */
	private static function call(scalar_instruction $step): string
	{
		$args = $step->callee->indirect_result() ? ["ptr %$step->result"] : [];
		foreach ($step->arguments as $i => $operand) {
			$type = isset($step->callee->callbacks[$i]) || isset($step->callee->owner_payloads[$i]) || in_array($step->callee->parameter_types[$i] ?? null, ['string', 'exception', 'result_int64'], true) ? 'ptr' : match ($step->callee->inputs[$i]) {
				'pack' => '%pack',
				'value' => isset($step->callee->parameter_types[$i]) ? '%' . $step->callee->parameter_types[$i] : 'i64',
				default => 'ptr',
			};
			$args[] = $type . ' ' . self::operand($operand);
		}
		return self::result_type($step->callee) . ' ' . ($step->indirect === null ? '@fn_' . $step->callee->name : ($step->indirect->type === 'method' ? '%target_' : '%') . $step->indirect->name) . '(' . implode(', ', $args) . ')';
	}

	private static function storage_type(scalar_place $place): string
	{
		if (in_array($place->type, ['shared', 'weak', 'unique'], true)) return 'ptr';
		if (str_starts_with($place->type, 'bytes_')) return '[' . substr($place->type, 6) . ' x i8]';
		if (str_starts_with($place->type, 'hash_')) return 'ptr';
		if ($place->type === 'exception') return '[2 x ptr]';
		if ($place->type === 'result_int64' || $place->type === 'pending') return 'ptr';
		if ($place->type === 'sequence' || $place->type === 'vector') return '[4 x i64], align 8';
		if (in_array($place->type, ['mixed', 'dynamic', 'string'], true)) return '[3 x i64], align 8';
		return $place->type === 'i64' ? 'i64' : '%' . $place->type;
	}

	private static function parameters(scalar_signature $signature): string
	{
		$args = $signature->parameters('i64 %', 'ptr %', 'ptr %', '%pack %', self::record_parameter(...), static fn($cb, $name) => "ptr %$name");
		if ($signature->indirect_result()) array_unshift($args, 'ptr %result');
		return implode(', ', $args);
	}

	private static function record_parameter(string $kind, string $type): string
	{
		return !in_array($type, ['string', 'exception', 'result_int64', 'shared', 'weak', 'unique'], true) && $kind === 'value' ? "%$type %" : 'ptr %';
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place && $value->type === 'function') return '@fn_' . $value->name;
		if ($value instanceof scalar_place) return ($value->global ? '@' : '%') . $value->name;
		return is_string($value) ? '%' . $value : (string)$value;
	}
}
