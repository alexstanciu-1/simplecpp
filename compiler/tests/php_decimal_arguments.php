<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group};

function compile_decimal(string $source, flavor $syntax = flavor::php): string
{
	$entry = (new Source_Frontend())->prepare(new source_file('decimal', $source, $syntax), new entry_target(31));
	return Lowered_Cpp_Program::standalone($entry);
}

$bad = [
	'$i int = "12x";' => 'Invalid decimal integer text',
	'$i = (int)"9223372036854775808";' => 'outside int64 range',
	'$i = (int)"-9223372036854775809";' => 'outside int64 range',
	'$i = 0; $i = "123";' => 'conversion',
	'$i = (byte)"123";' => 'conversion',
	'$i = (bool)"false";' => 'conversion',
	'$i = (float)"1.25";' => 'conversion',
	'function target(int $n): void {} target("123");' => 'conversion',
	'function target(): int { return "123"; }' => 'conversion',
	'number_format("123");' => 'Unsupported first argument type',
	'number_format(true);' => 'Unsupported first argument type',
];
foreach ($bad as $source => $message) {
	try {
		compile_decimal($source . 'return 8;');
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), $message)) throw $error;
		continue;
	}
	throw new RuntimeException('Unexpected decimal admission: ' . $source);
}
foreach ([flavor::cpp, flavor::js] as $syntax) {
	try {
		compile_decimal('echo (int)"123"; return 8;', $syntax);
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), 'Unsupported explicit conversion from string to int64')) throw $error;
		continue;
	}
	throw new RuntimeException('Unexpected text cast admission in ' . $syntax->name);
}
$word = \scpp\compiler\type_int64::instance();
$optional = \scpp\compiler\type_nullable_int64::instance();
$plain = new \scpp\compiler\runtime_function('probe', [$word], $word, 'plain', '');
$nullable = new \scpp\compiler\runtime_function('probe', [$optional], $word, 'nullable', '');
$exact = new \scpp\compiler\runtime_function('probe', [$word], $word, 'exact', '', php_exact_inputs: 1);
foreach ([
	[[$word::class => $plain, $optional::class => $nullable], $optional],
	[[$word::class => $plain], $word],
	[[$word::class => $exact], $optional],
] as [$variants, $expected]) {
	$overloads = new \scpp\compiler\runtime_overloads([1 => $variants], project_selector: true);
	if ($overloads->selector_type($optional, $variants, flavor::php) !== $expected) {
		throw new RuntimeException('Nullable runtime overload lost its exact or checked-value priority');
	}
}

$folded = compile_decimal('const string INPUT = "+007"; $n int = "-9223372036854775808"; echo $n, (int)INPUT; return 8;');
if (str_contains($folded, 'parse_decimal_int64') || !str_contains($folded, 'INT64_C(7)')) throw new RuntimeException('Decimal literal was not folded');

$cpp = compile_decimal(<<<'SCPP'
function read_text(string $text, int &$count): string { $count++; return $text; }
function parse_text(string $text, int &$slot, int &$count): void { $slot = (int)read_text($text, $count); }
function declare_int(string $text): int { $n int = $text; return $n; }
function fmt_miss(result_or_false<int> $v): string { return number_format($v); }
function fmt(result<int> $v): string { return number_format($v); }
function fmt_mixed(mixed $v): string { return number_format($v, 0, ".", ""); }
function fmt_dynamic(dynamic $v): string { return number_format($v, 2); }
$n int = "1234"; echo $n; $n = (int)"654"; echo $n;
$r result<int> = 9007199254740993; echo fmt($r);
$m mixed = 9007199254740993; echo fmt_mixed($m);
$d dynamic = 1.25; echo fmt_dynamic($d); return 8;
SCPP);
$cpp = "#include <stdexcept>\n#include <string_view>\nint audit();\n" . str_replace('::scpp_scalar::entry,', '::audit,', $cpp) . <<<'CPP'

int audit() {
    scpp::int64 n{17}, count{}, expected{};
    for (auto text : {"", "+", "+-1", "--1", " 42", "42 ", "1.0", "1e3", "12items"}) {
        scpp::string input{text};
        try { scpp_scalar::fn_parse_text(input, n, count); return 90; }
        catch (const std::invalid_argument&) { if (n != 17 || count != ++expected) return 91; }
    }
    scpp::string overflow{"9223372036854775808"};
    try { scpp_scalar::fn_parse_text(overflow, n, count); return 92; }
    catch (const std::out_of_range&) { if (n != 17 || count != ++expected) return 93; }
    scpp::string signed_input{"+007"}, minimum{"-9223372036854775808"}, maximum{"9223372036854775807"};
    if (scpp_scalar::fn_declare_int(signed_input) != 7 ||
        scpp_scalar::fn_declare_int(minimum) != (-9223372036854775807LL - 1)) return 94;
    if (scpp_scalar::fn_declare_int(maximum) != 9223372036854775807LL) return 97;
    scpp::string embedded_zero{"42\0", 3};
    try { scpp_scalar::fn_parse_text(embedded_zero, n, count); return 98; }
    catch (const std::invalid_argument&) { if (n != 17 || count != ++expected) return 99; }
    try { scpp_scalar::fn_fmt_miss(scpp_scalar::ir_false_int64{0, 0}); return 100; }
    catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "carrier_no_value") return 101; }
    auto text_box = scpp::mixed::from_string(scpp::string{"123"});
    try { scpp_scalar::fn_fmt_mixed(text_box); return 95; }
    catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "boxed_scalar_kind") return 96; }
    return scpp_scalar::entry();
}
CPP;
file_put_contents($argv[1], json_encode(['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex('12346549,007,199,254,740,99390071992547409931.25')]], JSON_THROW_ON_ERROR));
