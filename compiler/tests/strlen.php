<?php

declare(strict_types=1);
require_once __DIR__ . '/native_entry_fixture.php';
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Project_Compiler,
	Incremental_Preparation, prepared_program, prepared_entry, Lowered_Cpp_Program, Program_Frontend, diagnostic, diagnostic_group};

function verify(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

/** Verify the expected source diagnostic at an invalid call. */
function rejects(Closure $action, string $message): void
{
	try {
		$action();
	}
	catch (diagnostic|diagnostic_group $error) {
		verify(str_contains($error->getMessage(), $message), $error->getMessage());
		return;
	}
	throw new RuntimeException('Expected rejection: ' . $message);
}

$fixtures = [];
$target = new entry_target(31);
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$prepare = static fn(string $source) => (new Source_Frontend())->prepare(new source_file('main', $source, $flavor), $target);
	$local = match ($flavor) {
		flavor::cpp => 'string s = "é中😀";', flavor::php => '$s string = "é中😀";', flavor::js => 'let s: string = "é中😀";',
	};
	$s = $flavor === flavor::php ? '$s' : 's';
	$main = $local . 'echo strlen(""), strlen("a\0b"), strlen(' . $s . '); return 8;';
	$cpp = Lowered_Cpp_Program::standalone($prepare($main));
	verify(substr_count($cpp, '.size()') === 1 && substr_count($cpp, 'scpp::string{') === 1,
		'Only the owned local needs construction and a byte-length read');
	$fixtures[$flavor->name] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('039')];
	$method = static fn(string $op, string $value, string $needle): string => match ($flavor) {
		flavor::php => "str_$op($value, $needle)",
		flavor::cpp => "$value.$op($needle)",
		flavor::js => $value . '.' . ['starts_with' => 'startsWith', 'ends_with' => 'endsWith', 'contains' => 'includes'][$op]
			. "($needle)",
	};
	$checks = [];
	foreach ([['starts_with', $s, '"é"'], ['ends_with', $s, '"😀"'], ['contains', $s, '"中"'],
		['contains', '"a\0b"', '"\0"'], ['contains', 'string_byte_from_int(255)', 'string_byte_from_int(255)'],
		['starts_with', '""', '""'], ['ends_with', '"x"', '"xy"'], ['contains', '"ABC"', '"b"']] as [$op, $value, $needle]) {
		$checks[] = '(int)' . $method($op, $value, $needle);
	}
	$split = static function (string $subject, string $sep, ?string $limit = null) use ($flavor): string {
		$extra = $limit === null ? '' : ", $limit";
		return $flavor === flavor::php ? "explode($sep, $subject$extra)" : "$subject.split($sep$extra)";
	};
	$join = static fn(string $parts, string $sep): string => match ($flavor) {
		flavor::php => "implode($sep, $parts)", flavor::cpp => "join($parts, $sep)", flavor::js => "$parts.join($sep)",
	};
	$parts = $flavor === flavor::php ? '$parts' : 'parts';
	$init = $split('",a,,b,"', '","');
	$decl = match ($flavor) {
		flavor::cpp => "auto parts = $init; vector<string> empty_parts = [];",
		flavor::js => "let parts = $init; let empty_parts: vector<string> = [];",
		flavor::php => '$parts = ' . $init . '; $empty_parts vector<string> = [];',
	};
	$empty = $flavor === flavor::php ? '$empty_parts' : 'empty_parts';
	$fields = [
		"count($parts)", $join($parts, '":"'), $join($parts, '""'), $join($empty, '"!"'),
		'count(' . $split('""', '","') . ')', $join($split('"abc"', '"longer"'), '"|"'),
		$join($split('"aaa"', '"aa"'), '"|"'), $join($split('"a\0b\0"', '"\0"'), '"\0"'),
		$join($split('"é中é"', '"é"'), '"-"'),
	];
	$code = $decl . 'echo ' . implode(', ";", ', $fields) . '; return 8;';
	$cpp = Lowered_Cpp_Program::standalone($prepare($code));
	verify(str_contains($cpp, '<scpp/' . $flavor->name . '/string_vectors.hpp>') && !str_contains($cpp, 'std::vector'),
		'Split/join must use concrete vector bindings');
	$fixtures[$flavor->name . '-split-join'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex("5;:a::b:;ab;;1;abc;|a;a\0b\0;-中-")];
	$limits = [
		// Each expected value encodes field count, then the fields joined by a pipe.
		['",a,,b,"', '","', '2', '2:|a,,b,', '2:|a'],
		['"a,,b,"', '","', '1', '1:a,,b,', '1:a'],
		['"a,b"', '","', '0', '1:a,b', '0:'],
		['""', '","', '2', '1:', '1:'],
		['"a,b,"', '","', '9223372036854775807', '3:a|b|', '3:a|b|'],
		['"a,b,c"', '","', '4294967296', '3:a|b|c', $flavor === flavor::js ? '0:' : '3:a|b|c'],
		['"a,b,c"', '","', '4294967297', '3:a|b|c', $flavor === flavor::js ? '1:a' : '3:a|b|c'],
		['"a\0b\0c"', '"\0"', '2', "2:a|b\0c", '2:a|b'],
		['"ab::::cd"', '"::"', '2', '2:ab|::cd', '2:ab|'],
	];
	$minimum = '(-9223372036854775807 - 1)';
	if ($flavor !== flavor::cpp) {
		$limits[] = ['"a,b,"', '","', '-1', '2:a|b', '3:a|b|'];
		$limits[] = ['"a,b,c"', '","', '-2', '1:a', '3:a|b|c'];
		$limits[] = ['"abc"', '","', '-1', '0:', '1:abc'];
		$limits[] = ['"a,b"', '","', '-4294967295', '0:', '1:a'];
		$limits[] = ['"a,b"', '","', $minimum, '0:', '0:'];
	}
	$checks_limits = [];
	$expected_limits = [];
	foreach ($limits as [$subject, $separator, $limit, $php_result, $cap_result]) {
		$value = $split($subject, $separator, $limit);
		$checks_limits[] = 'count(' . $value . '), ":", ' . $join($value, '"|"');
		$expected_limits[] = $flavor === flavor::php ? $php_result : $cap_result;
	}
	$code = 'echo ' . implode(', ";", ', $checks_limits) . '; return 8;';
	$fixtures[$flavor->name . '-split-limits'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
		'stdout_hex' => bin2hex(implode(';', $expected_limits))];
	$errors = [['""', '""', null, 'Split requires a nonempty separator'], ['"abc"', '""', '0', 'Split requires a nonempty separator'],
		['"abc"', '""', '-1', 'Split requires a nonempty separator']];
	if ($flavor === flavor::cpp) $errors[] = ['"abc"', '","', $minimum, 'Split limit must be nonnegative'];
	foreach ($errors as $index => [$subject, $separator, $limit, $error]) {
		$code = 'echo count(' . $split($subject, $separator, $limit) . '); return 8;';
		$fixtures[$flavor->name . '-split-error-' . $index] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
			'catch_ValueError' => $error, 'stdout_hex' => ''];
	}
	$too_many = $flavor === flavor::php ? 'explode(",", "abc", 1, 2)' : '"abc".split(",", 1, 2)';
	rejects(fn() => $prepare('echo count(' . $too_many . '); return 8;'), 'Argument count');
	$integers = match ($flavor) {
		flavor::php => '$ints vector<int> = [];', flavor::cpp => 'vector<int> ints = [];', flavor::js => 'let ints: vector<int> = [];',
	};
	$bad_join = $join($flavor === flavor::php ? '$ints' : 'ints', '","');
	rejects(fn() => $prepare($integers . "echo $bad_join; return 8;"), match ($flavor) {
		flavor::php => 'Unsupported argument type for implode', flavor::js => 'unknown method', flavor::cpp => 'requires vector<string>',
	});
	if ($flavor === flavor::php) {
		$code = 'function subject(int &$calls, string &$sep): string { $calls++; $sep = ":"; return "a,b"; }'
			. '$sep = ","; $calls = 0; $parts vector<string> = explode($sep, subject($calls, $sep));'
			. 'echo implode("|", $parts), ";", $sep, ";", $calls; return 8;';
		$fixtures['php-split-order'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)), 'stdout_hex' => bin2hex('a|b;:;1')];
	}
	$count_matches = static fn(string $subject, string $args): string => match ($flavor) {
		flavor::php => "substr_count($subject, $args)", flavor::js => "$subject.countMatches($args)",
		flavor::cpp => "$subject.count_matches($args)",
	};
	$counts = [];
	$expected_counts = [];
	foreach ([['"aaaaa"', '"aa"', 2], ['"ababa"', '"aba"', 1], ['"abc"', '"abc"', 1],
		['"A"', '"a"', 0], ['""', '"x"', 0], ['"a"', '"ab"', 0],
		['"a\0a\0"', '"\0"', 2], ['"a\0a\0"', '"a\0"', 2], ['"é中é"', '"é"', 2]] as [$subject, $needle, $count]) {
		$counts[] = $count_matches($subject, $needle);
		$expected_counts[] = $count;
	}
	$code = 'echo ' . implode(', "|", ', $counts) . '; return 8;';
	$fixtures[$flavor->name . '-count'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
		'stdout_hex' => bin2hex(implode('|', $expected_counts))];
	foreach (['""', '"abc"'] as $index => $subject) {
		$code = 'echo ' . $count_matches($subject, '""') . '; return 8;';
		$fixtures[$flavor->name . '-count-empty-' . $index] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
			'catch_ValueError' => 'Substring count requires a nonempty needle', 'stdout_hex' => ''];
	}
	$windows = [
		['"ababab"', '"ab", -4', 2], ['"ababab"', '"ab", -6', 3], ['"ababab"', '"ab", 6', 0],
		['"ababab"', '"ab", 2, -1', 1], ['"ababab"', '"ab", 2, -4', 0], ['"ababab"', '"ab", -4, 4', 2],
		['"ababab"', '"ab", -4, -1', 1], ['"ababab"', '"ab", 6, 0', 0], ['""', '"a", 0, 0', 0],
		['"aaaaaa"', '"aa", 1, 4', 2], ['"a\0a\0"', '"\0", -3, 2', 1],
		['"éé"', '"é", 1, 2', 0], ['"éé"', 'string_byte_from_int(169), 1, 1', 1],
	];
	$counts = [];
	$expected_counts = [];
	foreach ($windows as [$subject, $args, $expected]) {
		$counts[] = $count_matches($subject, $args);
		$expected_counts[] = $expected;
	}
	$code = 'echo ' . implode(', "|", ', $counts) . '; return 8;';
	$fixtures[$flavor->name . '-count-window'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
		'stdout_hex' => bin2hex(implode('|', $expected_counts))];
	$maximum = '9223372036854775807';
	foreach ([['"a", -4', 'offset'], ['"a", 4', 'offset'], ['"a", ' . $minimum, 'offset'],
		['"a", ' . $maximum, 'offset'], ['"a", 1, 3', 'length'], ['"a", 1, -3', 'length'],
		['"a", 1, ' . $minimum, 'length'], ['"a", 1, ' . $maximum, 'length']] as $index => [$args, $bound]) {
		$code = 'echo ' . $count_matches('"abc"', $args) . '; return 8;';
		$fixtures[$flavor->name . '-count-bound-' . $index] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
			'catch_ValueError' => "Substring count $bound outside subject", 'stdout_hex' => ''];
	}
	$code = 'echo ' . $count_matches('"abc"', '"", 3, 0') . '; return 8;';
	$fixtures[$flavor->name . '-count-empty-window'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
		'catch_ValueError' => 'Substring count requires a nonempty needle', 'stdout_hex' => ''];
	rejects(fn() => $prepare('echo ' . $count_matches('"abc"', '"a", 0, 1, 2') . '; return 8;'), 'Argument count');
	$replace_names = match ($flavor) {
		flavor::php => ['str_replace_first', 'str_replace'], flavor::js => ['replace', 'replaceAll'],
		flavor::cpp => ['replace_first', 'replace_all'],
	};
	$replacements = [];
	$expected = [];
	foreach ($replace_names as $mode => $name) {
		foreach ([
			['"aaaaa"', '"aa"', '"X"', 'Xaaa', 'XXa'],
			['"a\0b\0"', '"\0"', '"\0X"', "a\0Xb\0", "a\0Xb\0X"],
			['"ab"', '""', '"X"', 'ab', 'ab'], ['""', '""', '"X"', '', ''],
			['"ab"', '"z"', '"X"', 'ab', 'ab'], ['"aba"', '"a"', '""', 'ba', 'b'],
			['"aa"', '"a"', '"aa"', 'aaa', 'aaaa'], ['"éé"', '"é"', '"$&"', '$&é', '$&$&'],
			['"aaaaaaaaaaaaaaaaaaaaaaaa"', '"a"', '"XY"', 'XY' . str_repeat('a', 23), str_repeat('XY', 24)],
		] as [$value, $search, $replacement, $first, $all]) {
			$replacements[] = $flavor === flavor::php ? "$name($search, $replacement, $value)"
				: "$value.$name($search, $replacement)";
			$expected[] = $mode === 0 ? $first : $all;
		}
	}
	$code = 'echo ' . implode(', "|", ', $replacements) . '; return 8;';
	$fixtures[$flavor->name . '-replace'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
		'stdout_hex' => bin2hex(implode('|', $expected))];
	if ($flavor === flavor::php) {
		$source = '$nul_count int = 55; function subject(string &$key): string { $key = "z"; return "aa"; }'
			. 'function forward(int &$out): string { return str_replace("a","x","aa",$out); }'
			. '$count int64 = 99; $key = "a"; echo str_replace($key,"X",subject($key),$count), $count, $key, "|";'
			. 'echo str_replace("aa","aa","aaaaa",$count), $count, "|";'
			. 'echo str_replace("","X","abc",$count), $count, "|";'
			. '$count = 88; echo str_replace("z","X","abc",$count), $count, "|";'
			. 'echo str_replace("\0","", "a\0b\0",$nul_count), $nul_count, "|";'
			. 'echo forward($count), $count, "|";'
			. 'echo str_replace("a","aa","a",$count), $count; return 8;';
		$cpp = Lowered_Cpp_Program::standalone($prepare($source));
		verify(preg_match('/(s\d+) = fn_subject\(s\d+\);.*?::scpp::php::str_replace\(s\d+, s\d+, \1, s\d+\)/s', $cpp) === 1,
			'Expected one subject evaluation before the replacement with a writable count slot');
		$fixtures['php-replace-count'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('XX2z|aaaaa2|abc0|abc0|ab2|xx2|aa1')];

		$failure = 'function subject():string { echo "S"; echo 1/0; return "aa"; }'
			. 'function attempt(int &$n):void { echo str_replace("a","x",subject(),$n); } return 8;';
		// Observe caller storage after unwinding out of the generated wrapper.
		$cpp = observed_scalar_fixture($prepare($failure), <<<'CPP'

#include <stdexcept>
#include <string_view>
int main() {
	scpp::int64 count = 99;
	try { @attempt@(count); }
	catch (const std::domain_error& error) {
		return count == 99 && std::string_view(error.what()) == "division_by_zero" ? 8 : 91;
	}
	return 92;
}
CPP);
		$fixtures['php-replace-count-failure'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('S')];
		$source = '$n = 0; str_replace("a","",str_repeat("a",300),$n); $b byte = $n; return 8;';
		$fixtures['php-replace-count-range'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source)),
			'catch_out_of_range' => true, 'stdout_hex' => ''];
		foreach ([
			['', '$missing', 'Unknown or not-yet-initialized'], ['', '0', 'count) requires a writable int64 variable'],
			['$x = 1;', '$x + 1', 'named local or parameter'], ['', 'STR_PAD_LEFT', 'Constant cannot bind'],
			['$b byte = 1;', '$b', 'requires writable int64 storage, received uint8'],
			['global $g int = 55;', '$g', 'named local or parameter'],
		] as [$setup, $output, $message]) {
			rejects(fn() => $prepare($setup . "echo str_replace(\"a\",\"b\",\"a\",$output); return 8;"), $message);
		}
		rejects(fn() => $prepare('$n = 0; echo str_replace_first("a","b","a",$n); return 8;'), 'Argument count');
	}
	else {
		rejects(fn() => $prepare('echo "a".' . $replace_names[1] . '("a","b",0); return 8;'), 'Argument count');
	}
	if ($flavor === flavor::php) {
		$source = 'function change(string &$s, int &$calls): int { $calls++; $s = "changed"; return 1; }';
		$expected = '';
		foreach ([
			['"abcdef"', '"X"', '2', 'abXcdef'], ['"abcdef"', '"X"', '-2, 0', 'abcdXef'],
			['"abcdef"', '"X"', '2, -1', 'abXf'], ['"abcdef"', '"X"', '2, -4', 'abcdef'],
			['"abcdef"', '"X"', "$maximum, -1", 'abcdef'], ['"abcdef"', '"X"', $maximum, 'abcdefX'],
			['"abcdef"', '"X"', "$minimum, 2", 'Xcdef'], ['"abcdef"', '"X"', "1, $maximum", 'aX'],
			['"abcdef"', '"X"', "0, $minimum", 'abcdef'], ['""', '"X"', '0', 'X'],
			['"a\0bc"', '"\0X"', '1, 2', "a\0Xc"], ['"éx"', '""', '1, 1', "\xc3x"],
		] as [$subject, $replacement, $bounds, $result]) {
			$source .= "echo substr_replace($subject,$replacement,$bounds), \"|\";";
			$expected .= $result . '|';
		}
		$source .= '$s = "abcdefghijklmnopqrstuvwxy"; $saved = substr_replace($s,$s,1,2); $s = "new"; echo $saved, "|";'
			. '$s = "abc"; $calls = 0; echo substr_replace($s,$s,change($s,$calls),-2), "|", $s, "|", $calls; return 8;';
		$expected .= 'aabcdefghijklmnopqrstuvwxydefghijklmnopqrstuvwxy|abc|changed|1';
		$fixtures['php-substr-replace'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source)), 'stdout_hex' => bin2hex($expected)];
		foreach (['"a","b"' => 'Argument count', '"a","b",0,1,2' => 'Argument count',
			'"a","b","0"' => 'requires int64', '"a","b",0,"1"' => 'requires int64'] as $args => $error) {
			rejects(fn() => $prepare("echo substr_replace($args); return 8;"), $error);
		}
	}
	else {
		rejects(fn() => $prepare('echo substr_replace("a","b",0); return 8;'), 'Unknown function');
	}
	$pad = static function (string $value, string $width, ?string $fill, string $side) use ($flavor): string {
		$args = $width . ($fill === null ? '' : ", $fill");
		if ($flavor === flavor::php) {
			return "str_pad($value, $args" . ($side === 'default' ? '' : ', STR_PAD_' . strtoupper($side)) . ')';
		}
		$method = $side === 'left' ? ($flavor === flavor::js ? 'padStart' : 'pad_start')
			: ($flavor === flavor::js ? 'padEnd' : 'pad_end');
		return "$value.$method($args)";
	};
	$pads = [];
	$expected = [];
	$cases = [
		['"x"', '4', null, 'default', 'x   '], ['"x"', '6', '"ab"', 'default', 'xababa'],
		['"x"', '4', '"ab"', 'left', 'abax'], ['"x"', '4', '"ab"', 'right', 'xaba'],
		['"é"', '3', '"中"', 'right', "é\xe4"], ['"\0"', '4', '"\0x"', 'left', "\0x\0\0"],
		['"abc"', '-1', '"x"', 'left', 'abc'], ['"abc"', '3', null, 'default', 'abc'],
		['""', '31', '"ab"', 'left', str_repeat('ab', 15) . 'a'],
	];
	if ($flavor === flavor::php) {
		$cases[] = ['"x"', '4', '"ab"', 'both', 'axab'];
		$cases[] = ['"x"', '5', '"ab"', 'both', 'abxab'];
		foreach (['str_pad("abc", 1, "")' => 'str_pad(): Argument #3 ($pad_string) must not be empty',
			'str_pad("abc", 1, "x", 99)' => 'str_pad(): Argument #4 ($pad_type) must be STR_PAD_LEFT, STR_PAD_RIGHT, or STR_PAD_BOTH'] as $call => $message) {
			$fixtures['pad-error-' . count($fixtures)] = ['cpp' => Lowered_Cpp_Program::standalone($prepare("echo $call; return 8;")),
				'catch_ValueError' => $message, 'stdout_hex' => ''];
		}
	}
	else {
		$cases[] = ['"abc"', '8', '""', 'left', 'abc'];
		$cases[] = ['"abc"', '1', '""', 'right', 'abc'];
		$cases[] = ['"x"', '3', null, 'left', '  x'];
		rejects(fn() => $prepare('echo STR_PAD_LEFT; return 8;'), 'Unknown');
	}
	foreach ($cases as [$value, $width, $fill, $side, $result]) {
		$pads[] = $pad($value, $width, $fill, $side);
		$expected[] = $result;
	}
	$code = 'echo ' . implode(', "|", ', $pads) . '; return 8;';
	$prepared = $prepare($code);
	if ($flavor === flavor::php) {
		$inspection = json_encode(\scpp\compiler\Compilation_Inspection::program($prepared), JSON_THROW_ON_ERROR);
		verify(str_contains($inspection, 'const:STR_PAD_LEFT'), 'Padding constant missing from preparation report');
	}
	$fixtures[$flavor->name . '-padding'] = ['cpp' => Lowered_Cpp_Program::standalone($prepared), 'stdout_hex' => bin2hex(implode('|', $expected))];
	$slice = static fn(string $value, string $args): string => match ($flavor) {
		flavor::php => 'substr(' . $value . ($args === '' ? '' : ',' . $args) . ')',
		flavor::cpp => "$value.substr($args)", flavor::js => "$value.slice($args)",
	};
	$min = '(-9223372036854775807 - 1)';
	$max = '9223372036854775807';
	$cases = [
		['"abcdef"', '2', 'cdef'], ['"abcdef"', '-2', 'ef'], ['"abcdef"', '2,3', 'cde', 'c'],
		['"abcdef"', '3,1', 'd', ''], ['"abcdef"', '-4,-1', 'cde'], ['"abcdef"', '1,0', ''],
		['"abc"', $min, 'abc'], ['"abc"', $max, ''], ['"abc"', "1,$min", ''], ['"abc"', "1,$max", 'bc'],
		['"a\0b"', '1,2', "\0b", "\0"], ['"A😀B"', '1,2', "\xf0\x9f", "\xf0"], ['""', '-1', ''],
	];
	$slices = [];
	$expected = [];
	foreach ($cases as $case) {
		[$value, $args, $length_result] = $case;
		$slices[] = $slice($value, $args);
		$expected[] = $flavor === flavor::js ? ($case[3] ?? $length_result) : $length_result;
	}
	$code = 'echo ' . implode(', "|", ', $slices) . '; return 8;';
	$fixtures[$flavor->name . '-slices'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($code)),
		'stdout_hex' => bin2hex(implode('|', $expected))];
	foreach (['', '1,2,3'] as $args) {
		rejects(fn() => $prepare('echo ' . $slice('"abc"', $args) . '; return 8;'), 'Argument count');
	}
	$predicate = $local . 'echo ' . implode(', ', $checks) . '; return 8;';
	$predicate_cpp = Lowered_Cpp_Program::standalone($prepare($predicate));
	verify(str_contains($predicate_cpp, '#include <scpp/' . $flavor->name . '/string.hpp>'), 'Missing flavor provider');
	$adapter_names = match ($flavor) {
		flavor::php => ['str_ends_with', 'str_contains'],
		flavor::cpp => ['ends_with', 'contains'],
		flavor::js => ['endsWith', 'includes'],
	};
	foreach ($adapter_names as $adapter) {
		verify(str_contains($predicate_cpp, $adapter . '('), 'Missing generated adapter call: ' . $adapter);
	}
	verify(!str_contains($predicate_cpp, 'scpp::str::ends_with(') && !str_contains($predicate_cpp, 'scpp::str::contains('),
		'Predicate bypassed its flavor adapter');
	$fixtures[$flavor->name . '-predicates'] = ['cpp' => $predicate_cpp,
		'stdout_hex' => bin2hex('11111100')];
	rejects(fn() => $prepare($local . 'echo (int)' . $method('contains', $s, '5') . '; return 8;'), 'requires string');
	if ($flavor === flavor::php) {
		$source = 'function check_first(string $s): void { echo ucfirst($s), lcfirst($s), $s; }'
			. 'check_first(""); $i = 0; while ($i < 256) { $b = string_byte_from_int($i);';
		$tails = ['aZ\0' => "aZ\0", 'aZ\0abcdefghijklmnopqrstuvwxyzABC' => "aZ\0abcdefghijklmnopqrstuvwxyzABC"];
		foreach ($tails as $literal => $tail) $source .= 'check_first($b . "' . $literal . '");';
		$source .= '$i += 1; } return 8;';
		$expected = '';
		for ($i = 0; $i < 256; ++$i) {
			$upper = chr($i >= 97 && $i <= 122 ? $i - 32 : $i);
			$lower = chr($i >= 65 && $i <= 90 ? $i + 32 : $i);
			foreach ($tails as $tail) $expected .= $upper . $tail . $lower . $tail . chr($i) . $tail;
		}
		$fixtures['php-first-case'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source)), 'stdout_hex' => bin2hex($expected)];
		$source = <<<'SCPP'
function decoded(string $text): void {
	$d = hex2bin($text);
	if (is_success($d)) { $bytes string = $d; echo "S", $bytes, "|"; } else { echo "F|"; }
}
$raw = ""; $i = 0;
while ($i < 256) { $raw .= string_byte_from_int($i); $i += 1; }
$encoded = bin2hex($raw);
echo $encoded, "|"; decoded($encoded);
echo "[", bin2hex(""), "]"; decoded(""); decoded("00fF41");
decoded("0"); decoded("AbC"); decoded("0g"); decoded("g0"); decoded("41zz");
decoded("0x41"); decoded(" 0"); decoded("0\0"); decoded(string_byte_from_int(255) . "0");
return 8;
SCPP;
		$raw = implode('', array_map('chr', range(0, 255)));
		$expected = bin2hex($raw) . '|S' . $raw . "|[]S|S\0\xffA|" . str_repeat('F|', 9);
		$fixtures['php-hex'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source)),
			'stdout_hex' => bin2hex($expected), 'stderr' => ''];
		$source = <<<'SCPP'
function ascii_key(int $i): int {
	if ($i >= 65 && $i <= 90) { return $i + 32; }
	return $i;
}
$i = 0;
while ($i < 256) {
	$a = "X\0" . string_byte_from_int($i);
	$j = 0;
	while ($j < 256) {
		$b = "X\0" . string_byte_from_int($j);
		if ((strcmp($a, $b) <=> 0) !== ($i <=> $j)) { return 1; }
		if ((strcasecmp($a, $b) <=> 0) !== (ascii_key($i) <=> ascii_key($j))) { return 2; }
		$j += 1;
	}
	$i += 1;
}
SCPP;
		foreach (['strcmp', 'strcasecmp'] as $name) {
			$source .= "echo ($name(\"\",\"\") <=> 0), ($name(\"a\",\"a\\0\") <=> 0), ($name(\"ab\",\"a\") <=> 0);";
			foreach (['"a"', '"a","b","c"'] as $args) {
				rejects(fn() => $prepare("echo $name($args); return 8;"), 'Argument count');
			}
			foreach (['7,"a"', '"a",7'] as $args) {
				rejects(fn() => $prepare("echo $name($args); return 8;"), 'requires string');
			}
		}
		$source .= 'echo (strcasecmp("A\0bCD","a\0Bcd") <=> 0), (strcasecmp("ab","ABc") <=> 0); return 8;';
		$fixtures['php-byte-compare'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source)), 'stdout_hex' => bin2hex('0-110-110-1')];
		$bounded = [
			['"x","y",0', 0, 0], ['"","a",0', 0, 0], ['"","",1', 0, 0],
			['"a","ab",1', 0, 0], ['"a","ab",2', -1, -1], ['"ab","a",' . $max, 1, 1],
			['"","x",' . $max, -1, -1], ['"same","same",' . $max, 0, 0],
			['"A","a",1', -1, 0], ['"a\0B","a\0b",2', 0, 0], ['"a\0B","a\0b",3', -1, 0],
			['"a\0c","A\0B",' . $max, 1, 1], ['"a\0","a",2', 1, 1],
			['string_byte_from_int(192),string_byte_from_int(224),1', -1, -1],
			['string_byte_from_int(255),string_byte_from_int(127),1', 1, 1],
		];
		$source = $expected = '';
		foreach (['strncmp', 'strncasecmp'] as $index => $name) {
			foreach ($bounded as $case) {
				$source .= 'echo (' . $name . '(' . $case[0] . ') <=> 0), ",";';
				$expected .= $case[1 + $index] . ',';
			}
			foreach (['"a","a",-1', '"","",' . $min] as $error => $args) {
				$fixtures["php-$name-negative-$error"] = ['cpp' => Lowered_Cpp_Program::standalone($prepare("echo $name($args); return 8;")),
					'catch_ValueError' => 'Byte comparison limit must be nonnegative', 'stdout_hex' => ''];
			}
			foreach (['"a","b"', '"a","b",1,true'] as $args) {
				rejects(fn() => $prepare("echo $name($args); return 8;"), 'Argument count');
			}
			rejects(fn() => $prepare("echo $name(\"a\",\"b\",\"1\"); return 8;"), 'requires int');
		}
		$fixtures['php-prefix-compare'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source . 'return 8;')),
			'stdout_hex' => bin2hex($expected)];
		$comparisons = [
			['"abc","bcXYZ",1', -1], ['"abc","bcXYZ",1,2', 0], ['"abc","bc",-2', 0],
			['"abc","a",-3', 1], ['"abc","",3', 0], ['"abc","a",4', -1],
			['"abc","a",-4', -1], ['"abc","x",0,0', 0], ['"abc","bQ",1,-1', 0],
			['"abc","x",1,-3', 0], ['"abc","x",4,-1', 0], ['"abc","x",4,1', -1],
			['"abc","x",' . $min, -1], ['"abc","x",' . $max, -1],
			['"abc","abc",0,' . $max, 0], ['"abc","x",0,' . $min, 0],
			['"abc","x",' . $min . ',' . $min, 0], ['"abc","abcd",0,' . $max, -1],
			['"","",0', 0], ['"","x",0', -1], ['"x","",0,1,true', 1],
			['"A\0b","a\0B",0,3,true', 0], ['"A\0b","a\0B",0,3,false', -1],
			['"a\0d","A\0C",0,3,true', 1], ['"a\0b","a\0c",0', -1],
			['string_byte_from_int(255),string_byte_from_int(127),0', 1],
			['string_byte_from_int(192),string_byte_from_int(224),0,1,true', -1],
			['"@","[",0,1,true', -1],
		];
		$source = '';
		$expected = '';
		foreach ($comparisons as [$args, $sign]) {
			$source .= 'echo (substr_compare(' . $args . ') <=> 0), ",";';
			$expected .= $sign . ',';
		}
		$fixtures['php-substr-compare'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source . 'return 8;')),
			'stdout_hex' => bin2hex($expected)];
		foreach (['"a","b"', '"a","b",0,1,false,0'] as $args) {
			rejects(fn() => $prepare("echo substr_compare($args); return 8;"), 'Argument count');
		}
		$cases = [
			['1234', '1,234'], ['1234,2', '1,234.00'], ['1234,2,",","_"', '1_234,00'],
			['1234.5', '1,235'], ['-1234.5,2', '-1,234.50'], ['999.995,2,",","_"', '1_000,00'],
			['-1.005,2', '-1.01'], ['-0.004,2', '0.00'], ['-0.0', '0'],
			['1450,-2', '1,500'], ['-1450,-2', '-1,500'], ['-1449.99,-2', '-1,400'],
			['49,-2', '0'], ['50,-2', '100'], ['-0.05,1', '-0.1'],
			['9007199254740993', '9,007,199,254,740,993'], [$max, '9,223,372,036,854,775,807'],
			[$min, '-9,223,372,036,854,775,808'], [$max . ',-19', '10,000,000,000,000,000,000'],
			[$min . ',-19', '-10,000,000,000,000,000,000'], [$max . ',' . $min, '0'],
			['1.0e308,' . $min, '0'], ['0.1,20', '0.10000000000000000555'],
			['1234567.5,2,"\0!","_\0"', "1_\0" . "234_\0" . "567\0!50"],
			['1234.5,2,"",""', '123450'], ['1234.0,0,"point","::"', '1::234'],
			['0.3,53', '0.29999999999999998889776975374843459576368331909179688'],
			['1.25,1100,".",""', '1.25' . str_repeat('0', 1098)],
		];
		$source = '$huge = 1.0e308; $inf = $huge * $huge; echo number_format($inf), "|", number_format(-$inf), "|", number_format($inf - $inf), "|";';
		$expected = 'inf|inf|nan|';
		foreach ($cases as [$args, $formatted]) {
			$source .= 'echo number_format(' . $args . '), "|";';
			$expected .= $formatted . '|';
		}
		$fixtures['php-number-format'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source . 'return 8;')),
			'stdout_hex' => bin2hex($expected)];
		foreach (['1', '0.5'] as $i => $number) {
			$fixtures['php-format-size-' . $i] = ['cpp' => Lowered_Cpp_Program::standalone($prepare("echo number_format($number,$max); return 8;")),
				'stdout_hex' => '', 'catch_length_error' => 'number_format_too_large'];
		}
		foreach (['', '0,2,"."', '0,2,".",",",0'] as $args) {
			rejects(fn() => $prepare("echo number_format($args); return 8;"), 'Argument count');
		}
		foreach (['true', '"123"', 'null'] as $arg) {
			rejects(fn() => $prepare("echo number_format($arg); return 8;"), 'Unsupported first argument type');
		}
		foreach (['1,"two"', '1,2,0,","', '1,2,".",false'] as $args) {
			rejects(fn() => $prepare("echo number_format($args); return 8;"), 'number_format argument');
		}
		rejects(fn() => $prepare('$v byte = 1; echo number_format($v); return 8;'), 'Unsupported first argument type');
	} else {
		foreach (['strcmp', 'strcasecmp'] as $name) {
			rejects(fn() => $prepare("echo $name(\"a\",\"b\"); return 8;"), 'Unknown function');
		}
		foreach (['strncmp', 'strncasecmp'] as $name) {
			rejects(fn() => $prepare("echo $name(\"a\",\"b\",1); return 8;"), 'Unknown function');
		}
		rejects(fn() => $prepare('echo substr_compare("abc","bc",1); return 8;'), 'Unknown function');
		rejects(fn() => $prepare('echo number_format(1); return 8;'), 'Unknown function');
	}
	foreach (['lcfirst', 'ucfirst', 'bin2hex', 'hex2bin'] as $name) {
		if ($flavor === flavor::php) {
			rejects(fn() => $prepare("echo $name(); return 8;"), 'Argument count');
			rejects(fn() => $prepare("echo $name(7); return 8;"), 'requires string');
		}
		else {
			rejects(fn() => $prepare("echo $name(\"abc\"); return 8;"), 'Unknown function');
		}
	}
	$classic = match ($flavor) {
		flavor::php => 'echo strpos("A😀B","B")+0, strrpos("a😀a","a")+0, (int)is_success(strpos("abc","x")), strrpos("ab","")+0, strtolower("ÉAb"), strtoupper("éAb"), str_repeat("x\0",2);',
		flavor::js => 'echo "A😀B".indexOf("B"), "a😀a".lastIndexOf("a"), "abc".indexOf("x"), "ab".lastIndexOf(""), "ÉAb".toLowerCase(), "éAb".toUpperCase(), "x\0".repeat(2);',
		flavor::cpp => 'echo "A😀B".find("B"), "a😀a".rfind("a"), "abc".find("x"), "ab".rfind(""), "ÉAb".to_lower(), "éAb".to_upper(), "x\0".repeat(2);',
	};
	$classic_cpp = Lowered_Cpp_Program::standalone($prepare($classic . 'return 8;'));
	$transform_names = match ($flavor) {
		flavor::php => ['strtolower', 'strtoupper'],
		flavor::js => ['toLowerCase', 'toUpperCase'],
		flavor::cpp => ['to_lower', 'to_upper'],
	};
	foreach ($transform_names as $name) {
		verify(str_contains($classic_cpp, $name . '('), 'Missing string adapter call: ' . $name);
	}
	verify(substr_count($classic_cpp, $flavor === flavor::php ? '::str_repeat(' : '::repeat(') === 1, 'Expected one repeat operation');
	$fixtures[$flavor->name . '-classic'] = ['cpp' => $classic_cpp,
		'stdout_hex' => bin2hex(($flavor === flavor::php ? "5502" : "55-12") . "ÉabéABx\0x\0")];
	[$first, $last] = match ($flavor) {
		flavor::php => ['strpos', 'strrpos'], flavor::cpp => ['find', 'rfind'], flavor::js => ['indexOf', 'lastIndexOf'],
	};
	$searches = [];
	foreach ([$first, $last] as $search) {
		foreach ([['"a\0a"', '"a"'], ['"a\0a"', '"\0"'], ['"é"', '""'], ['"x"', '"z"']] as [$value, $needle]) {
			$searches[] = $flavor === flavor::php ? "$search($value,$needle)" : "$value.$search($needle)";
		}
	}
	$expected = '0,1,0,-1,2,1,2,-1';
	if ($flavor === flavor::php) {
		$source = '';
		foreach ($searches as $i => $call) {
			$source .= '$pos' . $i . ' = ' . $call . '; if (is_success($pos' . $i . ')) { echo $pos' . $i . ' + 0; } else { echo "false"; } echo ",";';
		}
		$search = $prepare($source . 'return 8;');
		verify($search->file->main()->body()->statements[0]->type_def() === scpp\compiler\type_result_or_false_int64::instance(),
			'PHP byte search must infer the published carrier');
		$expected = '0,1,0,false,2,1,2,false,';
	}
	else {
		$search = $prepare('echo ' . implode(', ",", ', $searches) . '; return 8;');
	}
	$search_cpp = Lowered_Cpp_Program::standalone($search);
	verify(str_contains($search_cpp, '#include <scpp/' . $flavor->name . '/string.hpp>')
		&& str_contains($search_cpp, $flavor === flavor::php ? '::scpp::php::strpos(' : '::scpp::str::find(')
		&& str_contains($search_cpp, $last . '('), 'Byte search selected the wrong binding');
	$fixtures[$flavor->name . '-search'] = ['cpp' => $search_cpp, 'stdout_hex' => bin2hex($expected)];
	if ($flavor === flavor::php) {
		$source = <<<'SCPP'
function probe_search(string $s, string $n): void {
    if (take($first) = stripos($s, $n)) { echo $first; } else { echo "F"; }
    echo ",";
    if (take($last) = strripos($s, $n)) { echo $last; } else { echo "F"; }
    echo ",";
    $i = -strlen($s);
    while ($i <= strlen($s)) {
        if (take($forward) = stripos($s, $n, $i)) { echo $forward; } else { echo "F"; }
        echo ",";
        if (take($backward) = strripos($s, $n, $i)) { echo $backward; } else { echo "F"; }
        echo ",";
        $i += 1;
    }
}
SCPP;
		$expected = '';
		$literal = static function (string $bytes): string {
			$parts = [];
			foreach (str_split($bytes) as $byte) $parts[] = 'string_byte_from_int(' . ord($byte) . ')';
			return $parts ? implode(' . ', $parts) : '""';
		};
		foreach ([['', ''], ['', 'a'], ['ab', ''], ['AaAaA', 'aAa'], ['aaa', 'aAaA'], ['AbaBa', 'BA'],
			["Ab\0aB", "B\0A"], ["A\0", "\0"], ["\xc0a\xe0A", "\xe0a"], ["\xffA\xffa", "\xffa"]] as [$subject, $needle]) {
			$source .= 'probe_search(' . $literal($subject) . ',' . $literal($needle) . ');';
			$subject = strtolower($subject);
			$needle = strtolower($needle);
			foreach ([null, ...range(-strlen($subject), strlen($subject))] as $offset) {
				foreach (['strpos', 'strrpos'] as $find) {
					$answer = $offset === null ? $find($subject, $needle) : $find($subject, $needle, $offset);
					$expected .= ($answer === false ? 'F' : $answer) . ',';
				}
			}
		}
		$fixtures['php-ascii-search'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source . 'return 8;')), 'stdout_hex' => bin2hex($expected)];
		foreach (['stripos', 'strripos'] as $name) {
			foreach ([$minimum, $maximum] as $index => $offset) {
				$fixtures["php-$name-bound-$index"] = ['cpp' => Lowered_Cpp_Program::standalone($prepare("echo (int)is_success($name(\"abc\",\"\",$offset)); return 8;")),
					'stdout_hex' => '', 'catch_ValueError' => 'Search offset outside subject'];
			}
		}
	} else {
		foreach (['stripos', 'strripos'] as $name) {
			rejects(fn() => $prepare("echo $name(\"A\",\"a\"); return 8;"), 'Unknown function');
		}
	}
	$position_call = static fn(string $op, string $s, string $n, string $offset): string => $flavor === flavor::php
		? "$op($s,$n,$offset)" : "$s.$op($n,$offset)";
	// Columns give the first and last absolute byte positions, with -1 denoting a miss.
	$php = $flavor === flavor::php;
	$cases = [
		['"ababab"', '"ab"', '1', 2, $php ? 4 : 0], ['"ababab"', '"ab"', '0', 0, $php ? 4 : 0],
		['"ababab"', '"ab"', '6', -1, $php ? -1 : 4], ['""', '""', '0', 0, 0],
		['"ababab"', '""', '1', 1, $php ? 6 : 1], ['"aaa"', '"aa"', '1', 1, 1],
		['"é\0é"', '"é"', '1', 3, $php ? 3 : 0], ['"é\0é"', '"\0"', '2', 2, 2],
	];
	if ($flavor !== flavor::cpp) {
		$cases[] = ['"ababab"', '"ab"', '-3', $php ? 4 : 0, $php ? 2 : 0];
		$cases[] = ['"ababab"', '"ab"', '-4', $php ? 2 : 0, $php ? 2 : 0];
		$cases[] = ['"ababab"', '""', '-1', $php ? 5 : 0, $php ? 5 : 0];
		$cases[] = ['"ababab"', '"ab"', '-6', 0, 0];
	}
	if (!$php) {
		$cases[] = ['"ababab"', '""', $maximum, $flavor === flavor::js ? 6 : -1, 6];
		$cases[] = ['"ababab"', '"ab"', $maximum, -1, 4];
	}
	if ($flavor === flavor::js) $cases[] = ['"ababab"', '""', $minimum, 0, 0];
	$source = '';
	$expected = '';
	foreach ($cases as [$subject, $needle, $offset, $forward, $reverse]) {
		foreach ([$first => $forward, $last => $reverse] as $op => $answer) {
			$call = $position_call($op, $subject, $needle, $offset);
			$source .= $php ? 'if (take($pos) = ' . $call . ') { echo $pos + 0; } else { echo "false"; } echo ",";'
				: "echo $call, \",\";";
			$expected .= ($php && $answer === -1 ? 'false' : $answer) . ',';
		}
	}
	$fixtures[$flavor->name . '-search-offset'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source . 'return 8;')),
		'stdout_hex' => bin2hex($expected)];
	foreach ([$first, $last] as $op) {
		$invalid = match ($flavor) {
			flavor::php => [$minimum, $maximum, '-4', '4'], flavor::cpp => [$minimum, '-1'], flavor::js => [],
		};
		foreach ($invalid as $i => $offset) {
			$call = $position_call($op, '"abc"', '""', $offset);
			$expr = $php ? "(int)is_success($call)" : $call;
			$fixtures["{$flavor->name}-$op-position-error-$i"] = ['cpp' => Lowered_Cpp_Program::standalone($prepare("echo $expr; return 8;")),
				'catch_ValueError' => $php ? 'Search offset outside subject' : 'Search position must be nonnegative', 'stdout_hex' => ''];
		}
	}
	$repeat = static fn(string $value, string $count): string => $flavor === flavor::php
		? "str_repeat($value, $count)" : "$value.repeat($count)";
	$empty_repeats = 'echo "[",' . $repeat('"abc"', '0') . ', ' . $repeat('""', '2') . ', "]"; return 8;';
	$fixtures[$flavor->name . '-repeat-empty'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($empty_repeats)),
		'stdout_hex' => bin2hex('[]')];
	foreach ([['-1', 'invalid_argument', 'negative_string_repeat'], ['9223372036854775807', 'length_error', 'string_repeat_too_large']] as [$n, $exception, $message]) {
		$fixtures[$flavor->name . '-repeat-' . $exception] = ['cpp' => Lowered_Cpp_Program::standalone($prepare(
			'echo ' . $repeat('"ab"', $n) . '; return 8;')), 'stdout_hex' => '', 'catch_' . $exception => $message];
	}
	$i = $flavor === flavor::php ? '$i' : 'i';
	$counter = match ($flavor) {
		flavor::cpp => 'int i = 0;', flavor::php => '$i int = 0;', flavor::js => 'let i: int = 0;',
	};
	$trim_names = match ($flavor) {
		flavor::php => ['trim', 'ltrim', 'rtrim'], flavor::js => ['trim', 'trimStart', 'trimEnd'],
		flavor::cpp => ['trim', 'trim_start', 'trim_end'],
	};
	$trim_call = static fn(string $name, string $value): string => $flavor === flavor::php
		? "$name($value)" : "$value.$name()";
	$trim_output = 'echo ' . implode(', "|", ', array_map(static fn($name) => $trim_call($name, $s), $trim_names)) . ';';
	$concat = $flavor === flavor::php ? '.' : '+';
	$byte = "string_byte_from_int($i)";
	$trim_source = $local . $counter . "while ($i < 256) { $s = $byte $concat " . '"A\0B"' . " $concat $byte;"
		. $trim_output . "$i += 1; }";
	$expected = '';
	$mask = " \t\n\r\v" . ($flavor === flavor::php ? "\0" : "\f");
	$oracle = static fn(string $v): string => trim($v, $mask) . '|' . ltrim($v, $mask) . '|' . rtrim($v, $mask);
	for ($n = 0; $n < 256; ++$n) {
		$expected .= $oracle(chr($n) . "A\0B" . chr($n));
	}
	foreach (['""' => '', '" \t\r\n "' => " \t\r\n ", '"\0 A \0"' => "\0 A \0",
		'" long unchanged UTF-8 string "' => ' long unchanged UTF-8 string '] as $literal => $value) {
		$trim_source .= "$s = $literal;" . $trim_output;
		$expected .= $oracle($value);
	}
	$fixtures[$flavor->name . '-trim'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($trim_source . 'return 8;')),
		'stdout_hex' => bin2hex($expected)];
	if ($flavor === flavor::php) {
		$masked = 'echo trim($s,$m), "|", ltrim($s,$m), "|", rtrim($s,$m);';
		$source = $counter . 'while ($i < 256) { $m = string_byte_from_int($i); $s = $m . "A\0B" . $m; '
			. $masked . ' $i += 1; }';
		$expected = '';
		for ($n = 0; $n < 256; ++$n) {
			$m = chr($n);
			$v = $m . "A\0B" . $m;
			$expected .= trim($v, $m) . '|' . ltrim($v, $m) . '|' . rtrim($v, $m);
		}
		foreach ([
			['" a "', '""', ' a | a | a '], ['""', '"x"', '||'],
			['"a..b..z"', '"a..z"', 'b|b..z|a..b'],
			['"..a.."', '".."', 'a|a..|..a'], ['"aaa"', '"aa"', '||'],
			['"\0xA\0Bx\0"', '"\0x"', "A\0B|A\0Bx\0|\0xA\0B"],
			['string_byte_from_int(255) . "a" . string_byte_from_int(128)', 'string_byte_from_int(128) . string_byte_from_int(255)',
				"a|a\x80|\xffa"],
		] as [$subject, $set, $result]) {
			$source .= '$s = ' . $subject . '; $m = ' . $set . '; ' . $masked;
			$expected .= $result;
		}
		$fixtures['php-trim-mask'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source . 'return 8;')),
			'stdout_hex' => bin2hex($expected)];
		foreach ($trim_names as $name) rejects(fn() => $prepare("echo $name(\"x\",\"x\",\"x\");return 8;"), 'Argument count');
	}
	$bytes = $counter . "while ($i < 256) { echo string_byte_from_int($i); $i += 1; } return 8;";
	$fixtures[$flavor->name . '-all-bytes'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($bytes)),
		'stdout_hex' => bin2hex(implode('', array_map(chr(...), range(0, 255))))];
	foreach ([-1, 256] as $value) {
		$fixtures[$flavor->name . '-invalid-' . $value] = [
			'cpp' => Lowered_Cpp_Program::standalone($prepare("echo string_byte_from_int($value); return 8;")),
			'stdout_hex' => '', 'catch_invalid_argument' => 'Byte value must be between 0 and 255',
		];
	}
	rejects(fn() => $prepare('echo string_byte_from_int("65"); return 8;'), 'requires int64');
	$namespaced = 'namespace App { use function strlen as bytes; echo strlen("é"), bytes("x"); return 8; }';
	$fixtures[$flavor->name . '-namespace'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($namespaced)), 'stdout_hex' => bin2hex('21')];
	foreach (['strlen()' => 'Argument count', 'strlen("x","y")' => 'Argument count', 'strlen(1)' => 'requires string'] as $call => $error) {
		rejects(fn() => $prepare("echo $call; return 8;"), $error);
	}

	$dir = sys_get_temp_dir() . '/scpp-strlen-' . bin2hex(random_bytes(8));
	mkdir($dir);
	try {
		$lib = "$dir/lib." . $flavor->source_extension();
		file_put_contents("$dir/module.json", '{}');
		$word_length = $flavor === flavor::php ? 'strlen(strlen_source())' : 'strlen(word())';
		file_put_contents("$dir/main." . $flavor->source_extension(), 'echo string_byte_from_int(' . $word_length . '), (int)' . $method('contains', 'word()', '"中"')
			. ', (int)' . $method('ends_with', 'word()', '"😀"') . '; return 8;');
		$function = static fn(string $type, string $name, string $body) => ($flavor === flavor::cpp
			? "$type $name()" : "function $name(): $type") . '{' . $body . '}';
		$valid = $function('string', 'word', 'echo "X"; return "é中😀";');
		$producer = $flavor === flavor::php ? $function('string', 'strlen_source', 'return word();') : '';
		$compiler = new Project_Compiler();
		$session = null;
		$root = null;
		$revision = time();
		foreach ([$valid, $function('int', 'word', 'return 2;'), 'retry', null,
			$valid . $function('int', 'strlen', 'return 1;'), $valid, 'add_shadow', 'retry', 'remove_shadow', 'shadow_byte', 'retry', 'remove_shadow'] as $step => $body) {
			if ($body !== 'retry') {
				if ($body === 'shadow_byte' || $body === 'add_shadow') {
					$name = $body === 'shadow_byte' ? 'string_byte_from_int' : 'strlen';
					file_put_contents("$dir/shadow." . $flavor->source_extension(), $function('int', $name, 'return 1;'));
				}
				elseif ($body === 'remove_shadow') {
					unlink("$dir/shadow." . $flavor->source_extension());
				}
				elseif ($body === null) {
					unlink($lib);
				}
				else {
					$input = $producer;
					if ($step === 1 && $flavor === flavor::php) $input = $function('int', 'strlen_source', 'return word();');
					if ($step === 5 && $flavor === flavor::php) $input = $function('mixed', 'strlen_source', 'return word();');
					file_put_contents($lib, $body . $input);
					touch($lib, ++$revision);
				}
				$session = $compiler->frontend($dir, $session);
			}
			$root ??= $session->entry->entry->ast;
			verify($session->entry->entry->ast === $root, 'Unchanged caller was reparsed');
			$files = $session->files();
			$sources = array_map(static fn($file) => $file->source(), $files);
			$fresh = static fn() => (new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target);
			if (in_array($step, [1, 2, 3, 4, 6, 7, 9, 10], true)) {
				$error = match ($step) {
					3 => 'Unknown function', 4, 6, 7, 9, 10 => 'Argument count', default => 'requires string',
				};
				rejects(fn() => Incremental_Preparation::prepare($session, $target), $error);
				rejects($fresh, $error);
				continue;
			}
			Incremental_Preparation::prepare($session, $target);
			$code = Lowered_Cpp_Program::emit(new prepared_program($session->entry_key(), $files, new prepared_entry($root, $target), $session))->files;
			verify($code === Lowered_Cpp_Program::emit($fresh())->files, 'Incremental and fresh unary function lowering differ');
			$fixtures[$flavor->name . '-incremental-' . $step] = ['files' => $code, 'stdout_hex' => bin2hex("X\x09X1X1")];
		}
	}
	finally {
		foreach (glob($dir . '/*') as $file) {
			unlink($file);
		}
		rmdir($dir);
	}
}
// An unchanged JS caller switches between namespace and member as a source unit changes.
$dir = sys_get_temp_dir() . '/scpp-string-namespace-' . bin2hex(random_bytes(8));
mkdir($dir);
try {
	file_put_contents("$dir/module.json", '{}');
	file_put_contents("$dir/main.js", 'echo (int)Box.includes("a"), (int)\Box.includes("a"); return 8;');
	file_put_contents("$dir/lib.js", 'namespace Box { function includes(s: string): bool { return false; } }');
	$session = null;
	$compiler = new Project_Compiler();
	foreach ([false, true, false] as $step => $shadow) {
		if ($shadow) {
			file_put_contents("$dir/value.js", 'const Box: string = "abc";');
		}
		elseif ($step !== 0) {
			unlink("$dir/value.js");
		}
		$session = $compiler->frontend($dir, $session);
		Incremental_Preparation::prepare($session, $target);
		$files = $session->files();
		$program = new prepared_program($session->entry_key(), $files, new prepared_entry($session->entry->entry->ast, $target), $session);
		$code = Lowered_Cpp_Program::emit($program)->files;
		$fresh = (new Program_Frontend())->prepare_sources($session->entry_key(), array_map(static fn($f) => $f->source(), $files), $target);
		verify($code === Lowered_Cpp_Program::emit($fresh)->files, 'Namespace/member incremental selection differs from fresh');
		$fixtures['js-qualifier-' . $step] = ['files' => $code, 'stdout_hex' => bin2hex($shadow ? '10' : '00')];
	}
	file_put_contents("$dir/nested.js", 'namespace Box.Inner { function ping(): int { return 17; } }');
	file_put_contents("$dir/main.js", 'echo Box.Inner.ping(); return 8;');
	foreach (['clean', 'shadow', 'retry', 'recover'] as $step) {
		if ($step === 'shadow') {
			file_put_contents("$dir/value.js", 'const Box: string = "abc";');
		}
		if ($step === 'recover') {
			unlink("$dir/value.js");
		}
		$session = $compiler->frontend($dir, $session);
		$files = $session->files();
		$fresh = static fn() => (new Program_Frontend())->prepare_sources($session->entry_key(),
			array_map(static fn($f) => $f->source(), $files), $target);
		if ($step === 'shadow' || $step === 'retry') {
			rejects(fn() => Incremental_Preparation::prepare($session, $target), 'Member reads');
			rejects($fresh, 'Member reads');
			continue;
		}
		Incremental_Preparation::prepare($session, $target);
		$program = new prepared_program($session->entry_key(), $files, new prepared_entry($session->entry->entry->ast, $target), $session);
		$code = Lowered_Cpp_Program::emit($program)->files;
		verify($code === Lowered_Cpp_Program::emit($fresh())->files, 'Nested namespace recovery differs from fresh');
		$fixtures['js-nested-' . $step] = ['files' => $code, 'stdout_hex' => bin2hex('17')];
	}
}
finally {
	foreach (glob($dir . '/*') as $file) {
		unlink($file);
	}
	rmdir($dir);
}
if (isset($argv[1])) {
	file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
}
echo "Unary byte functions, admission and incremental recovery passed\n";
