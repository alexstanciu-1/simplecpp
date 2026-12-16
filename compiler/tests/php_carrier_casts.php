<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group, type_registry, type_mixed, type_dynamic};

$prepare = static fn(string $source) => (new Source_Frontend())->prepare(
	new source_file('casts', $source, flavor::php), new entry_target(31));
$compile = static fn(string $source): string => Lowered_Cpp_Program::standalone($prepare($source));

$functions = <<<'SCPP'
function failed(): result<int> { return new Exception("failure"); }
function flag(bool $positive): result_or_bool<int> {
    if ($positive) return true_sentinel;
    return false_sentinel;
}
SCPP;
$checks = '';
$invalid_cases = ['function f(?string $v): bool { return (bool)$v; }'];
// Each factory produces one state locally. The native driver observes the cast failure.
$carriers = [
	'nullable<int>' => ['empty', '?int &$v', '', 'empty'],
	'result<int>' => ['error', '', '$v = failed();', ''],
	'result_or_false<int>' => ['miss', '', '$v result_or_false<int> = false_sentinel;', ''],
	'result_or_bool<int>' => ['sentinel', 'bool $positive', '$v = flag($positive);', 'false'],
];
if (type_registry::specialize('result', type_mixed::instance()) !== null) {
	$functions .= 'function boxed_value(bool $ok): result<mixed> { if (!$ok) return new Exception("failure"); $v mixed = false; return $v; }';
	$carriers['result<mixed>'] = ['boxed', 'bool $ok', '$v = boxed_value($ok);', 'false'];
	$invalid_cases[] = 'function f(): dynamic { $x mixed = false; $v result<mixed> = $x; return (dynamic)$v; }';
	$checks .= "    if (scpp_scalar::fn_boxed_bool(true)) return 83;\n";
}
if (type_registry::specialize('result', type_dynamic::instance()) !== null) {
	$functions .= 'function read_dynamic(): int { $x dynamic = 7; $v result<dynamic> = $x; return (int)$v; }';
	$checks .= "    if (scpp_scalar::fn_read_dynamic() != 7) return 84;\n";
}
if (type_registry::specialize('result_or_false', type_mixed::instance()) !== null) {
	$carriers['result_or_false<mixed>'] = ['regex_miss', '', '$v result_or_false<mixed> = false_sentinel;', ''];
}
foreach ($carriers as $carrier => [$name, $parameters, $setup, $argument]) {
	$targets = ['bool', 'int', 'float', 'string', 'mixed'];
	if (!str_contains($carrier, '<mixed>')) array_push($targets, 'byte', 'dynamic');
	foreach ($targets as $target) {
		$fn = $name . '_' . $target;
		$functions .= "function $fn($parameters): $target { $setup return ($target)\$v; }";
		if (in_array($name, ['miss', 'sentinel', 'regex_miss'], true) && !in_array($target, ['mixed', 'dynamic'], true)) {
			$zero = $target === 'string' ? 'scpp::string{"false"}' : '0';
			$one = match ($target) {
				'string' => 'scpp::string{"true"}',
				'float' => '__builtin_bit_cast(int64_t, 1.0)',
				default => '1',
			};
			$checks .= "    if (scpp_scalar::fn_{$fn}($argument) != $zero) return 85;\n";
			if ($name === 'sentinel') $checks .= "    if (scpp_scalar::fn_{$fn}(true) != $one) return 86;\n";
			continue;
		}
		if ($name === 'empty' && in_array($target, ['mixed', 'dynamic'], true)) {
			$checks .= "    if (scpp_scalar::fn_{$fn}($argument).kind() != scpp::boxed_kind::null) return 81;\n";
		} else $checks .= "    if (!throws_missing([&] { scpp_scalar::fn_{$fn}($argument); })) return 81;\n";
		if ($name === 'sentinel') $checks .= "    if (!throws_missing([&] { scpp_scalar::fn_{$fn}(true); })) return 82;\n";
	}
}
$cpp = $compile($functions . <<<'SCPP'
function once(): result<int> { echo "X"; return 7; }
echo (int)(bool)once();
$zero ?int = 0;
echo (int)(bool)$zero;
$boolean result<bool> = false;
echo (string)$boolean;
$string ?string = "a\0b";
$boxed = (mixed)$string;
echo (string)$boxed;
$d = (dynamic)$zero;
echo (int)$d;
$frac ?float = 9.75;
echo (int)(byte)$frac;
return 8;
SCPP);
$cpp = "int check_casts();\n" . str_replace('::scpp_scalar::entry,', '::check_casts,', $cpp) . <<<'CPP'

#include <stdexcept>
#include <string_view>
int check_casts() {
    scpp_scalar::ir_nullable_int64 empty{};
    auto throws_missing = [](auto op) {
        try { op(); }
        catch (const std::runtime_error& e) { return std::string_view{e.what()} == "carrier_no_value"; }
        return false;
    };
CPP;
$cpp .= "\n" . $checks . "    return scpp_scalar::entry();\n}\n";
foreach ($invalid_cases as $invalid) {
	try {
		$prepare($invalid . 'return 8;');
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), 'Unsupported')) throw $error;
		continue;
	}
	throw new RuntimeException('Unexpected carrier cast admission');
}
file_put_contents($argv[1], json_encode(['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex("X10falsea\0b09")]], JSON_THROW_ON_ERROR));
