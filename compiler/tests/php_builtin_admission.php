<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group};

$compile = static function (string $body): string {
	$program = (new Source_Frontend())->prepare(new source_file('builtins', $body, flavor::php), new entry_target(31));
	return Lowered_Cpp_Program::standalone($program);
};
$source = <<<'SCPP'
class LengthCheck { public function measure(string $s):int { return strlen($s); } }
function length(string $s): int { return strlen($s); }
function first(mixed &$s): string { echo "F"; $s = "changed"; return "Y"; }
function fail_early(?string $s, mixed &$peer, int &$n): void { str_replace($s, first($peer), "X", $n); }
function fail_box(mixed $s, int &$n): void { str_replace("x", $s, "x", $n); }
function late(?string &$slot): string { echo "L"; $slot = "z"; return "!"; }
$boxed mixed = "a\0b";
$s result<string> = "é";
echo strlen($boxed), strlen((string)$s), length("");
$key ?string = "x";
$n int = 99;
echo str_replace($key, late($key), "xx", $n), $n;
$replace dynamic = "+";
$subject result_or_false<string> = "zz";
echo str_replace($key, $replace, (string)$subject);
$flag mixed = false;
echo (int)is_bool($flag);
$check=new LengthCheck();
$text mixed = " ab ";
echo length($text), $check->measure($text), trim($text);
$v vector<int> = [1,2];
$index result<int> = 1;
$v->remove((int)$index);
echo count($v);
return 8;
SCPP;
$cpp = $compile($source);
$cpp = "int check_builtins();\n" . str_replace('::scpp_scalar::entry,', '::check_builtins,', $cpp) . <<<'CPP'

#include <stdexcept>
#include <string_view>
int check_builtins() {
    scpp::int64 n{77};
    auto peer = scpp::mixed::from_integer(n);
    scpp::nullable_string empty{};
    try { scpp_scalar::fn_fail_early(empty, peer, n); return 81; }
    catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "carrier_no_value") return 82; }
    try { scpp_scalar::fn_fail_box(peer, n); return 83; }
    catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "boxed_scalar_kind") return 84; }
    if (n != 77) return 85;
    return scpp_scalar::entry();
}
CPP;
foreach ([
	'strlen(7)' => 'strlen argument 1 (string) requires string, received int64. Use an explicit (string) cast',
	'str_replace("x", 7, "x")' => 'str_replace argument 2 (replace) requires string, received int64',
	'$n ?int = 0; str_ireplace("x","y","x",$n)' => 'str_ireplace argument 4 (count) requires writable int64 storage, received nullable<int64>',
	'str_ireplace("x","y","x",1)' => 'str_ireplace argument 4 (count)',
	'$n ?int = 0; str_replace("x","y","x",$n)' => 'str_replace argument 4 (count) requires writable int64 storage, received nullable<int64>',
	'str_replace("x","y","x",1)' => 'str_replace argument 4 (count)',
	'$v result<bool> = false; is_bool($v)' => 'requires a type with a PHP kind; received result<bool_t>',
] as $expression => $expected) {
	try {
		$compile($expression . '; return 8;');
	} catch (diagnostic|diagnostic_group $e) {
		if (!str_contains($e->getMessage(), $expected)) throw $e;
		continue;
	}
	throw new RuntimeException('Unexpected builtin admission: ' . $expression);
}
file_put_contents($argv[1], json_encode(['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex('320L!!2++144ab1')]], JSON_THROW_ON_ERROR));
