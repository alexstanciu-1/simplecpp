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
					|| $value->kind !== ($value->layout ? Plan_Kind::record : $s->address->pointee)) self::invalid('memory operand');
			} elseif ($s instanceof Plan_Unary) {
				if ($s->result->kind !== Plan_Kind::floating || match ($s->opcode) {
					'sitofp' => $s->operand->kind !== Plan_Kind::integer, 'fneg' => $s->operand->kind !== Plan_Kind::floating, default => true,
				}) self::invalid('unary');
			} elseif ($s instanceof Plan_Binary) {
				$kind = match ($s->opcode) {
					'fadd', 'fsub', 'fmul' => Plan_Kind::floating,
					'oeq', 'une', 'olt', 'ole', 'ogt', 'oge' => Plan_Kind::predicate,
					'add', 'sub', 'mul', 'and', 'or', 'xor' => Plan_Kind::integer,
					'eq', 'ne', 'slt', 'sle', 'sgt', 'sge' => Plan_Kind::predicate,
					default => self::invalid('opcode'),
				};
				$input = in_array($s->opcode, ['fadd','fsub','fmul','oeq','une','olt','ole','ogt','oge'], true) ? Plan_Kind::floating : Plan_Kind::integer;
				if ($s->left->kind !== $input || $s->right->kind !== $input
					|| $s->result->kind !== $kind) self::invalid('binary');
			} elseif ($s instanceof Plan_Call) {
				if ($s->target !== null && $s->target->kind !== Plan_Kind::address) self::invalid('indirect callee');
				$s->abi->bind($s->arguments, $s->result->name);
				$s->abi->check_result($s->result);
			} elseif ($s instanceof Plan_Field) {
				if ($s->record->kind !== Plan_Kind::address || !$s->record->layout || $s->index < 0
					|| $s->index >= count($s->record->layout->fields) || $s->result->kind !== Plan_Kind::address
					|| $s->result->layout !== ($s->record->layout->members[$s->index] ?? null) || ($s->result->pointee === Plan_Kind::floating) !== isset($s->record->layout->floating[$s->index])) self::invalid('projection');
			} elseif ($s instanceof Plan_Unreachable) {
				$ended = true;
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
				if ($action->name !== ($action->arguments[0]->layout->drop ?? null) || isset($seen[$name])) self::invalid('unwind cleanup');
				$seen[$name] = true;
			}
		}
		if (!$ended || array_diff_key($targets, $labels)) self::invalid('unterminated block or missing destination');
	}

	/** Check private runtime transport and distinguish slots from loaded handles. */
	private static function native(Plan_Native $step): void
	{
		$strings = str_starts_with($step->name, 'vector_string_');
		$operation = preg_replace('/^vector_(?:int64|string)_/', 'vector_', $step->name);
		$operation = preg_replace('/^(?:false_(?:int64|string|vector_int64|vector_string)|nullable_(?:int64|string|bool|float64))_/', 'carrier_', $operation);
		$signature = match ($operation) {
			'interface_present' => 'a:b', 'interface_default', 'interface_drop' => 'a:', 'interface_init' => 'aoa:', 'interface_method' => 'ai:a', 'interface_require' => 'a:a',
			'interface_return', 'interface_replace', 'interface_copy' => 'aa:', 'carrier_copy', 'carrier_return', 'carrier_replace' => 'aa:', 'carrier_default', 'carrier_drop' => 'a:', 'carrier_present' => 'a:b',
			'carrier_equal' => 'aa:b', 'carrier_matches' => 'ai:b', 'carrier_wrap' => match ($step->name) {
				'nullable_string_wrap' => 'aa:', 'nullable_float64_wrap' => 'af:', default => 'ai:',
			},
			'carrier_get' => $step->name === 'nullable_float64_get' ? 'a:f' : (in_array($step->name, ['false_int64_get','nullable_int64_get','nullable_bool_get'], true) ? 'a:i' : 'aa:'),
			'hash_string_string_at', 'hash_string_string_set' => 'aaa:', 'hash_string_string_has', 'hash_string_string_remove' => 'aa:i',
			'hash_string_string_size', 'hash_string_string_empty' => 'a:i', 'hash_string_string_default', 'hash_string_string_drop' => 'a:',
			'hash_string_string_copy', 'hash_string_string_replace', 'hash_string_string_return' => 'aa:',
			'hash_int64_int64_has', 'hash_int64_int64_remove', 'hash_int64_int64_at' => 'ai:i', 'hash_int64_int64_slot' => 'ai:a',
			'hash_int64_int64_set' => 'aii:', 'hash_int64_int64_size', 'hash_int64_int64_empty', 'hash_int64_int64_limit' => 'a:i',
			'hash_int64_int64_next' => 'aaia:b', 'hash_int64_int64_key_next' => 'aaiaa:b',
			'hash_int64_int64_default', 'hash_int64_int64_drop' => 'a:', 'hash_int64_int64_return', 'hash_int64_int64_copy', 'hash_int64_int64_replace' => 'aa:',
			'hash_record_next' => 'aaiaa:b', 'hash_record_limit', 'hash_record_size', 'hash_record_empty' => 'a:i', 'hash_record_has', 'hash_record_remove' => 'aa:i', 'hash_record_set' => 'aaa:', 'hash_record_at' => 'aa:a', 'hash_record_drop' => 'a:',
			'hash_record_init', 'hash_record_copy', 'hash_record_replace', 'hash_record_return' => 'aa:',
			'vector_record_init', 'vector_record_copy', 'vector_record_return', 'vector_record_replace', 'vector_record_append' => 'aa:',
			'vector_record_drop' => 'a:', 'vector_record_size', 'vector_record_empty' => 'a:i',
			'vector_record_at' => 'aii:a', 'vector_record_advance' => 'aaia:b',
			'vector_next' => 'aaia:b', 'vector_key_next' => 'aaiaa:b',
			'vector_set' => $strings ? 'aia:' : 'aii:', 'vector_append' => $strings ? 'aa:' : 'ai:',
			'vector_at' => $strings ? 'aai:' : 'ai:i', 'vector_size', 'vector_empty' => 'a:i',
			'vector_copy', 'vector_return', 'vector_replace' => 'aa:', 'vector_default', 'vector_drop' => 'a:',
			'trivial_alloc', 'alloc' => 'iai:o', 'integer' => 'i:o', 'require', 'payload' => 'o:a',
			'complete', 'retain', 'weak_retain' => 'o:', 'drop', 'weak_drop' => 'a:',
			'lock', 'weak' => 'o:o', 'present' => 'o:b', 'divide', 'remainder', 'shift_left', 'shift_right' => 'ii:i',
			'string_copy', 'string_append', 'string_return', 'string_replace' => 'aa:',
			'float_divide' => 'ff:f', 'exception_init' => 'aaiai:', 'exception_copy', 'exception_replace', 'exception_return' => 'aa:',
			'exception_raise', 'exception_drop', 'exception_default' => 'a:', 'string_equal' => 'aa:b', 'string_init', 'string_assign_bytes' => 'aai:', 'string_drop', 'string_default', 'string_print' => 'a:', 'bytes' => 'ai:', 'print' => 'i:', default => preg_match('/^binding_([aif]*)_([ifv])_scpp_llvm_/', $step->name, $m) ? $m[1] . ':' . ($m[2] === 'v' ? '' : $m[2]) : self::invalid('native operation'),
		};
		$kind = static fn(Plan_Value $v): string => match ($v->kind) {
			Plan_Kind::record => $v->layout instanceof Owner_Layout ? 'o' : 'r',
			Plan_Kind::address => 'a', Plan_Kind::integer => 'i', Plan_Kind::predicate => 'b', Plan_Kind::floating => 'f',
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
