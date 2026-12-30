<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{carrier_storage, lowered_layout, flavor, source_file, Source_Frontend, entry_target, Lowered_Cpp_Program, Lowered_Declarations, diagnostic, diagnostic_group,
	Incremental_Project, type_availability, Program_Preparation, Symbol_Publication, type_registry};

function verify(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

/** Require semantic diagnostics before native compilation. */
function rejects(Closure $action, string $message): void
{
	try {
		$action();
	}
	catch (diagnostic|diagnostic_group $error) {
		verify(str_contains($error->getMessage(), $message), $error->getMessage());
		return;
	}
	throw new RuntimeException('Expected diagnostic: ' . $message);
}

/** Read only emitted native artifacts for incremental/fresh equivalence. @return string[] */
function artifacts(string $directory): array /** array<string,string> */
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $item) {
		$path = $item->getPathname();
		if (in_array(pathinfo($path, PATHINFO_EXTENSION), ['cpp', 'hpp'], true)) {
			$files[substr($path, strlen($directory) + 1)] = file_get_contents($path);
		}
	}
	ksort($files);
	return $files;
}

/** Remove the isolated proof tree, including emitted bundles. */
function remove_tree(string $path): void
{
	foreach (new DirectoryIterator($path) as $item) {
		if (!$item->isDot()) {
			$item->isDir() ? remove_tree($item->getPathname()) : unlink($item->getPathname());
		}
	}
	rmdir($path);
}


$fixtures = [];
$widths = ['int8' => [-128, 127], 'int16' => [-32768, 32767], 'int32' => [-2147483648, 2147483647],
	'uint16' => [0, 65535], 'uint32' => [0, 4294967295]];
foreach (['int64' => 63, 'byte' => 8, 'int8' => 7, 'int16' => 15, 'int32' => 31, 'uint16' => 16, 'uint32' => 32] as $name => $bits) {
	$type = type_registry::resolve($name);
	verify($type->integer_value_bits() === $bits && Lowered_Declarations::integer_word_storage($type) === 'i64', 'Wrong signed-word range for ' . $name);
	verify(Lowered_Declarations::subword_integer($type) === ($bits < 63), 'Wrong subword range for ' . $name);
}
verify(Lowered_Declarations::integer_word_storage(type_registry::resolve('bool')) === null, 'Boolean storage acquired an integer domain');
foreach (['int8' => 'i8', 'int16' => 'i16', 'int32' => 'i32', 'uint16' => 'u16', 'uint32' => 'u32'] as $name => $word) {
	$payload = type_registry::resolve($name);
	$nullable = type_registry::specialize('nullable', $payload);
	verify($nullable !== null && $nullable->operand_payload() === $payload && $nullable->supports_instance_field(),
		'Missing nullable field capability for ' . $name);
	$layout = carrier_storage::direct_name($nullable);
	verify($layout === 'ir_nullable_' . $word && lowered_layout::scalar_carrier($layout)->fields === ['present' => 'u8', 'payload' => $word],
		'Wrong nullable layout for ' . $name);
}
$unsigned_word = type_registry::resolve('uint64');
if ($unsigned_word !== null) {
	verify(type_registry::required_module('uint64') === 'runtime-numeric', 'Published uint64 transport requires the numeric module');
	verify($unsigned_word->integer_value_bits() === 64 && Lowered_Declarations::integer_word_storage($unsigned_word) === 'u64',
		'Unsigned word transport must preserve values beyond the signed domain');
}
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$var = static fn(string $name): string => ($flavor === flavor::php ? '$' : '') . $name;
	$decl = static fn(string $type, string $name, string $value): string => match ($flavor) {
		flavor::php => '$' . "$name $type=$value;", flavor::cpp => "$type $name=$value;",
		flavor::js => "let $name:$type=$value;",
	};
	$fn = static fn(string $name, string $type, string $body): string =>
		($flavor === flavor::cpp ? "$type $name()" : "function $name():$type") . '{' . $body . '}';
	$prepare = static function (string $code, bool $enabled = true, bool $general_api = false) use ($flavor) {
		$publication = new Symbol_Publication();
		$file = (new Source_Frontend())->collect(new source_file('widths', $code, $flavor), $publication,
			new type_availability($enabled ? ['runtime-numeric'] : [], $general_api));
		return Program_Preparation::prepare('entry', ['entry' => $file], new entry_target(31),
			$publication->publish(['entry' => $file]))->entry;
	};
	if ($flavor === flavor::php && $unsigned_word !== null) {
		$source = <<<'PHS'
function maximum(): int { return 4294967295; }
$small byte = 255;
$signed int = -9223372036854775808;
$narrow uint32 = (uint32)maximum();
$wide uint64 = stable_hash_string_u64("");
echo (int)$small, ":", $signed, ":", (int)$narrow, ":", $wide, ":";
$wide = stable_hash_string_u64("A\0B");
echo $wide;
return 8;
PHS;
		$fixtures['php_integer_word_boundary'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source, general_api: true)),
			'stdout_hex' => bin2hex('255:-9223372036854775808:4294967295:14695981039346656037:18087187388830272498')];
	}
	if ($flavor === flavor::php) {
		$bad = 'function bad(): int { echo "bad|"; return 32768; }';
		$argument = $bad . <<<'PHS'
function later(): int { echo "later|"; return 1; }
function accept(int16 $value, int $later): void { echo "body|"; }
accept(bad(), later());
return 8;
PHS;
		$result = $bad . <<<'PHS'
function narrow(): int16 { return bad(); }
echo (int)narrow(), "returned|";
return 8;
PHS;
		foreach (['argument' => $argument, 'return' => $result] as $boundary => $source) {
			$fixtures['php_integer_' . $boundary . '_overflow'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($source)),
				'stdout_hex' => bin2hex('bad|'), 'catch_out_of_range' => true];
		}
		rejects(fn() => $prepare('function bind(int32 &$v):void{} $v int16=8;bind($v);return 8;'), 'exact storage type');
	}
	$code = '';
	$expected = '';
	foreach ($widths as $type => [$minimum, $maximum]) {
		verify(type_registry::required_module($type) === 'runtime-numeric', 'Wrong module owner');
		rejects(fn() => $prepare($decl($type, 'x', '1') . 'return 8;', false), 'requires module runtime-numeric');
		if ($flavor === flavor::php) {
			foreach (["?$type", "nullable<$type>", "result<?$type>"] as $shape) {
				$probe = $fn('probe', $shape, 'return null;') . 'return 8;';
				rejects(fn() => $prepare($probe, false), 'requires module runtime-numeric');
				$prepare($probe);
			}
		}
		foreach ([$maximum + 1] as $bad) {
			rejects(fn() => $prepare($decl($type, 'x', (string)$bad) . 'return 8;'), 'outside ' . $type);
		}
		$x = $var('x');
		$body = $decl($type, 'x', (string)$minimum) . 'echo (int)' . $x . ',"|";'
			. $x . '=(' . $type . ')' . $maximum . ';echo (int)' . $x . ',"|";'
			. $x . '=(' . $type . ')8;';
		foreach (['+=2', '-=3', '*=4', '/=3', '%=4', '<<=2', '>>=1', '|=8', '&=10', '^=2'] as $operation) {
			$body .= $x . $operation . ';';
		}
		$body .= 'echo (int)' . $x . ',"|";' . $x . '++;' . $x . '--;'
			. 'echo (int)(-' . $x . '), "|";return;';
		$code .= $fn('test_' . $type, 'void', $body) . 'test_' . $type . '();';
		$negative = $minimum < 0 ? -8 : $maximum - 7;
		$expected .= "$minimum|$maximum|8|$negative|";
	}
	// Every available integer pair: same identity preserves it, other admitted pairs execute in int64.
	$types = array_merge(['int64', 'uint8'], array_keys($widths));
	foreach ($types as $left) foreach ($types as $right) {
		$unsignedPair = str_starts_with($left, 'u') && str_starts_with($right, 'u') && $left !== $right;
		$code .= 'echo (int)((' . $left . ')8 === (' . $right . ')8),"|";';
		$expected .= ($left === $right ? '1' : '0') . '|';
		if ($unsignedPair) {
			foreach (['+', '-', '*', '/', '%', '&', '|', '^', '==', '<', '<=>'] as $op) {
				rejects(fn() => $prepare("echo (int)(($left)8 $op ($right)2);return 8;"), 'Unsupported');
			}
			rejects(fn() => $prepare($decl($left, 'x', '8') . $var('x') . "+=($right)2;return 8;"), 'Unsupported');
			// Explicit conversions remain available even where operator promotion is deferred.
			$name = 'unsigned_' . $left . '_to_' . $right;
			$code .= $fn($name, $left, 'return 8;')
				. $decl($right, $name, $name . '()') . 'echo (int)' . $var($name) . ',"|";';
			$expected .= '8|';
			continue;
		}
		foreach (['+', '-', '*'] as $operator) {
			$expr = "(($left)8 $operator ($right)2)";
			$inferred = match ($flavor) {
				flavor::php => '$result=' . $expr . ';',
				flavor::cpp => 'auto result=' . $expr . ';',
				flavor::js => 'let result=' . $expr . ';',
			};
			$probe = $prepare($inferred . 'return 8;');
			verify($probe->body()->statements[0]->type_def() === type_registry::resolve($left === $right ? $left : 'int64'),
				'Wrong retained promotion identity for ' . $expr);
		}
		$code .= 'echo (int)((' . $left . ')8 + (' . $right . ')2),"|";';
		$expected .= '10|';
		$code .= 'echo (int)((' . $left . ')8 <=> (' . $right . ')2),"|";';
		$expected .= '1|';
		// Dynamic conversion dispatch must choose the real source representation.
		$name = 'from_' . $left . '_to_' . $right;
		$code .= $fn($name, $left, 'return 8;')
			. $decl($right, $name, $name . '()') . 'echo (int)' . $var($name) . ',"|";';
		$expected .= '8|';
	}
	$code .= $decl('uint16', 'product', '65535') . $var('product') . '*=(' . 'uint16)65535;'
		. 'echo (int)' . $var('product') . ',"|";'
		. 'echo (int)((uint16)65535*(uint16)65535),"|";';
	$expected .= '1|1|';
	$entry = $prepare($code . 'return 8;');
	$before = serialize($entry);
	$cpp = Lowered_Cpp_Program::standalone($entry);
	verify(serialize($entry) === $before, 'Lowering changed retained facts');
	$fixtures[$flavor->name] = ['cpp' => $cpp, 'stdout_hex' => bin2hex($expected)];
	// Runtime checked narrowing must leave the destination unchanged on failure.
	foreach (['int8' => 128, 'int16' => 32768, 'int32' => 2147483648, 'uint16' => 65536, 'uint32' => 4294967296] as $type => $bad) {
		$source = $fn('bad', 'int', 'return ' . $bad . ';') . $decl($type, 'x', '1')
			. $var('x') . '+=bad();return 8;';
		$fixtures[$flavor->name . '_overflow_' . $type] = [
			'cpp' => Lowered_Cpp_Program::standalone($prepare($source)), 'stdout_hex' => '', 'catch_out_of_range' => true];
	}

	foreach ($widths as $type => [$minimum, $maximum]) {
		$source = $fn('below', 'int', 'return ' . ($minimum - 1) . ';')
			. $decl($type, 'x', 'below()') . 'return 8;';
		$fixtures[$flavor->name . '_negative_' . $type] = [
			'cpp' => Lowered_Cpp_Program::standalone($prepare($source)), 'stdout_hex' => '', 'catch_out_of_range' => true];
		$source = $fn('number', 'float', 'return 12.75;') . $decl($type, 'x', 'number()')
			. $decl($type, 'b', 'true') . 'echo (int)' . $var('x') . ',(int)' . $var('b') . ';return 8;';
		$fixtures[$flavor->name . '_float_' . $type] = [
			'cpp' => Lowered_Cpp_Program::standalone($prepare($source)), 'stdout_hex' => bin2hex('121')];
	}
	$static_field = static fn(string $type, string $name, string $literal): string => match ($flavor) {
		flavor::cpp => "static $type $name = $literal;",
		flavor::php => 'public static ' . $type . ' $' . "$name = $literal;",
		flavor::js => "static $name: $type = $literal;",
	};
	$static_name = static fn(string $name): string => match ($flavor) {
		flavor::cpp => 'Meter::' . $name,
		flavor::php => 'Meter::$' . $name,
		flavor::js => 'Meter.' . $name,
	};
	$width_properties = '';
	$static_reads = '';
	$static_expected = '';
	foreach ($widths as $type => [$minimum, $maximum]) {
		$literal = (string)($minimum < 0 ? $minimum : $maximum);
		$name = 'stored_' . $type;
		$width_properties .= $static_field($type, $name, $literal);
		$static_reads .= 'echo (int)' . $static_name($name) . ',"|";';
		$static_expected .= $literal . '|';
	}
	$level = $static_name('stored_int16');
	$count = $static_name('stored_uint32');
	$static_use = $static_reads . "$level=(int16)4;$level+=8;$level^=3;$level<<=1;++$level;$level--;"
		. "for (;$level<32;++$level) {} $count++;echo (int)$level,\":\",(int)$count;return 8;";
	$fixtures[$flavor->name . '_static'] = [
		'cpp' => Lowered_Cpp_Program::standalone($prepare('struct Meter {' . $width_properties . '} ' . $static_use)),
		'stdout_hex' => bin2hex($static_expected . '32:0'),
	];
	$bad_static = 'struct Meter {' . $static_field('int16', 'stored_int16', '32767') . '} '
		. $fn('delta', 'int', 'echo "rhs|"; return 1;')
		. "try { $level+=delta(); } finally { echo (int)$level; } return 8;";
	$fixtures[$flavor->name . '_static_overflow'] = [
		'cpp' => Lowered_Cpp_Program::standalone($prepare($bad_static)),
		'stdout_hex' => bin2hex('rhs|32767'), 'catch_out_of_range' => true,
	];

	$field = static fn(string $type, string $name): string => match ($flavor) {
		flavor::cpp => "$type $name = 7;",
		flavor::php => 'public ' . $type . ' $' . "$name = 7;",
		flavor::js => "$name: $type = 7;",
	};
	$meter = match ($flavor) {
		flavor::cpp => 'Meter meter;',
		flavor::php => '$meter Meter;',
		flavor::js => 'let meter: Meter;',
	};
	$access = $flavor === flavor::js ? '.' : '->';
	$fields = '';
	$field_compounds = '';
	$field_results = '';
	foreach (['byte', ...array_keys($widths)] as $type) {
		$name = 'field_' . $type;
		$target = $var('meter') . $access . $name;
		$fields .= $field($type, $name);
		$field_compounds .= "$target+=5;$target^=3;$target<<=1;$target++;echo (int)$target,\"|\";";
		$field_results .= '31|';
	}
	$fixtures[$flavor->name . '_instance_compounds'] = [
		'cpp' => Lowered_Cpp_Program::standalone($prepare('struct Meter {' . $fields . '} ' . $meter . $field_compounds . 'return 8;')),
		'stdout_hex' => bin2hex($field_results),
	];
	if ($flavor === flavor::php) {
		$replace_receiver = <<<'PHS'
class OwnedMeter {
	public int16 $level = 7;
	public function __destruct() { echo "drop=", (int)$this->level, "|"; }
}
function replace_owned_meter(OwnedMeter &$meter): int {
	echo "replace|";
	$meter = new OwnedMeter();
	return 5;
}
class Meter {
	public int16 $level = 7;
}
function mutate_meter(Meter &$meter, int $delta, bool $write_old): int {
	echo "rhs|";
	if ($write_old) { $meter->level = (int16)100; }
	$meter = new Meter();
	return $delta;
}
{
	$owned = new OwnedMeter();
	$owned->level += replace_owned_meter($owned);
}
$meter = new Meter();
$saved = $meter;
$meter->level += mutate_meter($meter, 5, true);
echo (int)$saved->level, ":", (int)$meter->level, "|";
$saved = $meter;
$saved->level = (int16)32767;
try {
	$meter->level += mutate_meter($meter, 1, false);
} finally {
	echo (int)$saved->level, ":", (int)$meter->level;
}
return 8;
PHS;
		$fixtures['php_instance_compound_lifetime'] = [
			'cpp' => Lowered_Cpp_Program::standalone($prepare($replace_receiver)),
			'stdout_hex' => bin2hex('replace|drop=12|drop=7|rhs|12:7|rhs|32767:7'),
			'catch_out_of_range' => true,
		];
	}

	// Independent retained projects, signature edits, deletion, failure retries and module changes.
	$directory = sys_get_temp_dir() . '/scpp-widths-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try {
		$stamp = time();
		$wide_call = $flavor === flavor::php && $unsigned_word !== null;
		$manifest = static function (bool $enabled) use ($directory, $flavor, $wide_call, &$stamp): void {
			file_put_contents($directory . '/module.json', json_encode(['sources' => ['main.' . $flavor->source_extension(), 'provider.' . $flavor->source_extension()],
				'general_api' => $wide_call, 'dependencies' => ['runtime' => ['modules' => $enabled ? ['numeric'] : []]]]));
			touch($directory . '/module.json', ++$stamp);
		};
		$manifest(true);
		file_put_contents($directory . '/main.' . $flavor->source_extension(),
			$decl('int16', 'x', '8') . $var('x') . '+=value();echo (int)' . $var('x') . ';return 8;');
		$path = $directory . '/provider.' . $flavor->source_extension();
		$project = new Incremental_Project($directory, $directory . '/out', new entry_target(31));
		foreach (['int8', 'uint32', 'bool', '', 'int32'] as $index => $type) {
			file_put_contents($path, $type === '' ? '' : $fn('value', $type, 'return ' . ($type === 'bool' ? 'true' : '2') . ';'));
			touch($path, ++$stamp);
			$fresh = new Incremental_Project($directory, $directory . '/fresh', new entry_target(31));
			if ($type === 'bool' || $type === '') {
				$message = $type === '' ? 'value' : 'Unsupported';
				rejects(fn() => $project->run(), $message);
				rejects(fn() => $project->run(), $message);
				rejects(fn() => $fresh->run(), $message);
				continue;
			}
			$project->run();
			$fresh->run();
			verify(artifacts($directory . '/out') === artifacts($directory . '/fresh'), 'Recovery differs from fresh');
			$fixtures[$flavor->name . '_recovery_' . $index] = ['files' => artifacts($directory . '/out'), 'stdout_hex' => bin2hex('10')];
			verify($project->run()['preparation']['prepared'] === 0, 'No-op prepared bodies');
		}
		$manifest(false);
		$disabled = new Incremental_Project($directory, $directory . '/disabled', new entry_target(31));
		rejects(fn() => $disabled->run(), 'requires module runtime-numeric');
		rejects(fn() => $project->run(), 'requires module runtime-numeric');
		$manifest(true);
		$project->run();
		$fresh = new Incremental_Project($directory, $directory . '/fresh', new entry_target(31));
		$fresh->run();
		verify(artifacts($directory . '/out') === artifacts($directory . '/fresh'), 'Module recovery differs from fresh');
		verify(!$disabled->session()->type_availability->allows('runtime-numeric'), 'Independent session changed');

		$main = $directory . '/main.' . $flavor->source_extension();
		$round_trip = match ($flavor) {
			flavor::cpp => 'uint32 bounce(uint32 v) { return v; }',
			flavor::php => 'function bounce(uint32 $v): uint32 { return $v; }',
			flavor::js => 'function bounce(v: uint32): uint32 { return v; }',
		};
		$entry = $fn('maximum', 'int', 'return 4294967295;') . 'echo (int)bounce(maximum());';
		$expected_call = '4294967295';
		if ($wide_call) {
			$round_trip .= 'function bounce_wide(uint64 $v): uint64 { return $v; }';
			$entry .= '$wide uint64=bounce_wide(stable_hash_string_u64(""));'
				. '$hits hash<bool,uint64>=[];$hits[$wide]=true;'
				. '$hits[stable_hash_string_u64("other")]=false;'
				. 'echo ":", $wide, ":", (int)$hits[stable_hash_string_u64("")], ":", (int)$hits[stable_hash_string_u64("other")], ":", count($hits);';
			$expected_call .= ':14695981039346656037:1:0:2';
		}
		file_put_contents($main, $entry . 'return 8;');
		touch($main, ++$stamp);
		file_put_contents($path, str_replace('uint32', 'int16', $round_trip));
		touch($path, ++$stamp);
		$project->run();
		$before = artifacts($directory . '/out');
		file_put_contents($path, '');
		touch($path, ++$stamp);
		rejects(fn() => $project->run(), 'bounce');
		file_put_contents($path, $round_trip);
		touch($path, ++$stamp);
		$project->run();
		$fresh->run();
		$after = artifacts($directory . '/out');
		verify($after !== $before && $after === artifacts($directory . '/fresh'), 'Call signature recovery differs from fresh');
		$fixtures[$flavor->name . '_integer_value_call'] = ['files' => $after, 'stdout_hex' => bin2hex($expected_call)];

		if ($flavor === flavor::php) {
			// Widening normalized operands uses the common word directly.
			$main = $directory . '/main.phs';
			file_put_contents($main, '$left int16=4;$right int32=6;echo $left+$right;return 8;');
			touch($main, ++$stamp);
			$project->run();
			$fresh->run();
			$widened = artifacts($directory . '/out');
			verify($widened === artifacts($directory . '/fresh'), 'Widening edit differs from fresh');
			$units = array_filter($widened, static fn(string $path): bool => str_ends_with($path, '/main.cpp'), ARRAY_FILTER_USE_KEY);
			verify(count($units) === 1, 'Expected one emitted main unit');
			$unit = reset($units);
			verify(str_contains($unit, 'const int64_t ') && str_contains($unit, 'INT64_C(4) + INT64_C(6)'),
				'Expected one direct widened word calculation');
			verify(!str_contains($unit, 'scpp::int64') || str_contains($unit, '#include <scpp/core/scalars.hpp>'),
				'An explicit core alias still requires its header');
			$fixtures['php_widening_include'] = ['files' => $widened, 'stdout_hex' => bin2hex('10')];
		}

		$global = static fn(string $type, string $name, string $literal): string => match ($flavor) {
			flavor::cpp => "global $type $name = $literal;",
			flavor::php => 'global $' . "$name $type = $literal;",
			flavor::js => "global let $name: $type = $literal;",
		};
		$main = $directory . '/main.' . $flavor->source_extension();
		$declarations = '';
		$reads = '';
		$expected_globals = '';
		foreach ($widths as $type => [$minimum, $maximum]) {
			$literal = (string)($minimum < 0 ? $minimum : $maximum);
			$name = 'stored_' . $type;
			$declarations .= $global($type, $name, $literal);
			$reads .= 'echo (int)' . $var($name) . ',"|";';
			$expected_globals .= $literal . '|';
		}
		file_put_contents($main, $reads . 'return 8;');
		touch($main, ++$stamp);
		file_put_contents($path, $declarations);
		touch($path, ++$stamp);
		$project->run();
		$good_globals = artifacts($directory . '/out');
		foreach ([['32768', 'outside int16'], ['true', 'requires an integer literal'], ['1.5', 'requires an integer literal']] as [$literal, $message]) {
			file_put_contents($path, $global('int16', 'unused_width', $literal) . $declarations);
			touch($path, ++$stamp);
			rejects(fn() => $project->run(), $message);
			verify(artifacts($directory . '/out') === $good_globals, 'Invalid global replaced the successful output');
		}
		file_put_contents($path, '');
		touch($path, ++$stamp);
		rejects(fn() => $project->run(), 'stored_int8');
		$declarations = str_replace('-32768', '-32767', $declarations);
		file_put_contents($path, $declarations);
		touch($path, ++$stamp);
		$manifest(false);
		rejects(fn() => $project->run(), 'requires module runtime-numeric');
		$manifest(true);
		$project->run();
		$fresh->run();
		$recovered_globals = artifacts($directory . '/out');
		verify($recovered_globals !== $good_globals && $recovered_globals === artifacts($directory . '/fresh'), 'Global edit recovery differs from fresh');
		$fixtures[$flavor->name . '_globals'] = ['files' => $recovered_globals,
			'stdout_hex' => bin2hex(str_replace('-32768', '-32767', $expected_globals))];

		file_put_contents($main, $static_use);
		touch($main, ++$stamp);
		$static_record = 'struct Meter {' . $width_properties . '} ';
		file_put_contents($path, $static_record);
		touch($path, ++$stamp);
		$project->run();
		$good_static = artifacts($directory . '/out');
		foreach ([['32768', 'outside int16'], ['true', 'requires an integer literal'], ['1.5', 'requires an integer literal']] as [$literal, $message]) {
			file_put_contents($path, $static_record . 'struct Unused {' . $static_field('int16', 'unused_width', $literal) . '}');
			touch($path, ++$stamp);
			rejects(fn() => $project->run(), $message);
			verify(artifacts($directory . '/out') === $good_static, 'Invalid static property replaced the successful output');
		}
		file_put_contents($path, 'struct Meter {}');
		touch($path, ++$stamp);
		rejects(fn() => $project->run(), 'stored_int8');
		file_put_contents($path, str_replace('-32768', '-32767', $static_record));
		touch($path, ++$stamp);
		$manifest(false);
		rejects(fn() => $project->run(), 'requires module runtime-numeric');
		$manifest(true);
		$project->run();
		$fresh->run();
		$recovered_static = artifacts($directory . '/out');
		verify($recovered_static !== $good_static && $recovered_static === artifacts($directory . '/fresh'), 'Static property edit recovery differs from fresh');
		$fixtures[$flavor->name . '_static_recovery'] = ['files' => $recovered_static,
			'stdout_hex' => bin2hex(str_replace('-32768', '-32767', $static_expected) . '32:0')];

		$target = $var('meter') . $access . 'level';
		file_put_contents($main, $meter . "$target+=5;echo (int)$target;return 8;");
		touch($main, ++$stamp);
		file_put_contents($path, 'struct Meter {' . $field('int16', 'level') . '}');
		touch($path, ++$stamp);
		$project->run();
		$good_field = artifacts($directory . '/out');
		foreach ([['bool', 'Unsupported compound'], [null, 'Unknown field']] as [$type, $message]) {
			$member = $type === null ? '' : str_replace('= 7', '= false', $field($type, 'level'));
			file_put_contents($path, 'struct Meter {' . $member . '}');
			touch($path, ++$stamp);
			rejects(fn() => $project->run(), $message);
			verify(artifacts($directory . '/out') === $good_field, 'Invalid instance compound replaced the successful output');
		}
		file_put_contents($path, 'struct Meter {' . $field('int32', 'level') . '}');
		touch($path, ++$stamp);
		$project->run();
		$fresh->run();
		$recovered_field = artifacts($directory . '/out');
		verify($recovered_field !== $good_field && $recovered_field === artifacts($directory . '/fresh'), 'Instance compound recovery differs from fresh');
	} finally {
		remove_tree($directory);
	}
}
if (isset($argv[1])) file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
echo "Optional integer widths: module isolation, numeric families and incremental recovery passed\n";
