<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/structured.php';

/** Render individual function definitions and their operands. */
trait Scalar_Llvm_Function
{
	/** Emit the prepared operations and terminator for one function. */
	private function definition(scalar_function $fn): string
	{
		$signature = $fn->signature->name === '@entry' ? 'i32 @scpp_scalar_entry'
			: ($this->cross_unit ? '' : 'internal ') . self::result_type($fn->signature) . ' @fn_' . $fn->signature->name;
		$header = "define $signature(" . implode(', ', $fn->signature->parameters('i64 %', 'ptr %', 'ptr %', '%pack %', self::record_parameter(...))) . ")";
		$text = '';
		foreach ($fn->places as $place) $text .= "  %$place->name = alloca " . self::storage_type($place) . "\n";
		$flow = new Llvm_Control();
		foreach ($fn->structured_control ? Llvm_Structured::instructions($fn->instructions) : $fn->instructions as $step) {
			$edge = $step instanceof lowered_cleanup_edge ? $step : null;
			$step = $edge?->step ?? $step;
			$actions = $edge?->actions ?? [];
			if ($step instanceof structured_continue || $step instanceof lowered_scope || $step instanceof lowered_region || $step instanceof lowered_label || $step instanceof lowered_jump || $step instanceof lowered_branch) {
				$text .= $flow->instruction($step, $actions, $edge?->otherwise ?? []);
				continue;
			}
			if (!$flow->open) continue;
			if ($step instanceof lowered_cleanup_local) continue;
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
				if ($step->kind === scalar_return::checked) {
					$result = $flow->name('exit');
					$text .= $flow->call('i32 @scpp_scalar_exit(i64 ' . self::operand($step->value) . ')', $result, $actions)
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

			if (in_array($step->op, [scalar_opcode::pack, scalar_opcode::pack_copy, scalar_opcode::pack_at, scalar_opcode::pack_set, scalar_opcode::pack_size], true)) {
				$this->uses_pack = true;
				$text .= $this->pack_instruction($step, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::call || $step->op === scalar_opcode::argument_count) {
				$text .= $flow->call($step->op === scalar_opcode::call ? self::call($step) : 'i64 @scpp_scalar_argc()', $step->result, $actions);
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
		return $header . ($flow->has_landing_pad ? ' personality ptr @__gxx_personality_v0' : '') . " {\n" . $text . ($flow->open ? self::exit_code($fn, $fn->return_kind, $fn->return_value ?? 0, 'exit') : '') . "}\n";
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
			scalar_return::integer => '  ret ' . self::result_type($fn->signature) . " $value\n",
			scalar_return::proven => "  %$exit = trunc i64 $value to i32\n  ret i32 %$exit\n",
			scalar_return::checked => "  %$exit = call i32 @scpp_scalar_exit(i64 $value)\n  ret i32 %$exit\n",
		};
	}

	private static function result_type(scalar_signature $signature): string
	{
		return $signature->void ? 'void' : ($signature->return_origin !== null ? 'ptr' : ($signature->output === 'i64' ? 'i64' : '%' . $signature->output));
	}

	/** Spell the positional call using the already evaluated actuals. */
	private static function call(scalar_instruction $step): string
	{
		$args = [];
		foreach ($step->arguments as $i => $operand) {
			$type = match ($step->callee->inputs[$i]) {
				'pack' => '%pack',
				'value' => isset($step->callee->records[$i]) ? '%' . $step->callee->records[$i] : 'i64',
				default => 'ptr',
			};
			$args[] = $type . ' ' . self::operand($operand);
		}
		return self::result_type($step->callee) . ' @fn_' . $step->callee->name . '(' . implode(', ', $args) . ')';
	}

	private static function storage_type(scalar_place $place): string
	{
		return $place->type === 'i64' ? 'i64' : '%' . $place->type;
	}

	private static function record_parameter(string $kind, string $type): string
	{
		return $kind === 'value' ? "%$type %" : 'ptr %';
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return ($value->global ? '@' : '%') . $value->name;
		return is_string($value) ? '%' . $value : (string)$value;
	}
}
