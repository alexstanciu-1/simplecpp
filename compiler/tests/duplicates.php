<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../host/syntax.php';
require_once __DIR__ . '/../host/compilation.php';

use scpp\compiler\{Source_Frontend, Symbol_Publication, Program_Preparation, Syntax_Inspection,
		Compilation_Inspection, Declaration_Diagnostics, ast_function_declaration, diagnostic_group, entry_target, flavor, source_file};

function verify(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$frontend = new Source_Frontend();
foreach ([
		[flavor::cpp,
			'void f() { int x=1; int x=2; } void other() {} void f() {} void f() {} int y=1; int y=2; return 8;'],
		[flavor::php,
			'function f(): void { $x int=1; $x int=2; } function other(): void {} function f(): void {} function f(): void {} $y int=1; $y int=2; return 8;'],
		[flavor::js,
			'function f(): void { let x: int=1; let x: int=2; } function other(): void {} function f(): void {} function f(): void {} let y: int=1; let y: int=2; return 8;'],
	] as [$flavor, $text])
{
	// A catch binding supplies the first location; the conflicting local supplies the second.
	[$handler, $expected] = match ($flavor) {
		flavor::cpp => ["try {} catch (Exception err) {\nint err=1;}", 'handler:2:5: Duplicate local: err; first declaration at handler:1:25'],
		flavor::php => ["try {} catch (Exception \$err) {\n\$err int=1;}", 'handler:2:1: Duplicate local: err; first declaration at handler:1:25'],
		flavor::js => ["try {} catch (err: Exception) {\nlet err:int=1;}", 'handler:2:5: Duplicate local: err; first declaration at handler:1:15'],
	};
	$handler_file = $frontend->parse(new source_file('handler', $handler, $flavor));
	$errors = Declaration_Diagnostics::locals($handler_file->main()->body());
	verify(count($errors) === 1 && $errors[0]->getMessage() === $expected, 'Catch binding duplicate location changed');

	$publisher = new Symbol_Publication();
	$file = $frontend->collect(new source_file('a', $text, $flavor), $publisher);
	$functions = $file->functions();
	verify(array_map(static fn(ast_function_declaration $f): string => $f->name(), $functions) === ['f', 'other', 'f',
			'f'], 'Lost source order or later declarations');
	$head = $file->declarations['func:f'];
	verify(($head === $functions[0]) && ($head->duplicate_element() === null),
		'File index must not own a function chain');
	foreach ($functions as $function) {
		verify(($function->parent === $file) && ($function->body()->parent === $function),
			'Duplicate syntax lost ownership');
	}
	$locals = array_values($head->body()->locals);
	verify(($locals[0]->duplicate_element() === $locals[1]) && ($locals[1]->duplicate_element() === null),
		'Wrong local chain');
	verify(($locals[0]->id === 0) && ($locals[1]->id === 1), 'Lost local identity');
	verify(count($file->diagnostics) === 4, 'Did not collect all source diagnostics');
	verify(count(Syntax_Inspection::file($file)['functions']) === 4, 'Inspection omitted duplicate bodies');
	verify(count(Compilation_Inspection::collection($file)['diagnostics']) === 4, 'Collection lost errors');
	$symbols = $publisher->publish(['a' => $file]);
	verify(($symbols->declarations['func:f'] === $head) && ($head->duplicate_element() === $functions[2])
		&& ($functions[2]->duplicate_element() === $functions[3]), 'Publication lost duplicate chain');
	$b = $frontend->collect(new source_file('b', 'void f() {}', \scpp\compiler\flavor::cpp));
	$messages = [];
	foreach ([['a' => $file, 'b' => $b], ['b' => $b, 'a' => $file]] as $files)
	{
		try {
			Program_Preparation::prepare('a', $files, new entry_target(31));
			throw new RuntimeException('Ambiguous program reached preparation');
		}
		catch (diagnostic_group $errors)
		{
			verify(count($errors->diagnostics) === 5, 'Did not report every duplicate exactly once');
			foreach ($errors->diagnostics as $error) {
				verify(str_contains($error->getMessage(), 'first declaration at a:'),
					'Missing original location');
			}
			$messages[] = $errors->getMessage();
		}
	}
	verify($messages[0] === $messages[1], 'Diagnostics depend on source arrival order');
	verify(($head->duplicate_element() === $functions[2]) && ($functions[3]->duplicate_element() === $b->declarations['func:f']),
		'Declaring scope did not join cross-file duplicates');
	verify((count($file->functions()) === 4) && (count($b->functions()) === 1),
		'File traversal followed a foreign duplicate');
	try {
		$head->return_type_def();
		throw new RuntimeException('Ambiguous declaration was settled');
	}
	catch (LogicException $expected) {
	}
}
$file = $frontend->parse(new source_file('many', str_repeat('void f() {} ', 1000), flavor::cpp));
verify((count($file->functions()) === 1000) && (count($file->diagnostics) === 999), 'Long chain lost declarations');
$file = $frontend->parse(new source_file('scopes', 'void f() { int x=1; } void g() { int x=2; }', flavor::cpp));
verify($file->diagnostics === [], 'Local names leaked across scopes');
// The file inventory retains source order and all occurrences; its published view omits implicit main.
$declarations = <<<'SRC'
function value():int {return 5;}
global $counter int = 2;
const int LIMIT = 7;
struct Box {
    public int $field;
    public const int SIZE = 1;
    public static int $count = 0;
    public function read():int {return 3;}
}
SRC;
$keys = ['func:value', 'var:counter', 'const:LIMIT', 'class:Box', 'const:Box::SIZE', 'var:Box::count', 'method:Box::read'];
$parse = static fn(string $path, string $text) => $frontend->collect(new source_file($path, $text, flavor::php));
$a = $parse('a.phs', $declarations . "\n" . $declarations . "\nreturn 8;");
$b = $parse('b.phs', $declarations);
$key_of = static fn(\scpp\compiler\ast_file_declaration $node): string => $node->symbol_key();
verify(array_map($key_of, $a->declaration_nodes) === ['func:main', ...$keys, ...$keys], 'Incorrect file inventory');
verify(array_map($key_of, $a->published_declarations()) === [...$keys, ...$keys], 'Incorrect publication inventory');
verify(count($a->diagnostics) === count($keys), 'Missing same-file duplicate diagnostics');
foreach ($keys as $index => $key) {
	verify($a->declarations[$key] === $a->declaration_nodes[$index + 1], 'File index lost first occurrence: ' . $key);
}
$scope = Symbol_Publication::completed(['b' => $b, 'a' => $a]);
verify(!isset($scope->declarations['func:main']), 'Implicit entry escaped its file');
$entries = [];
foreach ($keys as $index => $key) {
	$head = $a->declarations[$key];
	$second = $a->declaration_nodes[1 + count($keys) + $index];
	verify($scope->declarations[$key] === $head && $head->duplicate_element() === $second
		&& $second->duplicate_element() === $b->declarations[$key], 'Wrong duplicate chain: ' . $key);
	$entries[$key] = $scope->entry($key);
}
$errors = Declaration_Diagnostics::published($scope);
verify(count($errors) === 2 * count($keys), 'Missing cross-file duplicate diagnostics');
$watches = new \scpp\compiler\Dependency_Watches();
Symbol_Publication::changes([], [$a], $scope, $watches);
foreach ($entries as $key => $entry) {
	verify($scope->entry($key) === $entry && $entry->declaration() === $b->declarations[$key]
		&& $a->declarations[$key]->duplicate_element() === null, 'Removing a file left a stale head: ' . $key);
}
verify(Declaration_Diagnostics::published($scope) === [], 'Surviving declarations are ambiguous');
echo "Duplicate chains, retained syntax, batched errors, deterministic publication and preparation barrier passed\n";
