<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Project the trusted Connector/C calls through their fixed scalar and counted-byte boundary.
 * Stage 3 M15 keep counted byte projections within the connector ABI.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_MySqli
{
	/** Use the prepared cursor predicate to emit the matching static diagnostic on failure. */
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
		$bridge = $step->operation;
		$typed = library_function::identity('runtime-mysqli', mysqli_retained_binding::BRIDGE);
		$mixed = library_function::identity('runtime-mysqli', mysqli_retained_binding::MIXED_BRIDGE);
		[$receiver, $codes] = $step->arguments;
		$slots = array_slice($step->arguments, 2);
		if (!in_array($bridge, [$typed, $mixed], true) || $receiver->kind !== 'mysqli_stmt' || $codes->kind !== 'string' || !$slots) {
			throw new \LogicException('Invalid retained-slot bridge call');
		}
		$text_view = $this->mysqli_text_view();
		$views = in_array('mixed_ref', array_column($slots, 'kind'), true)
			? $this->mysqli_retained_box_views($bridge === $mixed, $text_view) : $text_view;
		$shape = '{i64, ptr}';
		$count = count($slots);
		$text = $this->mysqli_argument_pack($id, $shape, $count);
		foreach ($slots as $i => $slot) {
			[$code, $allowed] = match ($slot->kind) {
				'int_ref' => [105, ['i64']],
				'float_ref' => [100, ['i64', 'f64']],
				'string_ref' => [115, ['string']],
				'mixed_ref' => [109, ['mixed']],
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
		$text .= "  $id.pack = ptrtoint ptr $id.slots to i64\n";
		return $text . $this->mysqli_bridge_call($bridge, $step, $id, [
			['ptr', self::operand($receiver->value)], ['ptr', self::operand($codes->value)],
			['i64', "$id.pack"], ['i64', (string)$count], ['i64', "ptrtoint (ptr $views to i64)"],
		]);
	}

	/** Borrow canonical text for a synchronous C call, with the terminator outside the count. */
	private function mysqli_text_input(scalar_place $place, string $id, bool $counted = true): string
	{
		if ($place->type !== 'string') throw new \LogicException('Expected mysqli byte input');
		$empty = $this->literal('');
		$text = $this->view($place, $id)
			. "  $id.empty = icmp eq i64 $id.size, 0\n"
			. "  $id.ptr = select i1 $id.empty, ptr $empty, ptr $id.data\n";
		if ($counted) {
			$text .= "  $id.used = sub i64 $id.size, 1\n"
				. "  $id.count = select i1 $id.empty, i64 0, i64 $id.used\n";
		}
		return $text;
	}

	/** Publish the borrowed counted-text view used by the mysqli bridge. */
	private function mysqli_text_view(): string
	{
		$text_view = '@r2.mysqli.retained.text_view';
		if (!isset($this->globals[$text_view])) {
			$view = $this->mysqli_text_input(new scalar_place('slot', 'string'), '%retained');
			$this->globals[$text_view] = "define internal void $text_view(ptr %slot, ptr %data_out, ptr %length_out) {\n" . $view
				. "  store ptr %retained.ptr, ptr %data_out\n  store i64 %retained.count, ptr %length_out\n  ret void\n}\n";
		}
		return $text_view;
	}

	private function mysqli_retained_box_views(bool $verified, string $text_view): string
	{
		if (!$verified) throw new \LogicException('Mixed retained slot requires verified mysqli bridge');
		$views = '@r2.mysqli.retained.views';
		$boxed_view = $this->mysqli_boxed_value_view();
		$this->globals[$views] ??= "$views = private constant {ptr, ptr} {ptr $text_view, ptr $boxed_view}\n";
		return $views;
	}

	/** Borrow a live boxed payload only for the synchronous Connector/C capture. */
	private function mysqli_boxed_value_view(): string
	{
		$source = '@r2.mysqli.boxed_value';
		if (isset($this->globals[$source])) return $source;
		$this->private_boxed_tables();
		$text_view = $this->mysqli_text_view();
		$tags = type_registry::INLINE_BOXED_SCALARS['tags'];
		$this->globals[$source] = <<<IR
define internal i64 $source(ptr %slot, ptr %bits, ptr %data_out, ptr %length_out) {
entry:
  %value = load %boxed.value, ptr %slot
  %kind = extractvalue %boxed.value %value, 0
  %word = extractvalue %boxed.value %value, 1
  switch i64 %kind, label %unsupported [
    i64 {$tags['null_t']}, label %null
    i64 {$tags['int64']}, label %integer
    i64 {$tags['float64']}, label %real
    i64 {$tags['string']}, label %text
  ]
null:
  ret i64 110
integer:
  store i64 %word, ptr %bits
  ret i64 105
real:
  store i64 %word, ptr %bits
  ret i64 100
text:
  %owner = inttoptr i64 %word to ptr
  %payload = getelementptr %control, ptr %owner, i32 1
  call void $text_view(ptr %payload, ptr %data_out, ptr %length_out)
  ret i64 115
unsupported:
  ret i64 0
}

IR;
		return $source;
	}

	/** The authored entry has proved a packed table and the exact positive width. */
	private function mysqli_values_capture(lowered_runtime_call $step, string $id): string
	{
		if (!inline_box_type_definition::has_private_packed_history() || $step->result?->type !== 'i64'
			|| array_column($step->arguments, 'kind') !== ['string', 'dynamic', 'int']) {
			throw new \LogicException('Unqualified Runtime 2 mysqli direct argument capture');
		}
		[$types, $values, $count] = array_column($step->arguments, 'value');
		$values = self::operand($values);
		$count = self::operand($count);
		$inspect = $this->mysqli_boxed_value_view();
		$row = '@r2.mysqli.boxed_row';
		$this->globals[$row] ??= <<<IR
define internal i64 $row(ptr %rows, i64 %index, ptr %bits, ptr %data_out, ptr %length_out) {
entry:
  %slot = getelementptr %boxed.row, ptr %rows, i64 %index, i32 1
  %kind = call i64 $inspect(ptr %slot, ptr %bits, ptr %data_out, ptr %length_out)
  ret i64 %kind
}

IR;
		$capture = '@scpp_mysqli_values_capture';
		$this->globals[$capture] ??= "declare i64 $capture(ptr, i64, ptr, ptr)\n";
		$text = $this->mysqli_text_input($types, "$id.codes", counted: false)
			. "  $id.table = load %boxed.value, ptr $values\n"
			. "  $id.owner = call ptr @boxed.table.owner(%boxed.value $id.table)\n"
			. "  $id.payload = getelementptr %control, ptr $id.owner, i32 1\n"
			. "  $id.rows = load ptr, ptr $id.payload\n"
			. "  $id.captured = call i64 $capture(ptr $id.codes.ptr, i64 $count, ptr $id.rows, ptr $row)\n"
			. "  $id.allocated = icmp ne i64 $id.captured, 0\n";
		return $text . $this->guard("$id.allocated", 'allocation_failed')
			. "  store i64 $id.captured, ptr " . self::operand($step->result) . "\n";
	}

	/** The ID bridge borrows compact i64 storage after all source operands have run. */
	private function mysqli_id_slice(lowered_runtime_call $step, string $id): string
	{
		$bridge = library_function::identity('runtime-mysqli', mysqli_id_slice_binding::BRIDGE);
		[$receiver, $ids, $offset, $count, $codes] = $step->arguments;
		$tail = array_slice($step->arguments, 5);
		$tags = $step->pack?->tags;
		if ($step->operation !== $bridge || $receiver->kind !== 'mysqli_stmt' || !$ids->value instanceof scalar_place
			|| $ids->kind !== 'sequence' || $ids->value->buffer !== 'i64'
			|| $offset->kind !== 'int' || $count->kind !== 'int' || $codes->kind !== 'string'
			|| $tags === null || count($tags) !== count($tail)) {
			throw new \LogicException('Invalid ID slice bridge call');
		}
		$width = count($tail);
		$shape = '{i64, i64, ptr, i64}';
		$text = $this->view($ids->value, "$id.ids") . $this->mysqli_argument_pack($id, $shape, $width);
		foreach ($tail as $i => $argument) {
			$tag = match ($argument->kind) {
				'int' => 0,
				'float64_bits' => 1,
				'string' => 2,
				'null' => 3,
				default => throw new \LogicException('Unexpected ID slice tail type'),
			};
			if ($tag !== $tags[$i]) throw new \LogicException('Mismatched ID slice scalar-tail tag');
			$cell = "$id.cell.$i";
			$bits = '0';
			$data = 'null';
			$length = '0';
			if ($argument->kind === 'string') {
				if (!$argument->value instanceof scalar_place) {
					throw new \LogicException('Expected counted ID slice tail text');
				}
				$text .= $this->mysqli_text_input($argument->value, $cell);
				$data = "$cell.ptr";
				$length = "$cell.count";
			} elseif ($argument->kind !== 'null') {
				$bits = self::operand($argument->value);
			}
			$text .= "  $cell.addr = getelementptr $shape, ptr $id.slots, i64 $i\n"
				. "  $cell.kind = getelementptr $shape, ptr $cell.addr, i32 0, i32 0\n"
				. "  $cell.bits = getelementptr $shape, ptr $cell.addr, i32 0, i32 1\n"
				. "  $cell.ptr_addr = getelementptr $shape, ptr $cell.addr, i32 0, i32 2\n"
				. "  $cell.length_addr = getelementptr $shape, ptr $cell.addr, i32 0, i32 3\n"
				. "  store i64 $tag, ptr $cell.kind\n  store i64 $bits, ptr $cell.bits\n"
				. "  store ptr $data, ptr $cell.ptr_addr\n  store i64 $length, ptr $cell.length_addr\n";
		}
		$text .= "  $id.data = ptrtoint ptr $id.ids.data to i64\n  $id.pack = ptrtoint ptr $id.slots to i64\n";
		return $text . $this->mysqli_bridge_call($bridge, $step, $id, [
			['ptr', self::operand($receiver->value)], ['i64', "$id.data"], ['i64', "$id.ids.size"],
			['i64', self::operand($offset->value)], ['i64', self::operand($count->value)], ['ptr', self::operand($codes->value)],
			['i64', "$id.pack"], ['i64', (string)$width],
		]);
	}

	private function mysqli_argument_pack(string $id, string $shape, int $count): string
	{
		$this->globals['llvm.stacksave.p0'] = "declare ptr @llvm.stacksave.p0()\n";
		$this->globals['llvm.stackrestore.p0'] = "declare void @llvm.stackrestore.p0(ptr)\n";
		return "  $id.stack = call ptr @llvm.stacksave.p0()\n  $id.slots = alloca [$count x $shape], align 8\n";
	}

	/** @param list<array{string,string}> $arguments */
	private function mysqli_bridge_call(string $bridge, lowered_runtime_call $step, string $id, array $arguments): string
	{
		$name = '@fn_' . $bridge;
		$types = implode(', ', array_column($arguments, 0));
		$operands = implode(', ', array_map(static fn(array $argument): string => implode(' ', $argument), $arguments));
		$layout = Llvm2_Return::direct(false);
		$this->globals[$name] = "declare {$layout->type()} $name($types)\n";
		$call = "$id.result";
		$label = 'mysqli.bridge.' . $this->next++;
		$text = "  $call = call {$layout->type()} $name($operands)\n"
			. "  call void @llvm.stackrestore.p0(ptr $id.stack)\n"
			. $layout->check($call) . "  br i1 $call.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($layout->state($call)) . "$label.ok:\n";
		if ($step->result !== null) {
			$text .= "  $id.value = extractvalue {$layout->type()} $call, 0\n  store i64 $id.value, ptr " . self::operand($step->result) . "\n";
		}
		return $text;
	}


	/** Lower the connector's prepared role with its matching native parameters and result storage. */
	private function mysqli_connector(lowered_runtime_call $step, string $id): string
	{
		if ($step->operation === 'mysqli.values_capture') return $this->mysqli_values_capture($step, $id);
		if ($step->operation === 'mysqli.boxed_store_column') {
			if (!inline_box_type_definition::has_private_materialized() || $step->result !== null
				|| array_column($step->arguments, 'kind') !== ['dynamic_ref', 'string', 'dynamic']) {
				throw new \LogicException('Unqualified Runtime 2 mysqli result column');
			}
			$this->private_boxed_tables();
			[$row, $name, $value] = array_map(static fn(lowered_runtime_argument $arg) => self::operand($arg->value), $step->arguments);
			// Column names enter the string-key path without source subscript normalization.
			return "  $id.value = load %boxed.value, ptr $value\n"
				. "  $id.state = call i64 @boxed.set(ptr $row, i1 false, i1 true, i1 false, i1 false, i64 -1, ptr $name, %boxed.value $id.value)\n"
				. $this->private_boxed_check("$id.state", $id);
		}
		if ($step->operation === 'mysqli.boxed_result_mode' && !$step->arguments && $step->result?->type === 'i64') {
			$enabled = (int)inline_box_type_definition::has_private_materialized();
			return "  store i64 $enabled, ptr " . self::operand($step->result) . "\n";
		}
		if ($step->operation === 'mysqli.boxed_real' && array_column($step->arguments, 'kind') === ['int']
			&& $step->result?->type === 'i64') {
			return '  store i64 ' . self::operand($step->arguments[0]->value) . ', ptr ' . self::operand($step->result) . "\n";
		}
		[$inputs, $result] = match ($step->operation) {
			'mysqli.init' => [[], 'i64'],
			'mysqli.connect' => [['int', 'string', 'string', 'string', 'string', 'int', 'string'], 'i64'],
			'mysqli.close', 'mysqli.free_result', 'mysqli.stmt_close', 'mysqli.stmt_free_result',
			'mysqli.stmt_reader_close', 'mysqli.direct_dispose', 'mysqli.bind_storage_drop', 'mysqli.batch_column_drop' => [['int'], null],
			'mysqli.errno', 'mysqli.insert_id', 'mysqli.affected_rows', 'mysqli.num_rows', 'mysqli.buffered_width', 'mysqli.buffered_next',
			'mysqli.begin_transaction', 'mysqli.commit', 'mysqli.rollback', 'mysqli.transaction_status',
			'mysqli.stmt_init', 'mysqli.stmt_param_count', 'mysqli.stmt_execute', 'mysqli.stmt_errno',
			'mysqli.stmt_insert_id', 'mysqli.stmt_affected_rows', 'mysqli.stmt_field_count',
			'mysqli.stmt_reader_width', 'mysqli.stmt_reader_next', 'mysqli.stmt_typed_next', 'mysqli.stmt_free_checked',
			'mysqli.stmt_more_results', 'mysqli.stmt_next_result',
			'mysqli.direct_reader', 'mysqli.direct_fields', 'mysqli.direct_more', 'mysqli.direct_next_result',
			'mysqli.direct_clear', 'mysqli.retained_capture', 'mysqli.batch_row_new' => [['int'], 'i64'],
			'mysqli.stmt_reader_type', 'mysqli.stmt_reader_null', 'mysqli.stmt_reader_real_bits', 'mysqli.buffered_type' => [['int', 'int'], 'i64'],
			'mysqli.buffered_bytes' => [['int', 'int', 'int', 'int_ref'], 'string'],
			'mysqli.buffered_classify' => [['int', 'string', 'int_ref'], 'i64'],
			'mysqli.stmt_reader', 'mysqli.stmt_stream_reader' => [['int', 'int_ref'], 'i64'],
			'mysqli.stmt_reader_name', 'mysqli.stmt_typed_string', 'mysqli.direct_string', 'mysqli.buffered_name' => [['int', 'int'], 'string'],
			'mysqli.stmt_typed_int', 'mysqli.direct_use', 'mysqli.direct_null', 'mysqli.direct_int', 'mysqli.bound_execute',
			'mysqli.batch_column_new', 'mysqli.batch_array_size' => [['int', 'int'], 'i64'],
			'mysqli.batch_column_null', 'mysqli.batch_bulk_drop' => [['int', 'int'], null],
			'mysqli.batch_column_int' => [['int', 'int', 'int'], null],
			'mysqli.batch_column_real' => [['int', 'int', 'float64_bits'], null],
			'mysqli.batch_column_text' => [['int', 'int', 'string'], 'checked_void'],
			'mysqli.batch_stage_bulk' => [['int', 'int', 'int'], 'checked_void'],
			'mysqli.batch_stage' => [['int', 'int', 'int', 'int'], null],
			'mysqli.stmt_typed_float', 'mysqli.direct_float' => [['int', 'int'], 'double'],
			'mysqli.retained_stage' => [['string', 'int', 'int', 'int'], 'i64'],
			'mysqli.id_slice_execute' => [['int', 'int', 'int', 'int', 'string', 'int', 'int'], 'i64'],
			'mysqli.direct_next' => [['int', 'string', 'int'], 'i64'],
			'mysqli.stmt_typed_reader' => [['int', 'string', 'int', 'int_ref'], 'i64'],
			'mysqli.stmt_reader_bytes' => [['int', 'int', 'int_ref'], 'string'],
			'mysqli.error', 'mysqli.stmt_error' => [['int'], 'string'],
			'mysqli.charset', 'mysqli.stmt_prepare', 'mysqli.direct_send' => [['int', 'string'], 'i64'],
			'mysqli.query' => [['int', 'string', 'int_ref'], 'i64'],
		};
		$output = $step->result;
		$storage = match ($result) {
			'double'=>'i64',
			'checked_void'=>null,
			default=>$result
		};
		if (array_column($step->arguments, 'kind') !== $inputs || $output?->type !== $storage) {
			throw new \LogicException('Invalid Runtime 2 mysqli host signature');
		}
		$name = 'scpp_' . str_replace('.', '_', $step->operation);
		$text = '';
		$arguments = $types = [];
		foreach ($step->arguments as $index => $argument) {
			$value = $argument->value;
			if ($argument->kind === 'string') {
				if (!$value instanceof scalar_place) throw new \LogicException('Expected mysqli byte input');
				$view = "$id.part$index";
				$counted_input = in_array($step->operation,
					['mysqli.query', 'mysqli.stmt_prepare', 'mysqli.direct_send', 'mysqli.batch_column_text', 'mysqli.buffered_classify'], true);
				$text .= $this->mysqli_text_input($value, $view, $counted_input);
				$arguments[] = "ptr $view.ptr";
				$types[] = 'ptr';
				if ($counted_input) {
					$arguments[] = "i64 $view.count";
					$types[] = 'i64';
				}
			} else {
				$type = $argument->kind === 'int_ref' ? 'ptr' : 'i64';
				$types[] = $type;
				$arguments[] = "$type " . self::operand($value);
			}
		}
		$counted = in_array($step->operation, ['mysqli.stmt_reader_name', 'mysqli.stmt_reader_bytes', 'mysqli.stmt_typed_string', 'mysqli.direct_string', 'mysqli.buffered_bytes', 'mysqli.buffered_name'], true);
		if ($counted) {
			$text .= "  $id.length.slot = alloca i64, align 8\n";
			$types[] = 'ptr';
			$arguments[] = "ptr $id.length.slot";
		}
		$type = match ($result) {
			'string' => 'ptr',
			'checked_void' => 'i64',
			null => 'void',
			default => $result
		};
		$this->globals[$name] = "declare $type @$name(" . implode(', ', $types) . ")\n";
		$call = "call $type @$name(" . implode(', ', $arguments) . ")\n";
		if ($result === 'checked_void') {
			return $text . "  $id.result = $call"
				. "  $id.allocated = icmp ne i64 $id.result, 0\n" . $this->guard("$id.allocated", 'allocation_failed');
		}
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
		if (in_array($step->operation, ['mysqli.stmt_reader', 'mysqli.stmt_stream_reader', 'mysqli.stmt_typed_reader'], true)) {
			$diagnostic = $step->arguments[array_key_last($step->arguments)]->value;
			$text .= $this->mysqli_reader_allocation($id, $diagnostic);
		}
		if (in_array($step->operation, ['mysqli.stmt_typed_next', 'mysqli.id_slice_execute'], true)) {
			$text .= "  $id.allocated = icmp ne i64 $id.result, -3\n"
				. $this->guard("$id.allocated", 'allocation_failed');
		}
		if (in_array($step->operation, ['mysqli.direct_reader', 'mysqli.retained_stage', 'mysqli.retained_capture',
			'mysqli.batch_column_new', 'mysqli.batch_row_new'], true)) {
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
