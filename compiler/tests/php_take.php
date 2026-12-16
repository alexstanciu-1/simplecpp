<?php
declare(strict_types=1);

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group};

$compile = static function (string $source): string {
	$program = (new Source_Frontend())->prepare(new source_file('take', $source, flavor::php), new entry_target(31));
	return Lowered_Cpp_Program::standalone($program);
};
$source = <<<'SCPP'
class PortFailure extends Exception { public int $port = 0; public function __construct() { $this->port = $this->get_line(); } }
function validated(PortFailure $failure): result<int> { return $failure; }
function bad_port(): result<int> { return new Exception("port"); }
function rethrow_result(PortFailure $original): void {
    take($value, $error, $ok) = validated($original);
    if (!$ok) { throw $error; }
}
$original = new PortFailure();
try { rethrow_result($original); }
catch (PortFailure $caught) {
    if ($caught->port !== 8 || $original !== $caught || $caught->get_line() !== 8 || $caught->get_file() !== "take") { return 83; }
    $caught->port = 42;
}
if ($original->port !== 42) { return 84; }
$bad = bad_port();
($unusedPort,$problem,$valid) = $bad;
if ($valid || $problem->get_line() !== 3 || $problem->get_message() !== "port") { return 85; }
$factory = Exception::make("factory");
if ($factory->get_line() !== 18 || $factory->get_file() !== "take") { return 86; }
function text_result(Exception $failure): result<string> {
    if ($failure) { return $failure; }
    return "";
}
function number_result(Exception $failure): result<int> {
    if ($failure) { return $failure; }
    return 0;
}
function state_result(int $state): result_or_bool<int> {
    if ($state === 1) { return true_sentinel; }
    if ($state === 2) { return false_sentinel; }
    return 0;
}
function length_or_error(Exception $failure): result<int> {
    $input = text_result($failure);
    return (($text, $diagnostic) = $input) ? strlen($text) : $diagnostic;
}
function diagnostic_guard(Exception $failure): result<int> {
    $input = text_result($failure);
    ($text, $error) = $input;
    if ($error) { return $error; }
    return strlen($text);
}
function diagnostic_arm(Exception $failure): result<int> {
    $input = text_result($failure);
    ($text, $error, $ok) = $input;
    $ok = false;
    return !$error ? strlen($text) : $error;
}
function forward_unchecked(Exception $failure): result<int> {
    $input = text_result($failure);
    take($text, $diagnostic, $ok) = $input;
    return $diagnostic;
}
function hit(int &$calls): result_or_false<int> { $calls++; return 0; }
function guarded(string $text): int {
    $r = strpos($text, "a");
    ($value, $ok) = $r;
    if (!$ok) { return -1; }
    $ok = false;
    return $value;
}
function structured(Exception $failure): int {
    $r = number_result($failure);
    ($value, $error, $ok) = $r;
    if ($error) {
        if (!$error) { return -98; }
        return $error->get_line();
    }
    if (!$error) {
        if (!$ok) { return -99; }
        return $value;
    }
    return -97;
}
function sentinel(int $state): int {
    $r = state_result($state);
    $value int = 17;
    take($value, $ok) = $r;
    return $value;
}
function falsy(): int {
    $r result_or_false<bool> = false;
    take($value, $ok) = $r;
    if (!$ok) { return 2; }
    if ($value) { return 1; }
    return 0;
}
function counted_position(string $s, int &$calls): result_or_false<int> {
    $calls++;
    return strpos($s, "a");
}
function position(string $s, int &$calls, int &$hits): int {
    return (take($p) = counted_position($s, $calls)) ? bumped($p, $hits) : -1;
}
function bumped(int $p, int &$hits): int { $hits++; return $p; }
function kept(Exception $failure): string {
    $r = text_result($failure);
    $text = "fallback";
    return !(($text,$error)=$r) ? $text : $text;
}
function bool_state(int $state): int {
    $r = state_result($state);
    ($n,$ok)=$r;
    return $ok ? $n : -1;
}
function next_number(int &$calls, int $hits): result_or_false<int> {
    $calls++; if ($calls > $hits) {return false_sentinel;} return $calls - 1;
}
function fresh_loop(int &$calls, int $hits, bool $stop): int {
    $sum = 0;
    while (take($row) = next_number($calls, $hits)) {
        $sum += $row;
        if ($stop) { break; }
        if ($row === 0) { continue; }
        $sum += 10;
    }
    return $sum;
}
function next_text(int &$calls, int $hits): result<string> {
    $calls++;
    if ($calls > $hits) {return new Exception("end");}
    if ($calls === 1) {return "";}
    return "last";
}
function existing_loop(int &$calls, int $hits, bool $stop): string {
    $row = "seed";
    while (($row,$error,$ok) = next_text($calls,$hits)) {
        if ($stop) {break;}
    }
    if ($error) {return $error->get_message() . ":" . $row;}
    if ($ok) {return "hit:" . $row;}
    return "bad status";
}
echo falsy();
$calls int = 0;
$ok = take($first) = hit($calls);
if (!$ok) { return 90; }
echo $first, $calls;
$miss result_or_false<int> = false_sentinel;
echo guarded(""), guarded("a");
$again = hit($calls);
echo $calls;
$previous int = 81;
take($previous) = $miss;
echo $previous;
($fallback, $unused) = $miss;
$fallback = 6;
echo $fallback;
echo sentinel(1), sentinel(2), sentinel(0);
if (!(take($next) = hit($calls))) { return 90; }
echo $next;
return 8;
SCPP;
$cpp = $compile($source);
$cpp = "#include <stdexcept>\n#include <string_view>\nint verify_take();\n" . str_replace('::scpp_scalar::entry,', '::verify_take,', $cpp) . <<<'CPP'

int verify_take() {
    scpp::exception empty{};
    scpp::exception failed{scpp::string{"failure"}, scpp::int64{37}};
    if (scpp_scalar::fn_structured(empty) != 0) return 91;
    if (scpp_scalar::fn_structured(failed) != 37) return 92;
    if (scpp_scalar::fn_length_or_error(empty).value() != 0) return 93;
    if (scpp_scalar::fn_diagnostic_guard(empty).value() != 0 || scpp_scalar::fn_diagnostic_arm(empty).value() != 0) return 87;
    scpp::int64 calls = 0, hits = 0;
    if (scpp_scalar::fn_fresh_loop(calls, 0, false) != 0 || calls != 1) return 70;
    calls = 0;
    if (scpp_scalar::fn_fresh_loop(calls, 3, false) != 23 || calls != 4) return 71;
    calls = 0;
    if (scpp_scalar::fn_fresh_loop(calls, 3, true) != 0 || calls != 1) return 72;
    calls = 0;
    if (scpp_scalar::fn_existing_loop(calls, 0, false) != scpp::string{"end:seed"} || calls != 1) return 73;
    calls = 0;
    if (scpp_scalar::fn_existing_loop(calls, 3, false) != scpp::string{"end:last"} || calls != 4) return 74;
    calls = 0;
    if (scpp_scalar::fn_existing_loop(calls, 3, true) != scpp::string{"hit:"} || calls != 1) return 75;
    calls = 0;
    scpp::string found{"abc"}, missing{"zzz"};
    if (scpp_scalar::fn_position(found, calls, hits) != 0 ||
        scpp_scalar::fn_position(missing, calls, hits) != -1 || calls != 2 || hits != 1) return 97;
    if (scpp_scalar::fn_bool_state(1) != -1 ||
        scpp_scalar::fn_bool_state(2) != -1) return 98;
    for (const auto& message : {scpp::string{"failure"}, scpp::string{}}) {
        scpp::error_t error{message, scpp::int64{37}, scpp::string{"input.phs"}};
        const scpp::result_int64 expected{error};
        if (scpp_scalar::fn_diagnostic_guard(error).error().ptr != error.ptr ||
            scpp_scalar::fn_diagnostic_arm(error).error().ptr != error.ptr) return 88;
        if (scpp_scalar::fn_kept(error) != scpp::string{"fallback"}) return 99;
        if (!scpp_scalar::fn_length_or_error(error).same_error_identity(expected)) return 94;
    }
    try { (void)scpp_scalar::fn_forward_unchecked(empty); return 95; }
    catch (const std::invalid_argument& error) {
        if (std::string_view(error.what()) != "result_requires_real_error") return 96;
    }
    return scpp_scalar::entry();
}
CPP;
foreach (['int', '?int', 'result_or_false<int>', 'result_or_bool<int>'] as $destination) {
	try {
		$compile('function bad(): ' . $destination . ' { $r result<string> = ""; take($v,$e,$ok)=$r; return $e; } return 8;');
	} catch (diagnostic|diagnostic_group $e) {
		if (!str_contains($e->getMessage(), 'Exception')) throw $e;
		continue;
	}
	throw new RuntimeException('Unexpected diagnostic return to ' . $destination);
}
try {
	$compile('function ambiguous(): result<Exception> { return new Exception("bad"); } return 8;');
	throw new RuntimeException('Unexpected result<Exception> specialization');
} catch (diagnostic|diagnostic_group $e) {
	if (!str_contains($e->getMessage(), 'Unavailable runtime specialization')) throw $e;
}
foreach ([
	'($v,$e)=$r; $e=$other; if ($e) {return 0;}',
	'($v,$e)=$r; if ($flag) {$e=$other;} if ($e) {return 0;}',
	'($v,$e)=$r; $alias =& $e; $alias=$other; if ($e) {return 0;}',
	'$e=$other; $alias =& $e; ($v,$e)=$r; $alias=$other; if ($e) {return 0;}',
	'($v,$e)=$r; overwrite_error($e,$other); if ($e) {return 0;}',
	'($v,$e)=$r; ($w,$e)=$r; if ($e) {return 0;}',
	'($v,$e)=$r; if (!$e) {return 0;}',
] as $body) {
	try {
		$compile('function overwrite_error(Exception &$slot, Exception $other): void { $slot=$other; } '
			. 'function invalid(Exception $other, bool $flag): int { $r result<string> = ""; ' . $body . 'return strlen($v);} return 8;');
	} catch (diagnostic|diagnostic_group $e) {
		if (!str_contains($e->getMessage(), 'Check take success before using fresh output: v')) throw $e;
		continue;
	}
	throw new RuntimeException('Stale diagnostic guard admitted: ' . $body);
}
$prefix = 'function overwrite(bool &$ok): void { $ok = true; } $r result_or_false<int> = false_sentinel; ';
foreach ([
	'while (take($v)=$r) {break;} echo $v;',
	'while (($v,$ok)=$r) {continue;} echo $v;',
	'while (!(take($v)=$r)) {break;}',
	'while ((take($v)=$r) && true) {break;}',
	'do {break;} while (take($v)=$r);',
	'for (;take($v)=$r;) {break;}',
	'$n=(take($v)=$r) ? 1 : $v;',
	'$n=!(take($v)=$r) ? $v : 1;',
	'$n=(take($v)=$r) ? $v : 0; echo $v;',
	'$ok=true; $skip=false && ((($v,$ok)=$r) ? true : false); if ($ok) {echo $v;}',
	'($v,$ok)=$r; overwrite($ok); $n=$ok ? $v : 0;',
	'$q ?int=null; $n=(take($v)=$q) ? $v : 0;',
	'($v,$ok)=$r; echo $v;',
	'($v,$ok)=$r; $ok=true; if (!$ok) { return 8; } echo $v;',
	'($v,$ok)=$r; $alias =& $ok; $alias=true; if (!$ok) { return 8; } echo $v;',
	'function unsafe(bool &$a, bool &$b): void { $r result_or_false<int> = false_sentinel; $a=take($v)=$r; $b=true; if ($a) { echo $v; } }',
	'($v,$ok)=$r; overwrite($ok); if (!$ok) { return 8; } echo $v;',
	'($v,$ok)=$r; if ($ok) { echo $v; } echo $v;',
	'$v float=2.0; take($v)=$r;',
	'take($v,$v)=$r;',
	'($v,$ok)=$r; if ($ok) { $ok=false; } else { $ok=true; } if ($ok) { echo $v; }',
	'($v,$ok)=$r; ($w,$ok)=$r; if ($ok) { echo $v; }',
	'take($v,$e,$ok)=$r;',
] as $invalid) {
	try {
		$compile($prefix . $invalid . 'return 8;');
	}
	catch (diagnostic|diagnostic_group $e) {
		if (!str_contains($e->getMessage(), 'take')) throw $e;
		continue;
	}
	throw new RuntimeException('Unexpected take admission: ' . $invalid);
}
file_put_contents($argv[1], json_encode(['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex('001-102816171700')]], JSON_THROW_ON_ERROR));
