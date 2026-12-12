<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/preparation_snapshot.php';

use scpp\compiler\{Lowered_Cpp_Program, Function_Preparation, Preparation, Program_Frontend,
		Source_Frontend, Symbol_Publication, ast_function_declaration, declaration_sink, diagnostic,
		entry_target, flavor, ast_call_statement, ast_return_statement, source_file};

function verify(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

/** Observe the real discovery boundary without reading mutable body fields. */
final class Discovery_Probe implements declaration_sink
{
	/** Native owning; test coordinator. */
	public Symbol_Publication $publication;
	/** @var ast_function_declaration[] Native non-owning discovered declarations. */
	public array $seen /** list<ast_function_declaration> */ = [];

	public function __construct()
	{
		$this->publication = new Symbol_Publication();
	}

	/** Discovery precedes body completion and only makes the candidate pending. */
	public function discovered(\scpp\compiler\ast_file_declaration $function): void
	{
		try {
			$function->body();
			throw new RuntimeException('Discovery was deferred until body completion');
		}
		catch (LogicException $expected) {
		}
		$this->seen[] = $function;
		$this->publication->discovered($function);
	}
}

$frontend = new Source_Frontend();
$target = new entry_target(31);
$outputs = [];
foreach ([
		[flavor::cpp,
			'ping(); int ret=8; return ret; void ping() { int local=9; pong(); return; } void pong() {}'],
		[flavor::php,
			'ping(); $ret int=8; return $ret; function ping(): void { $local int=9; pong(); return; } function pong(): void {}'],
		[flavor::js,
			'ping(); let ret: int=8; return ret; function ping(): void { let local: int=9; pong(); return; } function pong(): void {}'],
	] as [$flavor, $text])
{
	$probe = new Discovery_Probe();
	$file = $frontend->collect(new source_file('source', $text, $flavor), $probe);
	verify($probe->seen === $file->functions(), 'Discovery identity differs from retained identity');
	verify(count($file->main()->body()->locals) === 1, 'Function locals leaked into entry collection');
	$symbols = $probe->publication->publish(['source' => $file]);
	verify(count($symbols->declarations) === 2, 'Global index contains wrong declarations');
	$program = scpp\compiler\Program_Preparation::prepare('source', ['source' => $file], $target, $symbols);
	$entry = $program->entry;
	[$ping, $pong] = $entry->file->functions();
	verify($entry->body()->statements[0] instanceof ast_call_statement, 'Missing prepared entry call');
	verify($entry->body()->statements[0]->function_def() === $ping,
		'Entry call did not bind exact callable contract');
	verify($ping->body()->statements[1]->function_def() === $pong, 'Forward function call binding differs');
	verify($ping->body()->statements[2] instanceof ast_return_statement, 'Bare return has wrong facts');
	verify($pong->body()->statements === [], 'Empty void body requires invented statements');
	verify($file->declarations['func:ping'] === $ping, 'Signature facts not attached to declaration');
	$ping->body()->require_prepared();
	verify($file->declarations['func:ping']->body() === $ping->body(), 'Body identity changed');
	verify($ping->body()->statements[0]->id === 0, 'Body-local identity not independent');
	$outputs[] = Lowered_Cpp_Program::standalone($entry);
	try {
		$probe->publication->discovered($file->functions()[0]);
		throw new RuntimeException('Late discovery was accepted');
	}
	catch (LogicException $expected) {
	}
}
verify(count(array_unique($outputs)) === 1, 'Function output differs by source flavor');

// Standalone lowering must accept a void call as the operand of a void return.
$publication = new Symbol_Publication();
$file = $frontend->collect(new source_file('forward', 'function ping(): void { echo "P"; }'
	. 'function wrap(): void { return ping(); } wrap();', flavor::php), $publication);
$program = scpp\compiler\Program_Preparation::prepare('forward', ['forward' => $file], $target,
	$publication->publish(['forward' => $file]));
Lowered_Cpp_Program::standalone($program->entry);

// A caller only needs the signature, even when its callee body has not been prepared.
$file = $frontend->collect(new source_file('contracts',
		'function first(): void { return 9; } function second(): void { first(); } return 8;', flavor::php));
$callables = Function_Preparation::declarations(Symbol_Publication::completed(['contracts' => $file]));
(new Preparation())->function_body($file->functions()[1]->body(), $callables);
verify($file->functions()[1]->body()->statements[0]->function_def() === $file->functions()[0],
	'Call required callee body');
try {
	$file->functions()[0]->body()->require_prepared();
	throw new RuntimeException('Call lookup prepared a foreign body');
}
catch (LogicException $expected) {
}

$recursive = $frontend->prepare(new source_file('recursive',
		'function a(): void { b(); } function b(): void { a(); } return 8;', flavor::php), $target);
verify($recursive->file->functions()[0]->body()->statements[0]->function_def() === $recursive->file->functions()[1],
	'Mutual recursion failed');
$self = $frontend->prepare(new source_file('self', 'void a() { a(); } return 8;', flavor::cpp), $target);
verify($self->file->functions()[0]->body()->statements[0]->function_def() === $self->file->functions()[0],
	'Self recursion failed');

foreach ([
		['function f(): void { return 8; } return 8;', 'cannot return a value'],
		['function f(): int {} return 8;', 'requires a value return'],
		['function f() {} return 8;', 'explicit return type'],
		['function f($x int): void {} return 8;', 'explicit parameter type'],
		['function f($x): int { return $x; } return 8;', 'explicit parameter type'],
		['function f(int $first, $x = 1): int { return $x; } return 8;', 'explicit parameter type'],
		['class C { public function f(&$x): int { return $x; } } return 8;', 'explicit parameter type'],
		['function f(): void {} f(8); return 8;', 'Argument count mismatch'],
		['function f(): void { function g(): void {} } return 8;', 'Nested functions'],
		['function f(): void {} function f(): void {} return 8;', 'Duplicate function'],
		['missing(); return 8;', 'Unknown function'],
		['function f(): void { missing(); } return 8;', 'Unknown function'],
		['$x int=8; function f(): void { $y int=$x; } return 8;', 'not-yet-initialized'],
		['function f(): void { $x int=8; } function g(): void { $y int=$x; } return 8;', 'not-yet-initialized'],
		['function f(): void { return; f(); } return 8;', 'after return'],
		['return;', 'Entry requires a value'],
	] as [$text, $message])
{
	try {
		$frontend->prepare(new source_file('bad', $text, flavor::php), $target);
		throw new RuntimeException('Accepted invalid source: ' . $text);
	}
	catch (diagnostic|\scpp\compiler\diagnostic_group $error) {
		verify(str_contains($error->getMessage(), $message), $error->getMessage());
	}
}

$publication = new Symbol_Publication();
try {
	$frontend->collect(new source_file('partial', 'function broken(): void {', flavor::php), $publication);
	throw new RuntimeException('Partial function accepted');
}
catch (diagnostic $expected) {
}
try {
	$publication->publish([]);
	throw new RuntimeException('Failed source candidate became globally visible');
}
catch (LogicException $expected) {
}

$sources = [
	'main' => new source_file('main', 'start(); return 8;', flavor::php),
	'mid' => new source_file('mid', 'void start() { finish(); }', flavor::cpp),
	'end' => new source_file('end', 'function finish(): void { return; }', flavor::js),
];
$program = (new Program_Frontend())->prepare_sources('main', $sources, $target);
verify($program->entry->body()->statements[0]->function_def() === $program->files['mid']->functions()[0],
	'Cross-source identity lost');
$snapshot = new Preparation_Snapshot();
$facts_before = $snapshot->capture($program);
$output = Lowered_Cpp_Program::emit($program);
verify($snapshot->capture($program) === $facts_before, 'Lowering mutated semantic facts');
// Equal fields must not hide a rebound target, and observation must permit retirement.
$first = (object)['value' => 1];
$second = clone $first;
$slot = (object)['target' => WeakReference::create($first)];
$before = $snapshot->capture($slot);
$slot->target = WeakReference::create($second);
$rebound = $snapshot->capture($slot);
verify($rebound !== $before, 'Purity snapshot missed rebinding');
$second->value = 2;
$mutated = $snapshot->capture($slot);
verify($mutated !== $rebound, 'Purity snapshot missed target mutation');
unset($second);
verify($slot->target->get() === null && $snapshot->capture($slot) !== $mutated, 'Purity snapshot missed expiry');
$reordered = (new Program_Frontend())->prepare_sources('main', array_reverse($sources, true), $target);
verify(Lowered_Cpp_Program::emit($reordered)->files === $output->files, 'Input order changes function emission');
$messages = [];
$duplicates = $sources;
$duplicates['duplicate'] = new source_file('duplicate', 'void start() {}', flavor::cpp);
foreach ([$duplicates, array_reverse($duplicates, true)] as $inventory)
{
	try {
		(new Program_Frontend())->prepare_sources('main', $inventory, $target);
		throw new RuntimeException('Duplicate cross-file function accepted');
	}
	catch (diagnostic|\scpp\compiler\diagnostic_group $error) {
		$messages[] = $error->getMessage();
	}
}
verify(($messages[0] === $messages[1]) && str_contains($messages[0], 'Duplicate function'),
	'Duplicate diagnostics depend on arrival order');
echo "Function discovery, signature/body ownership, calls, recursion and multifile semantics passed\n";
