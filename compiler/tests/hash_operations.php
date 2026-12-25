<?php

declare(strict_types=1);
require_once __DIR__ . '/native_entry_fixture.php';
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

use scpp\compiler\{flavor, Source_Frontend, source_file, entry_target, diagnostic, diagnostic_group,
	Project_Compiler, Incremental_Preparation, Lowered_Cpp_Program, Program_Frontend, prepared_program, prepared_entry};

function verify(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

function declaration(flavor $flavor, string $type, string $name, string $value): string
{
	return match ($flavor) {
		flavor::cpp => "$type $name = $value;", flavor::php => '$' . "$name $type = $value;",
		flavor::js => "let $name: $type = $value;",
	};
}

/** Assert a source diagnostic, not an internal compiler failure. */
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
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$decl = static fn(string $type, string $name, string $value) => declaration($flavor, $type, $name, $value);
	$var = static fn(string $name) => ($flavor === flavor::php ? '$' : '') . $name;
	$prepare = static fn(string $text) => (new Source_Frontend())->prepare(new source_file('hashes', $text, $flavor), new entry_target(31));
	$function = static fn(string $type, string $name, string $body) => ($flavor === flavor::cpp
		? "$type $name()" : "function $name(): $type") . '{' . $body . '}';
	$v = $var('values');
	$code = '';
	$expected = '';
	foreach (['int', 'string'] as $key_type) {
		foreach (['int', 'string'] as $value_type) {
			$name = $key_type . '_' . $value_type;
			$h = $var($name);
			$key = $key_type === 'int' ? '-9' : '"a\\0b"';
			$value = $value_type === 'int' ? '9.75' : '"v\\0x"';
			$code .= $decl("hash<$value_type,$key_type>", $name, '[]') . "$h" . "[$key] = $value;"
				. 'echo ' . "$h" . "[$key];" . "$h" . "[$key] = $value;";
			$expected .= $value_type === 'int' ? '9' : "v\0x";
		}
	}
	$code .= $decl('hash<int,string>', 'values', '[]') . "$v" . '["01"] = 1;' . "$v" . '["1"] = true;'
		. "$v" . '["1"] = 2; echo ' . "$v" . '["01"], ' . "$v" . '["1"];'
		. $decl('hash<string,int>', 'strings', '[]') . $var('strings') . '[0] = "original";'
		. $decl('string', 'copy', $var('strings') . '[0]') . $var('copy') . ' = "changed";'
		. 'echo ' . $var('strings') . '[0]; return 8;';
	$entry = $prepare($code);
	$before = serialize($entry);
	$cpp = Lowered_Cpp_Program::standalone($entry);
	verify($before === serialize($entry), 'Lowering changed prepared facts');
	verify(!str_contains($cpp, 'std::unordered_map') && !str_contains($cpp, 'hash<'), 'Application contains hash templates');
	$fixtures[$flavor->name] = ['cpp' => $cpp, 'stdout_hex' => bin2hex($expected . '12original')];
	foreach ([
		[$decl('hash<int,int>', 'values', '[]') . "$v" . '[true] = 1;', 'Hash key requires int64'],
		[$decl('hash<int,int>', 'values', '[]') . 'echo ' . "$v" . '[1.0];', 'Hash key requires int64'],
		[$decl('hash<int,string>', 'values', '[]') . "$v" . '[1] = 1;', 'Hash key requires string'],
		[$decl('hash<int,int>', 'values', '[]') . "$v" . '[null] = 1;', 'Hash key requires int64'],
		[$decl('hash<int,int>', 'values', '[]') . "$v" . '[1] = "no";', 'conversion'],
		[$decl('hash<string,int>', 'values', '[]') . "$v" . '[1] = 1;', 'conversion'],
		[$decl('hash<int,int>', 'values', '[1]'), 'sequence-initializable'],
		[$decl('hash<int,string>', 'values', '[]') . "$v" . '[] = 1;', 'Append requires an appendable collection'],
		[$decl('hash<int,int>', 'values', '[]') . $decl('hash<string,int>', 'copy', $v), 'conversion'],
	] as [$text, $message]) {
		rejects(fn() => $prepare($text . 'return 8;'), $message);
	}
	foreach (['missing' => 'echo ' . "$v" . '[0];', 'overflow' => "$v" . '[0] = huge();'] as $case => $operation) {
		$bad = $prepare($function('float', 'huge', 'return 1e100;') . $decl('hash<int,int>', 'values', '[]') . $operation . 'return 8;');
		$fixtures[$flavor->name . '-' . $case] = ['cpp' => Lowered_Cpp_Program::standalone($bad),
			'stdout_hex' => '', 'catch_out_of_range' => true];
	}
	// Exercise both observations on each concrete published signature, including falsey payloads.
	$observations = '';
	foreach (['int', 'string'] as $element) {
		$item = $element === 'int' ? '0' : '""';
		foreach (['vector', 'int', 'string'] as $key_type) {
			$name = 'c_' . $element . '_' . $key_type;
			$local = $var($name);
			$vector = $key_type === 'vector';
			$type = $vector ? "vector<$element>" : "hash<$element,$key_type>";
			$key = $key_type === 'int' ? '7' : '"key"';
			$write = $local . ($vector ? '[]' : "[$key]") . " = $item;";
			$observations .= $decl($type, $name, '[]')
				. "if (!empty($local)) {return 91;} echo count($local);"
				. $write . "if (empty($local)) {return 92;} echo count($local);"
				. $write . "echo count($local);";
		}
	}
	$observed = $prepare($observations . 'return 8;');
	$cardinality_cpp = Lowered_Cpp_Program::standalone($observed);
	verify(substr_count($cardinality_cpp, '.size()') + substr_count($cardinality_cpp, '.empty()') === 30,
		'Expected one published member call per source observation');
	$fixtures[$flavor->name . '-cardinality'] = ['cpp' => $cardinality_cpp, 'stdout_hex' => bin2hex(str_repeat('012011011', 2))];
	foreach (['count(1)', 'count("abc")', 'empty(1)', 'count()', 'empty(1,2)'] as $invalid) {
		rejects(fn() => $prepare("$invalid; return 8;"), 'requires');
	}
	$shadow = $prepare($function('int', 'count', 'return 8;') . 'return count();');
	$fixtures[$flavor->name . '-declared-count'] = ['cpp' => Lowered_Cpp_Program::standalone($shadow), 'stdout_hex' => ''];

	$imported = static fn(string $main, string $lib) => (new Program_Frontend())->prepare_sources('main', [
		'main' => new source_file('main', $main, $flavor), 'lib' => new source_file('lib', $lib, $flavor),
	], new entry_target(31));
	$constant = static fn(string $name) => $flavor === flavor::js ? "const $name: int=7;" : "const int $name=7;";
	$values = $decl('vector<int>', 'values', '[]');
	rejects(fn() => $imported("use count as n; $values return n($v);", $constant('count')), 'Unknown function: n');
	rejects(fn() => $imported("use LIMIT as count; $values return count($v);", $constant('LIMIT')), 'Unknown function: count');
	$declared = $imported('use function answer as count; return count();', $function('int', 'answer', 'return 8;'));
	$fixtures[$flavor->name . '-imported-count'] = ['files' => Lowered_Cpp_Program::emit($declared)->files, 'stdout_hex' => ''];

	$ns_body = $decl('vector<int>', 'values', '[]') . "if (empty($v)) {return count($v) + 8;} return 90;";
	$ns = $flavor === flavor::php ? "namespace App; $ns_body" : "namespace App { $ns_body }";
	$fixtures[$flavor->name . '-namespace-cardinality'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($ns)), 'stdout_hex' => ''];
	$parameter = match ($flavor) {
		flavor::cpp => 'int &key', flavor::php => 'int &$key', flavor::js => '&key: int',
	};
	$mutator = ($flavor === flavor::cpp ? "int mutate($parameter)" : "function mutate($parameter): int")
		. '{' . $var('key') . ' = 2; echo "R"; return 7;}';
	$order = $prepare($mutator . $decl('hash<int,int>', 'values', '[]') . $decl('int', 'key', '1')
		. $v . '[1] = 0;' . $v . '[2] = 0;' . $v . '[' . $var('key') . '] = mutate(' . $var('key') . ');'
		. 'echo ' . $v . '[1], ' . $v . '[2], ' . $var('key') . '; return 8;');
	$fixtures[$flavor->name . '-key-order'] = ['cpp' => Lowered_Cpp_Program::standalone($order), 'stdout_hex' => array_map('bin2hex', ['R702', 'R072'])];

	$effects = $function('string', 'key', 'echo "K"; return "01";') . $function('int', 'rhs', 'echo "R"; return 7;')
		. $decl('hash<int,string>', 'values', '[]') . $v . '[key()] = rhs(); echo ' . $v . '["01"]; return 8;';
	$cpp = Lowered_Cpp_Program::standalone($prepare($effects));
	verify(substr_count($cpp, ' = fn_key();') === 1 && substr_count($cpp, ' = fn_rhs();') === 1, 'Expected one evaluation per hash write operand');
	$fixtures[$flavor->name . '-effectful-arguments'] = ['cpp' => $cpp, 'stdout_hex' => array_map('bin2hex', ['KR7', 'RK7'])];

	$k = $var('key');
	$item = $var('item');
	$forms = $decl('hash<int,string>', 'values', '[]') . $decl('string', 'key', '"key"') . $decl('int', 'item', '2')
		. $v . "[$k] = $item; echo " . $v . "[$k]; return 8;";
	$cpp = Lowered_Cpp_Program::standalone($prepare($forms));
	verify(substr_count($cpp, '.set(') + substr_count($cpp, '.set_stable(') === 1 && substr_count($cpp, '.at(') === 1,
		'Expected one native hash write and read');
	$fixtures[$flavor->name . '-exact-locals'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('2')];

	$h = $var('hash');
	$checked = $decl('vector<int>', 'values', '[]') . $decl('hash<int,int>', 'hash', '[]')
		. $decl('int', 'key', '8') . $decl('int', 'item', '3')
		. $v . "[] = $k / $item;" . $h . "[$k % $item] = $k / $item; echo "
		. $v . '[0], ' . $h . "[$k % $item]; return 8;";
	$cpp = Lowered_Cpp_Program::standalone($prepare($checked));
	verify(substr_count($cpp, 'std::domain_error("division_by_zero")') === 2 && substr_count($cpp, 'std::domain_error("modulo_by_zero")') === 2,
		'Collection arguments must use checked arithmetic once per expression');
	$fixtures[$flavor->name . '-checked-arguments'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('22')];

	$wrapped = $prepare($decl('hash<int,int>', 'values', '[]') . $decl('nullable<int>', 'item', '13')
		. "$v" . '[0] = ' . $var('item') . '; echo ' . "$v" . '[0]; return 8;');
	$fixtures[$flavor->name . '-carrier'] = ['cpp' => Lowered_Cpp_Program::standalone($wrapped), 'stdout_hex' => bin2hex('13')];
	$empty = $prepare($decl('hash<int,int>', 'values', '[]') . $decl('nullable<int>', 'item', 'null')
		. "$v" . '[0] = ' . $var('item') . '; return 8;');
	$fixtures[$flavor->name . '-empty-carrier'] = ['cpp' => Lowered_Cpp_Program::standalone($empty),
		'stdout_hex' => '', 'catch_runtime_error' => 'carrier_no_value'];
	// Borrow the native hash and inspect it after unwinding through the rejected operation.
	$parameter = match ($flavor) {
		flavor::cpp => 'hash<int,int>& values', flavor::php => 'hash<int,int> &$values', flavor::js => '&values: hash<int,int>',
	};
	foreach (['conversion-atomicity' => [$v . '[0] = huge();', false],
		'atomic-replace' => [$v . '[0] = huge();', true], 'atomic-miss' => ['echo ' . $v . '[1];', true]] as $case => [$operation, $populated]) {
		$mutate = $flavor === flavor::cpp ? "void mutate($parameter)" : "function mutate($parameter):void";
		$source = $function('float', 'huge', 'return 1e100;') . $mutate . '{' . $operation . '} return 8;';
		$setup = $populated ? 'values.set(scpp::int64{0}, scpp::int64{7});' : '';
		$unchanged = $populated ? 'values.size() == 1 && values.at(scpp::int64{0}) == 7' : 'values.size() == 0';
		$observer = <<<CPP
#include <stdexcept>
int main() {
    scpp::hash_int64_int64 values;
    $setup
    try { @mutate@(values); }
    catch (const std::out_of_range&) { return $unchanged ? 8 : 92; }
    return 91;
}
CPP;
		$fixtures[$flavor->name . '-' . $case] = [
			'cpp' => observed_scalar_fixture($prepare($source), $observer), 'stdout_hex' => '',
		];
	}
	$directory = sys_get_temp_dir() . '/scpp-hash-operations-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try {
		file_put_contents($directory . '/module.json', '{}');
		$main = $directory . '/main.' . $flavor->source_extension();
		$library = $directory . '/lib.' . $flavor->source_extension();
		file_put_contents($main, $decl('hash<int,int>', 'values', '[]') . "$v" . '[0] = number();' . "if (empty($v) || count($v) !== 1) {return 91;} echo " . "$v" . '[0]; return 8;');
		$revision = time();
		$write = static function (?string $type, string $value = '') use ($library, &$revision, $function): void {
			if ($type === null) {
				unlink($library);
				return;
			}
			file_put_contents($library, $function($type, 'number', 'return ' . $value . ';'));
			touch($library, ++$revision);
		};
		$compiler = new Project_Compiler();
		$target = new entry_target(31);
		$session = null;
		$root = null;
		foreach ([['int', '8', '8'], ['float', '9.75', '9'], ['string', '"bad"', null],
			['retry', '', null], [null, '', null], ['float', '12.5', '12'], ['int', '8', '8']] as $step => [$type, $value, $expected]) {
			if ($type !== 'retry') {
				$write($type, $value);
				$session = $compiler->frontend($directory, $session);
			}
			$root ??= $session->entry->entry->ast;
			verify($session->entry->entry->ast === $root, 'Unchanged consumer AST replaced');
			if ($expected === null) {
				rejects(fn() => Incremental_Preparation::prepare($session, $target), $type === null ? 'Unknown function' : 'conversion');
				continue;
			}
			$stats = Incremental_Preparation::prepare($session, $target);
			if ($step === 1) {
				verify($stats->prepared === 2, 'Signature change did not reprepare hash consumer');
			}
			$files = $session->files();
			$incremental = Lowered_Cpp_Program::emit(new prepared_program($session->entry_key(), $files,
				new prepared_entry($root, $target), $session))->files;
			$sources = [];
			foreach ($files as $key => $file) {
				$sources[$key] = $file->source();
			}
			$fresh = Lowered_Cpp_Program::emit((new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target))->files;
			verify($incremental === $fresh, 'Incremental hash output differs from fresh');
			$fixtures[$flavor->name . '-incremental-' . $step] = ['files' => $incremental, 'stdout_hex' => bin2hex($expected)];
		}
		// Adding/removing an ordinary declaration must invalidate the builtin call in the retained caller.
		file_put_contents($library, $function('int', 'count', 'return 0;'), FILE_APPEND);
		touch($library, ++$revision);
		$session = $compiler->frontend($directory, $session);
		rejects(fn() => Incremental_Preparation::prepare($session, $target), 'Argument count mismatch');
		rejects(fn() => Incremental_Preparation::prepare($session, $target), 'Argument count mismatch');
		$write('int', '8');
		$session = $compiler->frontend($directory, $session);
		Incremental_Preparation::prepare($session, $target);
		verify($session->entry->entry->ast === $root, 'Builtin recovery replaced caller AST');
		$recovered = Lowered_Cpp_Program::emit(new prepared_program($session->entry_key(), $session->files(),
			new prepared_entry($root, $target), $session))->files;
		verify($recovered === $fresh, 'Builtin recovery differs from fresh emission');
		$session = $compiler->frontend($directory, $session);
		verify(Incremental_Preparation::prepare($session, $target)->reused === 2, 'No-op lost prepared bodies');
		$library_ast = $session->scope->entry('func:number')->declaration();
		foreach ([['string', '"text"', 'text'], ['string', '1', null], ['int', '18', '18']] as $step => [$element, $value, $expected]) {
			file_put_contents($main, $decl('hash<' . $element . ',int>', 'values', '[]') . "$v" . '[0] = ' . $value
				. '; echo ' . "$v" . '[0]; return 8;');
			touch($main, ++$revision);
			$session = $compiler->frontend($directory, $session);
			verify($session->scope->entry('func:number')->declaration() === $library_ast, 'Local type edit replaced unchanged library');
			if ($expected === null) {
				rejects(fn() => Incremental_Preparation::prepare($session, $target), 'conversion');
				rejects(fn() => Incremental_Preparation::prepare($session, $target), 'conversion');
				continue;
			}
			Incremental_Preparation::prepare($session, $target);
			$files = $session->files();
			$incremental = Lowered_Cpp_Program::emit(new prepared_program($session->entry_key(), $files,
				new prepared_entry($session->entry->entry->ast, $target), $session))->files;
			$sources = [];
			foreach ($files as $key => $file) {
				$sources[$key] = $file->source();
			}
			$fresh = Lowered_Cpp_Program::emit((new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target))->files;
			verify($incremental === $fresh, 'Local element-type recovery differs from fresh');
			$fixtures[$flavor->name . '-local-type-' . $step] = ['files' => $incremental, 'stdout_hex' => bin2hex($expected)];
		}
	}
	finally {
		foreach (glob($directory . '/*') as $path) {
			unlink($path);
		}
		rmdir($directory);
	}
}
// A standalone unit can demand concrete hashes without publishing any record-field headers.
$models = 'struct Row { public int $id; } function one():hash<Row,string> { $a hash<Row,string> = []; $a->reserve(12); return $a; }'
	. 'function two():hash<Row,int> { $b hash<Row,int> = []; return $b; } $map hash<int,string> = []; $map->reserve(32); $map["x"] = 8; return $map["x"];';
$program = (new Program_Frontend())->prepare_sources('entry',
	['entry' => new source_file('model_hashes.phs', $models, flavor::php)], new entry_target(31));
$standalone = Lowered_Cpp_Program::standalone($program->entry);
verify(str_contains($standalone, 'scpp/detail/hash_storage.hpp') && !str_contains($standalone, 'class hash_storage {') && !preg_match('/^#include "(?:support_|scpp_hash_|field_|complete_)[^"]+\.hpp"/m', $standalone),
	'Standalone application hashes must embed their shared support once and resolve every generated include');
$fixtures['standalone-model-hashes'] = ['cpp' => $standalone, 'stdout_hex' => ''];
if (isset($argv[1])) {
	file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
}
echo "Hash empty construction, checked keyed writes, value-copy indexing and incremental recovery passed\n";
