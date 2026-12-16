<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Lowered_Cpp_Program, Source_Frontend, entry_target, flavor, source_file, type_registry, type_mixed, type_dynamic};

$functions = <<<'SCPP'
function init(?int &$v): mixed { $x mixed = $v; return $x; }
function failed(Exception $why): result<int> { return $why; }
function real(Exception $why): result<float> { if ($why) return $why; return 0.0; }
function list_error(Exception $why): result<vector<string>> { return $why; }
function store(Exception $why, mixed &$x): void { $v int = failed($why); $x = $v; }
function store_float(Exception $why, float &$x): void { $v float = real($why); $x = $v; }
function store_vector(Exception $why, vector<string> &$x): void { $v vector<string> = list_error($why); $x = $v; }
function accept_float(float $value, int &$calls): float { $calls++; return $value; }
function pass_float(Exception $why, int &$calls): float { return accept_float((float)real($why), $calls); }
function consume(mixed $v): int { return $v; }
function send(): int { $v result_or_bool<int> = true_sentinel; return consume((int)$v); }
function box_return(): dynamic { $v result_or_false<int> = false_sentinel; return (int)$v; }
function copy_state(Exception $why): result<int> { $x = failed($why); return $x; }
function once(): ?int { echo "X"; return 7; }
function widen(float $x): float { return $x; }
function read_optional(?int $v, int &$calls): int { $calls++; return $v ?? -1; }
function pass_error(Exception $why, int &$calls): int { return read_optional((int)failed($why), $calls); }
function pass_miss(int &$calls): int { $r result_or_false<int> = false_sentinel; return read_optional((int)$r, $calls); }
class Reader {
    public function read(?bool $v): int { return $v === null ? 2 : (int)$v; }
    public function status(): int { $r result_or_bool<bool> = true_sentinel; $expected result_or_bool<bool> = true_sentinel; return (int)($r === $expected); }
}
function flag(int $state): result_or_bool<bool> {
    if ($state === 1) return true_sentinel;
    if ($state === 2) return false_sentinel;
    return false;
}
function pass_flag(int $state): int { $reader = new Reader(); $v bool = flag($state); return $reader->read($v); }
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
function extract(mixed &$x, int &$out): void { $v mixed = from_box($x); $out = $v; }
function bad_box(Exception $why): result<mixed> { return $why; }
function bad_extract(Exception $why, int &$out): void { $v mixed = bad_box($why); $out = $v; }
function into_nullable(?int &$x): ?int { $v mixed = from_scalar($x); return $v; }
SCPP;
	$native .= <<<'CPP'
    if (!missing([&] { scpp_scalar::fn_from_scalar(empty); })) return 85;
    auto payload = scpp_scalar::fn_into_nullable(seven);
    if (!payload.f_present || payload.f_payload != 7) return 85;
    if (!missing([&] { scpp_scalar::fn_bad_extract(failed, out); }) || out != 23) return 86;
    auto text = scpp::mixed::from_string(scpp::string{"wrong tag"});
    try { scpp_scalar::fn_extract(text, out); return 87; }
    catch (const std::runtime_error& e) { if (std::string_view{e.what()} != "boxed_scalar_kind" || out != 23) return 88; }
CPP;


}
if (type_registry::specialize('result', type_dynamic::instance()) !== null) {
	$functions .= 'function dynamic_read(dynamic &$x): int { $v result<dynamic> = $x; $payload dynamic = $v; return $payload; }';
	$native .= 'auto number = scpp::dynamic::from_integer(scpp::int64{9}); if (scpp_scalar::fn_dynamic_read(number) != 9) return 89;';
}
$main = <<<'SCPP'
$boxed mixed = once();
$n int = $boxed;
echo $n, (int)widen(once());
$calls = 0;
echo read_optional((int)position(), $calls), read_optional(null, $calls), read_optional(7, $calls), $calls;
echo pass_flag(0);
$reader = new Reader();
echo $reader->status();
return 8;
SCPP;
$entry = (new Source_Frontend())->prepare(new source_file('implicit', $functions . $main, flavor::php), new entry_target(31));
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
    scpp::exception failed{scpp::string{"failure"}, out}, zero{};
    if (scpp_scalar::fn_init(empty).kind() != scpp::boxed_kind::null || !missing([&] { scpp_scalar::fn_send(); })) return 81;
    if (!missing([&] { scpp_scalar::fn_box_return(); }) || !missing([&] { scpp_scalar::fn_store(failed, slot); })) return 82;
    if (scpp_scalar::fn_consume(slot) != out || scpp_scalar::fn_copy_state(failed).error().get_line() != out) return 83;
    auto present = scpp_scalar::fn_init(seven);
    if (scpp_scalar::fn_consume(present) != 7) return 84;
    if (!missing([&] { scpp_scalar::fn_pass_error(failed, out); }) || !missing([&] { scpp_scalar::fn_pass_miss(out); }) || out != 23) return 90;
    if (!missing([] { scpp_scalar::fn_pass_flag(1); })
        || !missing([] { scpp_scalar::fn_pass_flag(2); })) return 91;
    scpp::float64 float_out{23.5};
    scpp::int64 float_calls{};
    if (!missing([&] { scpp_scalar::fn_store_float(failed, float_out); }) || float_out != 23.5) return 100;
    if (!missing([&] { scpp_scalar::fn_pass_float(failed, float_calls); }) || float_calls != 0) return 101;
    scpp_scalar::fn_store_float(zero, float_out);
    if (float_out != 0.0 || scpp_scalar::fn_pass_float(zero, float_calls) != 0.0 || float_calls != 1) return 102;
    scpp::vector_string vector_out;
    vector_out.append(scpp::string{"saved"});
    if (!missing([&] { scpp_scalar::fn_store_vector(failed, vector_out); })) return 103;
    if (vector_out.size() != 1 || vector_out.at(0) != scpp::string{"saved"}) return 104;
CPP;
$cpp .= "\n" . $native . "\n    return scpp_scalar::entry();\n}\n";
file_put_contents($argv[1], json_encode(['php' => ['cpp' => $cpp, 'stdout_hex' => bin2hex('X7X7P0-17301')]], JSON_THROW_ON_ERROR));
