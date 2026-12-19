<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Private address convention. Only completed arguments are live at each invoke. */
final class Llvm_Generics
{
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
	public static function descriptor(string $kind, lowered_word_read|true $projection): string
	{
		if ($projection instanceof lowered_word_read) {
			$bits = $projection->bits;
			$size = intdiv($bits, 8);
			$extend = $projection->signed ? 'sext' : 'zext';
			return "@g_$kind = private constant %g.desc { i64 $size, i64 $size, ptr @g.copy.$kind, ptr @g.drop.word, ptr null }\n"
				. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n  %v = load i$bits, ptr %src, align 1\n"
				. "  %word = $extend i$bits %v to i64\n  store i64 %word, ptr %dst\n  ret void\n}\n";
		}
		if ($kind !== 'word' && $kind !== 'string') {
			[$low, $high] = Lowered_Declarations::integer_bounds($kind);
			return "@g_$kind = private constant { %g.desc, i64, i64 } { %g.desc { i64 8, i64 8, ptr @g.copy.word, ptr @g.drop.word, ptr null }, i64 $low, i64 $high }\n";
		}
		$word = $kind === 'word';
		$size = $word ? 8 : 24;
		$copy = $word ? "  %v = load i64, ptr %src, align 1\n  store i64 %v, ptr %dst, align 1\n"
			: "  call void @scpp_string_copy(ptr %dst, ptr %src)\n";
		$drop = $word ? '' : "  call void @scpp_string_drop(ptr %value)\n";
		return "@g_$kind = private constant %g.desc { i64 $size, i64 8, ptr @g.copy.$kind, ptr @g.drop.$kind, ptr null }\n"
			. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n{$copy}  ret void\n}\n"
			. "define internal void @g.drop.$kind(ptr %d, ptr %value) nounwind {\n{$drop}  ret void\n}\n";
	}

	/** @param list<string> $live */
	private static function invoke(string $call, array $live, string &$handlers): string
	{
		if (!$live) return "  call void $call\n";
		$n = count($live);
		$handlers .= "fail$n:\n  %ex$n = landingpad {ptr, i32} cleanup\n" . implode('', array_reverse($live))
			. "  resume {ptr, i32} %ex$n\n";
		return "  invoke void $call to label %ok$n unwind label %fail$n\nok$n:\n";
	}

	/** Shared word operations with cold exceptional exits and explicit same-width restoration. */
	private static function integer(generic_integer_body $body): string
	{
		$text = '';
		foreach ($body->ranges as $i) {
			foreach ([1 => 'low', 2 => 'high'] as $index => $key) {
				$text .= "  %$key$i.ptr = getelementptr { %g.desc, i64, i64 }, ptr %d$i, i32 0, i32 $index\n"
					. "  %$key$i = load i64, ptr %$key$i.ptr\n";
			}
			$text .= "  %mask$i = sub i64 %high$i, %low$i\n";
		}
		$words = [];
		foreach ($body->steps as $n => [$op, $a, $b, $range]) {
			$words[] = "%v$n";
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
		return $text . "  store i64 " . end($words) . ", ptr %out\n";
	}

	/** Use the native 24-byte header. Form an element address only on a successful bounds or capacity edge. */
	private static function vector(shared_generic_plan $plan): string
	{
		$op = $plan->vector;
		if ($op === generic_vector_op::clear) return "  call void @scpp_seq_clear(ptr %p0)\n";
		if ($op === generic_vector_op::reserve || $op === generic_vector_op::resize) {
			$text = $plan->literal === null ? "  %count = load i64, ptr %p1\n" : '';
			$count = $plan->literal ?? '%count';
			$fill = $plan->literal === null ? '%p2' : '%p1';
			// Retain the width argument for compatibility with existing support archives.
			$text .= Scalar_Llvm::vector_width('%p0', 'width');
			return $text . ($op === generic_vector_op::reserve ? "  call void @scpp_seq_reserve(ptr %p0, i64 $count, i64 %width)\n"
				: "  call void @scpp_seq_resize(ptr %p0, i64 $count, ptr $fill, i64 %width)\n");
		}
		if ($op === generic_vector_op::remove) {
			$text = $plan->literal === null ? "  %index = load i64, ptr %p1\n" : '';
			$index = $plan->literal ?? '%index';
			return $text . "  %removed = call i64 @scpp_seq_remove(ptr %p0, i64 $index)\n  store i64 %removed, ptr %out\n";
		}
		$text = Scalar_Llvm::vector_header('%p0', 'n', false);
		if ($op === generic_vector_op::count) return $text . "  store i64 %n, ptr %out\n";
		if ($op === generic_vector_op::empty)
			return $text . "  %empty = icmp eq i32 %n.raw, 0\n  %flag = zext i1 %empty to i64\n  store i64 %flag, ptr %out\n";
		if ($op === generic_vector_op::capacity || $op === generic_vector_op::append) {
			if ($op === generic_vector_op::capacity) return Scalar_Llvm::vector_header('%p0', 'limit', true) . "  store i64 %limit, ptr %out\n";
			$text .= Scalar_Llvm::vector_header('%p0', 'limit', true);
			$text .= "  %full = icmp eq i32 %limit.raw, %n.raw\n  %retained = icmp eq ptr %d0, null\n  %slow = or i1 %full, %retained\n  br i1 %slow, label %grow, label %slot\ngrow:\n"
				. "  call void @scpp_seq_append_snapshot(ptr %p0, ptr %p1)\n  ret void\n";
			$index = '%n';
		} else {
			$index = $plan->literal ?? '%index';
			if ($plan->literal === null) $text .= "  %index = load i64, ptr %p1\n";
			$text .= "  %ok = icmp ult i64 $index, %n\n";
			if ($op === generic_vector_op::has) return $text . "  %flag = zext i1 %ok to i64\n  store i64 %flag, ptr %out\n";
			$text .= "  br i1 %ok, label %slot, label %fail\nfail:\n  call void @scpp_byte_bounds_failure()\n  unreachable\n";
		}
		$text .= "slot:\n  %data_addr = getelementptr i8, ptr %p0, i64 8\n  %data = load ptr, ptr %data_addr\n";
		if ($op === generic_vector_op::replace) {
			$fill = $plan->literal === null ? '%p2' : '%p1';
			return $text . Scalar_Llvm::vector_width('%p0', 'stride')
				. "  %offset = mul i64 $index, %stride\n  %item = getelementptr i8, ptr %data, i64 %offset\n"
				. "  %plain = icmp eq ptr %d0, null\n  br i1 %plain, label %bytes, label %managed\nmanaged:\n"
				. "  %assign = load ptr, ptr %d0\n  call void %assign(ptr %item, ptr $fill)\n  ret void\nbytes:\n"
				. "  call void @llvm.memmove.p0.p0.i64(ptr %item, ptr $fill, i64 %stride, i1 false)\n";
		}
		$text .= "  %stride = load i64, ptr %d0\n  %offset = mul i64 $index, %stride\n  %item = getelementptr i8, ptr %data, i64 %offset\n"
			. "  %cp = getelementptr %g.desc, ptr %d0, i32 0, i32 2\n  %copy = load ptr, ptr %cp\n";
		if ($op === generic_vector_op::read) return $text . "  call void %copy(ptr %d0, ptr %out, ptr %item)\n";
		return $text . "  call void %copy(ptr %d0, ptr %item, ptr %p1)\n  %next = add i32 %n.raw, 1\n  store i32 %next, ptr %n.ptr\n";
	}

	/** Acquire independent inputs in call order and unwind live copies in reverse order. */
	public static function algorithm(shared_generic_plan $plan, bool $foreign, bool $force): string
	{
		$params = [];
		foreach ($plan->needs as $i) $params[] = "ptr %d$i";
		foreach ($plan->inputs as $i => $_) $params[] = "ptr %p$i";
		$params[] = 'ptr %out';
		$text = ($foreign ? 'define available_externally' : 'define') . ' void @scpp_g_' . Lowered_Declarations::symbol($plan->name) . '(' . implode(', ', $params) . ')'
			. ($force ? ' alwaysinline' : '') . ($plan->copies ? ' personality ptr @__gxx_personality_v0' : '') . " {\n";
		$live = [];
		$handlers = '';
		foreach ($plan->copies as $j => $i) {
			$text .= "  %size$j = load i64, ptr %d$i\n"
				. "  %alignp$j = getelementptr %g.desc, ptr %d$i, i32 0, i32 1\n  %align$j = load i64, ptr %alignp$j\n"
				. "  %mask$j = sub i64 %align$j, 1\n  %len$j = add i64 %size$j, %mask$j\n"
				. "  %raw$j = alloca i8, i64 %len$j\n  %base$j = ptrtoint ptr %raw$j to i64\n"
				. "  %high$j = add i64 %base$j, %mask$j\n  %neg$j = sub i64 0, %align$j\n"
				. "  %addr$j = and i64 %high$j, %neg$j\n  %a$j = inttoptr i64 %addr$j to ptr\n"
				. "  %cp$j = getelementptr %g.desc, ptr %d$i, i32 0, i32 2\n  %copy$j = load ptr, ptr %cp$j\n"
				. self::invoke("%copy$j(ptr %d$i, ptr %a$j, ptr %p{$plan->arguments[$j]})", $live, $handlers)
				. "  %dp$j = getelementptr %g.desc, ptr %d$i, i32 0, i32 3\n  %drop$j = load ptr, ptr %dp$j\n";
			$live[] = "  call void %drop$j(ptr %d$i, ptr %a$j) nounwind\n";
		}
		if ($plan->callee !== null) {
			$args = array_map(static fn(int $i): string => "ptr %d$i", $plan->forward);
			foreach ($plan->arguments as $j => $i) $args[] = isset($plan->copies[$j]) ? "ptr %a$j" : "ptr %p$i";
			$call = '@scpp_g_' . Lowered_Declarations::symbol($plan->callee) . '(' . implode(', ', [...$args, 'ptr %out']) . ')';
			$text .= self::invoke($call, $live, $handlers) . implode('', array_reverse($live));
		} elseif ($plan->vector !== null) {
			$text .= self::vector($plan);
		} elseif ($plan->integer !== null) {
			$text .= self::integer($plan->integer);
		} elseif ($plan->source !== null) {
			$text .= "  %cp = getelementptr %g.desc, ptr %d{$plan->result}, i32 0, i32 2\n  %copy = load ptr, ptr %cp\n"
				. "  call void %copy(ptr %d{$plan->result}, ptr %out, ptr %p{$plan->source})\n";
		} else $text .= "  store i64 {$plan->literal}, ptr %out\n";
		return $text . "  ret void\n$handlers}\n";
	}
}
