<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{flavor, entry_target, diagnostic, diagnostic_group, Incremental_Project, Source_Frontend, source_file, Lowered_Cpp_Program, Cpp_Exit, Compilation_Inspection, exit_conversion};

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

verify(Cpp_Exit::expression(exit_conversion::proven, 'value') === 'static_cast<int>(value)', 'Proven spelling changed');
verify(Cpp_Exit::expression(exit_conversion::checked, 'value') === 'scpp::entry_exit_checked(value)', 'Checked spelling changed');
$fixtures = [];
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$function = static fn(string $type, string $value): string =>
		($flavor === flavor::cpp ? "$type result()" : "function result(): $type") . '{ return ' . $value . '; }';
	$prepare = static fn(string $text) => (new Source_Frontend())->prepare(new source_file('entry', $text, $flavor), new entry_target(31));
	$literal = Lowered_Cpp_Program::standalone($prepare('return 0008;'));
	verify(str_contains($literal, 'return INT64_C(8);') && !str_contains($literal, '#include <scpp/core/scalars.hpp>'),
		'Proven entry literal should use plain decimal and only the entry header');
	$fixtures[$flavor->name . '_proven'] = ['cpp' => $literal, 'stdout_hex' => ''];
	foreach ([15, 31, 63] as $digits) {
		$target = new entry_target($digits);
		$maximum = $target->maximum;
		$entry = (new Source_Frontend())->prepare(new source_file('maximum', "return $maximum;", $flavor), $target);
		verify(str_contains(Lowered_Cpp_Program::standalone($entry), "return INT64_C($maximum);"), 'Target maximum should emit in plain decimal');
	}
	$sum = Lowered_Cpp_Program::standalone($prepare('return 3 + 5;'));
	verify(str_contains($sum, '(INT64_C(3) + INT64_C(5))'), 'Entry literal spelling leaked into nested arithmetic');
	$checked = $prepare($function('int', '8') . 'return result();');
	verify($checked->body()->statements[0]->conversion() === exit_conversion::checked->value, 'Unknown exit lost runtime check');
	$cpp = Lowered_Cpp_Program::standalone($checked);
	verify(str_contains($cpp, 'scpp::entry_exit_checked(') && str_contains($cpp, 'return INT64_C(8);'),
		'Entry check and ordinary function return must use their prepared bindings');
	// Both destinations narrow an unknown integer using the same code, including inside nested blocks.
	$byte = match ($flavor) {
		flavor::cpp => 'byte narrow(int n){ {return n;} }',
		flavor::php => 'function narrow(int $n):byte{ {return $n;} }',
		flavor::js => 'function narrow(n:int):byte{ {return n;} }',
	};
	$nested = $prepare($byte . $function('int', '(int)narrow(8)') . '{return result();}');
	$ordinary = $nested->file->functions()[0]->body()->statements[0]->body;
	$entry = $nested->body()->statements[0]->body;
	verify($ordinary->statements[0]->conversion() === $entry->statements[0]->conversion(), 'Expected a shared narrowing code');
	verify(Compilation_Inspection::body($ordinary)['statements'][0]['conversion'] === 'integer_checked'
		&& Compilation_Inspection::body($entry)['statements'][0]['conversion'] === 'checked', 'Nested return inspection lost its destination');
	$nested_cpp = Lowered_Cpp_Program::standalone($nested);
	verify(str_contains($nested_cpp, 'scpp::checked_int64_to_uint8(') && str_contains($nested_cpp, 'scpp::entry_exit_checked('),
		'Shared narrowing code selected the wrong runtime binding');
	$fixtures[$flavor->name . '_nested'] = ['cpp' => $nested_cpp, 'stdout_hex' => ''];
	$fixtures[$flavor->name . '_checked'] = ['cpp' => $cpp, 'stdout_hex' => ''];
	foreach (['2147483648', '-2147483649'] as $outside) {
		if ($outside === '2147483648') {
			rejects(fn() => $prepare('return ' . $outside . ';'), 'Entry return is outside native int range');
		}
		$fixtures[$flavor->name . '_outside_' . $outside] = ['cpp' => Lowered_Cpp_Program::standalone($prepare($function('int', $outside) . 'return result();')),
			'stdout_hex' => '', 'catch_out_of_range' => true];
	}
	$directory = sys_get_temp_dir() . '/scpp-entry-binding-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try {
		file_put_contents($directory . '/module.json', json_encode(['sources' => ['main.' . $flavor->source_extension(), 'provider.' . $flavor->source_extension()]], JSON_THROW_ON_ERROR));
		file_put_contents($directory . '/main.' . $flavor->source_extension(), 'return result();');
		$path = $directory . '/provider.' . $flavor->source_extension();
		$stamp = time();
		$write = static function (string $type, string $value) use ($path, $function, &$stamp): void {
			file_put_contents($path, $type === '' ? '' : $function($type, $value));
			touch($path, ++$stamp);
		};
		$write('int', '8');
		$project = new Incremental_Project($directory, $directory . '/out', new entry_target(31));
		$project->run();
		$caller = $project->session()->entry->entry->ast;
		foreach ([['bool', 'true'], ['int64', '8'], ['', ''], ['int', '8']] as [$type, $value]) {
			$write($type, $value);
			$fresh = new Incremental_Project($directory, $directory . '/fresh', new entry_target(31));
			if ($type === 'bool' || $type === '') {
				rejects(fn() => $project->run(), '');
				rejects(fn() => $project->run(), '');
				rejects(fn() => $fresh->run(), '');
			} else {
				$project->run();
				$fresh->run();
				verify(artifacts($directory . '/out') === artifacts($directory . '/fresh'), 'Entry recovery differs from fresh compilation');
				$fixtures[$flavor->name . '_recovery'] = ['files' => artifacts($directory . '/out'), 'stdout_hex' => ''];
			}
			verify($project->session()->entry->entry->ast === $caller, 'Unchanged entry AST replaced');
		}
		verify($project->run()['preparation']['prepared'] === 0, 'No-op prepared bodies');
	} finally {
		remove_tree($directory);
	}
}
if (isset($argv[1])) {
	file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
}
echo "Entry binding spelling, preparation and incremental/fresh recovery passed in all flavors\n";
