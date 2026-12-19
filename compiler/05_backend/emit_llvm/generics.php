<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Share ordinary lexical cleanup edges across generic locals and forwarding copies. */
final class Llvm_Generic_Lifetime
{
	/** PROPERTIES */
	private ?lowered_live_guard $live = null;
	private int $next = 0;
	private int $depth = 0;
	private ?lowered_live_guard $unwind = null;
	private int $last = 0;

	/** METHODS */
	/** The preceding copy succeeded. Its exceptional edge still saw only older guards. */
	public function activate(string $name, string $descriptor): void
	{
		$cleanup = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), new scalar_place($name));
		$this->live = new lowered_live_guard($cleanup, $this->live);
		++$this->depth;
	}

	/** Reuse one landing pad for all throwing calls with the same live prefix. */
	public function call(string $call): string
	{
		if (!$this->live) return "  call void $call\n";
		$n = $this->next++;
		$this->last = $this->depth;
		$this->unwind = $this->live;
		return "  invoke void $call to label %resume.$n unwind label %fail$this->depth\nresume.$n:\n";
	}

	/** The same reverse order applies on normal, early and exceptional exits. */
	public function release(): string
	{
		if (!$this->live) return '';
		$text = '';
		$edge = new lowered_cleanup_edge($this, $this->live, null, null, null);
		foreach ($edge->actions() as $local) $text .= self::drop($local);
		return $text;
	}

	/** Each successive acquire invokes with the previous prefix live. Share its unwind suffix. */
	public function finish(): string
	{
		$text = $this->release() . "  ret void\n";
		for ($guard = $this->unwind, $i = $this->last; $guard; $guard = $guard->previous, --$i) {
			$local = $guard->local;
			$next = $i + 1;
			$previous = $i - 1;
			$text .= "fail$i:\n  %ex$i = landingpad {ptr, i32} cleanup\n  br label %release$i\nrelease$i:\n"
				. "  %error.$i = phi {ptr, i32} [ %ex$i, %fail$i ]" . ($i === $this->last ? '' : ", [ %error.$next, %release$next ]")
				. "\n" . self::drop($local)
				. ($previous ? "  br label %release$previous\n" : "  resume {ptr, i32} %error.$i\n");
		}
		return $text . "}\n";
	}

	/** Capture the drop function only on the successful acquisition edge. */
	public function acquire(string $d, string $name, string $from): string
	{
		$text = "  %cp.$name = getelementptr %g.desc, ptr %$d, i32 0, i32 2\n  %copy.$name = load ptr, ptr %cp.$name\n"
			. $this->call("%copy.$name(ptr %$d, ptr %$name, ptr %$from)")
			. "  %dp.$name = getelementptr %g.desc, ptr %$d, i32 0, i32 3\n  %drop.$name = load ptr, ptr %dp.$name\n";
		$this->activate($name, $d);
		return $text;
	}

	/** STATIC METHODS */
	/** Use the slot-specific load for streams and the binder load for ordinary lexical bodies. */
	public static function drop(lowered_cleanup_local $local, bool $slot = true): string
	{
		$d = $local->destructor->descriptor;
		$fn = $slot ? "drop.$local->name" : ($d === 'd0' ? 'drop' : 'key.drop');
		return "  call void %$fn(ptr %$d, ptr %$local->name) nounwind\n";
	}
}

/** Private address convention. Only completed arguments are live at each invoke. */
final class Llvm_Generics
{
	/** @param lowered_cleanup_local[] $actions */
	public static function checked(Llvm_Control $flow, array $actions, string $to, string $from): string
	{
		$id = $flow->name('checked');
		$error = $flow->call('void @scpp_generic_integer_error(i32 0)', '', $actions);
		return "  %$id.v = load i64, ptr %$from\n"
			. "  %$id.lp = getelementptr { %g.desc, i64, i64 }, ptr %d0, i32 0, i32 1\n  %$id.lo = load i64, ptr %$id.lp\n"
			. "  %$id.hp = getelementptr { %g.desc, i64, i64 }, ptr %d0, i32 0, i32 2\n  %$id.hi = load i64, ptr %$id.hp\n"
			. "  %$id.a = icmp slt i64 %$id.v, %$id.lo\n  %$id.b = icmp sgt i64 %$id.v, %$id.hi\n"
			. "  %$id.bad = or i1 %$id.a, %$id.b\n  br i1 %$id.bad, label %$id.fail, label %$id.ok\n"
			. "$id.fail:\n{$error}  unreachable\n$id.ok:\n"
			. self::integer_access($flow, $to, $from, true, "%$id.v");
	}

	/** One physical-width switch for signed reads and checked deliveries. */
	public static function integer_access(Llvm_Control $flow, string $to, string $from, bool $write, string $word = ''): string
	{
		$id = $flow->name('physical');
		$text = "  %$id.width = load i64, ptr %d0\n";
		if (!$write) $text .= "  %$id.ptr = getelementptr { %g.desc, i64 }, ptr %d0, i32 0, i32 1\n"
			. "  %$id.low = load i64, ptr %$id.ptr\n  %$id.signed = icmp slt i64 %$id.low, 0\n";
		$text .= "  switch i64 %$id.width, label %$id.64 [i64 4, label %$id.32 i64 2, label %$id.16 i64 1, label %$id.8]\n";
		foreach ([64, 32, 16, 8] as $bits) {
			$label = "$id.$bits";
			$text .= "$label:\n";
			if ($write) {
				if ($bits !== 64) $text .= "  %$label.v = trunc i64 $word to i$bits\n";
				$value = $bits === 64 ? $word : "%$label.v";
				$text .= "  store i$bits $value, ptr %$to, align 1\n";
			} else {
				$text .= "  %$label.v = load i$bits, ptr %$from, align 1\n";
				if ($bits !== 64) $text .= "  %$label.s = sext i$bits %$label.v to i64\n  %$label.u = zext i$bits %$label.v to i64\n"
					. "  %$label.w = select i1 %$id.signed, i64 %$label.s, i64 %$label.u\n";
				$value = $bits === 64 ? "%$label.v" : "%$label.w";
				$text .= "  store i64 $value, ptr %$to\n";
			}
			$text .= "  br label %$id.done\n";
		}
		return $text . "$id.done:\n";
	}

	/** Constant operations can call native leaves directly when the caller can see the algorithm. */
	public static function table(table_provider $provider, bool $visible): string
	{
		$name = "scpp_table_$provider->kind";
		$text = "declare ptr @$name(i64, ptr, i64, ptr, ptr, ptr)\n";
		$paths = $cases = '';
		if ($visible && !in_array($provider->kind, ['hash_vector', 'hash_owner'], true)) {
			$text .= "declare void @{$name}_read(ptr, ptr, ptr)\ndeclare i64 @{$name}_limit(ptr)\ndeclare i64 @{$name}_snapshot(ptr, ptr, i64, ptr)\n";
			foreach (['read', 'limit', 'snapshot'] as $op) $cases .= ' i64 ' . array_search($op, table_provider::OPS, true) . ", label %$op";
			$paths = "  switch i64 %op, label %fallback [$cases]\n"
				. "read:\n  call void @{$name}_read(ptr %t, ptr %key, ptr %out)\n  ret ptr null\n"
				. "limit:\n  %n = call i64 @{$name}_limit(ptr %t)\n  store i64 %n, ptr %out\n  ret ptr null\n"
				. "snapshot:\n  %hit = call i64 @{$name}_snapshot(ptr %t, ptr %key, i64 %index, ptr %out)\n  store i64 %hit, ptr %input\n  ret ptr null\nfallback:\n";
		}
		return $text . "define internal ptr @g_policy_$provider->kind(i64 %op, ptr %t, i64 %index, ptr %key, ptr %input, ptr %out) alwaysinline {\n"
			. $paths . "  %p = tail call ptr @$name(i64 %op, ptr %t, i64 %index, ptr %key, ptr %input, ptr %out)\n  ret ptr %p\n}\n";
	}

	/** Adapt existing native lifetime entry points to context-aware callbacks. */
	public static function collection(generic_collection_layout $layout): string
	{
		$kind = $layout->value;
		$symbol = $layout->symbol();
		$args = array_map(static fn(string $child): string => "ptr @g_$child", $layout->children());
		return "@g.args.$kind = private constant [" . count($args) . " x ptr] [" . implode(', ', $args) . "]\n"
			. "@g_$kind = private constant %g.desc { i64 {$layout->stride()}, i64 8, ptr @g.copy.$kind, ptr @g.drop.$kind, ptr @g.args.$kind }\n"
			. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n  call void @scpp_{$symbol}_copy(ptr %dst, ptr %src)\n  ret void\n}\n"
			. "define internal void @g.drop.$kind(ptr %d, ptr %value) nounwind {\n  call void @scpp_{$symbol}_drop(ptr %value)\n  ret void\n}\n";
	}

	/** Emit a constant and its context-aware lifetime operations once per physical representation. */
	public static function descriptor(string $kind, lowered_slot_layout|true $projection): string
	{
		if ($projection instanceof lowered_word_read) {
			$bits = $projection->bits;
			$size = $projection->stride;
			$extend = $projection->signed ? 'sext' : 'zext';
			return "@g_$kind = private constant %g.desc { i64 $size, i64 $size, ptr @g.copy.$kind, ptr @g.drop.word, ptr null }\n"
				. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n  %v = load i$bits, ptr %src, align 1\n"
				. "  %word = $extend i$bits %v to i64\n  store i64 %word, ptr %dst\n  ret void\n}\n";
		}
		if ($projection instanceof lowered_slot_layout) {
			$layout = "i64 $projection->stride, i64 $projection->alignment";
			if (!$projection->copy_bytes) return "@g_$kind = private constant { i64, i64 } { $layout }\n";
			$bits = $projection->stride * 8;
			return "@g_$kind = private constant %g.desc { $layout, ptr @g.copy.$kind, ptr @g.drop.$kind, ptr null }\n"
				. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n  %v = load i$bits, ptr %src, align 1\n"
				. "  store i$bits %v, ptr %dst, align 1\n  ret void\n}\n"
				. "define internal void @g.drop.$kind(ptr %d, ptr %value) nounwind {\n  ret void\n}\n";
		}
		if ($kind !== 'word' && $kind !== 'string') {
			[$low, $high] = Lowered_Declarations::integer_bounds($kind);
			return "@g_$kind = private constant { %g.desc, i64, i64 } { %g.desc { i64 8, i64 8, ptr @g.copy.word, ptr @g.drop.word, ptr null }, i64 $low, i64 $high }\n";
		}
		$word = $kind === 'word';
		$size = $word ? 8 : lowered_slot_layout::TEXT_STRIDE;
		$copy = $word ? "  %v = load i64, ptr %src, align 1\n  store i64 %v, ptr %dst, align 1\n"
			: "  call void @scpp_string_copy(ptr %dst, ptr %src)\n";
		$drop = $word ? '' : "  call void @scpp_string_drop(ptr %value)\n";
		return "@g_$kind = private constant %g.desc { i64 $size, i64 8, ptr @g.copy.$kind, ptr @g.drop.$kind, ptr null }\n"
			. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n{$copy}  ret void\n}\n"
			. "define internal void @g.drop.$kind(ptr %d, ptr %value) nounwind {\n{$drop}  ret void\n}\n";
	}

	/** Shared word operations with cold exceptional exits and explicit same-width restoration.
	 * @param list<generic_place_use|lowered_vector_operation|array{string,int,int,?int}> $operations
	 */
	private static function stream(array $operations, shared_generic_plan $plan, Llvm_Generic_Lifetime $life): string
	{
		$text = '';
		foreach ($operations as $step) {
			if ($step instanceof generic_place_use && $step->op === generic_place_op::acquire)
				$text .= "  %$step->target = alloca [" . shared_generic_plan::SLOT_BYTES . " x i8], align 8\n";
		}
		foreach ($plan->ranges as $i) {
			foreach ([1 => 'low', 2 => 'high'] as $index => $key) {
				$text .= "  %$key$i.ptr = getelementptr { %g.desc, i64, i64 }, ptr %d$i, i32 0, i32 $index\n"
					. "  %$key$i = load i64, ptr %$key$i.ptr\n";
			}
			$text .= "  %mask$i = sub i64 %high$i, %low$i\n";
		}
		// One fixed entry-block scratch slot. Each read becomes SSA before another use.
		if (array_any($operations, static fn($s): bool => $s instanceof lowered_vector_operation
			? $s->word_index !== null || $s->word_fill !== null : is_array($s) && $s[0] === 'unpack')) $text .= "  %scratch = alloca i64, align 8\n";
		if ($layout = $plan->slot_layout()) {
			if (!$plan->locals && $layout !== 'q0') {
				$text .= "  %known = icmp ne ptr %$layout, null\n  %receiver.layout = load ptr, ptr %p0\n  %layout = select i1 %known, ptr %$layout, ptr %receiver.layout\n";
				$layout = 'layout';
			}
			$text .= "  %element.width = load i64, ptr %$layout\n";
		}
		$words = [];
		foreach ($operations as $n => $step) {
			$words[$n] = "%v$n";
			if ($step instanceof generic_place_use) {
				$text .= self::place($step, $plan, $n, $life);
				continue;
			}
			if ($step instanceof lowered_vector_operation) {
				$id = $n ? "s$n." : '';
				$index = $step->word_index === null ? null : $words[$step->word_index];
				$fill = $step->word_fill === null ? null : $words[$step->word_fill];
				$text .= self::vector($step, $id, $index, $fill, "%v$n", $life);
				continue;
			}
			[$op, $a, $b, $range] = $step;
			if ($op === 'result') return $text . "  store i64 $words[$a], ptr %out\n";
			if ($op === 'unpack') {
				$text .= "  %qp$n = getelementptr %g.desc, ptr %q0, i32 0, i32 2\n"
					. "  %qc$n = load ptr, ptr %qp$n\n  call void %qc$n(ptr %q0, ptr %scratch, ptr %p$a)\n  %v$n = load i64, ptr %scratch\n";
				continue;
			}
			if ($op === 'input') {
				$text .= "  %v$n = load i64, ptr %p$a, align 1\n";
				continue;
			}
			if ($op === 'literal') {
				$words[$n] = (string)$a;
				continue;
			}
			$left = $words[$a];
			$right = $words[$b];
			if ($op === 'check' || $op === 'divide' || $op === 'remainder') {
				if ($op === 'check') {
					$text .= "  %offset$n = sub i64 $left, %low$range\n  %bad$n = icmp ugt i64 %offset$n, %mask$range\n";
				} else $text .= "  %bad$n = icmp eq i64 $right, 0\n";
				$error = match ($op) {
					'check' => 0, 'divide' => 1, 'remainder' => 2,
				};
				$text .= "  br i1 %bad$n, label %error$n, label %ok$n\nerror$n:\n"
					. "  call void @scpp_generic_integer_error(i32 $error)\n  unreachable\nok$n:\n";
				if ($op === 'check') {
					$words[$n] = $left;
					continue;
				}
			}
			$code = match ($op) {
				'add' => 'add', 'subtract' => 'sub', 'multiply' => 'mul', 'divide' => 'sdiv', 'remainder' => 'srem',
			};
			$dst = $range === null ? "%v$n" : "%raw$n";
			$text .= "  $dst = $code i64 $left, $right\n";
			if ($range !== null) {
				$text .= "  %delta$n = sub i64 $dst, %low$range\n  %bits$n = and i64 %delta$n, %mask$range\n"
					. "  %v$n = add i64 %bits$n, %low$range\n";
			}
		}
		return $text;
	}

	/** Checked source addresses are consumed before another mutation can invalidate them. */
	private static function place(generic_place_use $step, shared_generic_plan $plan, int $n, Llvm_Generic_Lifetime $life): string
	{
		$to = $step->target;
		$from = $step->source;
		$d = $plan->vector ? 'a0' : 'd0';
		$id = "l$n.";
		if ($step->op === generic_place_op::acquire) return $life->acquire($d, $to, $from);
		if ($step->op === generic_place_op::deliver) {
			if ($plan->vector) $d = 'q0';
			return "  %deliver = getelementptr %g.desc, ptr %$d, i32 0, i32 2\n  %send = load ptr, ptr %deliver\n"
				. $life->call("%send(ptr %$d, ptr %out, ptr %$from)");
		}
		if ($step->op === generic_place_op::replace)
			return self::replace($id, $to, $from, 'r0', $life);
		$predicate = Scalar_Function_Lowering::predicate($step->condition);
		return Scalar_Llvm::vector_header('%p0', "{$id}n", false)
			. "  %exit$n = icmp $predicate i64 %{$id}n, $step->literal\n  br i1 %exit$n, label %early$n, label %next$n\nearly$n:\n"
			. $life->release() . "  ret void\nnext$n:\n";
	}

	/** Live assignment can throw before commit. Plain writes tolerate overlap. */
	private static function replace(string $id, string $to, string $from, string $d, Llvm_Generic_Lifetime $life): string
	{
		return "  %{$id}plain = icmp eq ptr %$d, null\n  br i1 %{$id}plain, label %{$id}bytes, label %{$id}managed\n{$id}managed:\n"
			. "  %{$id}assign = load ptr, ptr %$d\n" . $life->call("%{$id}assign(ptr %$to, ptr %$from)")
			. "  br label %{$id}done\n{$id}bytes:\n  call void @llvm.memmove.p0.p0.i64(ptr %$to, ptr %$from, i64 %element.width, i1 false)\n"
			. "  br label %{$id}done\n{$id}done:\n";
	}

	/** Use the native 24-byte header. Form an element address only on a successful bounds or capacity edge. */
	private static function vector(lowered_vector_operation $step, string $id, ?string $word_index, ?string $word_fill, string $result, Llvm_Generic_Lifetime $life): string
	{
		$op = $step->op;
		$d = $step->descriptor;
		$fill = $step->fill;
		if ($op === generic_vector_op::clear) return "  call void @scpp_seq_clear(ptr %p0)\n";
		if ($op === generic_vector_op::reserve || $op === generic_vector_op::resize) {
			$text = $step->literal === null ? "  %{$id}count = load i64, ptr %$step->index\n" : '';
			$count = $step->literal ?? "%{$id}count";
			// Retain the width argument for compatibility with existing support archives.
			$text .= Scalar_Llvm::vector_width('%p0', "{$id}width");
			return $text . ($op === generic_vector_op::reserve ? $life->call("@scpp_seq_reserve(ptr %p0, i64 $count, i64 %{$id}width)")
				: $life->call("@scpp_seq_resize(ptr %p0, i64 $count, ptr %$fill, i64 %{$id}width)"));
		}
		if ($op === generic_vector_op::remove) {
			$text = $step->literal === null ? "  %{$id}index = load i64, ptr %$step->index\n" : '';
			$index = $step->literal ?? "%{$id}index";
			return $text . "  %{$id}removed = call i64 @scpp_seq_remove(ptr %p0, i64 $index)\n  store i64 %{$id}removed, ptr %out\n";
		}
		$text = $step->empty_append ? "  %{$id}n.ptr = getelementptr i8, ptr %p0, i64 16\n"
			: Scalar_Llvm::vector_header('%p0', "{$id}n", false);
		$size = $step->empty_append ? '0' : "%{$id}n.raw";
		if ($word_fill !== null) {
			$width = 'element.width';
			if ($op === generic_vector_op::append) {
				$width = "{$id}size";
				$text .= "  %$width = load i64, ptr %a0\n";
			}
			// A target-endian constant after optimization, including for cross compilation.
			$text .= "  store i64 1, ptr %scratch\n  %{$id}first = load i8, ptr %scratch\n"
				. "  %{$id}big = icmp eq i8 %{$id}first, 0\n  %{$id}skip = sub i64 8, %$width\n"
				. "  %{$id}start = select i1 %{$id}big, i64 %{$id}skip, i64 0\n  store i64 $word_fill, ptr %scratch\n"
				. "  %{$id}packed = getelementptr i8, ptr %scratch, i64 %{$id}start\n";
			$fill = "{$id}packed";
		}
		if ($op === generic_vector_op::count) return $text . "  store i64 %{$id}n, ptr %out\n";
		if ($op === generic_vector_op::empty)
			return $text . "  %{$id}empty = icmp eq i32 %{$id}n.raw, 0\n  %{$id}flag = zext i1 %{$id}empty to i64\n  store i64 %{$id}flag, ptr %out\n";
		if ($op === generic_vector_op::capacity || $op === generic_vector_op::append) {
			if ($op === generic_vector_op::capacity) return Scalar_Llvm::vector_header('%p0', "{$id}limit", true) . "  store i64 %{$id}limit, ptr %out\n";
			$text .= Scalar_Llvm::vector_header('%p0', "{$id}limit", true);
			$text .= "  %{$id}full = icmp eq i32 %{$id}limit.raw, $size\n  %{$id}retained = icmp eq ptr %$d, null\n  %{$id}slow = or i1 %{$id}full, %{$id}retained\n  br i1 %{$id}slow, label %{$id}grow, label %{$id}slot\n{$id}grow:\n"
				. $life->call("@scpp_seq_append_snapshot(ptr %p0, ptr %$fill)") . "  br label %{$id}done\n";
			$index = $step->empty_append ? '0' : "%{$id}n";
		} else {
			$index = $word_index ?? $step->literal ?? "%{$id}index";
			if ($step->literal === null && $word_index === null) $text .= "  %{$id}index = load i64, ptr %$step->index\n";
			$text .= "  %{$id}ok = icmp ult i64 $index, %{$id}n\n";
			if ($op === generic_vector_op::has) return $text . "  %{$id}flag = zext i1 %{$id}ok to i64\n  store i64 %{$id}flag, ptr %out\n";
			$text .= "  br i1 %{$id}ok, label %{$id}slot, label %{$id}fail\n{$id}fail:\n" . $life->call('@scpp_byte_bounds_failure()') . "  unreachable\n";
		}
		$text .= "{$id}slot:\n  %{$id}data_addr = getelementptr i8, ptr %p0, i64 8\n  %{$id}data = load ptr, ptr %{$id}data_addr\n";
		if ($op === generic_vector_op::slot || $op === generic_vector_op::replace) {
			$item = $op === generic_vector_op::slot ? $fill : "{$id}item";
			$text .= "  %{$id}offset = mul i64 $index, %element.width\n  %$item = getelementptr i8, ptr %{$id}data, i64 %{$id}offset\n";
			return $op === generic_vector_op::slot ? $text : $text . self::replace($id, $item, $fill, $d, $life);
		}
		$text .= "  %{$id}stride = load i64, ptr %$d\n  %{$id}offset = mul i64 $index, %{$id}stride\n  %{$id}item = getelementptr i8, ptr %{$id}data, i64 %{$id}offset\n"
			. "  %{$id}cp = getelementptr %g.desc, ptr %$d, i32 0, i32 2\n  %{$id}copy = load ptr, ptr %{$id}cp\n";
		if ($op === generic_vector_op::read && $word_index !== null)
			return $text . "  call void %{$id}copy(ptr %$d, ptr %scratch, ptr %{$id}item)\n  $result = load i64, ptr %scratch\n";
		if ($op === generic_vector_op::read) return $text . $life->call("%{$id}copy(ptr %$d, ptr %out, ptr %{$id}item)");
		return $text . $life->call("%{$id}copy(ptr %$d, ptr %{$id}item, ptr %$fill)") . "  %{$id}next = add i32 $size, 1\n  store i32 %{$id}next, ptr %{$id}n.ptr\n  br label %{$id}done\n{$id}done:\n";
	}

	/** Acquire independent inputs in call order and unwind live copies in reverse order.
	 * @param list<generic_place_use|lowered_vector_operation|array{string,int,int,?int}> $operations
	 */
	public static function algorithm(shared_generic_plan $plan, array $operations, bool $foreign, bool $force): string
	{
		$params = [];
		foreach ($plan->projections() as $name => $_) $params[] = "ptr %$name";
		foreach ($plan->inputs as $i => $_) $params[] = "ptr %p$i";
		$params[] = 'ptr %out';
		$text = ($foreign ? 'define available_externally' : 'define') . ' void @scpp_g_' . Lowered_Declarations::symbol($plan->name) . '(' . implode(', ', $params) . ')'
			. ($force ? ' alwaysinline' : '') . (($plan->copies || $plan->locals) ? ' personality ptr @__gxx_personality_v0' : '') . " {\n";
		$life = new Llvm_Generic_Lifetime();
		foreach ($plan->copies as $j => $i) {
			$text .= "  %size$j = load i64, ptr %d$i\n"
				. "  %alignp$j = getelementptr %g.desc, ptr %d$i, i32 0, i32 1\n  %align$j = load i64, ptr %alignp$j\n"
				. "  %mask$j = sub i64 %align$j, 1\n  %len$j = add i64 %size$j, %mask$j\n"
				. "  %raw$j = alloca i8, i64 %len$j\n  %base$j = ptrtoint ptr %raw$j to i64\n"
				. "  %high$j = add i64 %base$j, %mask$j\n  %neg$j = sub i64 0, %align$j\n"
				. "  %addr$j = and i64 %high$j, %neg$j\n  %a$j = inttoptr i64 %addr$j to ptr\n"
				. $life->acquire("d$i", "a$j", "p{$plan->arguments[$j]}");
		}
		if ($plan->callee !== null) {
			$args = array_map(static fn(int $i): string => "ptr %d$i", $plan->forward);
			foreach ($plan->arguments as $j => $i) $args[] = isset($plan->copies[$j]) ? "ptr %a$j" : "ptr %p$i";
			$call = '@scpp_g_' . Lowered_Declarations::symbol($plan->callee) . '(' . implode(', ', [...$args, 'ptr %out']) . ')';
			$text .= $life->call($call);
		} elseif ($operations) {
			$text .= self::stream($operations, $plan, $life);
		} elseif ($plan->source !== null) {
			$text .= "  %cp = getelementptr %g.desc, ptr %d{$plan->result}, i32 0, i32 2\n  %copy = load ptr, ptr %cp\n"
				. "  call void %copy(ptr %d{$plan->result}, ptr %out, ptr %p{$plan->source})\n";
		} else $text .= "  store i64 {$plan->literal}, ptr %out\n";
		return $text . $life->finish();
	}
}
