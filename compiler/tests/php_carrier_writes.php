<?php
declare(strict_types=1);

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, diagnostic, diagnostic_group};

$compile = static function (string $source): string {
	$program = (new Source_Frontend())->prepare(new source_file('writes', $source, flavor::php), new entry_target(31));
	return Lowered_Cpp_Program::standalone($program);
};
$source = <<<'SCPP'
function replace(?int &$i): result<int> { $i = 90; return 3; }
function append(result<string> &$s): string { $s = "other"; return "!"; }
function mutate(?int &$i): void { ++$i; }
function fail_write(result<string> &$s, ?string &$rhs): void { $s .= $rhs; }
function bump_error(result<int> &$v): void { $v++; }
function effect(result<string> &$s): ?string { $s = "changed"; return null; }
function rhs_failure(result<string> &$s): void { $s .= effect($s); }
function append_with_rhs_default(?string &$s): void { $s .= ($s ?? ""); }
function concat_left(?string &$s): void { echo $s . "R"; }
function concat_right(?string &$s): void { echo "L" . $s; }
$i ?int = 7;
$i += replace($i);
echo $i + 0, "|";
$old = $i++;
$new = ++$i;
mutate($i);
echo $old + 0, "|", $new + 0, "|", $i + 0, "|";
$i **= 2;
$i >>= 1;
$i &= 15;
echo $i + 0, "|";
$f ?float = 0.0;
$big result<int> = 9007199254740993;
$f += $big;
echo (int)($f == 9007199254740992.0), "|";
$f--;
$plain int = 2;
$plain *= $i;
echo $plain, "|";
$s result<string> = "a\0";
$s .= append($s);
$other result_or_false<string> = "b";
$s .= $other;
echo $s . "!";
$n ?int = 6;
$n += 3; echo "|", $n + 0;
$n -= 1; echo "|", $n + 0;
$n *= 7; echo "|", $n + 0;
$n /= 2; echo "|", $n + 0;
$n %= 9; echo "|", $n + 0;
$n **= 3; echo "|", $n + 0;
$n <<= 3; echo "|", $n + 0;
$n >>= 1; echo "|", $n + 0;
$n |= 3; echo "|", $n + 0;
$n ^= 5; echo "|", $n + 0;
$n &= 7; echo "|", $n + 0;
$value ?int = 4;
++$value; echo "|", $value + 0;
$value--; echo "|", $value + 0;
$before = $value--; echo "|", $before + 0, ":", $value + 0;
$after = ++$value; echo "|", $after + 0, ":", $value + 0;
$text ?string = null;
$text ??= "";
echo "|[", $text . "", "]";
$text .= "R";
append_with_rhs_default($text);
echo $text . "";
return 8;
SCPP;
$cpp = $compile($source);
$cpp = "int check_writes();\n" . str_replace('::scpp_scalar::entry,', '::check_writes,', $cpp) . <<<'CPP'

#include <stdexcept>
#include <string_view>
int check_writes() {
    scpp::result_string failure{scpp::error_t{scpp::string{"old"}, scpp::int64{3}}};
    scpp::nullable_string empty{};
    scpp::result_int64 integer{scpp::error_t{scpp::string{"old"}, scpp::int64{4}}};
    auto requires_payload = [](auto operation) {
        try { operation(); } catch (const std::runtime_error& e) { return std::string_view{e.what()} == "carrier_no_value"; }
        return false;
    };
    if (!requires_payload([&] { scpp_scalar::fn_fail_write(failure, empty); }) || failure.error().get_line() != 3) return 81;
    if (!requires_payload([&] { scpp_scalar::fn_bump_error(integer); }) || integer.error().get_line() != 4) return 82;
    if (!requires_payload([&] { scpp_scalar::fn_rhs_failure(failure); }) || failure.error().get_line() != 3) return 83;
    scpp::result_string present{scpp::string{"initial"}};
    if (!requires_payload([&] { scpp_scalar::fn_rhs_failure(present); }) || present.value() != scpp::string{"changed"}) return 84;
    if (!requires_payload([&] { scpp_scalar::fn_append_with_rhs_default(empty); }) || empty.has_value()) return 85;
    if (!requires_payload([&] { scpp_scalar::fn_concat_left(empty); })) return 86;
    if (!requires_payload([&] { scpp_scalar::fn_concat_right(empty); })) return 87;
    return scpp_scalar::entry();
}
CPP;
$fixtures = ['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex("10|10|12|13|4|1|8|a\0!b!|9|8|56|28|1|1|8|4|7|2|2|5|4|4:3|4:4|[]RR")]];
foreach (['$s ?string = null;', '$s result_or_false<string> = false_sentinel;', '$s result_or_bool<string> = true_sentinel;'] as $i => $decl) {
	$fixtures["missing-$i"] = ['cpp' => $compile('function rhs(): string { echo "unexpected"; return "!"; }' . $decl . '$s .= rhs(); return 8;'),
		'stdout_hex' => '', 'catch_runtime_error' => 'carrier_no_value'];
}
foreach (['$s ?string = null; $s .= 7;', '$n ?int = 7; $n += 1.5;', '$s ?string = "a"; ++$s;'] as $invalid) {
	try {
		$compile($invalid . 'return 8;');
	} catch (diagnostic|diagnostic_group $e) {
		continue;
	}
	throw new RuntimeException('Unexpected carrier write: ' . $invalid);
}
file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
