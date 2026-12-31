<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Share ordinary lexical cleanup edges across generic locals and forwarding copies. */
final class Llvm_Generic_Lifetime
{
	/** Release an acquired local through its binder. */
	public static function drop(Scalar_Llvm $unit, lowered_cleanup_local $local, string $id): string
	{
		$d = $local->destructor->descriptor;
		if ($local->destructor->private_range) {
			$provider = $local->destructor->private_range;
			$layout = $local->activate_result ? "@g_buffer_$provider" : "%$provider";
			return "  call void @{$unit->declare_private_discard()}(ptr $layout, ptr %$local->name) nounwind\n";
		}
		if ($local->activate_result) {
			return "  %$id = load ptr, ptr getelementptr (%g.desc, ptr @g_$d, i32 0, i32 3)\n"
				. "  call void %$id(ptr @g_$d, ptr %$local->name) nounwind\n";
		}
		$fn = ($d === 'd0' ? 'drop' : "$d.drop");
		return "  call void %$fn(ptr %$d, ptr %$local->name) nounwind\n";
	}
}

/** Private address convention. Only completed arguments are live at each invoke. */
final class Llvm_Generics
{
	/** Read the payload only on the edge where both operands are present. */
	public static function equality(lowered_equality $layout): string
	{
		$text = '';
		$a = '%a';
		$b = '%b';
		if ($carrier = $layout->carrier) {
			$flag = "i$layout->presence_bits";
			$text = "  %pa = load $flag, ptr %a, align 1\n  %pb = load $flag, ptr %b, align 1\n"
				. "  %both = and $flag %pa, %pb\n  %live = icmp ne $flag %both, 0\n  br i1 %live, label %payload, label %absence\n"
				. "absence:\n  %equal = icmp eq $flag %pa, %pb\n  %state = zext i1 %equal to i64\n  ret i64 %state\n"
				. "payload:\n  %left = getelementptr %$carrier, ptr %a, i32 0, i32 1\n  %right = getelementptr %$carrier, ptr %b, i32 0, i32 1\n";
			$a = '%left';
			$b = '%right';
		}
		$type = $layout->floating ? 'double' : "i$layout->bits";
		$op = $layout->floating ? 'fcmp oeq' : 'icmp eq';
		return $text . "  %x = load $type, ptr $a, align 1\n  %y = load $type, ptr $b, align 1\n  %same = $op $type %x, %y\n";
	}

	/** Adapt a concrete callback ABI once per physical signature in the consumer. */
	public static function adapter(string $kind): string
	{
		$argument = match (explode('_', $kind)[0]) {
			'address' => '',
			'u8' => "  %byte = load i8, ptr %input\n  %word = zext i8 %byte to i64\n",
			'i64' => "  %word = load i64, ptr %input\n",
		};
		$operand = $argument === '' ? 'ptr %input' : 'i64 %word';
		$store = str_ends_with($kind, '_flag') ? "  %flag = trunc i64 %result to i8\n  store i8 %flag, ptr %out" : '  store i64 %result, ptr %out';
		return "define internal void @g_callback_$kind(ptr %target, ptr %input, ptr %out) {\n"
			. "{$argument}  %result = call i64 %target($operand)\n$store\n  ret void\n}\n";
	}

	/** Native move replacement requires a live empty vector. */
	public static function construct(generic_collection_layout $layout): string
	{
		return "define internal void @g_init_{$layout->value}(ptr %out, ptr %source) nounwind {\n"
			. "  call void @scpp_{$layout->symbol()}_init(ptr %out)\n  %empty = icmp eq ptr %source, null\n"
			. "  br i1 %empty, label %done, label %move\nmove:\n"
			. "  call void @scpp_{$layout->value}_move_replace(ptr %out, ptr %source)\n  br label %done\ndone:\n  ret void\n}\n";
	}

	/** @param lowered_cleanup_local[] $actions */
	public static function checked(Llvm_Control $flow, array $actions, string $to, string $from, string $descriptor, ?string $storage): string
	{
		$id = $flow->name('checked');
		return "  %$id.v = load i64, ptr %$from\n"
			. "  %$id.lp = getelementptr { %g.desc, i64, i64 }, ptr %$descriptor, i32 0, i32 1\n  %$id.lo = load i64, ptr %$id.lp\n"
			. "  %$id.hp = getelementptr { %g.desc, i64, i64 }, ptr %$descriptor, i32 0, i32 2\n  %$id.hi = load i64, ptr %$id.hp\n"
			. $flow->checked_integer("%$id.v", "%$id.lo", "%$id.hi", $actions)
			. self::integer_access($flow, $to, $from, $storage ?? $descriptor, true, "%$id.v");
	}

	/** One physical-width switch for signed reads and checked deliveries. */
	public static function integer_access(Llvm_Control $flow, string $to, string $from, string $descriptor, bool $write, string $word = ''): string
	{
		$id = $flow->name('physical');
		$text = "  %$id.width = load i64, ptr %$descriptor\n";
		if (!$write) $text .= "  %$id.ptr = getelementptr { %g.desc, i64 }, ptr %$descriptor, i32 0, i32 1\n"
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
		$policy = $provider->name();
		$name = "scpp_table_$policy";
		$text = "declare ptr @$name(i64, ptr, i64, ptr, ptr, ptr)\n";
		$paths = $cases = '';
		if ($visible && !$provider->application()) {
			$text .= "declare void @{$name}_read(ptr, ptr, ptr)\ndeclare i64 @{$name}_limit(ptr)\ndeclare i64 @{$name}_snapshot(ptr, ptr, i64, ptr)\n";
			foreach (['read', 'limit', 'snapshot'] as $op) $cases .= ' i64 ' . array_search($op, table_provider::OPS, true) . ", label %$op";
			$paths = "  switch i64 %op, label %fallback [$cases]\n"
				. "read:\n  call void @{$name}_read(ptr %t, ptr %key, ptr %out)\n  ret ptr null\n"
				. "limit:\n  %n = call i64 @{$name}_limit(ptr %t)\n  store i64 %n, ptr %out\n  ret ptr null\n"
				. "snapshot:\n  %hit = call i64 @{$name}_snapshot(ptr %t, ptr %key, i64 %index, ptr %out)\n  store i64 %hit, ptr %input\n  ret ptr null\nfallback:\n";
		}
		return $text . "define internal ptr @g_policy_$policy(i64 %op, ptr %t, i64 %index, ptr %key, ptr %input, ptr %out) alwaysinline {\n"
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
		if ($projection instanceof lowered_slot_layout) {
			$layout = "i64 $projection->stride, i64 $projection->alignment";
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
		$alignment = $word ? 8 : lowered_slot_layout::TEXT_ALIGNMENT;
		$copy = $word ? "  %v = load i64, ptr %src, align 1\n  store i64 %v, ptr %dst, align 1\n"
			: "  call void @scpp_string_copy(ptr %dst, ptr %src)\n";
		$drop = $word ? '' : '  call void @' . type_registry::STRING_PROVIDER['drop'] . "(ptr %value)\n";
		return "@g_$kind = private constant %g.desc { i64 $size, i64 $alignment, ptr @g.copy.$kind, ptr @g.drop.$kind, ptr null }\n"
			. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n{$copy}  ret void\n}\n"
			. "define internal void @g.drop.$kind(ptr %d, ptr %value) nounwind {\n{$drop}  ret void\n}\n";
	}
}
