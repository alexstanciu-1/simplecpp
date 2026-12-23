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
	$prepare = static fn(string $text) => (new Source_Frontend())->prepare(new source_file('vectors', $text, $flavor), new entry_target(31));
	$function = static fn(string $type, string $name, string $body) => ($flavor === flavor::cpp
		? "$type $name()" : "function $name(): $type") . '{' . $body . '}';
	$v = $var('values');
	$s = $var('strings');
	$access = $flavor === flavor::js ? '.' : '->';
	$code = $function('float', 'number', 'return 9.75;') . $decl('vector<int>', 'values', '[]')
		. $v . $access . 'reserve(5);' . "$v" . '[] = 8;' . "$v" . '[] = true;' . "$v" . '[] = number();'
		. 'echo ' . "$v" . '[0], ' . "$v" . '[1], ' . "$v" . '[2];'
		. $decl('vector<string>', 'strings', '[]') . "$s" . '[] = "a\\0b";'
		. $s . $access . 'reserve(16);' . $decl('string', 'copy', "$s" . '[0]') . $var('copy') . ' = "changed";'
		. "$s" . '[] = ' . "$s" . '[0];' . 'echo ' . "$s" . '[0], ' . "$s" . '[1];'
		. $decl('int', 'i', '0') . 'while (' . $var('i') . ' < 2) {' . "$v" . '[] = 4; ' . $var('i') . '++;}'
		. 'echo ' . "$v" . '[3] + ' . "$v" . '[4]; return 8;';
	$entry = $prepare($code);
	$before = serialize($entry);
	$cpp = Lowered_Cpp_Program::standalone($entry);
	verify($before === serialize($entry), 'Lowering changed prepared facts');
	verify(str_contains($cpp, 'scpp::checked_float64_to_int64('), 'Append skipped generated checked conversion');
	verify(preg_match('/scpp::vector_int64 s\d+;/', $cpp) === 1 && preg_match('/scpp::vector_string s\d+;/', $cpp) === 1, 'Empty construction did not use exports');
	verify(!str_contains($cpp, 'std::vector') && !str_contains($cpp, 'vector<'), 'Application contains vector templates');
	$fixtures[$flavor->name] = ['cpp' => $cpp, 'stdout_hex' => bin2hex("819a\0ba\0b8")];
	foreach ([
		[$decl('int', 'values', '[]'), 'Destination has no published collection initialization capability'],
		[$decl('vector<int>', 'values', '[]') . "$v" . '[] = "no";', 'conversion'],
		[$decl('vector<string>', 'strings', '[]') . "$s" . '[] = 1;', 'conversion'],
		[$decl('vector<int>', 'values', '[]') . "$v" . '[] = 1e100;', 'outside'],
		[$decl('vector<int>', 'values', '[]') . 'echo ' . "$v" . '[1.0];', 'Vector index requires int64'],
		[$decl('int', 'values', '1') . "$v" . '[] = 1;', 'Append requires an appendable collection'],
		[$decl('int', 'values', '1') . 'echo ' . "$v" . '[0];', 'Indexed read requires a vector'],
		[$decl('vector<int>', 'values', '[]') . "$v" . '[false] = 2;', 'Vector index requires int64'],
		[$decl('vector<int>', 'values', '[]') . "$v" . '[0] = "bad";', 'conversion'],
		[$decl('vector<string>', 'strings', '[]') . "$s" . '[0] = 1;', 'conversion'],
		[$decl('vector<int>', 'values', '[]') . $decl('vector<string>', 'copy', $v), 'conversion'],
	] as [$text, $message]) {
		rejects(fn() => $prepare($text . 'return 8;'), $message);
	}
	// PHP infers mixed for bare bracket literals. A statically typed vector still has no output conversion.
	if ($flavor === flavor::php) {
		$fixtures['php-bare-literals'] = ['cpp'=>Lowered_Cpp_Program::standalone($prepare('echo [],[1],[1=>2];return 8;')), 'stdout_hex'=>bin2hex('ArrayArrayArray')];
		rejects(fn() => $prepare($decl('vector<int>', 'values', '[]').'echo '.$v.';return 8;'), 'Echo requires');
	} else rejects(fn() => $prepare('echo [];return 8;'), $flavor === flavor::cpp ? 'explicitly typed local initializer' : 'Echo currently supports');
	$overflow = $prepare($function('float', 'huge', 'return 1e100;') . $decl('vector<int>', 'values', '[]')
		. "$v" . '[] = huge(); return 8;');
	$fixtures[$flavor->name . '-conversion-overflow'] = ['cpp' => Lowered_Cpp_Program::standalone($overflow),
		'stdout_hex' => '', 'catch_out_of_range' => true];
	foreach (['', '&'] as $reference) {
		$parameter = match ($flavor) {
			flavor::cpp => 'vector<int> ' . $reference . 'argument',
			flavor::php => 'vector<int> ' . $reference . '$argument',
			flavor::js => $reference . 'argument: vector<int>',
		};
		$signature = ($flavor === flavor::cpp ? "void consume($parameter)" : "function consume($parameter): void") . '{return;}';
		$prepare($signature . $decl('vector<int>', 'values', '[]') . "consume($v); return 8;");
	}
	foreach (['empty' => '', 'negative' => "$v" . '[] = 8;', 'end' => "$v" . '[] = 8;'] as $case => $append) {
		$index = $case === 'negative' ? '-1' : ($case === 'end' ? '1' : '0');
		$bad = $prepare($decl('vector<int>', 'values', '[]') . $append . 'echo ' . "$v" . "[$index]; return 8;");
		$fixtures[$flavor->name . '-' . $case] = ['cpp' => Lowered_Cpp_Program::standalone($bad),
			'stdout_hex' => '', 'catch_out_of_range' => true];
	}

	// The lowered calls borrow native vector storage so the observer can inspect it after unwinding.
	$parameter = match ($flavor) {
		flavor::cpp => 'vector<int>& values', flavor::php => 'vector<int> &$values', flavor::js => '&values: vector<int>',
	};
	$mutate = static fn(string $body): string =>
		($flavor === flavor::cpp ? "void mutate($parameter)" : "function mutate($parameter):void") . '{' . $body . '}';
	foreach (['overflow' => ['huge()', 'std::out_of_range'], 'empty' => [$var('item'), 'std::runtime_error']] as $case => [$rhs, $error]) {
		$source = $function('float', 'huge', 'return 1e100;')
			. $mutate($decl('nullable<int>', 'item', 'null') . $v . "[] = $rhs;") . 'return 8;';
		$observer = <<<CPP
#include <stdexcept>
int main() {
    scpp::vector_int64 values;
    values.append(scpp::int64{7});
    try { @mutate@(values); }
    catch (const $error&) { return values.size() == 1 && values.at(scpp::int64{0}) == 7 ? 8 : 92; }
    return 91;
}
CPP;
		$fixtures[$flavor->name . '-append-atomic-' . $case] = [
			'cpp' => observed_scalar_fixture($prepare($source), $observer), 'stdout_hex' => '',
		];
	}
	// Each argument executes once. The direct native call permits either argument order.
	$replace = $function('int', 'index', 'echo "!"; return 0;')
		. $function('float', 'rhs', 'echo "!"; return 9.75;')
		. $decl('vector<int>', 'values', '[]') . $v . '[] = 7;' . $v . '[] = 8;'
		. $v . '[index()] = rhs();' . $v . '[1] = false; echo ' . $v . '[0], ' . $v . '[1], count(' . $v . ');'
		. $decl('vector<string>', 'strings', '[]') . $s . '[] = "old";' . $s . '[] = "a\0b";'
		. $s . '[0] = ' . $s . '[1];' . $s . '[1] = "new"; echo ' . $s . '[0], ' . $s . '[1]; return 8;';
	$fixtures[$flavor->name . '-replace'] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($replace)),
		'stdout_hex' => bin2hex("!!902a\0bnew")];

	$i = $var('i');
	$x = $var('x');
	$b = $var('flag');
	$forms = $decl('vector<int>', 'values', '[]') . $decl('int', 'i', '0') . $decl('int', 'x', '8')
		. $decl('bool', 'flag', 'true') . $v . '[] = 0;' . $v . "[$i] = $x;" . $v . "[0] = 9.75;" . $v . "[$i] = $b;"
		. 'echo ' . $v . '[0]; return 8;';
	$cpp = Lowered_Cpp_Program::standalone($prepare($forms));
	verify(substr_count($cpp, '.set(') === 3 && str_contains($fixtures[$flavor->name . '-replace']['cpp'], 'scpp::checked_float64_to_int64('),
		'Expected one native store per assignment and checked narrowing of the call result');
	$fixtures[$flavor->name . '-native-arguments'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('1')];

	$forms = $decl('vector<int>', 'values', '[]') . $decl('int', 'i', '0') . $decl('int', 'x', '8')
		. $v . "[] = $x; " . $v . "[] = $x <=> $i; echo " . $v . "[$i], " . $v . "[$i + 1]; return 8;";
	$cpp = Lowered_Cpp_Program::standalone($prepare($forms));
	verify(substr_count($cpp, '.append(') === 2 && substr_count($cpp, '.at(') === 2,
		'Expected one native operation per source access');
	$fixtures[$flavor->name . '-read-append-arguments'] = ['cpp' => $cpp, 'stdout_hex' => bin2hex('81')];

	// Rejected writes preserve every original element, including when argument evaluation fails.
	foreach (['empty' => [0, 0, '2'], 'negative' => [2, -1, '2'], 'end' => [2, 2, '2'],
		'conversion' => [2, 1, '1e100'], 'conversion-before-bounds' => [2, 2, '1e100'], 'failing-index' => [2, 2, '2']] as $case => [$size, $index, $rhs]) {
		$key = $case === 'failing-index' ? $v . '[index()]' : 'index()';
		$source = $function('int', 'index', 'return ' . $index . ';')
			. $function('float', 'rhs', 'return ' . $rhs . ';')
			. $mutate($v . '[' . $key . '] = rhs();') . 'return 8;';
		$unchanged = 'values.size() == ' . $size;
		$setup = '';
		if ($size > 0) {
			$setup = 'values.append(scpp::int64{7}); values.append(scpp::int64{8});';
			$unchanged .= ' && values.at(scpp::int64{0}) == 7 && values.at(scpp::int64{1}) == 8';
		}
		$reason = $rhs === '1e100' ? 'integer_cast_out_of_range' : 'sequence_index_out_of_range';
		$observer = <<<CPP
#include <stdexcept>
#include <string_view>
int main() {
    scpp::vector_int64 values;
    $setup
    try { @mutate@(values); }
    catch (const std::out_of_range& error) {
        return std::string_view(error.what()) == "$reason" && $unchanged ? 8 : 92;
    }
    return 91;
}
CPP;
		$fixtures[$flavor->name . '-replace-' . $case] = [
			'cpp' => observed_scalar_fixture($prepare($source), $observer), 'stdout_hex' => '',
		];
	}
	$directory = sys_get_temp_dir() . '/scpp-vector-operations-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try {
		file_put_contents($directory . '/module.json', '{}');
		$main = $directory . '/main.' . $flavor->source_extension();
		$library = $directory . '/lib.' . $flavor->source_extension();
		file_put_contents($main, $decl('vector<int>', 'values', '[]') . $v . '[] = number();' . $v . '[0] = number(); echo ' . $v . '[0]; return 8;');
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
				verify($stats->prepared === 2, 'Signature change did not reprepare vector consumer');
			}
			$files = $session->files();
			$incremental = Lowered_Cpp_Program::emit(new prepared_program($session->entry_key(), $files,
				new prepared_entry($root, $target), $session))->files;
			$sources = [];
			foreach ($files as $key => $file) {
				$sources[$key] = $file->source();
			}
			$fresh = Lowered_Cpp_Program::emit((new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target))->files;
			verify($incremental === $fresh, 'Incremental vector output differs from fresh');
			$fixtures[$flavor->name . '-incremental-' . $step] = ['files' => $incremental, 'stdout_hex' => bin2hex($expected)];
		}
		$session = $compiler->frontend($directory, $session);
		verify(Incremental_Preparation::prepare($session, $target)->reused === 2, 'No-op lost prepared bodies');
		$library_ast = $session->scope->entry('func:number')->declaration();
		foreach ([['string', '"text"', 'text'], ['string', '1', null], ['int', '18', '18']] as $step => [$element, $value, $expected]) {
			file_put_contents($main, $decl('vector<' . $element . '>', 'values', '[]') . $v . '[] = ' . ($element === 'string' ? '""' : '0') . ';' . $v . '[0] = ' . $value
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
if (isset($argv[1])) {
	file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
}
echo "Vector construction, append, indexed reads and replacements, and incremental recovery passed\n";
