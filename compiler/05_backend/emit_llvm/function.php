<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_abi.php';
require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/parallel.php';
require_once __DIR__ . '/structured.php';

/** Render individual function definitions and their operands. */
trait Scalar_Llvm_Function
{
	use Llvm_Native_Abi;
	use Llvm_Parallel, Llvm_Boxes;

	/** Fresh storage for a forwarded descriptor, including over-aligned payloads. */
	private static function descriptor_storage(string $id, string $d): string
	{
		return "  %$id.bytes = load i64, ptr %$d\n  %$id.ap = getelementptr %g.desc, ptr %$d, i32 0, i32 1\n"
			. "  %$id.align = load i64, ptr %$id.ap\n  %$id.pad = sub i64 %$id.align, 1\n"
			. "  %$id.n = add i64 %$id.bytes, %$id.pad\n  %$id.raw = alloca i8, i64 %$id.n\n"
			. "  %$id.addr = ptrtoint ptr %$id.raw to i64\n  %$id.end = add i64 %$id.addr, %$id.pad\n"
			. "  %$id.mask = sub i64 0, %$id.align\n  %$id.start = and i64 %$id.end, %$id.mask\n"
			. "  %$id = inttoptr i64 %$id.start to ptr\n";
	}

	/** Preserve normalized words and keep potentially invalid conversions and shifts off the failure edge.
	 * @param lowered_cleanup_local[] $actions */
	private function width_operation(scalar_instruction $step, Llvm_Control $flow, array $actions /** list<lowered_cleanup_local> */): string
	{
		[$word, $bits, $signed] = $step->arguments;
		$id = $step->result;
		$value = self::operand($word);
		$extend = $signed ? 'sext' : 'zext';
		if ($step->op === scalar_opcode::truncate_integer) {
			return "  %$id.raw = trunc i64 $value to i$bits\n  %$id = $extend i$bits %$id.raw to i64\n";
		}
		$this->binding('scpp_generic_integer_error', 'checked-word');
		$this->scalar_helpers['integer_error'] = "declare void @scpp_generic_integer_error(i32) cold noreturn\n";
		if ($step->op === scalar_opcode::float_to_integer) {
			// Exclusive powers of two avoid rounding int64 max up. Ordered comparisons exclude NaN.
			$this->scalar_helpers['trunc_f64'] = "declare double @llvm.trunc.f64(double)\n";
			$upper = 2.0 ** ($bits - $signed);
			$lo = sprintf('0x%016X', Scalar_Function_Lowering::float_bits($signed ? -$upper : 0.0));
			$hi = sprintf('0x%016X', Scalar_Function_Lowering::float_bits($upper));
			return "  %$id.input = bitcast i64 $value to double\n  %$id.fp = call double @llvm.trunc.f64(double %$id.input)\n"
				. "  %$id.lo = fcmp oge double %$id.fp, $lo\n  %$id.hi = fcmp olt double %$id.fp, $hi\n"
				. "  %$id.ok = and i1 %$id.lo, %$id.hi\n  br i1 %$id.ok, label %$id.cast, label %$id.fail\n$id.fail:\n"
				. $flow->call('void @scpp_generic_integer_error(i32 0)', '', $actions)
				. "  unreachable\n$id.cast:\n  %$id = fptosi double %$id.fp to i64\n";
		}
		$count = self::operand($step->arguments[3]);
		$op = $step->op === scalar_opcode::shift_left ? 'shl' : ($signed ? 'ashr' : 'lshr');
		$text = '';
		if (is_string($bits)) {
			$text = "  %$id.bytes = load i64, ptr %$bits\n  %$id.bits = shl i64 %$id.bytes, 3\n";
			$bits = "%$id.bits";
		}
		$text .= "  %$id.ok = icmp ult i64 $count, $bits\n  br i1 %$id.ok, label %$id.shift, label %$id.fail\n$id.fail:\n"
			. $flow->call('void @scpp_generic_integer_error(i32 3)', '', $actions) . "  unreachable\n$id.shift:\n";
		if (is_string($bits) || $bits === 64) return $text . "  %$id = $op i64 $value, $count\n";
		return $text . "  %$id.n = trunc i64 $count to i$bits\n  %$id.input = trunc i64 $value to i$bits\n"
			. "  %$id.raw = $op i$bits %$id.input, %$id.n\n  %$id = $extend i$bits %$id.raw to i64\n";
	}

	/** Use the caller's unwind edge for a zero divisor. Keep the signed minimum case defined in IR. */
	private static function checked_quotient(string $id, string $op, string $a, string $b, string $error): string
	{
		return "  %$id.zero = icmp eq i64 $b, 0\n  br i1 %$id.zero, label %$id.fail, label %$id.ok\n"
			. "$id.fail:\n{$error}  unreachable\n$id.ok:\n"
			. "  %$id.min = icmp eq i64 $a, -9223372036854775808\n  %$id.neg = icmp eq i64 $b, -1\n"
			. "  %$id.wrap = and i1 %$id.min, %$id.neg\n  %$id.divisor = select i1 %$id.wrap, i64 1, i64 $b\n"
			. "  %$id = $op i64 $a, %$id.divisor\n";
	}

	/** @param lowered_cleanup_local[] $actions */
	private function buffer_guard(Llvm_Control $flow, array $actions, string $id, string $test, int $code): string
	{
		$this->binding('scpp_buffer_failure', 'compact-buffers');
		$this->scalar_helpers['buffer_failure'] = "declare void @scpp_buffer_failure(i32) noreturn\n";
		return "  %$id.valid = icmp $test\n  br i1 %$id.valid, label %$id.ready, label %$id.failure\n$id.failure:\n"
			. $flow->call("void @scpp_buffer_failure(i32 $code)", '', $actions) . "  unreachable\n$id.ready:\n";
	}

	/** Use the checked dense-storage primitives and native table policy. @param lowered_cleanup_local[] $actions */
	private function collection_leaf(collection_leaf $s, Llvm_Control $flow, array $actions): string
	{
		$base = self::operand($s->receiver);
		$input = $s->input ? self::operand($s->input) : 'null';
		$index = self::operand($s->index);
		$out = $s->output ? self::operand($s->output) : 'null';
		$key = $s->key ? self::operand($s->key) : 'null';
		$id = $flow->name('collection');
		if ($s->op === 'sparse_word') {
			return "  %$id.word = load i64, ptr $base, align 1\n  store i64 %$id.word, ptr $out\n";
		}
		$limit = $s->op === 'sparse_count' ? sparse_header::LIVE : sparse_header::LIMIT;
		$controls = sparse_header::CONTROLS;
		if (str_starts_with($s->op, 'sparse_') && ($s->op !== 'sparse_masks'))
		{
			$text = "  %$id.lp = getelementptr i8, ptr $base, i64 $limit
  %$id.n = load i32, ptr %$id.lp
  %$id.limit = zext i32 %$id.n to i64\n";
			if ($s->op === 'sparse_count' || $s->op === 'sparse_capacity') return $text . "  store i64 %$id.limit, ptr $out\n";
			$text .= $this->buffer_guard($flow, $actions, "$id.index", "ult i64 $index, %$id.limit", 1)
				. "  %$id.cp = getelementptr i8, ptr $base, i64 $controls
  %$id.ctrl = load ptr, ptr %$id.cp
  %$id.p = getelementptr i8, ptr %$id.ctrl, i64 $index
  %$id.byte = load i8, ptr %$id.p\n";
			if ($s->op === 'sparse_control') return $text . "  %$id.control = zext i8 %$id.byte to i64\n  store i64 %$id.control, ptr $out\n";
			if ($s->op !== 'sparse_slot') throw new \LogicException($s->op);
			$address = "%{$s->slot->name}";
			$text .= $this->buffer_guard($flow, $actions, "$id.live", "ult i8 %$id.byte, " . sparse_header::EMPTY, 1)
				. self::slot_address("ptr %$s->buffer", $base, ($s->member !== null) ? "%$id.row" : $address, $index, $id, null);
			if ($s->member === null) return $text;
			$offset = sparse_header::FIELD_BYTES * $s->member;
			$fields = sparse_header::FIELDS;
			return $text . "  %$id.fp = getelementptr i8, ptr %$s->buffer, i64 $fields
  %$id.fields = load ptr, ptr %$id.fp
  %$id.member = getelementptr i8, ptr %$id.fields, i64 $offset
  %$id.off = load i64, ptr %$id.member
  $address = getelementptr i8, ptr %$id.row, i64 %$id.off\n";
		}
		if ($s->op === 'sparse_masks')
		{
			$empty = sparse_header::EMPTY;
			$text = "  %$id.lp = getelementptr i8, ptr $base, i64 $limit
  %$id.n = load i32, ptr %$id.lp
  %$id.limit = zext i32 %$id.n to i64
  %$id.t = load i64, ptr $input
  %$id.a = icmp ule i64 $index, %$id.limit
  %$id.b = icmp ult i64 %$id.t, $empty
  %$id.c = icmp ne i32 %$id.n, 0
  %$id.ab = and i1 %$id.a, %$id.b
  %$id.ok = and i1 %$id.ab, %$id.c
" . $this->buffer_guard($flow, $actions, $id, "eq i1 %$id.ok, true",1)
				. "  %$id.cp = getelementptr i8, ptr $base, i64 $controls
  %$id.ctrl = load ptr, ptr %$id.cp
  %$id.p = getelementptr i8, ptr %$id.ctrl, i64 $index
  %$id.x = load <16 x i8>, ptr %$id.p, align 1
  %$id.byte = trunc i64 %$id.t to i8
  %$id.one = insertelement <16 x i8> poison, i8 %$id.byte, i32 0
  %$id.tags = shufflevector <16 x i8> %$id.one, <16 x i8> poison, <16 x i32> zeroinitializer\n";
			$acc = '0';
			foreach ([null, $empty, sparse_header::DELETED, $empty] as $i => $byte)
			{
				$rhs = $i ? '<' . implode(', ',array_fill(0, 16, "i8 $byte")) . '>' : "%$id.tags";
				$op = $i === 3 ? 'ult' : 'eq';
				$shift = 16 * $i;
				$text .= "  %$id.m$i = icmp $op <16 x i8> %$id.x, $rhs
  %$id.bits$i = bitcast <16 x i1> %$id.m$i to i16
  %$id.ext$i = zext i16 %$id.bits$i to i64
  %$id.sh$i = shl i64 %$id.ext$i, $shift
  %$id.pack$i = or i64 $acc, %$id.sh$i\n";
				$acc = "%$id.pack$i";
			}
			return $text . "  store i64 $acc, ptr $out\n";
		}
		if ($s->op === 'group_masks') {
			$tail = intdiv(32, (int)$s->stride) - 1;
			$bits = 8 * (int)$s->stride;
			$this->scalar_helpers['group_limit'] = "declare i32 @llvm.usub.sat.i32(i32, i32)\n";
			$offset = sequence_header::compact->counter(false);
			return "  %$id.addr = getelementptr i8, ptr $base, i64 $offset\n"
				. "  %$id.live = load i32, ptr %$id.addr\n"
				. "  %$id.starts = call i32 @llvm.usub.sat.i32(i32 %$id.live, i32 $tail)\n"
				. "  %$id.limit = zext i32 %$id.starts to i64\n"
				. $this->buffer_guard($flow, $actions, $id,"ult i64 $index, %$id.limit", 1)
				. "  %$id.data = load ptr, ptr $base\n  %$id.p = getelementptr i$bits, ptr %$id.data, i64 $index\n"
				. "  %$id.block = load <32 x i8>, ptr %$id.p, align 1\n"
				. "  %$id.tag = load i64, ptr $input\n  %$id.byte = trunc i64 %$id.tag to i8\n"
				. "  %$id.one = insertelement <32 x i8> poison, i8 %$id.byte, i32 0\n"
				. "  %$id.tags = shufflevector <32 x i8> %$id.one, <32 x i8> poison, <32 x i32> zeroinitializer\n"
				. "  %$id.hit = icmp eq <32 x i8> %$id.block, %$id.tags\n"
				. "  %$id.free = icmp eq <32 x i8> %$id.block, zeroinitializer\n"
				. "  %$id.lo = bitcast <32 x i1> %$id.hit to i32\n  %$id.hi = bitcast <32 x i1> %$id.free to i32\n"
				. "  %$id.l = zext i32 %$id.lo to i64\n  %$id.h = zext i32 %$id.hi to i64\n"
				. "  %$id.upper = shl i64 %$id.h, 32\n  %$id.pair = or i64 %$id.upper, %$id.l\n  store i64 %$id.pair, ptr $out\n";
		}
		if ($s->policy !== null) {
			$op = array_search($s->op, table_provider::OPS, true);
			if ($s->op === 'snapshot') {
				$slot = self::operand($s->slot);
				return $flow->call("ptr %{$s->policy}(i64 $op, ptr $base, i64 $index, ptr $key, ptr $out, ptr $slot)", $id, $actions);
			}
			if ($s->word) {
				$word = self::operand($s->word);
				$read = "%$id.small";
				$status = '';
				if ($s->op === 'lookup') {
					$read = "%$id.narrow_hit";
					$slot = self::operand($s->slot);
					$status = "  %$id.hit = icmp ne ptr %$id, null\n  %$id.present = zext i1 %$id.hit to i64\n"
						. "  store i64 %$id.present, ptr $slot\n  $read = and i1 %$id.hit, %$id.small\n";
				}
				$this->scalar_helpers['bytes_copy'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				return "  %$id.width = load i64, ptr %$s->stride\n  %$id.small = icmp ult i64 %$id.width, 8\n"
					. "  %$id.sink = select i1 %$id.small, ptr $word, ptr $out\n"
					. $flow->call("ptr %{$s->policy}(i64 $op, ptr $base, i64 $index, ptr $key, ptr null, ptr %$id.sink)", $id, $actions)
					. $status . "  %$id.bytes = select i1 $read, i64 %$id.width, i64 0\n"
					. "  call void @llvm.memmove.p0.p0.i64(ptr $out, ptr $word, i64 %$id.bytes, i1 false)\n";
			}
			return $flow->call("ptr %{$s->policy}(i64 $op, ptr $base, i64 $index, ptr $key, ptr $input, ptr $out)", $s->slot?->name ?? $id, $actions);
		}
		$compact = $s->uses_buffer();
		$wide = $s->receiver->wide_header;
		$n = $s->receiver->inline_slots;
		$view = '';
		if ($n) {
			$l = str_starts_with($s->buffer, 'buffer_') ? "@g_$s->buffer" : "%$s->buffer";
			$view = self::inline_view($base, "ptr $l", $n, $wide, $id, $s->receiver->buffer);
			$prefix = 'scpp_' . $this->inline_binding($wide);
		}
		$suffix = $wide ? '64' : '';
		if ($s->op === 'publish') {
			$offset = sequence_header::compact->counter(false);
			return "  %$id.ptr = getelementptr i8, ptr $base, i64 $offset\n"
				. "  %$id.inc = add nuw i64 $index, 1\n  %$id.next = trunc i64 %$id.inc to i32\n  store i32 %$id.next, ptr %$id.ptr\n";
		}
		if ($compact && in_array($s->op, ['reserve', 'compact', 'clear', 'reset', 'erase', 'truncate', 'append', 'replace', 'construct_repeated', 'slot'], true)) {
			$kind = str_starts_with($s->buffer, 'buffer_') ? substr($s->buffer, 7) : null;
			$l = $kind !== null ? "@g_$s->buffer" : "%$s->buffer";
			if ($s->op === 'reset') {
				$drop = $this->binding($n ? "{$prefix}_drop" : "scpp_buffer{$suffix}_drop", 'compact-buffers');
				$extra = $n ? ", i64 $n" : '';
				return "  call void @$drop(ptr $l$extra, ptr $base) nounwind\n";
			}
			if ($s->op === 'slot') return self::slot_address("ptr $l", $base, "%{$s->slot->name}", $index, $id, $kind, $view ?: null);
			$direct = $kind !== null && compact_buffer::trivial($kind);
			if ($n && $direct && ($s->op === 'clear' || $s->op === 'truncate')) {
				$size = $s->op === 'clear' ? '0' : $index;
				return $view . ($size === '0' ? '' : $this->buffer_guard($flow, $actions, $id, "ule i64 $size, %$id.live", 2))
					. self::inline_publish($base, $n, $wide, $id, $size);
			}
			if ($direct && $s->op === 'clear') {
				$counter = $wide ? 'i64' : 'i32';
				$offset = sequence_header::compact->counter(false);
				return "  %$id.ptr = getelementptr i8, ptr $base, i64 $offset\n  store $counter 0, ptr %$id.ptr\n";
			}
			if ($direct && $s->op === 'truncate') {
				return self::vector_header($base, $id, false, true, $wide)
					. $this->buffer_guard($flow, $actions, $id, "ule i64 $index, %$id", 2)
					. ($wide ? "  store i64 $index, ptr %$id.ptr\n" : "  %$id.next = trunc i64 $index to i32\n  store i32 %$id.next, ptr %$id.ptr\n");
			}
			if ($direct && in_array($s->op, ['append', 'replace'], true)) {
				$append = $s->op === 'append';
				$ir = self::sequence_ir_type($kind);
				if ($n && $append && $n <= 127 && $s->receiver->buffer !== null) {
					$last = compact_buffer::bytes($s->receiver->buffer) - 1;
					$max = 128 + $n;
					// Keep the checked count in its native width until the slot is selected.
					return "  %$id.p = getelementptr i8, ptr $base, i64 $last\n  %$id.tag = load i8, ptr %$id.p\n"
						. "  %$id.local = icmp slt i8 %$id.tag, 0\n  br i1 %$id.local, label %$id.short, label %$id.heap\n"
						. "$id.short:\n  %$id.fit = icmp ult i8 %$id.tag, $max\n  br i1 %$id.fit, label %$id.write, label %$id.failure\n$id.write:\n"
						. "  %$id.mask = and i8 %$id.tag, 127\n  %$id.pos = zext i8 %$id.mask to i64\n"
						. "  %$id.local.slot = getelementptr $ir, ptr $base, i64 %$id.pos\n  %$id.v = load $ir, ptr $input\n"
						. "  store $ir %$id.v, ptr %$id.local.slot\n  %$id.inc = add nuw i8 %$id.tag, 1\n  store i8 %$id.inc, ptr %$id.p\n"
						. "  br label %$id.done\n$id.heap:\n" . self::vector_header($base, $id, false, true, $wide)
						. self::vector_header($base, "$id.cap", true, true, $wide)
						. $this->buffer_guard($flow, $actions, $id, "ult i64 %$id, %$id.cap", 0)
						. self::slot_address("ptr $l", $base, "%$id.slot", "%$id", $id, $kind)
						. "  %$id.value = load $ir, ptr $input\n  store $ir %$id.value, ptr %$id.slot\n"
						. ($wide ? "  %$id.next = add nuw i64 %$id, 1\n  store i64 %$id.next, ptr %$id.ptr\n"
							: "  %$id.next = add nuw i32 %$id.raw, 1\n  store i32 %$id.next, ptr %$id.ptr\n")
						. "  br label %$id.done\n$id.done:\n";
				}
				if ($append && $n) $view .= $this->buffer_guard($flow, $actions, $id, "ult i64 %$id.live, %$id.cap", 0);
				$text = $append && !$n ? self::vector_header($base, $id, false, true, $wide) : '';
				$at = $n ? "%$id.live" : "%$id";
				$text .= self::slot_address("ptr $l", $base, "%$id.slot", $append ? $at : $index, $id, $kind, $view ?: null)
					. "  %$id.value = load $ir, ptr $input\n  store $ir %$id.value, ptr %$id.slot\n";
				if ($append && $n) return $text . "  %$id.next = add nuw i64 $at, 1\n" . self::inline_publish($base, $n, $wide, $id, "%$id.next");
				if ($append && $wide) return $text . "  %$id.next = add nuw i64 %$id, 1\n  store i64 %$id.next, ptr %$id.ptr\n";
				return $text . ($append ? "  %$id.next = add nuw i32 %$id.raw, 1\n  store i32 %$id.next, ptr %$id.ptr\n" : '');
			}
			if ($s->op === 'construct_repeated') {
				$binding = $this->binding("scpp_buffer{$suffix}_construct_repeated", 'compact-buffers');
				return $flow->call("void @$binding(ptr $l, ptr $base, i64 $index, ptr $input)", '', $actions);
			}
			if (!$n) $prefix = "scpp_buffer$suffix";
			if ($s->op === 'replace') {
				$deliver = !$n && $s->delivery;
				$operation = $deliver ? 'write_deliver' : 'write';
				$binding = $this->binding("{$prefix}_$operation", 'compact-buffers');
				$extra = $n ? ", i64 $n" : '';
				$delivery = $deliver ? ", ptr %$s->delivery" : '';
				return $flow->call("void @$binding(ptr $l$extra, ptr $base, i64 $index, ptr $input$delivery)", '', $actions);
			}
			$op = match ($s->op) {
				'reserve' => 'grow', 'clear' => 'truncate', default => $s->op,
			};
			$arg = match ($s->op) {
				'clear' => 'i64 0', 'append' => "ptr $input", default => "i64 $index",
			};
			if ($n) {
				$binding = $this->binding("{$prefix}_$op", 'compact-buffers');
				$call = $flow->call("void @$binding(ptr $l, i64 $n, ptr $base, $arg)", '', $actions);
				if ($op !== 'grow') return $call;
				return $view . "  %$id.more = icmp ugt i64 $index, %$id.cap\n"
					. "  br i1 %$id.more, label %$id.grow, label %$id.done\n$id.grow:\n$call  br label %$id.done\n$id.done:\n";
			}
			$args = "ptr $l, ptr $base, $arg";
			if ($op === 'append' && $s->delivery) {
				$op = 'deliver';
				$args .= ", ptr %$s->delivery";
			}
			if ($op === 'grow') $call = $flow->buffer_call($s->receiver, $op, $args);
			else {
				$binding = $this->binding("{$prefix}_$op", 'compact-buffers');
				$call = "void @$binding($args)";
			}
			return $flow->call($call, '', $actions);
		}
		if (str_starts_with($s->op, 'buffer_')) {
			if ($n && $s->op !== 'buffer_capacity') {
				return $view . $this->buffer_guard($flow, $actions, $id, "ult i64 $index, %$id.live", 1);
			}
			[$prelude, $test, $code] = match ($s->op) {
				'buffer_capacity' => ['', "ule i64 $index, " . ($wide ? PHP_INT_MAX : 4294967295), 3],
				'buffer_index', 'buffer_list', 'buffer_map' => [self::vector_header($base, $id, false, $compact, $wide),
					"ult i64 $index, %$id", match ($s->op) {
						'buffer_list' => 4, 'buffer_map' => 5, default => 1,
					}],
				'buffer_spare' => [self::vector_header($base, $id, false, $compact, $wide) . self::vector_header($base, "$id.cap", true, $compact, $wide),
					"ult i64 %$id, %$id.cap", 0],
			};
			return $prelude . $this->buffer_guard($flow, $actions, $id, $test, $code);
		}
		if ($s->op === 'append' && $s->word) {
			return $this->append_staged_word($base, $input, self::operand($s->word), $id, $flow, $actions);
		}
		if (in_array($s->op, ['count', 'empty', 'has', 'capacity', 'next'], true)) {
			$part = $s->op === 'capacity' ? 'cap' : 'live';
			$text = $n ? $view . "  %$id = add i64 %$id.$part, 0\n" : self::vector_header($base, $id, $s->op === 'capacity', $compact, $wide);
			if ($s->op === 'next') {
				$slot = $s->slot->name;
				$offset = sequence_header::retained->data();
				return $text . "  %$id.pos = load i64, ptr $key\n  %$id.live = icmp ult i64 %$id.pos, %$id\n"
					. "  %$id.bound = icmp ult i64 %$id.pos, $index\n  %$id.ok = and i1 %$id.live, %$id.bound\n"
					. "  %$id.ready = zext i1 %$id.ok to i64\n  store i64 %$id.ready, ptr $out\n"
					. "  %$id.addr = getelementptr i8, ptr $base, i64 $offset\n  %$id.data = load ptr, ptr %$id.addr\n"
					. "  %$id.width = load i64, ptr %$s->stride\n  %$id.offset = mul i64 %$id.pos, %$id.width\n"
					. "  %$slot = getelementptr i8, ptr %$id.data, i64 %$id.offset\n"
					. "  %$id.new = add i64 %$id.pos, %$id.ready\n  store i64 %$id.new, ptr $key\n";
			}
			if ($s->op === 'empty' || $s->op === 'has') {
				$test = $s->op === 'empty' ? "eq i64 %$id, 0" : "ult i64 $index, %$id";
				$text .= "  %$id.test = icmp $test\n  %$id.flag = zext i1 %$id.test to i64\n";
				$id .= '.flag';
			}
			return $text . "  store i64 %$id, ptr $out\n";
		}
		[$symbol, $type, $args, $decl] = match ($s->op) {
			'row' => ['at', 'ptr', ", i64 $index, i64 " . generic_collection_layout::vector->stride(), ', i64, i64'],
			'slot' => ['at', 'ptr', ", i64 $index, i64 %$id.width", ', i64, i64'],
			'truncate' => ['truncate', 'void', ", i64 $index", ', i64'],
			'append' => ['append_snapshot', 'void', ", ptr $input", ', ptr'],
			'clear' => ['clear', 'void', '', ''],
			'reserve' => ['reserve', 'void', ", i64 $index, i64 0", ', i64, i64'],
			'compact' => ['compact', 'void', ", i64 $index, i64 %$id.width", ', i64, i64'],
			'resize' => ['resize', 'void', ", i64 $index, ptr $input, i64 %$id.width", ', i64, ptr, i64'],
			'remove' => ['remove', 'i64', ", i64 $index", ', i64'],
		};
		$name = "$type @scpp_seq_$symbol";
		$helper = match ($symbol) {
			'remove', 'clear', 'truncate', 'append_snapshot' => "seq_$symbol",
			default => $name,
		};
		$this->scalar_helpers[$helper] = "declare $name(ptr$decl)\n";
		$text = match ($s->op) {
			'compact' => self::vector_width($base, "$id.width"),
			'resize', 'slot' => "  %$id.width = load i64, ptr %$s->stride\n",
			default => '',
		};
		$text .= $flow->call("$name(ptr $base$args)", $type === 'void' ? '' : ($s->slot?->name ?? $id), $actions);
		return $type === 'i64' ? $text . "  store i64 %$id, ptr $out\n" : $text;
	}

	/**
	 * Preserve the caller's unwind edge when acquiring a value or validating an owner.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function sparse_mutation(sparse_mutation $step, Llvm_Control $flow,
		array $actions /** list<lowered_cleanup_local> */, string &$scratch): string
	{
		$id = $flow->name('sparse');
		$layout = "%$step->layout";
		$out = "%{$step->out->name}";
		$text = '';
		if ($step->member !== null)
		{
			$fields = sparse_header::FIELDS;
			$child = sparse_header::FIELD_BYTES * $step->member + sparse_header::CHILD;
			$text .= "  %$id.fp = getelementptr i8, ptr $layout, i64 $fields\n"
				. "  %$id.fields = load ptr, ptr %$id.fp\n"
				. "  %$id.cp = getelementptr i8, ptr %$id.fields, i64 $child\n"
				. "  %$id.child = load ptr, ptr %$id.cp\n";
			$layout = "%$id.child";
		}
		$types = ['ptr'];
		$args = ["ptr $layout"];
		foreach ($step->args as $arg) {
			$types[] = $type = $arg instanceof scalar_place ? 'ptr' : 'i64';
			$args[] = "$type " . self::operand($arg);
		}
		if ($step->fields)
		{
			$n = count($step->fields);
			$scratch .= "  %$id.pack = alloca ptr, i64 $n, align 8\n";
			foreach ($step->fields as $i => $field) {
				$text .= "  %$id.p$i = getelementptr ptr, ptr %$id.pack, i64 $i\n"
					. "  store ptr %$field->name, ptr %$id.p$i\n";
			}
			$types = [...$types, 'ptr', 'i64'];
			$args[] = "ptr %$id.pack";
			$args[] = "i64 $n";
		}
		if ($step->direct)
		{
			[, $dst, $src] = $args;
			$copy = sparse_header::COPY;
			$this->scalar_helpers['bytes_copy'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
			$text .= "  %$id.fn = getelementptr i8, ptr $layout, i64 $copy
  %$id.copy = load ptr, ptr %$id.fn
  %$id.raw = icmp eq ptr %$id.copy, null
  br i1 %$id.raw, label %$id.direct, label %$id.managed
$id.direct:
  %$id.width = load i64, ptr $layout
  call void @llvm.memmove.p0.p0.i64($dst, $src, i64 %$id.width, i1 false)
  store i64 1, ptr $out
  br label %$id.done
$id.managed:\n";
		}
		$this->scalar_helpers[$step->name] = "declare i64 @scpp_{$step->name}(" . implode(', ', $types) . ")\n";
		$text .= $flow->call("i64 @scpp_{$step->name}(" . implode(', ', $args) . ")", $id, $actions)
			. "  store i64 %$id, ptr $out\n";
		if ($step->direct) $text .= "  br label %$id.done\n$id.done:\n";
		return $text;
	}

	/** Emit the prepared operations and terminator for one function. */
	private function definition(scalar_function $fn, ?string $header = null, string $entry = ''): string
	{
		if ($fn->signature->name === '@entry') $this->requirements->need('llvm-entry', 'scpp_scalar_entry');
		$signature = $fn->signature->name === '@entry' ? 'i32 @scpp_scalar_entry'
			: ($this->cross_unit ? '' : 'internal ') . self::result_type($fn->signature) . ' @fn_' . $fn->signature->name;
		$header ??= "define $signature(" . self::parameters($fn->signature) . ")" . ($fn->signature->noreturn ? " noreturn" : "");

		$task = $fn->signature->async;
		if ($task) $this->uses_tasks = $this->uses_personality = true;
		$scratch = '';
		$renderer = 0;
		$text = $entry;
		$used = [];
		$flow = new Llvm_Control($this);
		$flow->in_task = $task;
		foreach ($fn->places as $place) {
			if (!$task && !$place->inline_slots && $place->buffer !== null && compact_buffer::trivial(compact_buffer::child($place->buffer))) $flow->own_header($place);
			$id = $place->name;
			if ($d = $fn->forwarded_storage[$id] ?? null) {
				$text .= self::descriptor_storage($id, $d);
			} elseif ($type = $fn->projected_storage[$id] ?? null) {
				$text .= "  %$id = alloca %$type\n";
			} else $text .= $place->type === 'element' && !$place->buffer
				? "  %$id = alloca i8, i64 " . shared_generic_plan::SLOT_BYTES . ", align 8\n" : "  %$id = alloca " . self::storage_type($place) . "\n";
		}
		// CoroSplit needs fixed allocas in the entry block, before the first suspend.
		if ($task) $text .= self::task_start();
		foreach ($flow->steps($fn) as $step) {
			$edge = $step instanceof lowered_cleanup_edge ? $step : null;
			$step = $edge?->step ?? $step;
			$actions = $edge?->actions() ?? [];
			if ($flow->track_fields) $flow->observe_field_step($step);
			if ($step instanceof lowered_protection) {
				if ($step->enter) $flow->handlers[] = $step;
				else array_pop($flow->handlers);
				$this->scalar_helpers['capture'] = "declare void @scpp_pending_capture(ptr, ptr) nounwind\n";
				continue;
			}
			if ($step instanceof structured_continue || $step instanceof lowered_scope || $step instanceof lowered_region || $step instanceof lowered_label || $step instanceof lowered_jump || $step instanceof lowered_branch) {
				$text .= $flow->instruction($step, $actions, $edge?->actions(true) ?? []);
				continue;
			}
			if (!$flow->open) continue;
			if ($step instanceof integer_quotient) {
				$this->binding('scpp_generic_integer_error', 'checked-word');
				$this->scalar_helpers['integer_error'] = "declare void @scpp_generic_integer_error(i32) cold noreturn\n";
				$id = $flow->name('quotient');
				$a = self::operand($step->left);
				$b = self::operand($step->right);
				$op = $step->remainder ? 'srem' : 'sdiv';
				$code = $step->remainder ? 2 : 1;
				$error = $flow->call("void @scpp_generic_integer_error(i32 $code)", '', $actions);
				$text .= self::checked_quotient($id, $op, $a, $b, $error) . "  store i64 %$id, ptr %{$step->out->name}\n";
				continue;
			}
			if ($step instanceof sparse_mutation) {
				$text .= $this->sparse_mutation($step, $flow, $actions, $scratch);
				continue;
			}
			if ($step instanceof runtime_word_operation) {
				$id = $flow->name('lanes');
				$args = array_map(self::operand(...), $step->args);
				[$x, $y, $z] = $args + [1=>0, 2=>0];
				if ($step->op === '__runtime_first64') {
					$this->scalar_helpers['runtime_cttz64'] = "declare i64 @llvm.cttz.i64(i64, i1 immarg)\n";
					$text .= "  %$id = call i64 @llvm.cttz.i64(i64 $x, i1 false)\n";
				} elseif ($step->op === '__runtime_rest64') {
					$text .= "  %$id.prev = sub i64 $x, 1\n  %$id = and i64 $x, %$id.prev\n";
				} elseif ($step->op === '__runtime_first32') {
					$this->scalar_helpers['runtime_cttz'] = "declare i32 @llvm.cttz.i32(i32, i1 immarg)\n";
					$text .= "  %$id.low = trunc i64 $x to i32\n  %$id.bit = call i32 @llvm.cttz.i32(i32 %$id.low, i1 false)\n  %$id = zext i32 %$id.bit to i64\n";
				} elseif ($step->op === '__runtime_rest32') {
					$text .= "  %$id.low = and i64 $x, 4294967295\n  %$id.prev = sub i64 %$id.low, 1\n  %$id = and i64 %$id.low, %$id.prev\n";
				} elseif ($step->op === '__runtime_bits') {
					$text .= "  %$id.shift = and i64 $y, 63\n  %$id.part = lshr i64 $x, %$id.shift\n  %$id = and i64 %$id.part, $z\n";
				} elseif ($step->op === '__runtime_set_byte') {
					$text .= "  %$id.lane = and i64 $y, 7\n  %$id.shift = shl i64 %$id.lane, 3\n  %$id.mask = shl i64 255, %$id.shift\n  %$id.keep = xor i64 %$id.mask, -1\n  %$id.old = and i64 $x, %$id.keep\n  %$id.c = and i64 $z, 255\n  %$id.byte = shl i64 %$id.c, %$id.shift\n  %$id = or i64 %$id.old, %$id.byte\n";
				} else {
					throw new \LogicException('Unrecognized runtime bit operation');
				}
				$text .= "  store i64 %$id, ptr %{$step->out->name}\n";
				continue;
			}
			if ($step instanceof element_observation) {
				$id = $flow->name('observe');
				$text .= "  %$id = call i64 %{$step->provider}(ptr %{$step->input->name}) nounwind\n  store i64 %$id, ptr %{$step->out->name}\n";
				continue;
			}
			if ($step instanceof element_comparison) {
				$id = $flow->name('same');
				$text .= "  %$id = call i64 %{$step->provider}(ptr %{$step->left->name}, ptr %{$step->right->name})\n  store i64 %$id, ptr %{$step->out->name}\n";
				continue;
			}
			if ($step instanceof collection_word_result && $step->present !== null) {
				$id = $flow->name('payload');
				$text .= "  store i64 " . (int)$step->present . ", ptr %out\n  %$id = getelementptr i64, ptr %out, i64 1\n"
					. "  store i64 " . self::operand($step->word) . ", ptr %$id\n";
				continue;
			}
			if ($step instanceof collection_word_result) {
				$text .= "  store i64 " . self::operand($step->word) . ", ptr %out\n";
				continue;
			}
			if ($step instanceof lowered_slot_input) {
				// One width switch per unit. Keep the equal-width path visible to each caller.
				$this->scalar_helpers['generic.slot.widen'] ??= "define internal void @generic.slot.widen(ptr %word, ptr %source, ptr %value) alwaysinline nounwind {\n"
					. Llvm_Generics::integer_access(new Llvm_Control($this), 'word', 'source', 'value', false)
					. "  ret void\n}\n";
				$id = $flow->name('slot');
				$source = $step->source->name;
				$word = $step->word->name;
				$text .= "  %$id.to = load i64, ptr %$step->slot\n  %$id.from = load i64, ptr %$step->value\n"
					. "  %$id.same = icmp eq i64 %$id.to, %$id.from\n  br i1 %$id.same, label %$id.ready, label %$id.convert\n"
					. "$id.convert:\n  call void @generic.slot.widen(ptr %$word, ptr %$source, ptr %$step->value)\n"
					. "  br label %$id.ready\n$id.ready:\n  %{$step->address->name} = select i1 %$id.same, ptr %$source, ptr %$word\n";
				continue;
			}
			if ($step instanceof lowered_buffer_range) {
				$text .= $this->buffer_range($step, $flow, $actions);
				continue;
			}
			if ($step instanceof append_window) {
				$b = $step->owner;
				$id = 'tail.' . $step->index->name;
				$base = self::operand($b);
				$text .= $step->publish
					? "  %$id.total = load i64, ptr " . self::operand($step->index) . "\n"
						. self::inline_publish($base, $b->inline_slots, $b->wide_header, $id, "%$id.total")
					: self::inline_view($base, '', $b->inline_slots, $b->wide_header, $id, $b->buffer);
				continue;
			}
			if ($step instanceof collection_leaf && $step->window) {
				$id = 'tail.' . $step->window->name;
				$ir = self::sequence_ir_type(compact_buffer::child($step->receiver->buffer));
				$text .= "  %$id.index = load i64, ptr " . self::operand($step->window) . "\n"
					. "  %$id.slot = getelementptr $ir, ptr %$id.data, i64 %$id.index\n"
					. "  %$id.value = load $ir, ptr " . self::operand($step->input) . "\n"
					. "  store $ir %$id.value, ptr %$id.slot\n";
				continue;
			}
			if ($step instanceof collection_leaf) {
				$text .= $this->collection_leaf($step, $flow, $actions);
				continue;
			}
			if ($step instanceof lowered_owner_member) {
				$offset = $step->offset;
				if (is_string($offset)) {
					$id = $flow->name('member');
					$text .= "  %$id = load i64, ptr %$offset\n";
					$offset = "%$id";
				}
				$text .= "  %{$step->address->name} = getelementptr i8, ptr %{$step->owner->name}, i64 $offset\n";
				continue;
			}
			if ($step instanceof lowered_field_commit) {
				$id = $flow->name('commit');
				$text .= "  %$id = load ptr, ptr getelementptr ({ i64, i64, ptr, ptr, ptr, i64, i64, ptr, ptr }, ptr @g_$step->provider, i32 0, i32 7)\n"
					. "  call void %$id(ptr @g_$step->provider, ptr %{$step->target->name}, ptr %{$step->source->name}) nounwind\n";
				continue;
			}
			if ($step instanceof lowered_callback_invoke) {
				$id = $flow->name('callback');
				$frame = $step->callback->name;
				$text .= "  %$id.target = load ptr, ptr %$frame\n  %$id.slot = getelementptr ptr, ptr %$frame, i64 1\n"
					. "  %$id.invoke = load ptr, ptr %$id.slot\n"
					. $flow->call("void %$id.invoke(ptr %$id.target, ptr %{$step->input->name}, ptr %{$step->output->name})", '', $actions);
				continue;
			}
			if ($step instanceof lowered_owner_construct) {
				$source = $step->source ? '%' . $step->source->name : 'null';
				$text .= "  call void %init(ptr %{$step->to->name}, ptr $source) nounwind\n";
				continue;
			}
			if ($step instanceof lowered_element) {
				switch ($step->action) {
					case element_action::copy: $used[$step->descriptor][2] = 'copy'; break;
					case element_action::commit: $used[$step->descriptor][7] = 'commit'; break;
					case element_action::replace: $used[$step->descriptor][8] = 'assign'; break;
				}
				$to = $step->to->name;
				$from = $step->from->name;
				$args = "(ptr %$step->descriptor, ptr %$to, ptr %$from)";
				$commit = $step->descriptor === 'd0' ? 'commit' : "$step->descriptor.commit";
				$assign = $step->descriptor === 'd0' ? 'assign' : "$step->descriptor.assign";
				$copy = $step->descriptor === 'd0' ? 'copy' : "$step->descriptor.copy";
				if ($step->action === element_action::truncate) {
					$id = $flow->name('truncate');
					$text .= "  %$id = load i64, ptr %$from\n" . Llvm_Generics::integer_access($flow, $to, $from, $step->descriptor, true, "%$id");
					continue;
				}
				if ($step->action === element_action::bytes) {
					$this->scalar_helpers['bytes_copy'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
					$size = $flow->name('width');
					$text .= "  %$size = load i64, ptr %$step->descriptor\n  call void @llvm.memmove.p0.p0.i64(ptr %$to, ptr %$from, i64 %$size, i1 false)\n";
					continue;
				}
				if ($step->member !== null) {
					$id = $flow->name('member');
					$text .= "  %$id.mode = getelementptr {i64, i1}, ptr %$step->member, i32 0, i32 1\n"
						. "  %$id.normalized = load i1, ptr %$id.mode\n  br i1 %$id.normalized, label %$id.word, label %$id.assign\n$id.word:\n"
						. Llvm_Generics::integer_access($flow, $to, $from, $step->descriptor, false)
						. "  br label %$id.done\n$id.assign:\n" . $flow->call("void %$assign$args", '', $actions)
						. "  br label %$id.done\n$id.done:\n";
					continue;
				}
				$text .= match ($step->action) {
					element_action::copy => $flow->call("void %$copy$args", '', $actions),
					element_action::replace => $flow->call("void %$assign$args", '', $actions),
					element_action::commit => "  call void %$commit$args nounwind\n",
					element_action::flag => "  %$to.byte = load i8, ptr %$from\n  %$to.flag = zext i8 %$to.byte to i64\n  store i64 %$to.flag, ptr %$to\n",
					element_action::word => "  %$to.word = load i64, ptr %$from, align 1\n  store i64 %$to.word, ptr %$to\n",
					element_action::widen => Llvm_Generics::integer_access($flow, $to, $from, $step->descriptor, false),
					element_action::checked => Llvm_Generics::checked($flow, $actions, $to, $from, $step->descriptor, $step->storage),
				};
				continue;
			}
			if ($step instanceof scalar_instruction && in_array($step->op, [scalar_opcode::file_enter, scalar_opcode::file_try, scalar_opcode::file_finish], true)) {
				$helper = $this->binding('scpp_' . $step->op->name);
				$try = $step->op === scalar_opcode::file_try;
				$result = $try ? 'i64' : 'void';
				$params = ['ptr'];
				$args = ['ptr %' . $step->arguments[0]->name];
				if (isset($step->arguments[1])) {
					$params[] = $try ? 'i64' : 'ptr';
					$args[] = end($params) . ' ' . self::operand($step->arguments[1]);
				}
				$this->scalar_helpers[$helper] = "declare $result @$helper(" . implode(', ', $params) . ')' . ($try ? '' : ' nounwind') . "\n";
				$call = "$result @$helper(" . implode(', ', $args) . ')';
				$text .= $try ? $flow->call($call, $step->result, $actions) : "  call $call\n";
				continue;
			}
			if ($step instanceof lowered_cleanup_local && in_array($step->destructor, [builtin_drop::file_invocation, builtin_drop::file_attempt], true)) {
				$helper = 'scpp_' . $step->destructor->value;
				$this->scalar_helpers[$helper] = "declare void @$helper(ptr) nounwind\n";
			}
			if ($step instanceof lowered_cleanup_local && $step->destructor === builtin_drop::construction) {
				$this->binding('scpp_begin_construction');
				$this->scalar_helpers['construction'] = "declare void @scpp_begin_construction(ptr) nounwind\ndeclare void @scpp_end_construction(ptr) nounwind\n";
				$text .= "  call void @scpp_begin_construction(ptr %$step->name)\n";
			}
			if ($step instanceof lowered_cleanup_local && $step->destructor instanceof lowered_cursor_contract) {
				$this->cursor_closes[$step->destructor->name] ??= false;
				$this->uses_cursors = true;
			}
			if ($step instanceof lowered_cleanup_local && $step->destructor instanceof native_destructor) {
				$kind = $step->receiver->type;
				if ($step->receiver->aggregate !== null && field_lifetime::guarded($kind)) {
					$this->field_adapter($kind, 'drop');
					continue;
				}
				$this->declare_native_drop($step->destructor, (isset(type_registry::NATIVE_STORAGE[$kind]) || isset(type_registry::OPTIONAL_COLLECTION_HEADERS[$kind])) ? $kind : null);
			}
			$cleanup = $step instanceof lowered_record_reset ? $step->cleanup : $step;
			if ($cleanup instanceof lowered_cleanup_local && $cleanup->destructor === inline_member_reset::slot) {
				$this->field_adapter($cleanup->receiver->type, 'drop');
			} elseif ($cleanup instanceof lowered_cleanup_local && $cleanup->destructor instanceof inline_member_reset
				&& $cleanup->destructor !== inline_member_reset::buffer) {
				$helper = "scpp_member_reset_{$cleanup->destructor->value}";
				$this->scalar_helpers[$helper] = "declare void @$helper(ptr) nounwind\n";
			}
			if ($step instanceof lowered_cleanup_local && !$step->activate_result && $step->destructor instanceof lowered_descriptor_drop)
				$used[$step->destructor->descriptor][3] = 'drop';
			if ($step instanceof lowered_cleanup_local || $step instanceof lowered_string_result) continue;
			if ($step instanceof lowered_segment_value_slot) {
				$helper = $step->readonly ? 'scpp_segment_const_value_slot' : 'scpp_segment_value_slot';
				$this->scalar_helpers[$helper] = "declare ptr @$helper(ptr, i64)\n";
				$text .= $flow->call("ptr @$helper(ptr %{$step->segment->name}, i64 " . self::operand($step->position) . ')', $step->slot->name, $actions);
				continue;
			}
			if ($step instanceof lowered_segment_slot) {
				$name = $step->readonly ? 'scpp_segment_record_read' : 'scpp_segment_record_write';
				$this->scalar_helpers[$name] = "declare ptr @$name(ptr, i64)\n";
				$text .= $flow->call("ptr @$name(ptr %{$step->segment->name}, i64 " . self::operand($step->index) . ')', $step->slot->name, $actions);
				continue;
			}
			if ($step instanceof lowered_batch_create || $step instanceof lowered_batch_entry || $step instanceof lowered_batch_finish) {
				$b = $step->batch->name;
				if ($step instanceof lowered_batch_create) {
					$this->scalar_helpers['batch_create'] = "declare ptr @scpp_job_batch_create()\ndeclare void @scpp_job_batch_drop(ptr) nounwind\n";
					$text .= $flow->call("ptr @scpp_job_batch_create()", $b, $actions);
				} elseif ($step instanceof lowered_batch_entry) {
					$this->scalar_helpers['batch_entry'] = "declare void @scpp_job_batch_entry(ptr, i64, i64)\n";
					$text .= $flow->call("void @scpp_job_batch_entry(ptr %$b, i64 " . self::operand($step->count) . ', i64 ' . self::operand($step->workers) . ')', '', $actions);
				} else {
					$this->scalar_helpers['batch_join'] = "declare void @scpp_job_batch_join(ptr, ptr, i64, i64)\n";
					$text .= $flow->call("void @scpp_job_batch_join(ptr %$b, ptr %{$step->output->name}, i64 " . self::operand($step->workers) . ", i64 " . (int)$step->capped . ')', '', $actions);
				}
				continue;
			}
			if ($step instanceof lowered_parallel_join) {
				$text .= $this->parallel_join($step, $flow, $actions, $scratch);
				continue;
			}
			if ($step instanceof lowered_vector_binding) {
				$source = self::operand($step->source);
				if ($step->slot->type === 'string' || ($step->source instanceof scalar_place && vector_storage_kind::tryFrom($step->source->type)?->scalar_wrapper())) {
					$this->scalar_helpers['ptr @scpp_seq_at'] = "declare ptr @scpp_seq_at(ptr, i64, i64)\n";
					$bytes = lowered_slot_layout::TEXT_STRIDE;
					if ($step->slot->type !== 'string') {
						$width = $flow->name('stride');
						$text .= self::vector_width($source, $width);
						$bytes = "%$width";
					}
					$call = "ptr @scpp_seq_at(ptr $source, i64 %$step->index, i64 $bytes)";
				} elseif ($step->source instanceof scalar_place) {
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
			if ($step instanceof lowered_hash_slot) {
				$name = 'scpp_' . $step->table->type . '_slot';
				$key_type = $step->key instanceof scalar_place ? 'ptr' : 'i64';
				$this->scalar_helpers[$name] = "declare ptr @$name(ptr, $key_type)\n";
				$text .= $flow->call("ptr @$name(ptr %{$step->table->name}, $key_type " . self::operand($step->key) . ')', $step->slot->name, $actions);
				continue;
			}
			if ($step instanceof lowered_hash_binding) {
				$name = 'scpp_' . $step->table->type . '_current';
				$this->scalar_helpers[$name] = "declare ptr @$name(ptr, ptr)\n";
				$text .= $flow->call("ptr @$name(ptr %{$step->table->name}, ptr %{$step->position->name})", $step->slot->name, $actions);
				continue;
			}
			if ($step instanceof lowered_destination_append) {
				$text .= $this->destination_append($step, $flow, $actions, $scratch);
				continue;
			}
			if ($step instanceof lowered_sequence_op || $step instanceof lowered_sequence_assignment) {
				$text .= $this->sequence_instruction($step, $flow, $actions);
				continue;
			}
			if ($step instanceof lowered_cursor_move) {
				$this->uses_cursors = true;
				$source = self::operand($step->source);
				$destination = self::operand($step->destination);
				$state = $flow->name('cursor_move');
				$text .= "  %$state = load %cursor_frame, ptr $source\n  store %cursor_frame %$state, ptr $destination\n"
					. "  store %cursor_frame zeroinitializer, ptr $source\n  store i64 -1, ptr $source\n";
				continue;
			}
			if ($step instanceof lowered_cursor_open) {
				if ($step->contract->record_collection !== null) throw new \LogicException('LLVM generator record collection capture is unsupported');
				$this->uses_cursors = true;
				$this->cursor_closes[$step->contract->name] ??= false;
				$frame = $step->frame->name;
				if ($step->arguments) {
					$this->scalar_helpers['cursor_words'] = "declare ptr @scpp_cursor_words(ptr, i64)\ndeclare void @scpp_cursor_drop_words(ptr) nounwind\n";
					$text .= "  store %cursor_frame zeroinitializer, ptr %$frame\n  %params_$frame = getelementptr %cursor_frame, ptr %$frame, i32 0, i32 2\n";
					$text .= $flow->call("ptr @scpp_cursor_words(ptr %params_$frame, i64 {$step->contract->capture_words})", "words_$frame", $actions);
					foreach ($step->arguments as $i => $argument) {
						$slot = "%param_{$frame}_$i";
						$offset = $step->contract->capture_offsets[$i];
						$text .= "  $slot = getelementptr i64, ptr %words_$frame, i64 $offset\n";
						$kind = $step->contract->capture_types[$i];
						if (in_array($kind, lowered_layout::NARROW_WORDS, true)) {
							$word = 'i' . substr($kind, 1);
							$text .= "  $slot.bits = trunc i64 " . self::operand($argument) . " to $word\n  store $word $slot.bits, ptr $slot\n";
						} elseif (in_array($kind, ['i64', 'f64'], true)) $text .= "  store i64 " . self::operand($argument) . ", ptr $slot\n";
						elseif ($step->contract->capture_types[$i] === 'string') {
							$this->binding('scpp_string_move_construct');
							$this->scalar_helpers['string_move_construct'] = "declare void @scpp_string_move_construct(ptr, ptr) nounwind\n";
							$text .= "  call void @scpp_string_move_construct(ptr $slot, ptr %$argument->name)\n";
						} else $text .= "  %owned_{$frame}_$i = call ptr @{$this->owner('take')}(ptr %$argument->name)\n  store ptr %owned_{$frame}_$i, ptr $slot\n";
					}
					continue;
				}
				if ($step->contract->capture_type === 'i64') {
					$value = self::operand($step->capture);
					$text .= "  store %cursor_frame zeroinitializer, ptr %$frame\n  %scalar_$frame = getelementptr %cursor_frame, ptr %$frame, i32 0, i32 3\n  store i64 $value, ptr %scalar_$frame\n";
					continue;
				}
				if ($step->capture === null) {
					$text .= "  store %cursor_frame zeroinitializer, ptr %$frame\n";
					continue;
				}
				$type = $step->contract->capture_type;
				if (isset(type_registry::BOXED_STORAGE[$type]) || in_array($type, ['vector', 'hash', 'string'], true)) {
					$acquire = 'scpp_cursor_copy_' . $type;
					$this->scalar_helpers[$acquire] = "declare ptr @$acquire(ptr)\n";
				} else $acquire = $this->owner('take');
				$text .= "  store %cursor_frame zeroinitializer, ptr %$frame\n  %capture_$frame = getelementptr %cursor_frame, ptr %$frame, i32 0, i32 2\n"
					. $flow->call("ptr @$acquire(ptr %{$step->capture->name})", "owned_$frame", $actions) . "  store ptr %owned_$frame, ptr %capture_$frame\n";
				continue;
			}
			if ($step instanceof lowered_callback_view) {
				$text .= $this->callback_view($step);
				continue;
			}
			if ($step instanceof lowered_view_invoke) {
				$target = $flow->name('callback');
				$frame = self::operand($step->view);
				$text .= "  %$target = load ptr, ptr $frame\n" . $flow->call("void %$target(ptr $frame)", '', $actions);
				continue;
			}
			if ($step instanceof lowered_interface_lookup) {
				$text .= $flow->call("ptr @{$this->owner('method')}(ptr %{$step->owner->name}, ptr @slot_{$step->contract->name})", $step->result->name, $actions);
				continue;
			}
			if ($step instanceof lowered_object_access) {
				$target = $step->target === null ? 'null' : '@type_' . $step->target;
				$args = 'ptr ' . self::operand($step->owner) . ", ptr $target";
				if ($step->test_result === null) $text .= $flow->call("void @{$this->owner('check_type')}($args)", '', $actions);
				else {
					$value = $flow->name('matches');
					$text .= "  %$value = call i64 @{$this->owner('is_type')}($args)\n  store i64 %$value, ptr %{$step->test_result->name}\n";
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
			if ($step instanceof lowered_field_exception) {
				$type = $step->layout->name;
				$size = "ptrtoint (ptr getelementptr (%$type, ptr null, i32 1) to i64)";
				$helper = 'scpp_make_field_error';
				$callbacks = '';
				$parameters = 'ptr, ptr, ptr, i64, ptr, ptr, i64';
				if ($step->layout->needs_owner_initialization()) {
					$helper = 'scpp_make_managed_field_error';
					$parameters .= ', ptr, ptr';
					$callbacks = ", ptr @init_$type, ptr @destroy_$type";
				}
				$this->scalar_helpers[$helper] = "declare void @$helper($parameters)\n";
				$text .= $flow->call("void @$helper(ptr %{$step->out->name}, ptr %{$step->message->name}, ptr %{$step->file->name}, i64 $step->line, ptr %{$step->ancestry->name}, ptr " . $this->literal($type) . ", i64 $size$callbacks)", '', $actions);
				continue;
			}
			if ($step instanceof lowered_exception_fields) {
				$this->scalar_helpers['scpp_exception_fields'] = "declare ptr @scpp_exception_fields(ptr, ptr)\n";
				$text .= $flow->call("ptr @scpp_exception_fields(ptr " . self::operand($step->exception) . ', ptr ' . $this->literal($step->result->type) . ')', $step->result->name, $actions);
				continue;
			}
			if ($step instanceof lowered_owner_constructed) {
				if ($step->owner->exact_owner) continue;
				$drop = "@destroy_completed_{$step->drop->record}";
				if ($step->owner->type === 'shared') {
					$descriptor = $this->dynamic_descriptor($step->allocated_type, $drop);
					$text .= "  call void @{$this->owner('dynamic_complete')}(ptr %{$step->owner->name}, ptr $descriptor)\n";
				} else $text .= "  call void @{$this->owner('constructed')}(ptr %{$step->owner->name}, ptr $drop)\n";
				continue;
			}
			if ($step instanceof lowered_owner_require) {
				$helper = $step->callable ? 'require_callable' : 'require';
				$owner = self::operand($step->owner);
				if ($plan = $step->owner->exact_owner) {
					$helper = $plan->direct ? 'direct_require' : 'exact_require';
					if (!$plan->direct) $owner .= ', ' . self::exact_storage_argument($plan);
				}
				$text .= $flow->call("ptr @{$this->owner($helper)}(ptr $owner)", $step->result?->name ?? '', $actions);
				continue;
			}
			if ($step instanceof lowered_owner_write) {
				$text .= $this->owner_write($step, $flow, $actions);
				continue;
			}
			if ($step instanceof lowered_nullable_string_write) {
				$src = $step->source;
				$name = 'scpp_nullable_string_' . $step->op->name;
				$params = $src === null ? 'ptr' : 'ptr, ptr';
				$this->scalar_helpers[$name] = "declare void @$name($params)\n";
				$args = 'ptr ' . self::operand($step->destination) . ($src === null ? '' : ', ptr ' . self::operand($src));
				$text .= $flow->call("void @$name($args)", '', $actions);
				continue;
			}
			if ($step instanceof lowered_layout_query) {
				$layout = $step->layout;
				$record = '%' . $layout->name;
				$offset = match ($step->query) {
					layout_query::size => "$record, ptr null, i32 1",
					layout_query::alignment => "{ i8, $record }, ptr null, i32 0, i32 1",
					layout_query::offset => "$record, ptr null, i32 0, i32 " . $layout->indices[$step->field],
					layout_query::field_size => self::layout_member_type($layout, $layout->fields[$step->field]) . ', ptr null, i32 1',
				};
				$text .= "  store i64 ptrtoint (ptr getelementptr ($offset) to i64), ptr " . self::operand($step->result) . "\n";
				continue;
			}
			if ($step instanceof lowered_json_record_decode) {
				if ($this->independent) {
					$text .= $this->structural_read($step, $flow, $actions);
					continue;
				}
				foreach (Llvm_Native_Record_Layout::decoder_elements($step) as $element => $label) {
					$this->external_elements['@' . $label] = true;
					$this->record_elements($element, 'null', '@' . $label);
				}
				$symbol = $step->symbol();
				$this->runtime_calls[$symbol] ??= $step;
				$args = array_map(static fn(scalar_place $place): string => 'ptr ' . self::operand($place),
					[$step->input, $step->payload, $step->present, $step->error]);
				foreach ($step->factories as $factory) $args[] = 'ptr @fn_' . $factory->name;
				$parameters = implode(', ', array_fill(0, count($args), 'ptr'));
				$this->scalar_helpers[$symbol] = "declare void @$symbol($parameters)\n";
				$text .= $flow->call("void @$symbol(" . implode(', ', $args) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_runtime_call) {
				$this->requirements->need("native:$step->operation", 'runtime call');
				if ($this->independent && ($boxed = $this->independent_box($step, $flow, $actions, $scratch)) !== null) {
					$text .= $boxed;
					continue;
				}
				if ($step->constant_table !== null) {
					$text .= $this->constant_table_read($step, $flow, $actions);
					continue;
				}
				if ($this->independent && $step->enum_cases !== null) {
					$text .= $this->enum_call($step, $flow, $actions);
					continue;
				}
				if ($this->independent && $step->arithmetic !== null
					&& array_column($step->arguments, 'kind') === ['float64_bits', 'float64_bits']) {
					$op = match ($step->arithmetic) {
						binary_operator::add => 'fadd',
						binary_operator::subtract => 'fsub',
						binary_operator::multiply => 'fmul',
						default => null,
					};
					if ($op !== null) {
						$id = 'fp.' . $this->next_access++;
						foreach ($step->arguments as $i => $arg) {
							$text .= "  %$id.$i = bitcast i64 " . self::operand($arg->value) . " to double\n";
						}
						$text .= "  %$id = $op double %$id.0, %$id.1\n  store double %$id, ptr " . self::operand($step->result) . "\n";
						continue;
					}
				}
				if ($step->abi !== null) {
					$text .= $this->native_abi($step, $flow, $actions, $scratch);
					continue;
				}
				$this->uses_string_storage = true;
				$pack = $this->independent ? $step->pack : null;
				if ($pack !== null) $symbol = $pack->entry;
				elseif ($step->access === native_access::output_slot) $symbol = $step->operation;
				else {
					$symbol = Fixed_Operations::runtime_symbol($step);
					if ($step->access === native_access::construct && !$step->arguments && !$step->adapter
						&& in_array($step->result->type, ['exception', 'result_string'], true)) {
						$symbol = 'scpp_' . $step->result->type . '_init';
					} elseif (!isset($this->fixed[$symbol])) {
						if (!$this->independent) $symbol = Fixed_Operations::private_symbol($step);
						$this->runtime_calls[$symbol] = $step;
					}
				}
				if ($step->access === native_access::construct) {
					$type = $step->result->type;
					$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
				}
				$borrow = $step->access === native_access::borrow;
				$arguments = $step->result === null || $borrow ? [] : ['ptr ' . self::operand($step->result)];
				if ($pack !== null && $step->result === null) $arguments[] = 'ptr null';
				$types = $arguments ? ['ptr'] : [];
				$prefix = $pack === null ? $step->arguments : array_slice($step->arguments, 0, $pack->start);
				foreach ($prefix as $arg)
				{
					if ($step->access === native_access::output_slot && $arg->kind === 'float64_bits') {
						$id = 'argument.fp.' . $this->next_access++;
						$text .= "  %$id = bitcast i64 " . self::operand($arg->value) . " to double\n";
						$types[] = 'double';
						$arguments[] = "double %$id";
						continue;
					}
					if ($arg->kind === 'render' || $arg->kind === 'render_entry') {
						$text .= $this->render_context($arg, 'render.' . $renderer++, $scratch, $arguments);
						array_push($types, 'ptr', 'ptr');
						continue;
					}
					if ($arg->kind === 'sequence_layout') {
						$this->buffer_provider($arg->value);
						$types[] = 'ptr';
						$arguments[] = "ptr @g_buffer_$arg->value";
						continue;
					}
					if ($arg->kind === 'omitted' || $arg->kind === 'omitted_out') {
						$types[] = 'ptr';
						$arguments[] = 'ptr null';
						continue;
					}
					foreach ([$arg->value, ...$arg->captures] as $operand) {
						$type = $operand instanceof scalar_place ? 'ptr' : 'i64';
						$types[] = $type;
						$arguments[] = "$type " . self::operand($operand);
					}
				}
				if ($pack !== null) {
					$text .= $this->argument_pack($pack, $step->arguments, $flow, $scratch, $arguments);
					array_push($types, 'ptr', 'i64');
				}
				if ($step->access === native_access::output_slot && $step->policy_argument !== null) {
					$types[] = 'i32';
					$arguments[] = "i32 $step->policy_argument";
				}
				$signature = implode(', ', $types);
				$result = $borrow ? 'ptr' : 'void';
				if (!isset($this->runtime_calls[$symbol])) $this->binding($symbol);
				$this->scalar_helpers[$symbol] = "declare $result @$symbol($signature)\n";
				$text .= $flow->call("$result @$symbol(" . implode(', ', $arguments) . ")", $borrow ? $step->result->name : '', $actions);
				continue;
			}
			if ($step instanceof lowered_structural_export) {
				if ($this->independent) {
					$text .= $this->structural_write($step, $flow, $actions);
					continue;
				}
				$symbol = $step->symbol();
				$this->runtime_calls[$symbol] ??= new Llvm_Structural_Export($step, $this->layouts);
				$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, ptr)\n";
				$text .= $flow->call("void @$symbol(ptr %{$step->destination->name}, ptr " . self::operand($step->source) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_dump) {
				if ($this->independent) {
					$text .= $this->structural_dump($step, $flow, $actions);
					continue;
				}
				$adapter = new Llvm_Structural_Dump($step, $this->layouts);
				$symbol = $adapter->symbol();
				$this->runtime_calls[$symbol] ??= $adapter;
				$transport = $step->value instanceof scalar_place ? 'ptr' : 'i64';
				$this->scalar_helpers[$symbol] = "declare void @$symbol($transport)\n";
				$text .= $flow->call("void @$symbol($transport " . self::operand($step->value) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_position_index) {
				$symbol = "scpp_position_{$step->key}";
				$this->runtime_calls[$symbol] ??= $step;
				$this->scalar_helpers[$symbol] = "declare ptr @$symbol(ptr, i64, i64)\n";
				$args = 'ptr ' . self::operand($step->ids) . ', i64 ' . self::operand($step->strategy)
					. ', i64 ' . self::operand($step->budget ?? 67108864);
				$text .= $flow->call("ptr @$symbol($args)", $step->result->name, $actions);
				continue;
			}
			if ($step instanceof lowered_position_lookup) {
				$symbol = "scpp_position_{$step->key_type}_find";
				$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, ptr, i64) nounwind\n";
				$text .= "  call void @$symbol(ptr %{$step->result->name}, ptr %{$step->index->name}, i64 " . self::operand($step->key) . ")\n";
				continue;
			}
			if ($step instanceof lowered_source_path) {
				$this->uses_string_storage = true;
				if ($this->independent) {
					$this->binding('scpp_resolve_source_path');
					$this->source_path = true;
					$this->scalar_helpers['scpp_source_path'] = "@scpp_source_root = external constant [0 x i8]\ndeclare void @scpp_resolve_source_path(ptr, ptr, ptr)\n";
					$args = "ptr %{$step->place->name}, ptr @scpp_source_root, ptr " . $this->literal($step->path);
					$text .= $flow->call("void @scpp_resolve_source_path($args)", '', $actions);
					continue;
				}
				$this->runtime_calls['scpp_source_path'] = $step;
				$this->scalar_helpers['scpp_source_path'] = "declare void @scpp_source_path(ptr, ptr)\n";
				$args = "ptr %{$step->place->name}, ptr " . $this->literal($step->path);
				$text .= $flow->call("void @scpp_source_path($args)", '', $actions);
				continue;
			}
			if ($step instanceof lowered_literal_comparison) {
				$text .= $this->literal_comparison($step, $flow);
				continue;
			}
			if ($step instanceof lowered_string_init) {
				$this->uses_string_storage = true;
				$args = "ptr %{$step->place->name}, ptr " . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes);
				$this->binding('scpp_string_bytes', 'canonical-string');
				$call = "void @scpp_string_bytes($args)";
				$text .= $flow->call($call, '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_format) {
				$this->uses_string_storage = true;
				$this->binding("scpp_string_format_{$step->formatter}");
				$text .= $flow->call("void @scpp_string_format_{$step->formatter}(ptr %{$step->place->name}, i64 " . self::operand($step->value) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_bytes) {
				$this->uses_string_storage = true;
				$id = $flow->name('bytes');
				$args = 'ptr ' . self::operand($step->destination);
				$join = $step->left !== null;
				$name = $join ? 'join_bytes' : 'append_literal';
				$types = $join ? 'ptr, ptr, i64, ptr, i64' : 'ptr, ptr, i64';
				$this->scalar_helpers[$name] = "declare void @scpp_string_$name($types)\n";
				foreach ([$step->left, $step->right] as $i => $input) {
					if ($input === null) continue;
					[$data, $length] = $this->byte_span($input, "$id.$i", $text);
					$args .= ", ptr $data, i64 $length";
				}
				$this->binding("scpp_string_$name");
				$text .= $flow->call("void @scpp_string_$name($args)", '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_transfer) {
				$this->uses_string_storage = true;
				$destination = self::operand($step->destination);
				$source = self::operand($step->source);
				$this->binding("scpp_string_{$step->op->value}");
				$text .= $flow->call("void @scpp_string_{$step->op->value}(ptr $destination, ptr $source)", '', $actions);
				continue;
			}
			if ($step instanceof lowered_string_echo) {
				$this->uses_string_storage = true;
				$this->binding('scpp_string_echo', 'text-output');
				$text .= $flow->call('void @scpp_string_echo(ptr ' . self::operand($step->place) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_output) {
				$this->uses_output = true;
				$this->binding('scpp_output_bytes', 'text-output');
				$text .= $flow->call('void @scpp_output_bytes(ptr ' . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes) . ')', '', $actions);
				continue;
			}
			if ($step instanceof lowered_throw) {
				$this->uses_throw = true;
				$this->binding($this->literal_failure);
				$call = "void @$this->literal_failure(ptr " . $this->literal($step->message) . ', i64 ' . strlen($step->message)
					. ", i64 $step->line, ptr " . $this->literal($step->file) . ')';
				$text .= $flow->call($call, '', $actions) . "  unreachable\n";
				$flow->open = false;
				continue;
			}
			if ($step instanceof lowered_exit) {
				$on_failure = $edge?->unwind !== null ? $edge->actions(true) : $actions;
				if ($step->kind === scalar_return::record_transfer_out) {
					$text .= $flow->drops($actions) . "  ret void\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::record_transfer) {
					$result = $flow->name('returned');
					$type = self::result_type($fn->signature);
					$text .= "  %$result = load $type, ptr %{$step->value->name}\n" . $flow->drops($actions) . "  ret $type %$result\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::owner) {
					$source = $flow->name('owner');
					$result = $flow->name('returned');
					if ($step->value->type === 'unique') $text .= "  %$result = call ptr @{$this->owner('take')}(ptr %{$step->value->name})\n";
					else $text .= "  %$source = load ptr, ptr %{$step->value->name}\n"
						. "  %$result = call ptr @{$this->owner('retain_' . $step->value->type)}(ptr %$source)\n";
					if ($task) $text .= "  store ptr %$result, ptr %result\n";
					$text .= $flow->drops($actions) . ($task ? "  br label %complete\n" : "  ret ptr %$result\n");
					$flow->open = false;
					continue;
				}
				if (isset($fn->signature->buffers['result']) && in_array($step->kind, [scalar_return::sequence_transfer, scalar_return::result], true)) {
					$owner = $fn->signature->buffers['result'];
					$args = "ptr %result, ptr %{$step->value->name}";
					$text .= $step->kind === scalar_return::sequence_transfer ? '  call ' . $this->owner_operation($owner, 'replace', $args) . "\n"
						: $flow->call($this->owner_operation($owner, 'assign', $args), '', $on_failure);
					$text .= $flow->drops($actions) . "  ret void\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::sequence_transfer) {
					$this->scalar_helpers['seq_replace'] = "declare void @scpp_seq_replace(ptr, ptr) nounwind\n";
					$text .= "  call void @scpp_seq_replace(ptr %result, ptr %{$step->value->name})\n"
						. $flow->drops($actions) . "  ret void\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::result) {
					if ($fn->signature->constructs_native_result()) {
						$symbol = $this->field_binding($fn->signature->output, 'deliver');
						$text .= "  call void @$symbol(ptr %result, ptr " . self::operand($step->value) . ")\n"
							. $flow->drops($actions) . "  ret void\n";
						$flow->open = false;
						continue;
					}
					$symbol = 'scpp_' . ($fn->signature->output === 'sequence' ? 'seq' : $fn->signature->output) . ($fn->signature->boxed_result() ? '_box_assign' : '_assign');
					if ($fn->signature->record_table !== null || in_array($fn->signature->output, ['hash_record', 'hash_record_string'], true)) $symbol = 'scpp_' . $fn->signature->output . '_take';
					$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, ptr)\n";
					$text .= $flow->call("void @$symbol(ptr %result, ptr " . self::operand($step->value) . ')', '', $on_failure)
						. $flow->drops($actions) . ($task ? "  br label %complete\n" : "  ret void\n");
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::string_transfer) {
					$this->binding('scpp_string_move_construct');
					$this->scalar_helpers['string_move_construct'] = "declare void @scpp_string_move_construct(ptr, ptr) nounwind\n";
					$source = self::operand($step->value);
					$text .= "  call void @scpp_string_move_construct(ptr %result, ptr $source)\n"
						. $flow->drops($actions) . "  ret void\n";
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::string) {
					$this->uses_string_storage = true;
					$this->binding('scpp_string_copy');
					$text .= $flow->call('void @scpp_string_copy(ptr %result, ptr ' . self::operand($step->value) . ')', '', $on_failure)
						. $flow->drops($actions) . ($task ? "  br label %complete\n" : "  ret void\n");
					$flow->open = false;
					continue;
				}
				if ($step->kind === scalar_return::checked) {
					$result = $flow->name('exit');
					$this->binding('scpp_scalar_exit', 'entry');
					$text .= $flow->call('i32 @scpp_scalar_exit(i64 ' . self::operand($step->value) . ')', $result, $on_failure)
						. $flow->drops($actions) . "  ret i32 %$result\n";
					$flow->open = false;
					continue;
				}
				$text .= $flow->drops($actions);
				$text .= $this->exit_code($fn, $step->kind, $step->value, $flow->name('exit'));
				$flow->open = false;
				continue;
			}
			if ($step instanceof lowered_union_init) {
				$text .= "  store %{$step->slot->type} zeroinitializer, ptr " . self::operand($step->slot) . "\n";
				continue;
			}
			if ($step instanceof lowered_record_begin) continue;
			if ($step instanceof lowered_record_reset) {
				$text .= $flow->drops([$step->cleanup]);
				continue;
			}
			if ($step instanceof lowered_field_lifetime) {
				$text .= $this->field_step($step, $flow, $actions);
				$flow->complete_field($step);
				continue;
			}
			if ($step instanceof lowered_member_init) {
				$kind = $step->slot->type;
				if (isset(type_registry::NATIVE_STORAGE[$kind])) {
					$init = $this->native_field_initializer($kind);
					$text .= $flow->call("void @$init(ptr " . self::operand($step->slot) . ')', '', $actions);
					continue;
				}
				if ($step->slot->buffer !== null) {
					$text .= $this->empty_owner($step->slot->buffer, "%{$step->slot->name}", $step->slot->sparse);
					continue;
				}
				if ($step->element !== null) {
					$text .= $this->initialize_sequence_field($step->element, "%{$step->slot->name}", '%' . $flow->name('layout'));
					continue;
				}
				if (isset(type_registry::BOXED_STORAGE[$kind])) {
					$init = "scpp_{$kind}_box_null";
					$this->scalar_helpers[$init] = "declare void @$init(ptr)\n";
					$this->scalar_helpers[$kind] = "declare void @scpp_{$kind}_drop(ptr)\n";
					$text .= "  call void @$init(ptr %{$step->slot->name})\n";
					continue;
				}
				if ($kind === 'string') {
					$this->uses_string_storage = true;
					$this->binding('scpp_string_default_field');
					$this->scalar_helpers['scpp_string_default_field'] = "declare void @scpp_string_default_field(ptr) nounwind\n";
					$text .= "  call void @scpp_string_default_field(ptr %{$step->slot->name})\n";
					continue;
				}
				if ($kind === 'nullable_string' || $kind === 'exception') {
					$init = "scpp_{$kind}_init";
					$this->scalar_helpers[$init] = "declare void @$init(ptr)\n";
					$this->scalar_helpers[$kind] = "declare void @scpp_{$kind}_drop(ptr)\n";
					$text .= "  call void @$init(ptr %{$step->slot->name})\n";
					continue;
				}
				if (($init = $this->text_hash_constructor($kind)) !== null) {
					$text .= "  call void @$init(ptr %{$step->slot->name})\n";
					continue;
				}
				if (str_starts_with($kind, 'hash_')) {
					$this->scalar_helpers['scpp_' . $kind . '_init'] = "declare void @scpp_{$kind}_init(ptr)\n";
					$this->scalar_helpers[$kind] = "declare void @scpp_{$kind}_drop(ptr) nounwind\n";
					$text .= "  call void @scpp_{$kind}_init(ptr %{$step->slot->name})\n";
					continue;
				}
				$prefix = $kind === 'vector' ? 'vec' : $kind;
				$this->scalar_helpers[$prefix . '_init'] = "declare void @scpp_{$prefix}_init(ptr) nounwind\n";
				if ($kind === 'vector_bool_t') $this->scalar_helpers[$kind] = "declare void @scpp_vector_bool_t_drop(ptr)\n";
				else $this->scalar_helpers[$prefix . '_drop'] = "declare void @scpp_{$prefix}_drop(ptr) nounwind\n";
				$text .= "  call void @scpp_{$prefix}_init(ptr %{$step->slot->name})\n";
				continue;
			}
			if ($step instanceof lowered_projection) {
				$text .= "  %{$step->result->name} = getelementptr %{$step->layout->name}, ptr " . self::operand($step->base) . ", i32 0, i32 $step->index\n";
				continue;
			}
			if ($step instanceof scalar_store) {
				if ($step->place->type === 'bool' || in_array($step->place->type, lowered_layout::NARROW_WORDS, true)) {
					$width = self::storage_type($step->place);
					$byte = $flow->name('byte');
					$text .= "  %$byte = trunc i64 " . self::operand($step->value) . " to $width\n  store $width %$byte, ptr " . self::operand($step->place) . "\n";
					continue;
				}
				$text .= "  store " . self::storage_type($step->place) . " " . self::operand($step->value) . ", ptr " . self::operand($step->place) . "\n";
				continue;
			}
			if ($step instanceof scalar_load) {
				if ($step->place->type === 'bool' || in_array($step->place->type, lowered_layout::NARROW_WORDS, true)) {
					$width = self::storage_type($step->place);
					$extend = str_starts_with($step->place->type, 'i') ? 'sext' : 'zext';
					$text .= "  %$step->result.raw = load $width, ptr " . self::operand($step->place) . "\n  %$step->result = $extend $width %$step->result.raw to i64\n";
					continue;
				}
				$text .= "  %$step->result = load " . self::storage_type($step->place) . ", ptr " . self::operand($step->place) . "\n";
				continue;
			}

			if (in_array($step->op, [scalar_opcode::bytes_contains, scalar_opcode::bytes_index, scalar_opcode::byte_load, scalar_opcode::byte_store, scalar_opcode::bytes_copy, scalar_opcode::bytes_zero], true)) {
				$args = array_map(self::operand(...), $step->arguments);
				$text .= $this->fixed_instruction($step, $args, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::exit_check) {
				$v = $flow->name('checked');
				$this->binding('scpp_scalar_exit', 'entry');
				$text .= $flow->call('i32 @scpp_scalar_exit(i64 ' . self::operand($step->arguments[0]) . ')', $v, $actions)
					. "  %$step->result = sext i32 %$v to i64\n";
				continue;
			}
			if ($step->op === scalar_opcode::each_bound) {
				$this->binding('scpp_each_bound');
				$this->scalar_helpers['each_bound'] = "declare i64 @scpp_each_bound(i64)\n";
				$text .= $flow->call("i64 @scpp_each_bound(i64 " . self::operand($step->arguments[0]) . ")", $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::worker_limit) {
				$this->binding('scpp_worker_limit');
				$this->scalar_helpers['worker_limit'] = "declare i64 @scpp_worker_limit(i64)\n";
				$text .= $flow->call("i64 @scpp_worker_limit(i64 " . self::operand($step->arguments[0]) . ")", $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::segment_string_key) {
				$this->scalar_helpers['segment_string_key'] = "declare void @scpp_segment_string_key(ptr, ptr, i64)\n";
				$args = array_map(self::operand(...), $step->arguments);
				$text .= $flow->call("void @scpp_segment_string_key(ptr $args[0], ptr $args[1], i64 $args[2])", '', $actions);
				continue;
			}
			if (in_array($step->op, [scalar_opcode::segment_next, scalar_opcode::segment_key, scalar_opcode::segment_value], true)) {
				$name = 'scpp_' . $step->op->name;
				$type = $step->op === scalar_opcode::segment_next ? 'ptr' : 'i64';
				$this->scalar_helpers[$name] = "declare i64 @$name(ptr, $type)\n";
				$args = array_map(self::operand(...), $step->arguments);
				$text .= $flow->call("i64 @$name(ptr $args[0], $type $args[1])", $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::segment_size) {
				$this->scalar_helpers['segment_count'] = "declare i64 @scpp_segment_count(ptr) nounwind\n";
				$text .= "  %$step->result = call i64 @scpp_segment_count(ptr " . self::operand($step->arguments[0]) . ")\n";
				continue;
			}
			if ($step->op === scalar_opcode::segment_read || $step->op === scalar_opcode::segment_write) {
				$write = $step->op === scalar_opcode::segment_write;
				$name = $write ? 'void @scpp_segment_write' : 'i64 @scpp_segment_read';
				$this->scalar_helpers[$name] = "declare $name(ptr, i64" . ($write ? ', i64' : '') . ")\n";
				$a = array_map(self::operand(...), $step->arguments);
				$text .= $flow->call("$name(ptr $a[0], i64 $a[1]" . ($write ? ", i64 $a[2]" : '') . ")", $step->result, $actions);
				continue;
			}
			if ($step->op->is_error_operation()) {
				$type = $step->arguments[0]->type;
				$symbol = 'scpp_' . match ($step->op) {
					scalar_opcode::result_success, scalar_opcode::result_failure => (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])
						|| in_array($type, ['result_string', 'result_bool_t', 'result_float64', 'result_vector_string'], true))
						? $type . '_' . ($step->op === scalar_opcode::result_success ? 'success' : 'failure') : $step->op->name,
					scalar_opcode::result_present => $type . '_present',
					scalar_opcode::optional_collection_payload => $type . '_payload',
					scalar_opcode::result_copy_payload => $step->arguments[1]->type . '_copy_payload',
					scalar_opcode::result_error => $step->arguments[1]->type . '_error',
					scalar_opcode::error_init => $type . '_init',
					scalar_opcode::error_assign => $type . (isset(type_registry::BOXED_STORAGE[$type]) ? '_box_assign' : '_assign'),
					default => $step->op->name,
				};
				if ($step->op === scalar_opcode::error_throw && $this->exception_failure !== null) $symbol = $this->exception_failure;
				$ret = $step->result === '' ? 'void' : ($step->op === scalar_opcode::optional_collection_payload ? 'ptr' : 'i64');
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
			if ($step->op === scalar_opcode::union_require) {
				$this->scalar_helpers['union_require'] = "declare void @scpp_union_require(i64, i64)\n";
				[$active, $expected] = $step->arguments;
				$text .= $flow->call("void @scpp_union_require(i64 " . self::operand($active) . ", i64 $expected)", '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::carrier_checked || $step->op === scalar_opcode::coalesce_checked) {
				$name = 'scpp_' . $step->op->name;
				$this->scalar_helpers[$name] = "declare i64 @$name(i64, i64)\n";
				$args = array_map(static fn($v) => 'i64 ' . self::operand($v), $step->arguments);
				$text .= $flow->call("i64 @$name(" . implode(', ', $args) . ')', $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::collection_assign) {
				[$dst, $src] = $step->arguments;
				$name = 'scpp_' . $dst->type . (isset(type_registry::BOXED_STORAGE[$dst->type]) ? '_box_assign' : '_assign');
				$this->scalar_helpers[$name] = "declare void @$name(ptr, ptr)\n";
				$text .= $flow->call("void @$name(ptr " . self::operand($dst) . ', ptr ' . self::operand($src) . ')', '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::collection_move_replace) {
				[$dst, $src] = $step->arguments;
				$name = 'scpp_' . $dst->type . '_move_replace';
				$this->scalar_helpers[$name] = "declare void @$name(ptr, ptr) nounwind\n";
				$text .= "  call void @$name(ptr " . self::operand($dst) . ', ptr ' . self::operand($src) . ")\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::sequence_size, scalar_opcode::sequence_capacity, scalar_opcode::sequence_has], true)) {
				$slot = self::operand($step->arguments[0]);
				$r = $step->result;
				$count = $step->op === scalar_opcode::sequence_has ? "$r.count" : $r;
				$text .= self::vector_header($slot, $count, $step->op === scalar_opcode::sequence_capacity);
				if ($step->op === scalar_opcode::sequence_has) {
					$index = self::operand($step->arguments[1]);
					$text .= "  %$r.present = icmp ult i64 $index, %$count\n  %$r = zext i1 %$r.present to i64\n";
				}
				continue;
			}
			if ($step->op === scalar_opcode::sequence_remove) {
				$this->scalar_helpers['seq_remove'] = "declare i64 @scpp_seq_remove(ptr, i64) nounwind\n";
				[$slot, $index] = array_map(self::operand(...), $step->arguments);
				$text .= "  %$step->result = call i64 @scpp_seq_remove(ptr $slot, i64 $index)\n";
				continue;
			}
			if ($step->op->is_hash()) {
				$text .= $this->hash_instruction($step, $flow, $actions);
				continue;
			}
			if (in_array($step->op, [scalar_opcode::vector_read_string, scalar_opcode::vector_init, scalar_opcode::vector_copy, scalar_opcode::vector_pack, scalar_opcode::vector_append, scalar_opcode::vector_size, scalar_opcode::vector_at, scalar_opcode::vector_set, scalar_opcode::vector_next, scalar_opcode::pack, scalar_opcode::pack_copy, scalar_opcode::pack_at, scalar_opcode::pack_set, scalar_opcode::pack_size], true)) {
				$this->uses_pack = true;
				$text .= $this->pack_instruction($step, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::echo_int || $step->op === scalar_opcode::echo_php_bool) {
				$symbol = $step->op === scalar_opcode::echo_int ? 'int' : 'php_bool';
				$this->binding("scpp_output_$symbol", $symbol === 'int' ? 'integer-output' : 'text-output');
				$this->scalar_helpers[$symbol] = "declare void @scpp_output_$symbol(i64)\n";
				$text .= $flow->call("void @scpp_output_$symbol(i64 " . self::operand($step->arguments[0]) . ')', '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::owner_same) {
				$left = $flow->name('owner');
				$right = $flow->name('owner');
				$flag = $flow->name('same');
				$text .= "  %$left = load ptr, ptr " . self::operand($step->arguments[0]) . "\n"
					. "  %$right = load ptr, ptr " . self::operand($step->arguments[1]) . "\n"
					. "  %$flag = icmp eq ptr %$left, %$right\n  %$step->result = zext i1 %$flag to i64\n";
				continue;
			}
			if ($step->op === scalar_opcode::owner_present) {
				$ptr = $flow->name('owner');
				$flag = $flow->name('present');
				$text .= "  %$ptr = load ptr, ptr " . self::operand($step->arguments[0]) . "\n  %$flag = icmp ne ptr %$ptr, null\n"
					. "  %$step->result = zext i1 %$flag to i64\n";
				continue;
			}
			if ($step->op === scalar_opcode::byte_push || $step->op === scalar_opcode::byte_append) {
				$push = $step->op === scalar_opcode::byte_push;
				$symbol = $this->binding($push ? 'scpp_string_push' : 'scpp_string_append_range');
				$types = $push ? ['ptr', 'i64'] : ['ptr', 'ptr', 'i64', 'i64'];
				$this->scalar_helpers[$symbol] = "declare void @$symbol(" . implode(', ', $types) . ")\n";
				$args = [];
				foreach ($types as $i => $type) $args[] = "$type " . self::operand($step->arguments[$i]);
				$text .= $flow->call("void @$symbol(" . implode(', ', $args) . ')', '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::view_find || $step->op === scalar_opcode::view_matches) {
				$this->binding('scpp_byte_bounds_failure');
				$this->scalar_helpers['byte_bounds'] = "declare void @scpp_byte_bounds_failure() cold noreturn\n";
				[$source, $needle, $start] = array_map(self::operand(...), $step->arguments);
				$id = $step->result;
				$text .= "  %$id.valid = icmp ule i64 $start, $source.length\n"
					. "  br i1 %$id.valid, label %$id.ok, label %$id.fail\n$id.fail:\n"
					. $flow->call('void @scpp_byte_bounds_failure()', '', $actions)
					. "  unreachable\n$id.ok:\n  %$id.remaining = sub i64 $source.length, $start\n"
					. "  %$id.data = getelementptr i8, ptr $source, i64 $start\n";
				if ($step->op === scalar_opcode::view_find) {
					$this->scalar_helpers['memchr'] = "declare ptr @memchr(ptr, i32, i64) nounwind\n";
					$text .= "  %$id.empty = icmp eq i64 %$id.remaining, 0\n"
						. "  br i1 %$id.empty, label %$id.done, label %$id.scan\n$id.scan:\n"
						. "  %$id.byte = trunc i64 $needle to i32\n"
						. "  %$id.hit = call ptr @memchr(ptr %$id.data, i32 %$id.byte, i64 %$id.remaining)\n"
						. "  %$id.miss = icmp eq ptr %$id.hit, null\n"
						. "  %$id.addr = ptrtoint ptr %$id.hit to i64\n  %$id.base = ptrtoint ptr $source to i64\n"
						. "  %$id.index = sub i64 %$id.addr, %$id.base\n"
						. "  %$id.pos = select i1 %$id.miss, i64 $source.length, i64 %$id.index\n"
						. "  br label %$id.done\n$id.done:\n  %$id = phi i64 [ $source.length, %$id.ok ], [ %$id.pos, %$id.scan ]\n";
				} else {
					$this->scalar_helpers['memcmp'] = "declare i32 @memcmp(ptr, ptr, i64) nounwind\n";
					$text .= "  %$id.fits = icmp ule i64 $needle.length, %$id.remaining\n"
						. "  br i1 %$id.fits, label %$id.compare, label %$id.done\n$id.compare:\n"
						. "  %$id.diff = call i32 @memcmp(ptr %$id.data, ptr $needle, i64 $needle.length)\n"
						. "  %$id.same = icmp eq i32 %$id.diff, 0\n  %$id.value = zext i1 %$id.same to i64\n"
						. "  br label %$id.done\n$id.done:\n  %$id = phi i64 [ 0, %$id.ok ], [ %$id.value, %$id.compare ]\n";
				}
				continue;
			}
			if ($step->op === scalar_opcode::view_slice) {
				$this->binding('scpp_byte_bounds_failure');
				$this->scalar_helpers['byte_bounds'] = "declare void @scpp_byte_bounds_failure() cold noreturn\n";
				[$source, $start, $count] = array_map(self::operand(...), $step->arguments);
				$id = $step->result;
				$text .= "  %$id.offset = icmp ule i64 $start, $source.length\n"
					. "  %$id.remaining = sub i64 $source.length, $start\n"
					. "  %$id.fits = icmp ule i64 $count, %$id.remaining\n"
					. "  %$id.valid = and i1 %$id.offset, %$id.fits\n"
					. "  br i1 %$id.valid, label %$id.ok, label %$id.fail\n$id.fail:\n"
					. $flow->call('void @scpp_byte_bounds_failure()', '', $actions)
					. "  unreachable\n$id.ok:\n  %$id = getelementptr i8, ptr $source, i64 $start\n"
					. "  %$id.length = add i64 $count, 0\n";
				continue;
			}
			if ($step->op === scalar_opcode::buffer_view) {
				$id = $step->result;
				$text .= self::byte_storage($step->arguments[0], "$id.owner")
					. "  %$id = getelementptr i8, ptr %$id.owner.data, i64 0\n"
					. "  %$id.length = add i64 %$id.owner.live, 0\n";
				continue;
			}
			if ($step->op === scalar_opcode::append_bytes) {
				$text .= $this->append_bytes($step->arguments[0], self::operand($step->arguments[1]), $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::view_string) {
				$this->uses_string_storage = true;
				[$view, $out] = array_map(self::operand(...), $step->arguments);
				$this->binding('scpp_string_bytes');
				$text .= $flow->call("void @scpp_string_bytes(ptr $out, ptr $view, i64 $view.length)", '', $actions);
				continue;
			}
			if ($step->op === scalar_opcode::byte_view) {
				$this->byte_span($step->arguments[0], $step->result, $text);
				continue;
			}
			if ($step->op === scalar_opcode::view_size) {
				$view = self::operand($step->arguments[0]);
				$text .= "  %$step->result = add i64 $view.length, 0\n";
				continue;
			}
			if ($step->op === scalar_opcode::view_at) {
				$this->binding('scpp_byte_bounds_failure');
				$this->scalar_helpers['byte_bounds'] = "declare void @scpp_byte_bounds_failure() cold noreturn\n";
				$view = self::operand($step->arguments[0]);
				$index = self::operand($step->arguments[1]);
				$read = $flow->name('byte');
				$text .= "  %$read.nonnegative = icmp sge i64 $index, 0\n"
					. "  %$read.below_end = icmp slt i64 $index, $view.length\n"
					. "  %$read.valid = and i1 %$read.nonnegative, %$read.below_end\n"
					. "  br i1 %$read.valid, label %$read.load, label %$read.failure\n$read.failure:\n"
					. $flow->call('void @scpp_byte_bounds_failure()', '', $actions)
					. "  unreachable\n$read.load:\n  %$read.address = getelementptr i8, ptr $view, i64 $index\n"
					. "  %$read.value = load i8, ptr %$read.address\n  %$step->result = zext i8 %$read.value to i64\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::float_to_integer, scalar_opcode::truncate_integer,
				scalar_opcode::shift_left, scalar_opcode::shift_right], true)) {
				$text .= $this->width_operation($step, $flow, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::checked_integer) {
				[$word, $bits, $signed] = $step->arguments;
				[$lo, $hi] = Lowered_Declarations::integer_bounds(($signed ? 'i' : 'u') . $bits);
				if ($bits === 8 && !$signed) $this->requirements->need('checked-byte', 'checked.integer');
				$this->scalar_helpers['integer_error'] = "declare void @scpp_generic_integer_error(i32) cold noreturn\n";
				$value = self::operand($word);
				$text .= $flow->checked_integer($value, (string)$lo, (string)$hi, $actions)
					. "  %$step->result = add i64 $value, 0\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::string_at, scalar_opcode::string_set], true)) {
				$args = implode(', ', array_map(static fn($v) => ($v instanceof scalar_place ? 'ptr ' : 'i64 ') . self::operand($v), $step->arguments));
				$callee = match ($step->op) {
					scalar_opcode::string_at => 'i64 @scpp_string_at',
					scalar_opcode::string_set => 'void @scpp_string_set',
				};
				$types = match ($step->op) {
					scalar_opcode::string_at => 'ptr, i64',
					scalar_opcode::string_set => 'ptr, i64, i64',
				};
				$this->binding('scpp_' . $step->op->name);
				if ($step->op === scalar_opcode::string_at) $this->provider_calls['scpp_string_at'] = true;
				$this->scalar_helpers[$callee] = "declare $callee($types)\n";
				$text .= $flow->call("$callee($args)", $step->result, $actions);
				continue;
			}
			if ($step->op === scalar_opcode::string_size || $step->op === scalar_opcode::string_compare) {
				$this->uses_string_storage = true;
				$name = $step->op === scalar_opcode::string_compare ? 'compare' : 'size';
				$this->binding("scpp_string_$name");
				if ($name === 'size') $this->provider_calls['scpp_string_size'] = true;
				$args = implode(', ', array_map(static fn($v) => 'ptr ' . self::operand($v), $step->arguments));
				$text .= $flow->call("i64 @scpp_string_$name($args)", $step->result, $actions);
				continue;
			}
			if ($step->indirect?->type === 'method') $text .= "  %target_{$step->indirect->name} = load ptr, ptr %{$step->indirect->name}\n";
			if ($step->callee?->owner_result() && !$step->callee->async) {
				$result = $flow->name('returned');
				$text .= $flow->call(self::call($step), $result, $actions) . "  store ptr %$result, ptr %$step->result\n";
				continue;
			}
			if ($step->op === scalar_opcode::integer_to_float) {
				$value = self::operand($step->arguments[0]);
				$text .= "  %$step->result.fp = sitofp i64 $value to double\n  %$step->result = bitcast double %$step->result.fp to i64\n";
				continue;
			}
			if ($step->op === scalar_opcode::is_zero) {
				$value = self::operand($step->arguments[0]);
				$text .= "  %$step->result.test = icmp eq i64 $value, 0\n  %$step->result = zext i1 %$step->result.test to i64\n";
				continue;
			}
			if ($step->op === scalar_opcode::sign) {
				$value = self::operand($step->arguments[0]);
				$other = self::operand($step->arguments[1]);
				$result = '%' . $step->result;
				$text .= "  $result.positive = icmp sgt i64 $value, $other\n"
					. "  $result.negative = icmp slt i64 $value, $other\n"
					. "  $result.nonnegative = select i1 $result.positive, i64 1, i64 0\n"
					. "  $result = select i1 $result.negative, i64 -1, i64 $result.nonnegative\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::wait_child, scalar_opcode::await_child, scalar_opcode::timer], true)) {
				$text .= $this->task_operation($step, $flow, $actions);
				continue;
			}
			if ($step->callee?->shared !== null) {
				$args = array_map(static fn(?lowered_descriptor $binding): string => match ($binding?->role) {
					null => 'ptr null',
					descriptor_role::parameter => "ptr %$binding->name",
					default => "ptr @g_$binding->name",
				}, $step->callee->bindings);
				if (!$step->callee->forwarded && $step->callee->shared->record?->initializes_owner()) {
					$type = $step->callee->output;
					$this->scalar_helpers["init_$type"] = "define internal void @g_init_$type(ptr %dst, ptr %src) nounwind {\n"
						. "  %empty = icmp eq ptr %src, null\n  br i1 %empty, label %init, label %move\n"
						. "init:\n  store %$type zeroinitializer, ptr %dst\n  ret void\nmove:\n"
						. "  call void @scpp_record_move(ptr @g_buffer_$type, ptr %dst, ptr %src, i64 1)\n  ret void\n}\n";
				}
				if ($step->callee->shared->vector_output) {
					$layout = generic_collection_layout::from($step->callee->output);
					$init = $layout->symbol() . '_init';
					$move = 'scpp_' . $layout->value . '_move_replace';
					$this->scalar_helpers[$init] = "declare void @scpp_$init(ptr) nounwind\n";
					$this->scalar_helpers[$move] = "declare void @$move(ptr, ptr) nounwind\n";
					$this->scalar_helpers['init_' . $layout->value] = Llvm_Generics::construct($layout);
				}
				foreach ($step->arguments as $i => $operand) {
					$input = self::operand($operand);
					if ($adapter = $step->callee->adapters[$i] ?? null) {
						$this->scalar_helpers["callback_$adapter"] = Llvm_Generics::adapter($adapter);
						$id = $flow->name('binding');
						$scratch .= "  %$id = alloca { ptr, ptr }, align 8\n";
						$text .= "  store ptr $input, ptr %$id\n  %$id.slot = getelementptr ptr, ptr %$id, i64 1\n"
							. "  store ptr @g_callback_$adapter, ptr %$id.slot\n";
						$input = "%$id";
					}
					$args[] = "ptr $input";
				}
				$layout = $step->callee->fresh_result ? null : generic_collection_layout::tryFrom($step->callee->output);
				$out = $step->result;
				$native = $step->callee->output;
				$slot = $step->callee->fresh_result ? null : ($step->callee->buffers['result'] ?? null);
				$size = $step->callee->fresh_result ? null : ($slot ? compact_buffer::bytes($slot)
					: ($layout?->stride() ?? (lowered_element_layout::native_profile($native)['size'] ?? null)));
				if ($size) {
					$out = 'generic.out.' . $this->next_access++;
					$scratch .= "  %$out = alloca i8, i64 $size, align 8\n";
				}
				$args[] = $step->callee->void ? 'ptr null' : "ptr %$out";
				$call = 'void @scpp_g_' . Lowered_Declarations::symbol($step->callee->shared->link_name) . '(' . implode(', ', $args) . ')';
				$text .= $flow->call($call, '', $actions);
				if ($slot) {
					$text .= '  call ' . $this->owner_operation($slot, 'replace', "ptr %$step->result, ptr %$out") . "\n";
				} elseif ($size) {
					$symbol = $layout?->symbol() ?? $native;
					$sequence = $layout === generic_collection_layout::sequence;
					$move = $sequence ? 'scpp_seq_replace' : 'scpp_' . $native . '_move_replace';
					$this->scalar_helpers[$sequence ? 'seq_replace' : $move] = "declare void @$move(ptr, ptr) nounwind\n";
					$text .= "  call void @$move(ptr %$step->result, ptr %$out)\n  call void @scpp_{$symbol}_drop(ptr %$out)\n";
				}
				continue;
			}
			if ($step->op === scalar_opcode::call || $step->op === scalar_opcode::argument_count) {
				if ($step->op === scalar_opcode::argument_count) $this->binding('scpp_scalar_argc');
				$text .= $flow->call($step->op === scalar_opcode::call ? self::call($step) : 'i64 @scpp_scalar_argc()', $step->callee?->indirect_result() ? '' : $step->result, $actions);
				continue;
			}
			$rhs = match ($step->op) {
				scalar_opcode::wrapping_add => 'add i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::add => 'add nsw i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::wrapping_subtract => 'sub i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::subtract => 'sub nsw i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::bit_xor => 'xor i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::bit_and => 'and i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::bit_or => 'or i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::wrapping_multiply => 'mul i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
				scalar_opcode::multiply => 'mul nsw i64 ' . implode(', ', array_map(self::operand(...), $step->arguments)),
			};
			$text .= $step->result === '' ? "  $rhs\n" : "  %$step->result = $rhs\n";
		}
		$this->uses_stack_scopes = $this->uses_stack_scopes || $flow->uses_stack;
		$this->uses_personality = $this->uses_personality || $flow->has_landing_pad;
		// Hoist only the descriptor operations used by this body, including exceptional cleanup.
		if ($used) {
			foreach ($used as $id => $fields) {
				foreach ($fields as $i => $name) {
					if ($id !== 'd0') $name = "$id.$name";
					$scratch .= "  %$name.addr = getelementptr { i64, i64, ptr, ptr, ptr, i64, i64, ptr, ptr }, ptr %$id, i32 0, i32 $i\n"
						. "  %$name = load ptr, ptr %$name.addr\n";
				}
			}
		}
		if ($flow->header_scratch) $scratch .= '  %buffer.scratch = alloca ' . self::header_storage($flow->header_scratch) . ", align 8\n";
		return $header . ($task ? ' presplitcoroutine' : '') . ($flow->has_landing_pad || $task ? ' personality ptr @__gxx_personality_v0' : '') . " {\n" . ($task ? "entry:\n" : '') . $scratch . $text . ($flow->open ? $this->exit_code($fn, $fn->return_kind, $fn->return_value ?? 0, 'exit') : '') . ($task ? self::task_end() : '') . "}\n";
	}

	/** STATIC METHODS */
	/** Each early return has an independent checked-exit result. */
	private function exit_code(scalar_function $fn, scalar_return $kind, int|string|scalar_place $operand, string $exit): string
	{
		$value = self::operand($operand);
		if ($kind === scalar_return::checked) $this->binding('scpp_scalar_exit', 'entry');
		if ($kind === scalar_return::integer && $fn->signature->task_slot) {
			return "  store %{$fn->signature->output} $value, ptr %result\n  br label %complete\n";
		}
		return match ($kind) {
			scalar_return::absent => $fn->signature->async ? "  br label %complete\n" : "  ret void\n",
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
		return $signature->void || $signature->indirect_result() ? 'void' : ($signature->return_origin !== null || $signature->owner_result() ? 'ptr' : (in_array($signature->output, ['i64', 'u64'], true) ? 'i64' : '%' . $signature->output));
	}

	/** Spell the positional call using the already evaluated actuals. */
	private static function call(scalar_instruction $step): string
	{
		$args = $step->callee->indirect_result() || $step->callee->task_slot ? ["ptr %$step->result"] : [];
		foreach ($step->arguments as $i => $operand) {
			$type = isset($step->callee->callbacks[$i]) ? 'ptr'
				: self::parameter_type($step->callee->inputs[$i], $step->callee->parameter_types[$i] ?? 'i64');
			$args[] = $type . ' ' . self::operand($operand);
		}
		return self::result_type($step->callee) . ' ' . ($step->indirect === null ? '@fn_' . $step->callee->name : ($step->indirect->type === 'method' ? '%target_' : '%') . $step->indirect->name) . '(' . implode(', ', $args) . ')';
	}

	/** A synchronous row renderer borrows the capture frame or the current table slot.
	 * @param list<string> $arguments */
	private function render_context(lowered_runtime_argument $arg, string $id, string &$scratch, array &$arguments): string
	{
		$entry = $arg->value->name;
		$table = $arg->kind === 'render_entry';
		$symbol = $arg->kind . '_' . $entry;
		$body = "define internal void @$symbol(ptr %out, ptr %row, ptr %env) {\n";
		$actuals = ['ptr %out', 'ptr %row'];
		$text = '';
		if ($table) {
			$context = self::operand($arg->captures[0]);
			$actuals[] = 'ptr %env';
		} else {
			$context = 'null';
			if ($arg->captures) {
				$context = "%$id";
				$scratch .= "  $context = alloca i64, i64 " . count($arg->captures) . ", align 8\n";
			}
			foreach ($arg->captures as $i => $capture) {
				$type = $capture instanceof scalar_place ? 'ptr' : 'i64';
				$text .= "  %$id.$i = getelementptr i64, ptr $context, i64 $i\n  store $type " . self::operand($capture) . ", ptr %$id.$i\n";
				$body .= "  %f$i = getelementptr i64, ptr %env, i64 $i\n  %c$i = load $type, ptr %f$i\n";
				$actuals[] = "$type %c$i";
			}
		}
		$this->scalar_helpers[$symbol] = $body . "  call void @fn_$entry(" . implode(', ', $actuals) . ")\n  ret void\n}\n";
		array_push($arguments, "ptr $context", "ptr @$symbol");
		return $text;
	}

	/** One stack frame per call site. The first word points to the adapter, followed by its captures. */
	private function callback_view(lowered_callback_view $step): string
	{
		$frame = self::operand($step->frame);
		$entry = $step->closure->entry;
		$thunk = 'borrow_' . $entry->name;
		$text = "  store ptr @$thunk, ptr $frame\n";
		$body = "define internal void @$thunk(ptr %env) {\n";
		$args = [];
		foreach ($step->closure->captures as $i => $capture) {
			$type = $capture instanceof scalar_place ? 'ptr' : 'i64';
			$field = $frame . '_capture' . $i;
			$index = $i + 1;
			$text .= "  $field = getelementptr i64, ptr $frame, i64 $index\n  store $type " . self::operand($capture) . ", ptr $field\n";
			$body .= "  %field$i = getelementptr i64, ptr %env, i64 $index\n  %arg$i = load $type, ptr %field$i\n";
			$args[] = "$type %arg$i";
		}
		$this->scalar_helpers[$thunk] = $body . "  call void @fn_$entry->name(" . implode(', ', $args) . ")\n  ret void\n}\n";
		return $text;
	}

	/** Choose the native slot size and alignment for a lowered place. */
	private static function storage_type(scalar_place $place): string
	{
		if (str_starts_with($place->type, 'callback_frame_')) return '[' . (1 + (int)substr($place->type, 15)) . ' x i64], align 8';
		if (str_starts_with($place->type, 'ref_') || in_array($place->type, ['file_link', 'shared', 'weak', 'unique'], true)) return 'ptr';
		if (str_starts_with($place->type, 'bytes_')) return '[' . substr($place->type, 6) . ' x i8]';
		if (str_starts_with($place->type, 'hash_')) return 'ptr';
		if (isset(type_registry::NATIVE_STORAGE[$place->type])) return self::native_storage_type($place->type);
		if (in_array($place->type, self::THREE_WORD_VECTORS, true)) return '[3 x i64], align 8';
		if ($place->buffer !== null) return self::owner_storage($place->buffer) . ', align 8';
		if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$place->type])) {
			return '[' . lowered_layout::OPTIONAL_COLLECTION_WORDS[$place->type] . ' x i64], align 8';
		}
		if ($place->type === 'exception') return '[2 x ptr]';
		if (isset(type_registry::OPTIONAL_COLLECTION_HEADERS[$place->type]) || in_array($place->type, [
			'nullable_process_channel', 'result_process_handle', 'result_process_output', 'result_or_bool_mysqli_result',
			'result_or_false_mysqli_result', 'result_or_false_mysqli_stmt', 'result_or_false_mysqli_cursor', 'result_mysqli',
			'result_ui_app', 'result_ui_window', 'result_webview', 'nullable_ui_window', 'nullable_ui_event',
			'nullable_webview', 'nullable_fcgi_exchange', 'result_curl_handle', 'result_or_false_curl_handle',
			'result_curl_response', 'result_or_false_file_stream', 'text_builder', 'string_parts_builder', 'result_file_stamp',
			'result_file_pin_handle', 'result_file_lock_handle', 'result_json_document', 'result_json_node',
			'nullable_json_parse_error', 'result_bool_t', 'result_float64', 'result_or_false_float64', 'nullable_string',
			'result_int64', 'result_dynamic', 'result_mixed', 'result_or_false_vector_regex_offset_capture',
			'result_or_false_mixed', 'result_or_false_vector_string', 'result_or_false_hash_string_int64',
			'result_or_false_hash_string_string', 'result_or_false_vector_vector_string',
			'result_or_false_vector_hash_string_string', 'result_vector_string', 'result_or_bool_vector_string',
			'result_string', 'result_or_bool_string', 'result_or_false_string', 'pending'
		], true)) return 'ptr';
		if (in_array($place->type, ['sequence', 'vector', 'vector_string'], true)) return '[4 x i64], align 8';
		if ($place->type === 'string') return self::TEXT_SLOT;
		if (isset(type_registry::BOXED_STORAGE[$place->type])) return self::native_storage_type($place->type) . ', align ' . type_registry::BOXED_STORAGE[$place->type]['alignment'];
		// Binary64 locals carry exact bits in scalar instructions and expose a double slot at native calls.
		if ($place->type === 'bool') return 'i8';
		if (in_array($place->type, lowered_layout::NARROW_WORDS, true)) return 'i' . substr($place->type, 1);
		if ($place->type === 'f64') return 'i64';
		return self::value_type($place->type);
	}

	private static function value_type(string $type): string
	{
		return in_array($type, ['i64', 'u64'], true) ? 'i64' : '%' . $type;
	}

	private static function parameters(scalar_signature $signature): string
	{
		$args = $signature->parameters('i64 %', 'ptr %', 'ptr %', '%pack %', self::record_parameter(...), static fn($cb, $name) => "ptr %$name");
		if ($signature->indirect_result() || $signature->task_slot) array_unshift($args, 'ptr %result');
		return implode(', ', $args);
	}

	private static function record_parameter(string $kind, string $type): string
	{
		return self::parameter_type($kind, $type) . ' %';
	}

	/** Use the same transport type in function declarations and at direct and indirect call sites. */
	private static function parameter_type(string $kind, string $type): string
	{
		return match (true) {
			$kind === 'pack' => '%pack',
			$kind === 'value' && !Lowered_Callables::capture_row($type)
				&& !in_array($type, ['segment', 'string', 'exception', 'result_int64', 'shared', 'weak', 'unique'], true) => self::value_type($type),
			default => 'ptr',
		};
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place && $value->type === 'function') return '@fn_' . $value->name;
		if ($value instanceof scalar_place) return ($value->global ? '@' : '%') . $value->name;
		return is_string($value) ? '%' . $value : (string)$value;
	}
}
