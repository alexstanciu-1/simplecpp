<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Check transport, value categories and basic block structure before emitting text. */
final class Llvm_Verify
{
	/** Enable whole-plan auditing for diagnostic sessions and plan dumps. */
	public static function enabled(): bool
	{
		static $enabled = null;
		return $enabled ??= getenv('SCPP_LLVM_VERIFY_PLAN') === '1' || getenv('SCPP_LLVM_DUMP_PLAN') === '1';
	}

	/** Verify the ordered blocks and every outgoing edge. LLVM still validates SSA dominance. */
	public static function check(Function_Plan $plan): void
	{
		$plan->abi->bind($plan->inputs, '%out');
		foreach ($plan->slots as $slot) if ($slot->kind !== Plan_Kind::address) self::invalid('slot');
		$labels = ['entry' => true];
		$targets = [];
		$ended = false;
		foreach ($plan->steps as $s) {
			if ($s instanceof Plan_Label) {
				if (!$ended || isset($labels[$s->name])) self::invalid('label');
				$labels[$s->name] = true;
				$ended = false;
				continue;
			}
			if ($ended) self::invalid('instruction after terminator');
			if ($s instanceof Plan_Native) {
				self::native($s);
				continue;
			}
			if ($s instanceof Plan_Store || $s instanceof Plan_Load) {
				$value = $s instanceof Plan_Store ? $s->value : $s->result;
				if ($s->address->kind !== Plan_Kind::address || $s->address->layout !== $value->layout
					|| $value->kind !== ($value->layout ? Plan_Kind::record : Plan_Kind::integer)) self::invalid('memory operand');
			} elseif ($s instanceof Plan_Binary) {
				$kind = match ($s->opcode) {
					'add', 'sub', 'mul', 'and', 'or', 'xor' => Plan_Kind::integer,
					'eq', 'ne', 'slt', 'sle', 'sgt', 'sge' => Plan_Kind::predicate,
					default => self::invalid('opcode'),
				};
				if ($s->left->kind !== Plan_Kind::integer || $s->right->kind !== Plan_Kind::integer
					|| $s->result->kind !== $kind) self::invalid('binary');
			} elseif ($s instanceof Plan_Call) {
				$s->abi->bind($s->arguments, $s->result->name);
				$s->abi->check_result($s->result);
			} elseif ($s instanceof Plan_Field) {
				if ($s->record->kind !== Plan_Kind::address || !$s->record->layout || $s->index < 0
					|| $s->index >= count($s->record->layout->fields) || $s->result->kind !== Plan_Kind::address
					|| $s->result->layout !== ($s->record->layout->members[$s->index] ?? null)) self::invalid('projection');
			} elseif ($s instanceof Plan_Return) {
				$plan->abi->check_return($s->value);
				$ended = true;
			} elseif ($s instanceof Plan_Switch) {
				if ($s->value->kind !== Plan_Kind::integer) self::invalid('switch value');
				foreach ($s->cases as $target) $targets[$target] = true;
				$targets[$s->default] = true;
				$ended = true;
			} elseif ($s instanceof Plan_Jump) {
				$targets[$s->target] = true;
				$ended = true;
			} elseif ($s instanceof Plan_Branch) {
				if ($s->condition->kind !== Plan_Kind::predicate) self::invalid('branch');
				$targets[$s->yes] = $targets[$s->no] = true;
				$ended = true;
			} else self::invalid('instruction');
		}
		foreach ($plan->life->unwind as $index => $actions) {
			$step = $plan->steps[$index] ?? null;
			if (!$step instanceof Plan_Call && !$step instanceof Plan_Native) self::invalid('unwind source');
			$seen = [];
			foreach ($actions as $action) {
				self::native($action);
				$name = $action->arguments[0]->name;
				if (!in_array($action->name, ['drop', 'weak_drop', 'string_drop'], true) || isset($seen[$name])) self::invalid('unwind cleanup');
				$seen[$name] = true;
			}
		}
		if (!$ended || array_diff_key($targets, $labels)) self::invalid('unterminated block or missing destination');
	}

	/** Check private runtime transport and distinguish slots from loaded handles. */
	private static function native(Plan_Native $step): void
	{
		$signature = match ($step->name) {
			'trivial_alloc', 'alloc' => 'iai:o', 'integer' => 'i:o', 'require', 'payload' => 'o:a',
			'complete', 'retain', 'weak_retain' => 'o:', 'drop', 'weak_drop' => 'a:',
			'lock', 'weak' => 'o:o', 'present' => 'o:b', 'divide', 'remainder', 'shift_left', 'shift_right' => 'ii:i',
			'string_copy', 'string_append', 'string_return', 'string_replace' => 'aa:',
			'string_equal' => 'aa:b', 'string_init' => 'aai:', 'string_drop', 'string_default', 'string_print' => 'a:', 'bytes' => 'ai:', 'print' => 'i:', default => preg_match('/^binding_([ai]*)_([iv])_scpp_llvm_/', $step->name, $m) ? $m[1] . ':' . ($m[2] === 'v' ? '' : 'i') : self::invalid('native operation'),
		};
		$kind = static fn(Plan_Value $v): string => match ($v->kind) {
			Plan_Kind::record => $v->layout instanceof Owner_Layout ? 'o' : 'r',
			Plan_Kind::address => 'a', Plan_Kind::integer => 'i', Plan_Kind::predicate => 'b',
		};
		$actual = implode('', array_map($kind, $step->arguments)) . ':' . ($step->result ? $kind($step->result) : '');
		if ($actual !== $signature) self::invalid('native signature');
		if (in_array($step->name, ['drop', 'weak_drop'], true) && $step->arguments[0]->layout?->drop !== $step->name) self::invalid('cleanup slot');
	}

	private static function invalid(string $reason): never
	{
		throw new \LogicException('Invalid LLVM plan: ' . $reason);
	}
}
