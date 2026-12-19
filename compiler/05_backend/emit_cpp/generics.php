<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit a single address-based implementation plus typed ABI boundaries. */
final class Cpp_Generics
{
	/** Emit source-owned definitions and the declarations for forwarded calls. */
	public static function algorithms(structured_unit $unit): string
	{
		$text = '';
		$kinds = $unit->descriptors;
		if (isset($kinds['word'])) {
			$text .= "static constexpr scpp_generic::descriptor g_word{8, 8,\n"
				. "    [](auto*, void* dst, const void* src) { __builtin_memcpy(dst, src, 8); },\n"
				. "    [](auto*, void*) noexcept {}, nullptr};\n";
		}
		if (isset($kinds['string'])) {
			$text .= "static constexpr scpp_generic::descriptor g_string{sizeof(scpp::string), alignof(scpp::string),\n"
				. "    [](auto*, void* dst, const void* src) { ::new (dst) scpp::string(*static_cast<const scpp::string*>(src)); },\n"
				. "    [](auto*, void* p) noexcept { static_cast<scpp::string*>(p)->~string(); }, nullptr};\n";
		}
		foreach ($unit->algorithms as $plan) {
			if ($plan->callee === null) continue;
			$params = [...array_fill(0, count($plan->forward), 'const scpp_generic::descriptor*'),
				...array_fill(0, count($plan->arguments), 'const void*'), 'void*'];
			$text .= 'extern "C" void scpp_g_' . Lowered_Declarations::symbol($plan->callee) . '(' . implode(', ', $params) . ");\n";
		}
		foreach ($unit->algorithms as $plan) {
			$params = [];
			foreach ($plan->needs as $i) $params[] = "const scpp_generic::descriptor* d$i";
			foreach ($plan->inputs as $i => $_) $params[] = "[[maybe_unused]] const void* p$i";
			$params[] = 'void* out';
			$text .= 'extern "C" void scpp_g_' . Lowered_Declarations::symbol($plan->name) . '(' . implode(', ', $params) . ") {\n";
			foreach ($plan->copies as $j => $i) {
				$text .= "    void* a$j = scpp_generic::aligned(__builtin_alloca(d{$i}->stride + d{$i}->alignment - 1), d{$i}->alignment);\n"
					. "    d{$i}->copy(d$i, a$j, p{$plan->arguments[$j]});\n    scpp_generic::live guard$j{d$i, a$j};\n";
			}
			if ($plan->callee !== null) {
				$args = array_map(static fn(int $i): string => "d$i", $plan->forward);
				foreach ($plan->arguments as $j => $i) $args[] = isset($plan->copies[$j]) ? "a$j" : "p$i";
				$text .= '    scpp_g_' . Lowered_Declarations::symbol($plan->callee) . '(' . implode(', ', [...$args, 'out']) . ");\n";
			} elseif ($plan->source !== null) {
				$text .= "    d{$plan->result}->copy(d{$plan->result}, out, p{$plan->source});\n";
			} else $text .= "    ::new (out) int64_t({$plan->literal});\n";
			$text .= "}\n";
		}
		return $text;
	}

	/** Bind each required descriptor and adapt the existing typed calling convention. */
	public static function adapter(scalar_function $fn): string
	{
		$args = array_map(static fn(string $kind): string => "&g_$kind", $fn->descriptors);
		foreach ($fn->signature->inputs as $i => $_) $args[] = "&p$i";
		$type = $fn->signature->output === 'string' ? 'scpp::string' : 'int64_t';
		$call = 'scpp_g_' . Lowered_Declarations::symbol($fn->adapter->name) . '(' . implode(', ', [...$args, 'out']) . ');';
		$text = "    alignas($type) unsigned char out[sizeof($type)];\n    $call\n";
		if ($type === 'scpp::string') {
			return $text . "    scpp_generic::live guard{&g_string, out};\n    return static_cast<scpp::string&&>(*reinterpret_cast<scpp::string*>(out));\n";
		}
		return $text . "    int64_t word;\n    __builtin_memcpy(&word, out, 8);\n    return word;\n";
	}
}
