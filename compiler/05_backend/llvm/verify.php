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
				$valid = match ($s->opcode) {
					'fptosi' => $s->result->kind === Plan_Kind::integer && $s->operand->kind === Plan_Kind::floating,
					'sitofp' => $s->result->kind === Plan_Kind::floating && $s->operand->kind === Plan_Kind::integer,
					'fneg' => $s->result->kind === Plan_Kind::floating && $s->operand->kind === Plan_Kind::floating,
					'zext' => $s->result->kind === Plan_Kind::integer && in_array($s->operand->kind, [Plan_Kind::uint8, Plan_Kind::uint32, Plan_Kind::predicate], true),
					'trunc' => in_array($s->result->kind, [Plan_Kind::uint8, Plan_Kind::uint32], true) && $s->operand->kind === Plan_Kind::integer,
					default => false,
				};
				if (!$valid) self::invalid('unary');
			} elseif ($s instanceof Plan_Binary) {
				$kind = match ($s->opcode) {
					'fadd', 'fsub', 'fmul' => Plan_Kind::floating,
					'oeq', 'une', 'olt', 'ole', 'ogt', 'oge' => Plan_Kind::predicate,
					'add', 'sub' => $s->left->kind === Plan_Kind::uint32 ? Plan_Kind::uint32 : Plan_Kind::integer,
					'mul', 'and', 'or', 'xor' => Plan_Kind::integer,
					'eq', 'ne', 'slt', 'sle', 'sgt', 'sge' => Plan_Kind::predicate,
					default => self::invalid('opcode'),
				};
				$input = in_array($s->opcode, ['fadd','fsub','fmul','oeq','une','olt','ole','ogt','oge'], true) ? Plan_Kind::floating : Plan_Kind::integer;
				if ($kind === Plan_Kind::uint32) $input = Plan_Kind::uint32;
				if ($s->left->kind !== $input || $s->right->kind !== $input
					|| $s->result->kind !== $kind) self::invalid('binary');
			} elseif ($s instanceof Plan_Call) {
				if ($s->target !== null && !in_array($s->target->kind, [Plan_Kind::address, Plan_Kind::function_pointer], true)) self::invalid('indirect callee');
				$s->abi->bind($s->arguments, $s->result->name);
				$s->abi->check_result($s->result);
			} elseif ($s instanceof Plan_Field) {
				if ($s->record->kind !== Plan_Kind::address || !$s->record->layout || $s->index < 0
					|| $s->index >= count($s->record->layout->fields) || $s->result->kind !== Plan_Kind::address
					|| $s->result->layout !== ($s->record->layout->members[$s->index] ?? null) || $s->result->pointee !== ($s->record->layout->scalars[$s->index] ?? Plan_Kind::integer)) self::invalid('projection');
			} elseif ($s instanceof Plan_Owner_Identity) {
				if ($s->result->kind !== Plan_Kind::predicate || $s->left->kind !== Plan_Kind::record || $s->right->kind !== Plan_Kind::record
					|| !$s->left->layout instanceof Owner_Layout || !$s->right->layout instanceof Owner_Layout || $s->left->layout->family !== $s->right->layout->family) self::invalid('owner identity');
			} elseif ($s instanceof Plan_Unreachable) {
				$ended = true;
			} elseif ($s instanceof Plan_Return) {
				$plan->abi->check_return($s->value);
				$ended = true;
			} elseif ($s instanceof Plan_Switch) {
				if (!in_array($s->value->kind, [Plan_Kind::integer, Plan_Kind::uint32], true)) self::invalid('switch value');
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
		foreach ($plan->life->handlers as $index => $handler) {
			if (!isset($plan->life->unwind[$index]) || $handler->depth > count($plan->life->unwind[$index])
				|| !in_array($handler->binding->layout?->prefix, ['exception', 'pending'], true)) self::invalid('exception region');
			if ($handler->native !== null) {
				if ($handler->native->depth > $handler->depth || $handler->native->binding->layout?->prefix !== 'pending') self::invalid('enclosing finalizer');
				$targets[$handler->native->label] = true;
			}
			$targets[$handler->label] = true;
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
		$floating = str_starts_with($step->name, 'vector_float64_');
		$operation = preg_replace('/^vector_(?:int64|string|bool_t|float64)_/', 'vector_', $step->name);
		$operation = preg_replace('/^(?:false_(?:int64|string|vector_int64|vector_string)|nullable_(?:int64|string|bool|float64))_/', 'carrier_', $operation);
		if (str_starts_with($operation, 'hash_int64_string_')) $operation = 'hash_bool_string_' . substr($operation, strlen('hash_int64_string_'));
		$operation = preg_replace('/^(?:mixed|dynamic)_/', 'boxed_', $operation);
		$operation = preg_replace('/^boxed_extract_(?:14|15|16)_/', 'boxed_extract_', $operation);
		if (str_starts_with($operation, 'boxed_compound_')) $operation = 'boxed_compound';
		$signature = match ($operation) {
			'boxed_compound' => 'aai:', 'boxed_update_increment', 'boxed_update_decrement' => 'a:', 'boxed_require_key' => 'aa:', 'boxed_entry_read' => 'aaa:',
			'boxed_extract_int64', 'boxed_extract_bool_t' => 'a:i', 'boxed_extract_float64' => 'a:f', 'boxed_extract_uint32' => 'a:u', 'boxed_extract_string' => 'aa:',
			'boxed_read_int64', 'boxed_python_read_int64' => 'aai:', 'boxed_read_string', 'boxed_python_read_string' => 'aaa:',
			'boxed_tuple_slots_put' => 'aia:', 'boxed_tuple_finish' => 'aai:', 'boxed_tuple_slots_drop' => 'a:', 'boxed_tuple_slots_init', 'boxed_entries_init' => 'ai:', 'boxed_entries_finish' => 'aai:', 'boxed_entries_put' => 'aiaa:', 'boxed_entries_drop' => 'a:',
			'boxed_python_set_string' => 'aaa:', 'boxed_python_set_int64' => 'aia:',
			'boxed_count', 'boxed_empty' => 'a:i', 'boxed_set', 'boxed_child' => 'aaa:', 'boxed_key_string' => 'aa:', 'boxed_key_int64' => 'ai:', 'boxed_key_drop' => 'a:',
			'vector_record_contains_owner' => 'ao:b', 'vector_contains_int64', 'vector_contains_bool_t' => 'ai:b', 'vector_contains_float64' => 'af:b',
			'vector_contains_string', 'boxed_python_contains', 'boxed_python_equal', 'boxed_entry_present' => 'aa:b', 'boxed_has_int64' => 'ai:b', 'boxed_has_string' => 'aa:b',
			'boxed_default', 'boxed_from_null', 'boxed_drop', 'boxed_container', 'boxed_python_list' => 'a:',
			'boxed_copy', 'boxed_return', 'boxed_replace', 'boxed_append', 'boxed_from_string' => 'aa:',
			'boxed_from_integer', 'boxed_from_boolean' => 'ai:', 'boxed_from_floating' => 'af:',
			'boxed_is_null', 'boxed_is_boolean', 'boxed_is_integer', 'boxed_is_floating', 'boxed_is_string', 'boxed_is_container' => 'a:i',
			'coalesce_empty' => ':',
			'callable_default', 'callable_drop' => 'a:', 'callable_init' => 'ap:', 'callable_copy', 'callable_replace', 'callable_return' => 'aa:',
			'callable_present' => 'a:b', 'callable_require' => 'a:p',
			'string_equal_bytes' => 'aai:b',
			'pending_default', 'pending_replay', 'pending_drop' => 'a:',
			'weak_interface_from_view', 'weak_interface_lock', 'weak_interface_copy', 'weak_interface_return', 'weak_interface_replace' => 'aa:',
			'weak_interface_drop', 'weak_interface_default' => 'a:', 'weak_interface_empty', 'weak_interface_present' => 'a:b', 'interface_select' => 'aaaii:', 'interface_supports' => 'aa:i', 'interface_equal' => 'aa:b', 'interface_cast' => 'aai:o', 'interface_test' => 'aa:i',
			'interface_present' => 'a:b', 'interface_default', 'interface_drop' => 'a:', 'interface_init', 'record_interface' => 'aoa:', 'record_select_interface' => 'aoaii:', 'record_supports_interface' => 'oa:i', 'interface_method' => 'ai:a', 'interface_require' => 'a:a',
			'interface_return', 'interface_replace', 'interface_copy' => 'aa:', 'carrier_copy', 'carrier_return', 'carrier_replace' => 'aa:', 'carrier_default', 'carrier_drop' => 'a:', 'carrier_present' => 'a:b',
			'carrier_payload_equal' => match ($step->name) {
				'nullable_string_payload_equal' => 'aa:b', 'nullable_float64_payload_equal' => 'af:b', default => 'ai:b',
			}, 'carrier_equal' => 'aa:b', 'carrier_matches' => 'ai:b', 'carrier_wrap' => match ($step->name) {
				'nullable_string_wrap' => 'aa:', 'nullable_float64_wrap' => 'af:', default => 'ai:',
			},
			'carrier_get' => $step->name === 'nullable_float64_get' ? 'a:f' : (in_array($step->name, ['false_int64_get','nullable_int64_get','nullable_bool_get'], true) ? 'a:i' : 'aa:'),
			'hash_bool_string_input_init', 'hash_string_string_input_init', 'hash_int64_int64_input_init', 'hash_string_int64_input_init' => 'ai:',
			'hash_bool_string_input_finish', 'hash_string_string_input_finish', 'hash_int64_int64_input_finish', 'hash_string_int64_input_finish' => 'aai:',
			'hash_bool_string_input_drop', 'hash_string_string_input_drop', 'hash_int64_int64_input_drop', 'hash_string_int64_input_drop' => 'a:',
			'hash_bool_string_input_entry' => 'aiai:', 'hash_string_string_input_entry' => 'aiaa:',
			'hash_int64_int64_input_entry' => 'aiii:', 'hash_string_int64_input_entry' => 'aiia:',
			'hash_string_int64_at' => 'aai:', 'hash_string_int64_set' => 'aia:', 'hash_string_int64_has', 'hash_string_int64_remove' => 'ai:i',
			'hash_string_int64_size', 'hash_string_int64_empty' => 'a:i', 'hash_string_int64_default', 'hash_string_int64_drop' => 'a:',
			'hash_string_int64_copy', 'hash_string_int64_return', 'hash_string_int64_replace' => 'aa:',
			'hash_bool_string_at', 'hash_bool_string_has', 'hash_bool_string_remove' => 'aa:i', 'hash_bool_string_set' => 'aai:',
			'hash_bool_string_size', 'hash_bool_string_empty' => 'a:i', 'hash_bool_string_default', 'hash_bool_string_drop' => 'a:',
			'hash_bool_string_copy', 'hash_bool_string_return', 'hash_bool_string_replace' => 'aa:',
			'hash_string_string_at', 'hash_string_string_set' => 'aaa:', 'hash_string_string_has', 'hash_string_string_remove' => 'aa:i',
			'hash_string_string_size', 'hash_string_string_empty' => 'a:i', 'hash_string_string_default', 'hash_string_string_drop' => 'a:',
			'hash_string_string_copy', 'hash_string_string_replace', 'hash_string_string_return' => 'aa:',
			'hash_int64_int64_has', 'hash_int64_int64_remove', 'hash_int64_int64_at' => 'ai:i', 'hash_int64_int64_slot' => 'ai:a',
			'hash_int64_int64_set' => 'aii:', 'hash_int64_int64_size', 'hash_int64_int64_empty', 'hash_int64_int64_limit' => 'a:i',
			'hash_int64_int64_iteration_slot' => 'ai:a', 'hash_int64_int64_advance', 'hash_int64_int64_next' => 'aaia:b', 'hash_int64_int64_key_next' => 'aaiaa:b',
			'hash_int64_int64_default', 'hash_int64_int64_drop' => 'a:', 'hash_int64_int64_return', 'hash_int64_int64_copy', 'hash_int64_int64_replace' => 'aa:',
			'vector_record_clear', 'vector_record_compact_size', 'hash_record_clear' => 'a:', 'vector_record_capacity' => 'a:i',
			'vector_record_reserve', 'vector_record_compact' => 'aii:', 'hash_record_reserve' => 'ai:',
			'hash_record_reserve_input' => 'ai:', 'hash_record_insert_input' => 'aaa:', 'hash_record_integer_insert_input' => 'aia:',
			'hash_record_integer_get_or_null' => 'ai:o', 'hash_record_get_or_null' => 'aa:o', 'hash_record_integer_at' => 'ai:a', 'hash_record_integer_set' => 'aia:', 'hash_record_integer_has', 'hash_record_integer_remove' => 'ai:i',
			'hash_record_integer_next', 'hash_record_next' => 'aaiaa:b', 'hash_record_limit', 'hash_record_size', 'hash_record_empty' => 'a:i', 'hash_record_has', 'hash_record_remove' => 'aa:i', 'hash_record_set' => 'aaa:', 'hash_record_at' => 'aa:a', 'hash_record_drop' => 'a:',
			'hash_record_init', 'hash_record_copy', 'hash_record_replace', 'hash_record_return' => 'aa:',
			'vector_check_index' => 'ai:',
			'vector_record_init', 'vector_record_copy', 'vector_record_return', 'vector_record_replace', 'vector_record_append' => 'aa:',
			'vector_record_drop' => 'a:', 'vector_record_size', 'vector_record_empty' => 'a:i',
			'vector_record_at' => 'aii:a', 'vector_record_advance' => 'aaia:b',
			'vector_advance' => 'aaia:b', 'vector_slot' => 'ai:a', 'vector_next' => 'aaia:b', 'vector_key_next' => 'aaiaa:b',
			'vector_set' => $strings ? 'aia:' : ($floating ? 'aif:' : 'aii:'), 'vector_append' => $strings ? 'aa:' : ($floating ? 'af:' : 'ai:'),
			'vector_at' => $strings ? 'aai:' : ($floating ? 'ai:f' : 'ai:i'), 'vector_size', 'vector_empty' => 'a:i',
			'vector_copy', 'vector_return', 'vector_replace' => 'aa:', 'vector_default', 'vector_drop' => 'a:',
			'virtual_method' => 'oi:a', 'typed_alloc' => 'iaiaa:o', 'record_test' => 'oa:i', 'record_cast' => 'oai:o', 'exception_match' => 'aa:o', 'exception_alloc' => 'iaiaiai:o', 'exception_adopt' => 'ao:', 'trivial_alloc', 'alloc' => 'iai:o', 'integer' => 'i:o', 'require', 'payload' => 'o:a',
			'complete', 'retain', 'weak_retain' => 'o:', 'drop', 'weak_drop' => 'a:',
			'lock', 'weak' => 'o:o', 'present' => 'o:b', 'divide', 'remainder', 'shift_left', 'shift_right' => 'ii:i',
			'string_copy', 'string_append', 'string_return', 'string_replace' => 'aa:',
			'parse_decimal_int64' => 'a:i', 'checked_float64_to_int64' => 'f:i', 'checked_int64_to_uint8' => 'i:c', 'checked_int64_to_uint32' => 'i:u', 'float_divide' => 'ff:f', 'exception_init' => 'aaiai:', 'exception_copy', 'exception_replace', 'exception_return' => 'aa:',
			'exception_raise', 'exception_drop', 'exception_default' => 'a:', 'string_set_byte' => 'aic:', 'string_byte_at' => 'ai:c', 'string_order' => 'aa:i', 'string_equal' => 'aa:b', 'string_truth' => 'a:b', 'source_path' => 'aa:', 'string_init', 'string_assign_bytes' => 'aai:', 'string_drop', 'string_default', 'string_print' => 'a:', 'bytes' => 'ai:', 'print', 'print_bool' => 'i:', 'print_float' => 'f:', default => preg_match('/^binding_([aifu]*)_([ifuv])_scpp_llvm_/', $step->name, $m) ? $m[1] . ':' . ($m[2] === 'v' ? '' : $m[2]) : self::invalid('native operation'),
		};
		$kind = static fn(Plan_Value $v): string => match ($v->kind) {
			Plan_Kind::record => $v->layout instanceof Owner_Layout ? 'o' : 'r',
			Plan_Kind::function_pointer => 'p', Plan_Kind::address => 'a', Plan_Kind::integer => 'i', Plan_Kind::predicate => 'b', Plan_Kind::floating => 'f', Plan_Kind::uint32 => 'u', Plan_Kind::uint8 => 'c',
		};
		$actual = implode('', array_map($kind, $step->arguments)) . ':' . ($step->result ? $kind($step->result) : '');
		if ($actual !== $signature) self::invalid("native signature for $step->name: expected $signature, got $actual");
		if (in_array($operation, ['vector_next', 'vector_key_next', 'vector_slot'], true)) {
			$output = $operation === 'vector_slot' ? $step->result : $step->arguments[array_key_last($step->arguments)];
			if ($strings ? !$output->layout instanceof String_Layout
				: ($output->layout !== null || $output->pointee !== ($floating ? Plan_Kind::floating : Plan_Kind::integer))) self::invalid('vector iteration output');
		}
		if (in_array($step->name, ['drop', 'weak_drop'], true) && $step->arguments[0]->layout?->drop !== $step->name) self::invalid('cleanup slot');
	}

	private static function invalid(string $reason): never
	{
		throw new \LogicException('Invalid LLVM plan: ' . $reason);
	}
}
