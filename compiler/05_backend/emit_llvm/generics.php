<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Private address convention. Only completed arguments are live at each invoke. */
final class Llvm_Generics
{
	/** Emit a constant and its context-aware lifetime operations once per physical representation. */
	public static function descriptor(string $kind): string
	{
		$word = $kind === 'word';
		$size = $word ? 8 : 24;
		$copy = $word ? "  %v = load i64, ptr %src, align 1\n  store i64 %v, ptr %dst, align 1\n"
			: "  call void @scpp_string_copy(ptr %dst, ptr %src)\n";
		$drop = $word ? '' : "  call void @scpp_string_drop(ptr %value)\n";
		return "@g_$kind = private constant %g.desc { i64 $size, i64 8, ptr @g.copy.$kind, ptr @g.drop.$kind, ptr null }\n"
			. "define internal void @g.copy.$kind(ptr %d, ptr %dst, ptr %src) {\n{$copy}  ret void\n}\n"
			. "define internal void @g.drop.$kind(ptr %d, ptr %value) nounwind {\n{$drop}  ret void\n}\n";
	}

	/** Bind each required descriptor and adapt the existing typed calling convention. */
	public static function adapter(scalar_function $fn): string
	{
		$args = array_map(static fn(string $kind): string => "ptr @g_$kind", $fn->descriptors);
		$text = '';
		foreach ($fn->signature->inputs as $i => $mode) {
			if ($mode === 'value' && ($fn->signature->parameter_types[$i] ?? null) !== 'string') {
				$text .= "  %a$i = alloca i64\n  store i64 %p$i, ptr %a$i\n";
				$args[] = "ptr %a$i";
			} else $args[] = "ptr %p$i";
		}
		$indirect = $fn->signature->indirect_result();
		if (!$indirect) $text .= "  %result = alloca i64\n";
		$text .= '  call void @scpp_g_' . Lowered_Declarations::symbol($fn->adapter->name)
			. '(' . implode(', ', [...$args, 'ptr %result']) . ")\n";
		return $text . ($indirect ? "  ret void\n" : "  %v = load i64, ptr %result\n  ret i64 %v\n");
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

	/** Acquire independent inputs in call order and unwind live copies in reverse order. */
	public static function algorithm(shared_generic_plan $plan): string
	{
		$params = [];
		foreach ($plan->needs as $i) $params[] = "ptr %d$i";
		foreach ($plan->inputs as $i => $_) $params[] = "ptr %p$i";
		$params[] = 'ptr %out';
		$text = 'define void @scpp_g_' . Lowered_Declarations::symbol($plan->name) . '(' . implode(', ', $params) . ')'
			. ($plan->copies ? ' personality ptr @__gxx_personality_v0' : '') . " {\n";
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
		} elseif ($plan->source !== null) {
			$text .= "  %cp = getelementptr %g.desc, ptr %d{$plan->result}, i32 0, i32 2\n  %copy = load ptr, ptr %cp\n"
				. "  call void %copy(ptr %d{$plan->result}, ptr %out, ptr %p{$plan->source})\n";
		} else $text .= "  store i64 {$plan->literal}, ptr %out\n";
		return $text . "  ret void\n$handlers}\n";
	}
}
