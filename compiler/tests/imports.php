<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/preparation_snapshot.php';
require_once __DIR__ . '/../host/syntax.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, Program_Frontend, Project_Compiler,
	Incremental_Preparation, entry_target, Lowered_Cpp_Program, Symbol_Publication, Syntax_Inspection,
	diagnostic, diagnostic_group};

function verify(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

/** Wrap a namespace body in the selected source notation. */
function body(flavor $flavor, string $namespace, string $text): string
{
	return $flavor === flavor::php ? "namespace $namespace; $text" : "namespace $namespace { $text }";
}

function definition(flavor $flavor, string $name, string $text = ''): string
{
	return $flavor === flavor::cpp ? "void $name() { $text }" : "function $name(): void { $text }";
}

/** Require a source diagnostic, never a backend error or a host exception. */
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

$outputs = [];
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor)
{
	$separator = match ($flavor) {
		flavor::php => '\\', flavor::cpp => '::', flavor::js => '.',
	};
	$root = $flavor === flavor::cpp ? '::' : '\\';
	$target = 'Lib' . $separator . 'ping';
	$library = body($flavor, 'Lib', definition($flavor, 'ping', 'echo "ping\n";')
		. definition($flavor, 'pong', 'echo "pong\n";'));
	$main = body($flavor, 'App', 'run(); pong(); return 8; use function Lib' . $separator
		. '{ping as run, pong}; use ' . $root . $target . ' as run;');
	$sources = ['main' => new source_file('main', $main, $flavor),
		'lib' => new source_file('lib', $library, $flavor)];
	$prepare = static fn(array $input) => (new Program_Frontend())->prepare_sources('main', $input, new entry_target(31));
	$program = $prepare($sources);
	$file = $program->entry->file;
	verify(count($file->imports) === 3, 'Repeated imports lost from syntax inventory');
	verify($file->imports[0]->parent === $file, 'Import lacks file owner');
	verify($file->imports[0]->target === 'Lib\ping', 'Import target not canonical/absolute');
	verify($file->main()->body()->statements[0]->function_def() === $program->files['lib']->functions()[0],
		'Alias created a copied definition');
	verify($file->main()->body()->statements[0]->symbol_key() === 'func:Lib\ping', 'Call key is not target identity');
	verify(Symbol_Publication::completed($program->files)->resolve('func:App\run') === null, 'Import re-exported');
	verify(Syntax_Inspection::file($file)['imports'][0]['local_name'] === 'run', 'Inspection lost import');
	$snapshot = new Preparation_Snapshot();
	$before = $snapshot->capture($program);
	$output = Lowered_Cpp_Program::emit($program);
	verify($snapshot->capture($program) === $before, 'Emission mutated imported facts');
	$outputs[] = $output->files;
	if (isset($argv[1])) {
		// One native program combines file-local imports, rooted and relative lookup, and a shadowed global.
		$value = $flavor === flavor::php ? '$value' : 'value';
		$global = match ($flavor) {
			flavor::php => 'global $value int = 20;',
			flavor::cpp => 'global int value = 20;',
			flavor::js => 'global let value: int = 20;',
		};
		$local = match ($flavor) {
			flavor::php => '$value int = 5;',
			flavor::cpp => 'int value = 5;',
			flavor::js => 'let value: int = 5;',
		};
		$constant = $flavor === flavor::js ? 'const number: int = 7;' : 'const int number = 7;';
		$namespace = 'App' . $separator . 'Tools';
		$case = $sources;
		$case['lib'] = new source_file('lib', body($flavor, 'Lib', $constant
			. definition($flavor, 'ping', 'echo "ping\n";') . definition($flavor, 'pong', 'echo "pong\n";')), $flavor);
		$case['tools'] = new source_file('tools', body($flavor, $namespace, $global
			. definition($flavor, 'show', 'echo ' . $value . ', "\n";')
			. definition($flavor, 'shadow', $local . 'echo ' . $value . ', "\n";')), $flavor);
		$entry = 'use const Lib' . $separator . 'number as imported; run(); pong(); '
			. $root . $target . '(); Tools' . $separator . 'show(); '
			. $root . $namespace . $separator . 'shadow(); Tools' . $separator . 'show(); echo imported, "\n"; return 8;';
		$case['main'] = new source_file('main', str_replace('run(); pong(); return 8;', $entry, $main), $flavor);
		foreach (Lowered_Cpp_Program::emit($prepare($case))->files as $path => $text) {
			$dest = $argv[1] . '/' . $flavor->value . '/' . $path;
			if (!is_dir(dirname($dest))) {
				mkdir(dirname($dest), 0777, true);
			}
			file_put_contents($dest, $text);
		}
	}
	$valid = [
		'use ' . $target . '; ping(); return 8;',
		'use function ' . $target . '; ' . definition($flavor, 'run', 'ping();') . 'run(); return 8;',
		'use function ' . $target . '; ' . $root . $target . '(); return 8;',
	];
	foreach ($valid as $text) {
		$case = $sources;
		$case['main'] = new source_file('main', body($flavor, 'App', $text), $flavor);
		$prepare($case);
	}
	$invalid = [
		['use function Missing' . $separator . 'ping; return 8;', 'Unknown function import'],
		['use const ' . $target . '; return 8;', 'Unknown constant import'],
		['use ' . $target . ' as run; use Lib' . $separator . 'pong as run; return 8;', 'Conflicting function import'],
		['use ' . $target . '; ' . definition($flavor, 'ping') . 'return 8;', 'conflicts with namespace declaration'],
		['use Lib as Short; return 8;', 'Unknown function import'],
		['use ' . $target . ' as Short; Short' . $separator . 'child(); return 8;', 'Unknown function'],
		['use ' . $target . '; ' . $root . 'App' . $separator . 'ping(); return 8;', 'Unknown function'],
	];
	foreach ($invalid as [$text, $message]) {
		$case = $sources;
		$case['main'] = new source_file('main', body($flavor, 'App', $text), $flavor);
		rejects(fn() => $prepare($case), $message);
	}
	$parser = new Source_Frontend();
	$namespace_error = 'Nested/additional namespaces';
	rejects(fn() => $parser->parse(new source_file('nested', 'namespace A { namespace B {} return 8; }', $flavor)),
		$namespace_error);
	$additional = $flavor === flavor::php ? 'namespace A; namespace B; return 8;' : 'namespace A {} namespace B { return 8; }';
	rejects(fn() => $parser->parse(new source_file('additional', $additional, $flavor)),
		$flavor === flavor::php ? $namespace_error : 'Only one namespace body per file');
	foreach (['use Lib{ping}; return 8;', 'use Lib' . $separator . '{}; return 8;',
		definition($flavor, 'bad', 'use ' . $target . ';')] as $text) {
		rejects(fn() => $parser->parse(new source_file('bad', $text, $flavor)),
			str_contains($text, 'bad') ? 'body-local use' : 'Expected');
	}
	// Same namespace does not share imports; a declaration in another file still conflicts.
	$case = $sources;
	$case['other'] = new source_file('other', body($flavor, 'App', definition($flavor, 'other', 'run();')), $flavor);
	rejects(fn() => $prepare($case), 'Unknown function');
	$case['other'] = new source_file('other', body($flavor, 'App', definition($flavor, 'run')), $flavor);
	rejects(fn() => $prepare($case), 'conflicts with namespace declaration');
	$case = $sources;
	$case['other'] = new source_file('other', 'use function Missing' . $separator . 'unused;', $flavor);
	rejects(fn() => $prepare($case), 'Unknown function import');

	// Recheck unused imports and conflicts even when body caches and the importing AST survive.
	$directory = sys_get_temp_dir() . '/scpp-imports-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try
	{
		file_put_contents($directory . '/module.json', json_encode(['entry' => 'main.' . $flavor->source_extension()], JSON_THROW_ON_ERROR));
		$main_path = $directory . '/main.' . $flavor->source_extension();
		$lib_path = $directory . '/lib.' . $flavor->source_extension();
		file_put_contents($main_path, $main);
		file_put_contents($lib_path, $library);
		$compiler = new Project_Compiler();
		$session = $compiler->frontend($directory);
		$target_layout = new entry_target(31);
		verify(Incremental_Preparation::prepare($session, $target_layout) == new \scpp\compiler\preparation_counts(3, 0), 'Cold imports');
		$caller = $session->entry->entry->ast;
		$scope = $session->scope;
		$key = 'func:Lib\ping';
		$slot = $scope->entry($key);
		$call = $caller->main()->body()->statements[0];
		$original = $scope->resolve($key);
		verify($original !== null && $call->function_def() === $original, 'Initial call target differs from lookup');
		verify($scope->resolve('func:App\run') === null && !isset($scope->entries()['func:App\run']),
			'Immediate alias lookup allocated a symbol entry');
		verify($session->dependency_watches->observer_count($slot) === 1, 'Call watches alias instead of target');
		file_put_contents($lib_path, $library . ' // edited body generation');
		$session = $compiler->frontend($directory, $session);
		verify($session->entry->entry->ast === $caller, 'Unchanged importing AST replaced');
		verify(Incremental_Preparation::prepare($session, $target_layout) == new \scpp\compiler\preparation_counts(2, 1), 'Stable import invalidates caller');
		verify($scope->resolve($key) !== $original && $call->function_def() === $scope->resolve($key),
			'Reused call still points to the replaced declaration');
		unset($original);
		file_put_contents($lib_path, body($flavor, 'Lib', definition($flavor, 'pong')));
		$session = $compiler->frontend($directory, $session);
		rejects(fn() => Incremental_Preparation::prepare($session, $target_layout), 'Unknown function import');
		verify($scope->resolve($key) === null && $scope->entries()[$key] === $slot, 'Missing target lost its slot');
		verify($session->dependency_watches->observer_count($slot) === 1, 'Deletion discarded the call watch');
		file_put_contents($lib_path, $library);
		$session = $compiler->frontend($directory, $session);
		verify($session->scope->entry('func:Lib\ping') === $slot, 'Import target did not reactivate');
		verify(Incremental_Preparation::prepare($session, $target_layout) == new \scpp\compiler\preparation_counts(3, 0), 'Reactivation did not prepare caller');
		verify($session->entry->entry->ast === $caller && $call->function_def() === $scope->resolve($key),
			'Recovered call did not follow the reactivated entry');
		$conflict_path = $directory . '/conflict.' . $flavor->source_extension();
		file_put_contents($conflict_path, body($flavor, 'App', definition($flavor, 'run')));
		$session = $compiler->frontend($directory, $session);
		rejects(fn() => Incremental_Preparation::prepare($session, $target_layout), 'conflicts with namespace declaration');
		unlink($conflict_path);
		file_put_contents($main_path, body($flavor, 'App', 'use ' . $target . '; return 8;'));
		$session = $compiler->frontend($directory, $session);
		Incremental_Preparation::prepare($session, $target_layout);
		file_put_contents($lib_path, body($flavor, 'Lib', definition($flavor, 'pong')));
		$session = $compiler->frontend($directory, $session);
		rejects(fn() => Incremental_Preparation::prepare($session, $target_layout), 'Unknown function import');
	}
	finally {
		foreach (glob($directory . '/*') as $path) {
			unlink($path);
		}
		rmdir($directory);
	}
}
verify(($outputs[0] === $outputs[1]) && ($outputs[1] === $outputs[2]), 'Import lowering differs by flavor');

$prepare_builtin = static fn(string $text) => (new Program_Frontend())->prepare_sources('main',
	['main' => new source_file('main', 'namespace App { ' . $text . ' }', flavor::php)], new entry_target(31));
$program = $prepare_builtin('use int64 as Count; use vector as Values;
	function scalar(\int64 $value): Count { return $value; }
	function head(\vector<Count> $values): int64 { return $values[0]; }
	function alias_head(Values<\int64> $values): int64 { return head($values); }
	echo scalar(alias_head([42]));');
[$scalar, $head, $alias_head] = $program->entry->file->functions();
verify($scalar->parameters[0]->type_def() === $scalar->return_type_def(), 'Rooted and imported integer identities differ');
verify($head->parameters[0]->type_def() === $alias_head->parameters[0]->type_def(), 'Rooted and imported vector identities differ');
Lowered_Cpp_Program::standalone($program->entry);
rejects(fn() => $prepare_builtin('function bad(Missing\vector<int> $values): int { return 0; }'), 'Type does not accept arguments');
rejects(fn() => $prepare_builtin('use vector as Values; function bad(Values $values): int { return 0; }'), 'exactly one argument');
rejects(fn() => $prepare_builtin('use int16 as Disabled; echo 42;'), 'Type int16 requires module runtime-numeric');
rejects(fn() => $prepare_builtin('use int64 as Count; class Count {} echo 42;'), 'Type import conflicts with namespace declaration');

// Replacing an importing file must leave every retained generation's lookups intact.
$directory = sys_get_temp_dir() . '/scpp-import-positions-' . bin2hex(random_bytes(8));
mkdir($directory);
try {
	file_put_contents($directory . '/module.json', '{"entry":"main.phs"}');
	file_put_contents($directory . '/lib.phs', 'namespace Lib; struct Item {} struct Other {}
		function one():int {return 1;} function two():int {return 2;} const int N = 3; const int M = 4;');
	$model = 'use Lib\Item as Model;';
	$function = 'use function Lib\one as pick;';
	$constant = 'use const Lib\N as pick;';
	$original = [$model, $function, $constant, $function];
	$reordered = [$constant, $model, $function];
	$removed = ['use function Lib\two as pick;', $constant];
	$invalid = [...$original, 'use Lib\Other as Model;', 'use function Lib\two as pick;', 'use const Lib\M as pick;'];
	$session = null;
	$compiler = new Project_Compiler();
	$target = new entry_target(31);
	foreach ([$original, $reordered, $removed, $invalid, $original] as $revision => $imports) {
		$text = "namespace App;\n" . implode("\n", $imports) . "\nreturn pick() + pick;";
		file_put_contents($directory . '/main.phs', $text);
		$session = $compiler->frontend($directory, $session);
		$file = $session->entry->entry->ast;
		$files = $session->files();
		$sources = array_map(static fn($node) => $node->source(), $files);
		$fresh = fn() => (new Program_Frontend())->prepare_sources($session->entry_key(), $sources, $target);
		if ($revision === 0) $old = $file;
		verify($revision === 0 || $old !== $file, 'Edit did not replace importing AST');
		verify($old->imports[0]->local_name === 'Model' && count($old->imports) === 4
			&& $old->imported_type_target('Model') === 'Lib\Item' && $old->constant_key('Model') === 'const:Lib\Item'
			&& $old->imported_function_target('pick') === 'Lib\one' && $old->constant_key('pick') === 'const:Lib\N',
			'Retained file lost its original bindings');
		verify($file->imported_type_target('Model') === ($imports === $removed ? null : 'Lib\Item')
			&& $file->imported_type_target('pick') === null && $file->constant_key('pick') === 'const:Lib\N'
			&& $file->imported_function_target('pick') === ($imports === $removed ? 'Lib\two' : 'Lib\one'),
			'File-local position or alias kind differs');
		if ($imports === $invalid) {
			foreach ([fn() => Incremental_Preparation::prepare($session, $target), $fresh] as $prepare_revision) {
				try {
					$prepare_revision();
					throw new RuntimeException('Expected conflicting imports');
				} catch (diagnostic_group $errors) {
					$messages = array_map(static fn($error) => $error->message_text, $errors->diagnostics);
					verify($messages === ['Conflicting type import: Model', 'Conflicting function import: pick',
						'Conflicting constant import: pick'], 'Conflict order or kind differs');
					foreach ($errors->diagnostics as $i => $error) {
						verify($error->offset === strpos($text, $invalid[4 + $i]), 'Conflict points at the wrong occurrence');
					}
				}
			}
			continue;
		}
		Incremental_Preparation::prepare($session, $target);
		$program = new \scpp\compiler\prepared_program($session->entry_key(), $files, new \scpp\compiler\prepared_entry($file, $target), $session);
		$cpp = Lowered_Cpp_Program::emit($program)->files;
		verify($cpp === Lowered_Cpp_Program::emit($fresh())->files, 'Import edit differs from fresh C++');
		if ($revision === 0) $initial_cpp = $cpp;
		if ($revision === 4) verify($cpp === $initial_cpp, 'Restoring imports changed C++');
	}
} finally {
	foreach (glob($directory . '/*') as $path) unlink($path);
	rmdir($directory);
}
echo "Import lookup, diagnostics, retained files and incremental recovery passed\n";
