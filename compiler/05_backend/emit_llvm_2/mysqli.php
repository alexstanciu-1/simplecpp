<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Project the trusted Connector/C calls through their fixed scalar and counted-byte boundary. */
trait Llvm2_MySqli
{
	private function mysqli_cursor_check(lowered_runtime_call $step, string $id): string
	{
		$role = substr($step->operation, strlen('mysqli.cursor_require_'));
		[$message, $code] = Runtime_Requirements::MYSQLI_CURSOR_CHECKS[$role]
			?? throw new \LogicException('Unknown Runtime 2 mysqli cursor guard');
		if ($step->result !== null || array_column($step->arguments, 'kind') !== ['bool']) {
			throw new \LogicException('Invalid Runtime 2 mysqli cursor check');
		}
		$valid = self::operand($step->arguments[0]->value);
		return "  $id.valid = icmp ne i64 $valid, 0\n" . $this->guard("$id.valid", $message, $code);
	}

	/** The transient table only carries already-proven source slots to the verified authored entry. */
	private function mysqli_retained_slots(lowered_runtime_call $step, string $id): string
	{
		$bridge = library_function::identity('runtime-mysqli', mysqli_retained_binding::BRIDGE);
		[$receiver, $codes] = $step->arguments;
		$slots = array_slice($step->arguments, 2);
		if ($step->operation !== $bridge || $receiver->kind !== 'mysqli_stmt' || $codes->kind !== 'string' || !$slots) {
			throw new \LogicException('Invalid retained-slot bridge call');
		}
		$text_view = '@r2.mysqli.retained.text_view';
		if (!isset($this->globals[$text_view])) {
			$view = $this->view(new scalar_place('slot', 'string'), '%retained');
			$empty = $this->literal('');
			$this->globals[$text_view] = "define internal void $text_view(ptr %slot, ptr %data_out, ptr %length_out) {\n" . $view
				. "  %empty = icmp eq i64 %retained.size, 0\n  %data = select i1 %empty, ptr $empty, ptr %retained.data\n"
				. "  %used = sub i64 %retained.size, 1\n  %length = select i1 %empty, i64 0, i64 %used\n"
				. "  store ptr %data, ptr %data_out\n  store i64 %length, ptr %length_out\n  ret void\n}\n";
		}
		$this->globals['llvm.stacksave.p0'] = "declare ptr @llvm.stacksave.p0()\n";
		$this->globals['llvm.stackrestore.p0'] = "declare void @llvm.stackrestore.p0(ptr)\n";
		$shape = '{i64, ptr}';
		$count = count($slots);
		$text = "  $id.stack = call ptr @llvm.stacksave.p0()\n  $id.slots = alloca [$count x $shape], align 8\n";
		foreach ($slots as $i => $slot) {
			[$code, $allowed] = match ($slot->kind) {
				'int_ref' => [105, ['i64']],
				'float_ref' => [100, ['i64', 'f64']],
				'string_ref' => [115, ['string']],
				default => throw new \LogicException('Unexpected retained slot mode'),
			};
			if (!$slot->value instanceof scalar_place || !in_array($slot->value->type, $allowed, true)) {
				throw new \LogicException('Invalid retained slot storage');
			}
			$address = self::operand($slot->value);
			$text .= "  $id.kind.$i = getelementptr $shape, ptr $id.slots, i64 $i, i32 0\n"
				. "  $id.address.$i = getelementptr $shape, ptr $id.slots, i64 $i, i32 1\n"
				. "  store i64 $code, ptr $id.kind.$i\n  store ptr $address, ptr $id.address.$i\n";
		}
		$name = '@fn_' . $bridge;
		$this->globals[$name] = "declare { i64, i64 } $name(ptr, ptr, i64, i64, i64)\n";
		$owner = self::operand($receiver->value);
		$types = self::operand($codes->value);
		$layout = Llvm2_Return::direct(false);
		$call = "$id.bound";
		$label = 'bind.retained.' . $this->next++;
		$text .= "  $id.pack = ptrtoint ptr $id.slots to i64\n"
			. "  $call = call { i64, i64 } $name(ptr $owner, ptr $types, i64 $id.pack, i64 $count, i64 ptrtoint (ptr $text_view to i64))\n"
			. "  call void @llvm.stackrestore.p0(ptr $id.stack)\n"
			. $layout->check($call) . "  br i1 $call.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($layout->state($call)) . "$label.ok:\n";
		if ($step->result !== null) {
			$text .= "  $id.value = extractvalue { i64, i64 } $call, 0\n  store i64 $id.value, ptr " . self::operand($step->result) . "\n";
		}
		return $text;
	}


	private function mysqli_connector(lowered_runtime_call $step, string $id): string
	{
		[$inputs, $result] = match ($step->operation) {
			'mysqli.init' => [[], 'i64'],
			'mysqli.connect' => [['int', 'string', 'string', 'string', 'string', 'int', 'string'], 'i64'],
			'mysqli.close', 'mysqli.free_result', 'mysqli.stmt_close', 'mysqli.stmt_free_result',
			'mysqli.stmt_reader_close', 'mysqli.direct_dispose', 'mysqli.retained_drop' => [['int'], null],
			'mysqli.errno', 'mysqli.insert_id', 'mysqli.affected_rows', 'mysqli.num_rows',
			'mysqli.begin_transaction', 'mysqli.commit', 'mysqli.rollback', 'mysqli.transaction_status',
			'mysqli.stmt_init', 'mysqli.stmt_param_count', 'mysqli.stmt_execute', 'mysqli.stmt_errno',
			'mysqli.stmt_insert_id', 'mysqli.stmt_affected_rows', 'mysqli.stmt_field_count',
			'mysqli.stmt_reader_width', 'mysqli.stmt_reader_next', 'mysqli.stmt_typed_next', 'mysqli.stmt_free_checked',
			'mysqli.stmt_more_results', 'mysqli.stmt_next_result',
			'mysqli.direct_reader', 'mysqli.direct_fields', 'mysqli.direct_more', 'mysqli.direct_next_result',
			'mysqli.direct_clear', 'mysqli.retained_capture' => [['int'], 'i64'],
			'mysqli.stmt_reader_type', 'mysqli.stmt_reader_null', 'mysqli.stmt_reader_real_bits' => [['int', 'int'], 'i64'],
			'mysqli.stmt_reader' => [['int', 'int_ref'], 'i64'],
			'mysqli.stmt_reader_name', 'mysqli.stmt_typed_string', 'mysqli.direct_string' => [['int', 'int'], 'string'],
			'mysqli.stmt_typed_int', 'mysqli.direct_use', 'mysqli.direct_null', 'mysqli.direct_int', 'mysqli.retained_execute' => [['int', 'int'], 'i64'],
			'mysqli.stmt_typed_float', 'mysqli.direct_float' => [['int', 'int'], 'double'],
			'mysqli.retained_stage' => [['string', 'int', 'int', 'int'], 'i64'],
			'mysqli.direct_next' => [['int', 'string', 'int'], 'i64'],
			'mysqli.stmt_typed_reader' => [['int', 'string', 'int', 'int_ref'], 'i64'],
			'mysqli.stmt_reader_bytes' => [['int', 'int', 'int_ref'], 'string'],
			'mysqli.error', 'mysqli.stmt_error' => [['int'], 'string'],
			'mysqli.charset', 'mysqli.stmt_prepare', 'mysqli.direct_send' => [['int', 'string'], 'i64'],
			'mysqli.query' => [['int', 'string', 'int_ref'], 'i64'],
		};
		$output = $step->result;
		if (array_column($step->arguments, 'kind') !== $inputs || $output?->type !== ($result === 'double' ? 'i64' : $result)) {
			throw new \LogicException('Invalid Runtime 2 mysqli host signature');
		}
		$name = 'scpp_' . str_replace('.', '_', $step->operation);
		$text = '';
		$arguments = $types = [];
		foreach ($step->arguments as $index => $argument) {
			$value = $argument->value;
			if ($argument->kind === 'string') {
				if (!$value instanceof scalar_place || $value->type !== 'string') throw new \LogicException('Expected mysqli byte input');
				$view = "$id.part$index";
				$empty = $this->literal('');
				$text .= $this->view($value, $view)
					. "  $view.empty = icmp eq i64 $view.size, 0\n"
					. "  $view.ptr = select i1 $view.empty, ptr $empty, ptr $view.data\n";
				$arguments[] = "ptr $view.ptr";
				$types[] = 'ptr';
				if (in_array($step->operation, ['mysqli.query', 'mysqli.stmt_prepare', 'mysqli.direct_send'], true)) {
					$text .= "  $view.used = sub i64 $view.size, 1\n"
						. "  $view.count = select i1 $view.empty, i64 0, i64 $view.used\n";
					$arguments[] = "i64 $view.count";
					$types[] = 'i64';
				}
			} else {
				$type = $argument->kind === 'int_ref' ? 'ptr' : 'i64';
				$types[] = $type;
				$arguments[] = "$type " . self::operand($value);
			}
		}
		$counted = in_array($step->operation, ['mysqli.stmt_reader_name', 'mysqli.stmt_reader_bytes', 'mysqli.stmt_typed_string', 'mysqli.direct_string'], true);
		if ($counted) {
			$text .= "  $id.length.slot = alloca i64, align 8\n";
			$types[] = 'ptr';
			$arguments[] = "ptr $id.length.slot";
		}
		$type = match ($result) {'string' => 'ptr', null => 'void', default => $result};
		$this->globals[$name] = "declare $type @$name(" . implode(', ', $types) . ")\n";
		$call = "call $type @$name(" . implode(', ', $arguments) . ")\n";
		if ($output === null) return $text . "  $call";
		if ($counted) {
			$text .= "  $id.bytes = $call";
			if ($step->operation === 'mysqli.stmt_reader_bytes') {
				$text .= $this->mysqli_reader_allocation($id, $step->arguments[2]->value);
			}
			return $text . "  $id.length = load i64, ptr $id.length.slot\n" . $this->fresh_counted_c_text($output, $id);
		}
		if ($result === 'string') {
			$length = $this->external('c_string_length');
			return $text . "  $id.bytes = $call"
				. "  $id.length = call $length(ptr $id.bytes)\n" . $this->fresh_counted_c_text($output, $id);
		}
		if ($result === 'double') {
			return $text . "  $id.real = $call"
				. "  $id.result = bitcast double $id.real to i64\n"
				. "  store i64 $id.result, ptr " . self::operand($output) . "\n";
		}
		$text .= "  $id.result = $call";
		if ($step->operation === 'mysqli.stmt_reader' || $step->operation === 'mysqli.stmt_typed_reader') {
			$diagnostic = $step->arguments[array_key_last($step->arguments)]->value;
			$text .= $this->mysqli_reader_allocation($id, $diagnostic);
		}
		if ($step->operation === 'mysqli.stmt_typed_next') {
			$text .= "  $id.allocated = icmp ne i64 $id.result, -3\n"
				. $this->guard("$id.allocated", 'allocation_failed');
		}
		if (in_array($step->operation, ['mysqli.direct_reader', 'mysqli.retained_stage', 'mysqli.retained_capture'], true)) {
			$text .= "  $id.allocated = icmp ne i64 $id.result, 0\n"
				. $this->guard("$id.allocated", 'allocation_failed');
		}
		return $text . "  store i64 $id.result, ptr " . self::operand($output) . "\n";
	}

	/** Connector return values and capture reservation failures use separate paths. */
	private function mysqli_reader_allocation(string $id, scalar_place $diagnostic): string
	{
		return "  $id.diagnostic = load i64, ptr " . self::operand($diagnostic) . "\n"
			. "  $id.allocated = icmp sge i64 $id.diagnostic, 0\n"
			. $this->guard("$id.allocated", 'allocation_failed');
	}
}
