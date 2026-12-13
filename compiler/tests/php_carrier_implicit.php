<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, type_registry, type_mixed, type_dynamic};

$functions = <<<'SCPP'
function init(?int &$v): mixed { $x mixed = $v; return $x; }
function store(result<int> &$v, mixed &$x): void { $x = $v; }
function store_float(result<float> &$v, float &$x): void { $x = $v; }
function store_vector(result<vector<string>> &$v, vector<string> &$x): void { $x = $v; }
function accept_float(float $value, int &$calls): float { $calls++; return $value; }
function pass_float(result<float> &$value, int &$calls): float { return accept_float($value, $calls); }
function consume(mixed $v): int { return $v; }
function send(result_or_bool<int> &$v): int { return consume($v); }
function box_return(result_or_false<int> &$v): dynamic { return $v; }
function copy_state(result<int> $v): result<int> { $x result<int> = $v; $x = $v; return $x; }
function once(): ?int { echo "X"; return 7; }
function widen(float $x): float { return $x; }
function read_optional(?int $v, int &$calls): int { $calls++; return $v ?? -1; }
function pass_error(result<int> $r, int &$calls): int { return read_optional($r, $calls); }
function pass_miss(result_or_false<int> $r, int &$calls): int { return read_optional($r, $calls); }
class Reader {
    public function read(?bool $v): int { return $v === null ? 2 : (int)$v; }
    public function status(result_or_bool<bool> $r): int { $expected result_or_bool<bool> = true_sentinel; return (int)($r === $expected); }
}
function pass_flag(result_or_bool<bool> $r): int { $reader = new Reader(); return $reader->read($r); }
function text_size(?string $s, int &$calls): int { $calls++; return $s === null ? -1 : strlen($s); }
function position(): result_or_false<int> { echo "P"; return strpos("abc", "a"); }
SCPP;
$native = '';

foreach (['mixed', 'dynamic'] as $box) {
	$functions .= str_replace('BOX', $box, <<<'SCPP'
function produce_BOX(BOX &$v, int &$reads): BOX { $reads++; return $v; }
function text_BOX(BOX &$v, int &$reads, int &$calls): int { return text_size(produce_BOX($v, $reads), $calls); }
function number_BOX(BOX &$v, int &$calls): int { return read_optional($v, $calls); }
SCPP);
	$native .= str_replace('BOX', $box, <<<'CPP'
    {
        using Box = scpp::BOX;
        scpp::int64 reads{0}, calls{0};
        Box v{};
        if (scpp_scalar::fn_text_BOX(v, reads, calls) != -1) return 92;
        v = Box::from_string(scpp::string{""});
        if (scpp_scalar::fn_text_BOX(v, reads, calls) != 0) return 93;
        v = Box::container();
        try { scpp_scalar::fn_text_BOX(v, reads, calls); return 94; }
        catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "boxed_scalar_kind") return 95; }
        if (reads != 3 || calls != 2) return 96;
        v = Box::from_integer(scpp::int64{0});
        if (scpp_scalar::fn_number_BOX(v, calls) != 0) return 97;
        v = Box::from_floating(1e100);
        try { scpp_scalar::fn_number_BOX(v, calls); return 98; }
        catch (const std::out_of_range& e) { if (std::string_view{e.what()} != "integer_cast_out_of_range" || calls != 3) return 99; }
    }
CPP);
}
if (type_registry::specialize('result', type_mixed::instance()) !== null) {
	$functions .= <<<'SCPP'
function from_scalar(?int &$x): result<mixed> { return $x; }
function from_box(mixed &$x): result<mixed> { return $x; }
function extract(result<mixed> &$v, int &$out): void { $out = $v; }
function into_nullable(result<mixed> &$v): ?int { return $v; }
SCPP;
	$native .= <<<'CPP'
    if (!missing([&] { scpp_scalar::fn_from_scalar(empty); })) return 85;
    auto boxed = scpp_scalar::fn_from_scalar(seven);
    auto payload = scpp_scalar::fn_into_nullable(boxed);
    if (!payload.f_present || payload.f_payload != 7) return 85;
    scpp::result_mixed bad{info};
    if (!missing([&] { scpp_scalar::fn_extract(bad, out); }) || out != 23) return 86;
    auto text = scpp::mixed::from_string(scpp::string{"wrong tag"});
    auto wrong = scpp_scalar::fn_from_box(text);
    try { scpp_scalar::fn_extract(wrong, out); return 87; }
    catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "boxed_scalar_kind" || out != 23) return 88; }
CPP;


}
if (type_registry::specialize('result', type_dynamic::instance()) !== null) {
	$functions .= 'function dynamic_read(result<dynamic> &$v): int { return $v; }';
	$native .= 'scpp::result_dynamic number{scpp::dynamic::from_integer(scpp::int64{9})}; if (scpp_scalar::fn_dynamic_read(number) != 9) return 89;';
}
$main = <<<'SCPP'
$boxed mixed = once();
$n int = $boxed;
echo $n, (int)widen(once());
$calls = 0;
echo read_optional(position(), $calls), read_optional(null, $calls), read_optional(7, $calls), $calls;
$false_value result_or_bool<bool> = false;
echo pass_flag($false_value);
$reader = new Reader();
$command result_or_bool<bool> = true_sentinel;
echo $reader->status($command);
return 8;
SCPP;
$entry = (new Source_Frontend())->prepare(new source_file('implicit', $functions . $main, flavor::php), new entry_target(31));
try {
	(new Source_Frontend())->prepare(new source_file('bad_method', $functions . '$reader = new Reader(); $reader->status(true); return 8;', flavor::php), new entry_target(31));
	throw new RuntimeException('Method accepted a plain boolean for a result parameter');
} catch (\scpp\compiler\diagnostic $error) {
	if (!str_contains($error->getMessage(), 'Cannot pass bool_t to a parameter of type result_or_bool<bool_t>')) throw $error;
}
$cpp = Lowered_Cpp_Program::standalone($entry);
$cpp = "int check_implicit();\n" . str_replace('::scpp_scalar::entry,', '::check_implicit,', $cpp) . <<<'CPP'

#include <stdexcept>
#include <string_view>
int check_implicit() {
    auto missing = [](auto op) {
        try { op(); } catch (const std::runtime_error& e) { return std::string_view{e.what()} == "carrier_no_value"; }
        return false;
    };
    scpp_scalar::ir_nullable_int64 seven{1, 7}, empty{};
    scpp::int64 out{23};
    auto slot = scpp::mixed::from_integer(out);
    scpp::error_t info{scpp::string{"failure"}, out};
    scpp::result_int64 failed{info};
    auto sentinel = scpp_scalar::ir_bool_sentinel_int64{0, 1};
    auto miss = scpp_scalar::ir_false_int64{0, 0};
    if (scpp_scalar::fn_init(empty).kind() != scpp::boxed_kind::null || !missing([&] { scpp_scalar::fn_send(sentinel); })) return 81;
    if (!missing([&] { scpp_scalar::fn_box_return(miss); }) || !missing([&] { scpp_scalar::fn_store(failed, slot); })) return 82;
    if (scpp_scalar::fn_consume(slot) != out || scpp_scalar::fn_copy_state(failed).error().get_line() != out) return 83;
    auto present = scpp_scalar::fn_init(seven);
    if (scpp_scalar::fn_consume(present) != 7) return 84;
    if (!missing([&] { scpp_scalar::fn_pass_error(failed, out); }) || !missing([&] { scpp_scalar::fn_pass_miss(miss, out); }) || out != 23) return 90;
    if (!missing([] { scpp_scalar::fn_pass_flag(scpp_scalar::ir_bool_sentinel_bool{0, 1}); })
        || !missing([] { scpp_scalar::fn_pass_flag(scpp_scalar::ir_bool_sentinel_bool{0, 0}); })) return 91;
    scpp::result_float64 failed_float{info};
    scpp::float64 float_out{23.5};
    scpp::int64 float_calls{};
    if (!missing([&] { scpp_scalar::fn_store_float(failed_float, float_out); }) || float_out != 23.5) return 100;
    if (!missing([&] { scpp_scalar::fn_pass_float(failed_float, float_calls); }) || float_calls != 0) return 101;
    scpp::result_float64 zero{0.0};
    scpp_scalar::fn_store_float(zero, float_out);
    if (float_out != 0.0 || scpp_scalar::fn_pass_float(zero, float_calls) != 0.0 || float_calls != 1) return 102;
    scpp::result_vector_string failed_vector{info};
    scpp::vector_string vector_out;
    vector_out.append(scpp::string{"saved"});
    if (!missing([&] { scpp_scalar::fn_store_vector(failed_vector, vector_out); })) return 103;
    if (vector_out.size() != 1 || vector_out.at(0) != scpp::string{"saved"}) return 104;
CPP;
$cpp .= "\n" . $native . "\n    return scpp_scalar::entry();\n}\n";
file_put_contents($argv[1], json_encode(['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex('X7X7P0-17301')]], JSON_THROW_ON_ERROR));
