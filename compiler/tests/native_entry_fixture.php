<?php

declare(strict_types=1);

/** Give a native fixture its own main while keeping the generated exception boundary callable. */
function rename_fixture_main(string $name, string $cpp): string
{
	return str_replace(
		['int main(int argc, char** argv)', 'int main()'],
		["int $name(int argc = 0, char** argv = nullptr)", "int $name()"],
		$cpp
	);
}

/** Call lowered scalar functions from a native observer using its original C++ value and reference types. */
function observed_scalar_fixture(\scpp\compiler\prepared_entry $entry, string $observer): string
{
	$bridges = [];
	$labels = [];
	foreach ($entry->file->functions() as $function) {
		$name = $function->short_name;
		$marker = "@$name@";
		if (!str_contains($observer, $marker)) continue;
		$signature = \scpp\compiler\Scalar_Lowering::signature($function);
		$parameters = $arguments = $locals = [];
		foreach ($function->parameters as $i => $parameter) {
			$type = $parameter->type_def();
			$native = $type->cpp_type();
			$mode = $parameter->mode;
			$arg = "arg$i";
			$parameters[] = $mode->qualify($native) . " $arg";
			$wire = $signature->parameter_types[$i] ?? 'i64';
			if ($wire !== 'i64' || $type === \scpp\compiler\type_int64::instance()) $arguments[] = $arg;
			elseif ($type === \scpp\compiler\type_float64::instance()) $arguments[] = "__builtin_bit_cast(int64_t, $arg)";
			elseif ($mode === \scpp\compiler\passing_mode::reference) {
				$locals[] = "    word_ref<$native> word$i" . '{' . $arg . '};';
				$arguments[] = "word$i.bits";
			} else {
				$locals[] = "    const int64_t word$i = $arg;";
				$arguments[] = "word$i";
			}
		}
		$result = $function->return_type_def();
		$native_result = $result->cpp_type();
		$call = '::scpp_scalar::fn_' . $signature->name . '(' . implode(', ', $arguments) . ')';
		if ($result === \scpp\compiler\type_float64::instance()) $call = "__builtin_bit_cast(double, $call)";
		$bridges[] = "$native_result $name(" . implode(', ', $parameters) . ") {\n"
			. implode('', array_map(static fn(string $line): string => "$line\n", $locals)) . "    return $call;\n}\n";
		$labels[$marker] = "::fixture_observer::$name";
	}
	$prefix = <<<'CPP'

#include <exception>
#include <limits>
namespace fixture_observer {
template<class T> struct word_ref {
    T& value;
    int64_t bits = value;
    ~word_ref() {
        if (bits < 0 || bits > std::numeric_limits<T>::max()) std::terminate();
        value = static_cast<T>(bits);
    }
};

CPP;
	return rename_fixture_main('tested_entry', \scpp\compiler\Lowered_Cpp_Program::standalone($entry))
		. $prefix . implode('', $bridges) . "}\n" . strtr($observer, $labels);
}
