<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/syntax.php';
use scpp\compiler\{flavor, source_file, Source_Frontend, Program_Frontend, Project_Compiler,
	Incremental_Preparation, entry_target, Lowered_Cpp_Program, Syntax_Cursor, Tokenizer, Namespace_Syntax, diagnostic_group, diagnostic, change_status};

function verify(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

/** Create one namespace body using each flavor's chosen surface syntax. */
function wrap(flavor $flavor, string $namespace, string $code): string
{
	$path = str_replace('\\', match ($flavor) {
		flavor::php => '\\', flavor::cpp => '::', flavor::js => '.',
	}, $namespace);
	return $flavor === flavor::php ? "namespace $path; $code" : "namespace $path { $code }";
}

function function_text(flavor $flavor, string $name, string $body): string
{
	return $flavor === flavor::cpp ? "void $name() { $body }" : "function $name(): void { $body }";
}

/** @param Closure $action Must reject unsupported syntax or invalid name resolution. */
function rejects(Closure $action, string $message): void
{
	try {
		$action();
	}
	catch (diagnostic|diagnostic_group $error) {
		verify(str_contains($error->getMessage(), $message), 'Wrong diagnostic: ' . $error->getMessage());
		return;
	}
	throw new RuntimeException('Expected diagnostic: ' . $message);
}

// The selector caller owns the opening brace. The class-marker caller rejects it at the same offset.
foreach ([
	['\Ns\$value;', false, '\Ns\value', 'ordinary', 4, 10],
	['Type::$field;', false, 'Type::field', 'ordinary', 3, 12],
	['Type::Item;', true, 'Type::Item', 'constant_name', 3, 10],
	['Ns\Type::class;', false, 'Ns\Type', 'type_marker', 5, 14],
	['Type::{x};', true, 'Type', 'selector', 2, 6],
	['Type::{x};', false, null, null, 2, 6],
] as [$text, $allow_selector, $name, $kind, $position, $offset]) {
	$source = new source_file('path', $text, flavor::php);
	$cursor = new Syntax_Cursor((new Tokenizer($source))->tokenize());
	$names = new Namespace_Syntax($cursor);
	if ($name === null) {
		rejects(fn() => $names->variable_path($allow_selector), 'path:1:7: Expected identifier');
	}
	else {
		$parsed = $names->variable_path($allow_selector);
		verify([$parsed->name, $parsed->kind->name] === [$name, $kind], $text);
	}
	verify([$cursor->position(), $cursor->offset()] === [$position, $offset], 'Cursor after ' . $text);
}

// A single namespace can be merged into a later preamble. Empty or mixed output has no such scope.
$one = "namespace A {\nstruct One;\n}\n";
$two = "namespace B {\nstruct Two;\n}\n";
$first = new \scpp\compiler\cpp_scoped_declaration('', $one);
$second = new \scpp\compiler\cpp_scoped_declaration('B', $two);
foreach ([
	[[], '', ''],
	[[$first, new \scpp\compiler\cpp_scoped_declaration('B', ''), new \scpp\compiler\cpp_scoped_declaration('A', $one)],
		'A', "namespace A {\nstruct One;\nstruct One;\n}\n"],
	[[$first, $second, $first], '', $one . "\n" . $two . "\n" . $one],
	[[$first, new \scpp\compiler\cpp_scoped_declaration('', 'int global;'), $first], '', $one . "\nint global;\n\n" . $one],
] as [$fragments, $scope, $text]) {
	$result = \scpp\compiler\Cpp_Namespace::join($fragments);
	verify([$result->scope, $result->declaration] === [$scope, $text], 'Scoped declaration changed');
}

$outputs = [];
$fixtures = [];
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor)
{
	$separator = match ($flavor) {
		flavor::php => '\\', flavor::cpp => '::', flavor::js => '.',
	};
	$root_marker = $flavor === flavor::cpp ? '::' : '\\';
	$ping = function_text($flavor, 'ping', 'echo "lib\n"; return;');
	$main = wrap($flavor, 'App', 'run(); Sub' . $separator . 'ping(); ' . $root_marker . 'Lib' . $separator
		. 'ping(); ' . $root_marker . 'global_ping(); return 8;');
	$sources = [
		'main' => new source_file('main', $main, $flavor),
		'app' => new source_file('app', wrap($flavor, 'App', function_text($flavor, 'run', 'echo "app\n";')), $flavor),
		'sub' => new source_file('sub', wrap($flavor, 'App\Sub', $ping), $flavor),
		'lib' => new source_file('lib', wrap($flavor, 'Lib', $ping), $flavor),
		'global' => new source_file('global', function_text($flavor, 'global_ping', 'echo "root\n";')
			. function_text($flavor, 'Lib_ns_ping', 'return;'), $flavor),
	];
	$fixtures[$flavor->value] = $sources;
	$program = (new Program_Frontend())->prepare_sources('main', $sources, new entry_target(31));
	$entry = $program->entry->body();
	verify($entry->scope->namespace === 'App', 'Entry lost namespace context');
	verify($entry->statements[1]->value->name === 'Sub\ping', 'Relative AST path not normalized');
	verify($entry->statements[2]->value->name === '\Lib\ping', 'Root marker not preserved');
	verify($entry->statements[1]->function_def()->name() === 'App\Sub\ping', 'Relative qualified lookup failed');
	verify($entry->statements[2]->function_def()->namespace === 'Lib', 'Root lookup failed');
	verify($entry->statements[2]->function_def()->short_name === 'ping', 'Short identity lost');
	verify($entry->statements[2]->source_text() === $root_marker . 'Lib' . $separator . 'ping();', 'Original spelling lost');
	$output = Lowered_Cpp_Program::emit($program);
	$outputs[] = $output->files;
	$emitted = implode("\n", $output->files);
	$literal = 'fn_Lib_ns_ping';
	$qualified = 'fn_Q_3_Lib_ns_4_ping';
	verify(str_contains($emitted, "void $literal() {") && str_contains($emitted, "void $qualified() {"),
		'A literal namespace separator collided with a qualified source name');
	foreach (['fn_Q_3_App_ns_3_Sub_ns_4_ping', $qualified] as $symbol) {
		verify(str_contains($emitted, "void $symbol();") && str_contains($emitted, "    $symbol();"),
			'Missing qualified cross-unit name ' . $symbol);
	}
	if (isset($argv[1])) {
		$dest = $argv[1] . '/' . $flavor->value;
		foreach ($output->files as $path => $text) {
			if (!is_dir(dirname($dest . '/' . $path))) {
				mkdir(dirname($dest . '/' . $path), 0777, true);
			}
			file_put_contents($dest . '/' . $path, $text);
		}
	}
	$sources['main'] = new source_file('main', wrap($flavor, 'App\Nested', 'run(); return 8;'), $flavor);
	rejects(fn() => (new Program_Frontend())->prepare_sources('main', $sources, new entry_target(31)), 'Unknown function');
	$sources['main'] = new source_file('main', wrap($flavor, 'App', 'global_ping(); return 8;'), $flavor);
	rejects(fn() => (new Program_Frontend())->prepare_sources('main', $sources, new entry_target(31)), 'Unknown function');
	$sources['main'] = new source_file('main', $main, $flavor);
	$sources['duplicate'] = new source_file('duplicate', wrap($flavor, 'Lib', $ping), $flavor);
	rejects(fn() => (new Program_Frontend())->prepare_sources('main', $sources, new entry_target(31)), 'Duplicate function: Lib\ping');
	$frontend = new Source_Frontend();
	$local_text = match ($flavor) {
		flavor::php => '$value int = 8;', flavor::cpp => 'int value = 8;', flavor::js => 'let value: int = 8;',
	};
	$local_root = $frontend->parse(new source_file('local', wrap($flavor, 'App', $local_text), $flavor));
	$local = $local_root->main()->body()->locals[0];
	verify(($local->short_name === 'value') && ($local->namespace === null) && ($local->symbol_key() === 'var:value'), 'Local identity was namespace-qualified');
	$inspection = \scpp\compiler\Syntax_Inspection::file($program->entry->file);
	$span = $inspection['statements'][2]['name']['span'];
	verify(substr($main, $span['start'], $span['end'] - $span['start']) === $root_marker . 'Lib' . $separator . 'ping', 'Qualified-name diagnostic span incomplete');
	rejects(fn() => $frontend->parse(new source_file('bad', wrap($flavor, 'App', 'namespace Other {}'), $flavor)), 'namespaces');
	rejects(fn() => $frontend->parse(new source_file('bad', wrap($flavor, 'App', 'export ' . $ping), $flavor)), $flavor === flavor::js ? 'export' : 'Expected');
	if ($flavor !== flavor::php) {
		rejects(fn() => $frontend->parse(new source_file('bad', 'namespace App; return 8;', $flavor)), 'Expected {');
		rejects(fn() => $frontend->parse(new source_file('bad', wrap($flavor, 'App', '') . 'return 8;', $flavor)), 'Only one namespace');
	}

	// Body edit/move retains callable identity; namespace rename removes old and adds new keys.
	$directory = sys_get_temp_dir() . '/scpp-namespaces-' . bin2hex(random_bytes(8));
	mkdir($directory);
	try
	{
		file_put_contents($directory . '/module.json', json_encode(['entry' => 'main.' . $flavor->source_extension()], \JSON_THROW_ON_ERROR));
		$main_path = $directory . '/main.' . $flavor->source_extension();
		$lib_path = $directory . '/lib.' . $flavor->source_extension();
		file_put_contents($main_path, wrap($flavor, 'App', $root_marker . 'Lib' . $separator . 'ping(); return 8;'));
		file_put_contents($lib_path, wrap($flavor, 'Lib', $ping));
		$compiler = new Project_Compiler();
		$session = $compiler->frontend($directory);
		verify(Incremental_Preparation::prepare($session, new entry_target(31)) == new \scpp\compiler\preparation_counts(2, 0), 'Cold preparation');
		$caller = $session->entry->entry->ast;
		$slot = $session->scope->entry('func:Lib\ping');
		file_put_contents($lib_path, wrap($flavor, 'Lib', $ping) . ' // body-neutral edit');
		$session = $compiler->frontend($directory, $session);
		verify($session->entry->entry->ast === $caller, 'Unchanged caller AST was replaced');
		verify(Incremental_Preparation::prepare($session, new entry_target(31)) == new \scpp\compiler\preparation_counts(1, 1), 'Caller invalidated by equivalent contract');
		file_put_contents($lib_path, wrap($flavor, 'Elsewhere', $ping));
		$session = $compiler->frontend($directory, $session);
		verify(($slot->status === change_status::removed) && ($session->scope->resolve('func:Elsewhere\ping') !== null), 'Namespace rename did not remove/add');
		rejects(fn() => Incremental_Preparation::prepare($session, new entry_target(31)), 'Unknown function');
		verify($session->dependency_watches->observer_count($slot) === 1, 'Missing qualified symbol lost watcher');
		file_put_contents($lib_path, wrap($flavor, 'Lib', $ping));
		$session = $compiler->frontend($directory, $session);
		verify($session->scope->entry('func:Lib\ping') === $slot, 'Reintroduced namespace identity replaced');
		verify(Incremental_Preparation::prepare($session, new entry_target(31)) == new \scpp\compiler\preparation_counts(2, 0), 'Reintroduction did not repair caller');
	}
	finally {
		foreach (glob($directory . '/*') as $path) {
			unlink($path);
		}
		rmdir($directory);
	}
}
verify(($outputs[0] === $outputs[1]) && ($outputs[1] === $outputs[2]), 'Flavor normalization changed emitted identities');
$php = new Source_Frontend();
verify($php->parse(new source_file('global', 'namespace { return 8; }', flavor::php))->scope->namespace === null, 'Global PHP block');
$js = ['main' => new source_file('main', 'let Lib: int = 1; Lib.ping(); return 8;', flavor::js),
	'lib' => new source_file('lib', 'namespace Lib { function ping(): void {} }', flavor::js)];
rejects(fn() => (new Program_Frontend())->prepare_sources('main', $js, new entry_target(31)), 'Member calls');
$js['main'] = new source_file('main', 'let Lib: int = 1; \\Lib.ping(); return 8;', flavor::js);
(new Program_Frontend())->prepare_sources('main', $js, new entry_target(31));
$mixed = $fixtures['php'];
$mixed['app'] = $fixtures['cpp']['app'];
$mixed['sub'] = $fixtures['js']['sub'];
$mixed_program = (new Program_Frontend())->prepare_sources('main', $mixed, new entry_target(31));
$mixed_output = Lowered_Cpp_Program::emit($mixed_program);
verify($mixed_output->files === $outputs[0], 'Mixed-flavor namespace resolution differs');
if (isset($argv[1])) {
	foreach ($mixed_output->files as $path => $text) {
		$dest = $argv[1] . '/mixed/' . $path;
		if (!is_dir(dirname($dest))) {
			mkdir(dirname($dest), 0777, true);
		}
		file_put_contents($dest, $text);
	}
}
// Distinct source scopes may use the same record name and a spelling also used by a generated owner.
$scoped = ['main' => new source_file('main', 'if (\Billing\exercise() !== 0) { return 77; } return \Billing\issued_line() + \Archive\issued_line();', flavor::php)];
foreach (['Billing' => 3, 'Archive' => 5] as $scope => $value) {
	$source = 'class Product { public int $value = ' . $value . '; public function price():int { return $this->value; } } struct owner_Product { public int $extra = 1; } struct fn_issued_line { public int $delta = 0; }'
		. ' function products(): vector<Product> { $items vector<Product> = []; $items[] = new Product(); return $items; }';
	$scoped[$scope] = new source_file($scope, wrap(flavor::php, $scope, $source), flavor::php);
	$scoped[$scope . '_total'] = new source_file($scope . '_total', wrap(flavor::php, $scope,
		'function issued_line(): int { $x owner_Product; $c fn_issued_line; $items = products(); return $items[0]->price() + $x->extra - 1 + $c->delta; }'), flavor::php);
}
$scoped['Archive_probe'] = new source_file('Archive_probe', wrap(flavor::php, 'Archive',
	'function select_product(Product $p):int { return 9; }'), flavor::php);
$scoped['exercise'] = new source_file('exercise', wrap(flavor::php, 'Billing', <<<'PHS'
function select_product(\Archive\Product $p):int { return 7; }
function count_read(int &$hits, Product $p):Product { $hits += 1; return $p; }
function replace_price(Product $p):int { $p->value = 9; return 3; }
function left_failure():Product { throw new Exception("Billing::left"); }
function right_failure():int { throw new Exception("Billing::right"); }
function exercise():int {
    $foreign = new \Archive\Product();
    if (\Archive\select_product($foreign) !== 9 || select_product($foreign) !== 7) { return 1; }
    $target function<int()> = \Archive\issued_line(...);
    if ($target() !== 5) { return 2; }
    $p = new Product(); $position int = 3;
    $hits int = 0;
    if (!(count_read($hits, $p)->value === $position) || $hits !== 1) { return 6; }
    if ($p->value !== $position || !($p->value === replace_price($p)) || $p->value !== 9) { return 3; }
    try { if (left_failure()->value === right_failure()) { return 4; } }
    catch (Exception $e) { if ($e->get_message() === "Billing::left") { return 0; } }
    return 5;
}
PHS), flavor::php);
verify(\scpp\compiler\Cpp_Identifier::artifact_key('A::B::vector_Product')
	!== \scpp\compiler\Cpp_Identifier::artifact_key('A_ns_B::vector_Product'), 'Literal separator collided with a nested scope');
$scoped_output = Lowered_Cpp_Program::emit((new Program_Frontend())->prepare_sources('main', $scoped, new entry_target(31)));
$exercise = $scoped_output->files[$scoped_output->source_units['exercise']];
verify(preg_match('/const int64_t (v\d+) = v\d+;.*?fn_Q_7_Billing_ns_13_replace_price\([^;]+;[^}]+}\s*if \(\1 == /s', $exercise) === 1,
	'The field value must be captured before the mutating right operand');
verify(str_contains($exercise, 'Billing\072\072left') && str_contains($exercise, ' = fn_Q_7_Archive_ns_14_select_product('),
	'Scoped spelling corrupted a literal or changed a foreign call');
$paths = \scpp\compiler\Cpp_Artifact_Names::paths($scoped_output, []);
foreach (['Billing', 'Archive'] as $scope) {
	$unit = $scoped_output->source_units[$scope];
	verify($paths[$unit] === "units/$scope/$scope.cpp", 'Source directory lost namespace');
	$qualified = 'Q_7_' . $scope . '_ns_7_Product';
	verify(str_contains($scoped_output->files[$unit], "struct r_$qualified {")
		&& str_contains($scoped_output->files[$unit], "fn_{$qualified}_member_5_price("), 'Receiver layout or method lost its source scope');
}
if (isset($argv[1])) {
	foreach ($scoped_output->files as $path => $text) {
		$dest = $argv[1] . '/scoped/' . $path;
		if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0777, true);
		file_put_contents($dest, $text);
	}
}
$layout_header = 'struct Header { public uint8 $tag; public int $length; }';
$layout_entry = static fn(string $text) => (new Program_Frontend())->prepare_sources('main',
	['main' => new source_file('main', $text, flavor::php)], new entry_target(31))->entry;
$layout_cpp = Lowered_Cpp_Program::standalone($layout_entry($layout_header
	. 'echo layout_sizeof(Header), layout_alignof(Header), layout_offsetof(Header, length), layout_field_sizeof(Header, tag);'));
verify(str_contains($layout_cpp, 'uint8_t f_tag;'), 'An inline uint8 field must occupy one byte');
foreach (['sizeof(r_Header)', 'alignof(r_Header)', 'offsetof(r_Header, f_length)', 'sizeof(r_Header::f_tag)'] as $expression) {
	verify(str_contains($layout_cpp, $expression), 'Missing target layout expression: ' . $expression);
}
rejects(fn() => $layout_entry($layout_header . 'echo layout_offsetof(Header, missing);'), 'direct public instance field');
rejects(fn() => $layout_entry('struct Header { private int $tag; public int $length; } echo layout_offsetof(Header, length);'),
	'public-field layout');
rejects(fn() => $layout_entry($layout_header . '$name = "length"; echo layout_field_sizeof(Header, $name);'), 'direct public instance field');
$shadowed_query = Lowered_Cpp_Program::standalone($layout_entry(
	'function layout_offsetof(int $a, int $b): int { return $a + $b; } echo layout_offsetof(40, 2);'));
verify(str_contains($shadowed_query, 'fn_layout_offsetof('), 'Source function must shadow the query');

rejects(fn() => $layout_entry('union Bad { public int $value = 1; } $value = new Bad();'),
	'without a default');
rejects(fn() => $layout_entry('struct Nested { public string $value; } union Bad { public Nested $nested; } $value = new Bad();'),
	'trivial storage');
rejects(fn() => $layout_entry('union Bad {}'), 'nonempty instance-field body');

echo "Namespace identity, lookup, duplicates, flavor normalization and incremental watches passed\n";
