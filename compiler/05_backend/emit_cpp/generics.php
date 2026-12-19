<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit shared definitions and direct calls using the private address convention. */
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
		$imports = $unit->shared_imports;
		$visible = $unit->visibility?->plans ?? [];
		$bodies = $unit->algorithms + $visible;
		foreach ($bodies as $plan) {
			if ($plan->callee !== null) $imports[$plan->callee] = [count($plan->forward), count($plan->arguments)];
		}
		foreach ($imports as $name => [$descriptors, $inputs]) {
			$params = [...array_fill(0, $descriptors, 'const scpp_generic::descriptor*'), ...array_fill(0, $inputs, 'const void*'), 'void*'];
			$text .= 'extern "C" void scpp_g_' . Lowered_Declarations::symbol($name) . '(' . implode(', ', $params) . ");\n";
		}
		foreach ($bodies as $plan) {
			$params = [];
			foreach ($plan->needs as $i) $params[] = "const scpp_generic::descriptor* d$i";
			foreach ($plan->inputs as $i => $_) $params[] = "[[maybe_unused]] const void* p$i";
			$params[] = 'void* out';
			$foreign = !isset($unit->algorithms[$plan->name]);
			$force = isset($visible[$plan->name]) && $unit->visibility->force;
			$prefix = $foreign ? 'extern "C" { extern inline __attribute__((gnu_inline)) ' : 'extern "C" ';
			if ($force) $prefix .= '__attribute__((always_inline)) ';
			$text .= $prefix . 'void scpp_g_' . Lowered_Declarations::symbol($plan->name) . '(' . implode(', ', $params) . ") {\n";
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
			$text .= $foreign ? "} }\n" : "}\n";
		}
		return $text;
	}

	/** Write a word directly or acquire a string before committing it to the live C++ slot.
	 * @param list<string> $inputs
	 */
	public static function call(scalar_instruction $step, array $inputs): string
	{
		$args = array_map(static fn(string $kind): string => "&g_$kind", $step->callee->descriptors);
		foreach ($inputs as $input) $args[] = "&($input)";
		$text = $step->callee->string_result();
		$args[] = $text ? 'out' : "&$step->result";
		$call = 'scpp_g_' . Lowered_Declarations::symbol($step->callee->shared->name) . '(' . implode(', ', $args) . ');';
		if (!$text) return "    $call\n";
		return "    { alignas(scpp::string) unsigned char out[sizeof(scpp::string)];\n    $call\n"
			. "    scpp_generic::live guard{&g_string, out};\n    $step->result = static_cast<scpp::string&&>(*reinterpret_cast<scpp::string*>(out)); }\n";
	}
}
