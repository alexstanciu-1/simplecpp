<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../emit_llvm/structured.php';

/** One renderer per lowered source. No native adapter or fallback renderer. */
final class Llvm2_Renderer
{
	private int $next = 0;
	private array $globals = [];
	private array $imports = [];
	private Runtime_Requirements $requirements;

	public function render(structured_unit $unit): string
	{
		$facts = Llvm2_Target::facts();
		$this->requirements = $unit->requirements;
		if ($unit->algorithms || $unit->shared_imports || $unit->operations || $unit->descriptors || $unit->record_providers) {
			throw new \RuntimeException('runtime_2 requires generic storage support');
		}
		$unit->requirements->validate(array_flip($facts['services']), implode(', ', array_keys($unit->symbols)));
		$text = '';
		$defined = [];
		foreach ($unit->symbols as $symbol) {
			if (!$symbol instanceof structured_function_symbol || $symbol->abstract) {
				throw new \RuntimeException('runtime_2 unsupported symbol ' . $symbol::class);
			}
			$fn = $symbol->body;
			$defined[$fn->signature->name] = true;
			$text .= $this->body($fn);
		}
		foreach (array_diff_key($this->imports, $defined) as $signature) {
			$text .= 'declare ' . self::signature($signature) . "\n";
		}
		return "target datalayout = \"{$facts['layout']}\"\ntarget triple = \"{$facts['triple']}\"\n"
			. implode('', $this->globals) . $text;
	}

	private static function signature(scalar_signature $s, ?array $arguments = null): string
	{
		if ($s->name === '@entry') return 'i32 @main()';
		$type = $s->void ? 'void' : ($s->return_origin !== null ? 'ptr' : 'i64');
		$args = [];
		foreach ($s->inputs as $i => $kind) {
			$transport = match ($kind) {
				'value' => 'i64',
				'place' => 'ptr',
				default => throw new \RuntimeException("runtime_2 missing parameter transport $kind"),
			};
			$args[] = $transport . ' ' . ($arguments === null ? "%p$i" : self::operand($arguments[$i]));
		}
		return "$type @fn_$s->name(" . implode(', ', $args) . ')';
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return '%' . $value->name;
		return is_int($value) ? (string)$value : '%' . $value;
	}

	private function external(string $role): string
	{
		[$name, $result, $types] = Llvm2_Target::facts()['external'][$role];
		$args = '(' . implode(', ', $types) . ')';
		$this->globals[$name] = "declare $result @$name$args\n";
		return $result . (in_array('...', $types, true) ? " $args" : '') . " @$name";
	}

	private function guard(string $valid, string $message): string
	{
		$id = 'check.' . $this->next++;
		$name = 'error.' . str_replace(' ', '.', $message);
		$n = strlen($message) + 1;
		$this->globals[$name] = "@$name = private constant [$n x i8] c\"$message\\0A\"\n";
		$write = $this->external('write');
		$exit = $this->external('terminate');
		return "  br i1 $valid, label %$id.ok, label %$id.fail\n$id.fail:\n"
			. "  call $write(i32 2, ptr @$name, i64 $n)\n  call $exit(i32 1)\n  unreachable\n$id.ok:\n";
	}

	private function bounds(string $word, int $bits = 32, bool $signed = true, bool $entry = true): string
	{
		[$lo, $hi] = Lowered_Declarations::integer_bounds(($signed ? 'i' : 'u') . $bits);
		$id = '%bounds.' . $this->next++;
		$this->requirements->need($entry ? 'entry' : 'checked-word');
		return "  $id.lo = icmp sge i64 $word, $lo\n  $id.hi = icmp sle i64 $word, $hi\n"
			. "  $id = and i1 $id.lo, $id.hi\n"
			. $this->guard($id, $entry ? 'Entry return is outside native int range' : 'integer_cast_out_of_range');
	}

	private function leave(scalar_return $kind, int|string|scalar_place $value): string
	{
		$v = self::operand($value);
		$id = '%exit.' . $this->next++;
		return match ($kind) {
			scalar_return::absent => "  ret void\n",
			scalar_return::integer => "  ret i64 $v\n",
			scalar_return::reference => "  ret ptr $v\n",
			scalar_return::unreachable => "  unreachable\n",
			scalar_return::proven, scalar_return::checked => ($kind === scalar_return::checked ? $this->bounds($v) : '')
				. "  $id = trunc i64 $v to i32\n  ret i32 $id\n",
			default => throw new \RuntimeException("runtime_2 missing return transport $kind->name"),
		};
	}

	private function body(scalar_function $fn): string
	{
		$text = 'define ' . self::signature($fn->signature) . " {\nentry:\n";
		foreach ($fn->places as $place) {
			if (!in_array($place->type, ['i64', 'f64'], true) || $place->global || $place->aggregate) {
				throw new \RuntimeException("runtime_2 unsupported storage $place->type");
			}
			$text .= "  %$place->name = alloca i64, align 8\n";
		}
		$open = true;
		foreach (Llvm_Structured::instructions($fn->instructions) as $step) {
			if ($step instanceof lowered_label) {
				if ($open) $text .= "  br label %$step->name\n";
				$text .= "$step->name:\n";
				$open = true;
				continue;
			}
			if (!$open || $step instanceof lowered_scope || $step instanceof lowered_region) continue;
			if ($step instanceof lowered_exit) {
				$text .= $this->leave($step->kind, $step->value);
				$open = false;
			} elseif ($step instanceof lowered_jump || $step instanceof structured_continue) {
				$target = $step instanceof lowered_jump ? $step->target : $step->update;
				$text .= "  br label %$target->name\n";
				$open = false;
			} elseif ($step instanceof lowered_branch) {
				$id = '%test.' . $this->next++;
				$a = self::operand($step->left);
				$b = self::operand($step->right);
				if ($step->floating()) {
					$text .= "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
						. "  $id = fcmp $step->predicate double $id.a, $id.b\n";
				} else {
					$text .= "  $id = icmp $step->predicate i64 $a, $b\n";
				}
				$text .= "  br i1 $id, label %{$step->yes->name}, label %{$step->no->name}\n";
				$open = false;
			} elseif ($step instanceof scalar_store) {
				$text .= '  store i64 ' . self::operand($step->value) . ", ptr %{$step->place->name}\n";
			} elseif ($step instanceof scalar_load) {
				$text .= "  %$step->result = load i64, ptr %{$step->place->name}\n";
			} elseif ($step instanceof scalar_instruction) {
				$text .= $this->instruction($step);
			} else {
				$text .= $this->operation($step);
			}
		}
		if ($open) $text .= $this->leave($fn->return_kind, $fn->return_value ?? 0);
		return $text . "}\n";
	}

	private function instruction(scalar_instruction $step): string
	{
		$id = '%' . $step->result;
		$args = $step->arguments;
		if ($step->op === scalar_opcode::call && !$step->indirect) {
			$s = $step->callee;
			$this->imports[$s->name] = $s;
			return '  ' . ($step->result === '' ? '' : "$id = ") . 'call ' . self::signature($s, $args) . "\n";
		}
		$a = self::operand($args[0] ?? 0);
		$b = self::operand($args[1] ?? 0);
		switch ($step->op) {
			case scalar_opcode::checked_integer:
				if ($args[1] === 8 && !$args[2]) $this->requirements->need('checked-byte');
				return $this->bounds($a, $args[1], (bool)$args[2], false) . "  $id = add i64 $a, 0\n";
			case scalar_opcode::float_to_integer:
				// Exclude NaN and out-of-word values before fptosi. Narrow only after truncation toward zero.
				$this->requirements->need('checked-word');
				$text = "  $id.fp = bitcast i64 $a to double\n"
					. "  $id.lo = fcmp oge double $id.fp, 0xC3E0000000000000\n"
					. "  $id.hi = fcmp olt double $id.fp, 0x43E0000000000000\n"
					. "  $id.ok = and i1 $id.lo, $id.hi\n"
					. $this->guard("$id.ok", 'integer_cast_out_of_range')
					. "  $id = fptosi double $id.fp to i64\n";
				return $text . ($args[1] === 64 ? '' : $this->bounds($id, $args[1], (bool)$args[2], false));
			case scalar_opcode::truncate_integer:
			case scalar_opcode::shift_left:
			case scalar_opcode::shift_right:
				$bits = $args[1];
				$extend = $args[2] ? 'sext' : 'zext';
				$text = '';
				if ($step->op !== scalar_opcode::truncate_integer) {
					$this->requirements->need('checked-shifts');
					$count = self::operand($args[3]);
					$op = $step->op === scalar_opcode::shift_left ? 'shl' : ($args[2] ? 'ashr' : 'lshr');
					$text = "  $id.ok = icmp ult i64 $count, $bits\n" . $this->guard("$id.ok", 'shift_count_out_of_range');
					if ($bits === 64) return $text . "  $id = $op i64 $a, $count\n";
					$text .= "  $id.input = trunc i64 $a to i$bits\n  $id.count = trunc i64 $count to i$bits\n"
						. "  $id.raw = $op i$bits $id.input, $id.count\n";
				} else {
					$text = "  $id.raw = trunc i64 $a to i$bits\n";
				}
				return $text . "  $id = $extend i$bits $id.raw to i64\n";
			case scalar_opcode::exit_check:
				return $this->bounds($a) . "  $id = add i64 $a, 0\n";
			case scalar_opcode::echo_int:
				$this->requirements->need('integer-output');
				$this->globals['decimal'] = "@decimal = private constant [4 x i8] c\"%ld\\00\"\n";
				return '  call ' . $this->external('decimal') . "(i32 1, ptr @decimal, i64 $a)\n";
			case scalar_opcode::is_zero:
				return "  $id.test = icmp eq i64 $a, 0\n  $id = zext i1 $id.test to i64\n";
			case scalar_opcode::sign:
				return "  $id.pos = icmp sgt i64 $a, $b\n  $id.neg = icmp slt i64 $a, $b\n"
					. "  $id.base = select i1 $id.pos, i64 1, i64 0\n  $id = select i1 $id.neg, i64 -1, i64 $id.base\n";
			case scalar_opcode::float_add:
			case scalar_opcode::float_subtract:
			case scalar_opcode::float_multiply:
				$op = match ($step->op) {
					scalar_opcode::float_add => 'fadd',
					scalar_opcode::float_subtract => 'fsub',
					scalar_opcode::float_multiply => 'fmul',
				};
				return "  $id.a = bitcast i64 $a to double\n  $id.b = bitcast i64 $b to double\n"
					. "  $id.fp = $op double $id.a, $id.b\n  $id = bitcast double $id.fp to i64\n";
			case scalar_opcode::integer_to_float:
				return "  $id.fp = sitofp i64 $a to double\n  $id = bitcast double $id.fp to i64\n";
		}
		$op = match ($step->op) {
			scalar_opcode::add => 'add nsw',
			scalar_opcode::subtract => 'sub nsw',
			scalar_opcode::multiply => 'mul nsw',
			scalar_opcode::wrapping_add => 'add',
			scalar_opcode::wrapping_subtract => 'sub',
			scalar_opcode::wrapping_multiply => 'mul',
			scalar_opcode::bit_xor => 'xor',
			scalar_opcode::bit_and => 'and',
			scalar_opcode::bit_or => 'or',
			default => null,
		};
		if ($op !== null) return "  $id = $op i64 $a, $b\n";
		throw new \RuntimeException("runtime_2 unsupported instruction {$step->op->name}");
	}

	private function operation(object $step): string
	{
		$id = '%op.' . $this->next++;
		if ($step instanceof integer_quotient) {
			$this->requirements->need('checked-word');
			$a = self::operand($step->left);
			$b = self::operand($step->right);
			$op = $step->remainder ? 'srem' : 'sdiv';
			return "  $id.valid = icmp ne i64 $b, 0\n"
				. $this->guard("$id.valid", $step->remainder ? 'modulo_by_zero' : 'division_by_zero')
				. "  $id.min = icmp eq i64 $a, -9223372036854775808\n  $id.neg = icmp eq i64 $b, -1\n"
				. "  $id.wrap = and i1 $id.min, $id.neg\n  $id.divisor = select i1 $id.wrap, i64 1, i64 $b\n"
				. "  $id = $op i64 $a, $id.divisor\n  store i64 $id, ptr %{$step->out->name}\n";
		}
		throw new \RuntimeException('runtime_2 unsupported operation ' . $step::class);
	}
}
