<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, Incremental_Project, Program_Frontend, source_file, value_conversion};

/** Snapshot emitted C++ source units and headers for resident and fresh comparison.
 * @return array<string,string>
 */
function struct_artifacts(string $directory): array
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (!in_array($file->getExtension(), ['cpp', 'hpp'], true)) continue;
		$files[substr($file->getPathname(), strlen($directory) + 1)] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return $files;
}

/** Check preparation diagnostics before output is published. */
function reject_struct_revision(Closure $run, string $message): void
{
	try {
		$run();
	} catch (diagnostic|diagnostic_group $error) {
		if (str_contains($error->getMessage(), $message)) return;
		throw new RuntimeException($error->getMessage());
	}
	throw new RuntimeException('Expected inline struct diagnostic: ' . $message);
}

$target = new entry_target(31);
$frontend = new Program_Frontend();
foreach ([
	[flavor::php, 'struct Gauge { public float $scale = 2; } $item Gauge;'],
	[flavor::cpp, 'struct Gauge { float scale = 2; }; Gauge item;'],
	[flavor::js, 'struct Gauge { scale: float = 2; } let item:Gauge;'],
] as [$flavor, $text]) {
	$source = new source_file('main', $text . ' return 0;', $flavor);
	$program = $frontend->prepare_sources('main', ['main' => $source], $target);
	$field = $program->entry->file->declarations['class:Gauge']->fields['scale'];
	if ($field->conversion !== value_conversion::numeric_floating) {
		throw new RuntimeException('Float field default lost its prepared conversion in ' . $flavor->name);
	}
}
foreach ([
	'struct A { public int $n; } struct B { public int $n; } $a A; $b B = $a;' => 'Unsupported explicit conversion from A to B',
	'struct A { public int $n; } $a A; echo $a + $a;' => 'Unsupported binary operands',
	'struct A { public int $n; } function fill(int &$x):void { $x=1; } $a A; fill($a->n);' => 'Reference argument requires stable variable storage',
	'struct A { public bool $ok; } $a A; ++$a->ok;' => 'Unsupported update type',
	'struct A { public readonly int $n = 0; } $a A; $result = ++$a->n;' => 'Cannot modify readonly property n',
	'struct A { public byte $n = 2; } $a A; $a->n **= 3.0;' => 'Unsupported compound operands or write-back type',
	'struct A { public float $scale; } $a A; $a->scale = 2;' => 'Unsupported implicit conversion from int64 to float64',
	'enum Mode { case Ready = 0; } data struct A { public Mode $mode; public int $n = 0; } $a A = {n:1};' => 'Missing required argument: mode',
	'class C {} $a unique<C>;' => 'Unique owner requires a concrete struct payload',
	'class C {} $a shared<C>;' => 'Classes already use shared storage',
	'class C {} $a weak<value<C>>;' => 'Weak type requires one struct payload',
	'class C {} $a value<value<C>>;' => 'value requires one concrete class',
	'struct S {} $a value<S>;' => 'value requires one concrete class',
	'interface I {} $a value<I>;' => 'value requires one concrete class',
	'abstract class C {} $a value<C>;' => 'Cannot instantiate an abstract class',
	'class C { public function __construct() { $w = weak($this); } } $a value<C> = new C();' => 'Inline construction cannot supply',
	'class C { public function publish():C { return $this; } } $v value<C>; $a = $v->publish();' => 'Method requires an established receiver owner',
	'class C { public function publish():C { return $this; } public function indirect():C { return $this->publish(); } }
	 function use_it(value<C> $v):C { return $v->indirect(); }' => 'Method requires an established receiver owner',
	'struct S { public function f(int $n):void {} } function consume(unique<S> $s):int { return 1; }
	 $s unique<S> = new S(); $s->f(consume(move($s)));' => 'Argument may invalidate the unique method receiver',
	'struct S { public function f(int $n):void {} } function replace(unique<S> &$s):int { $s = new S(); return 1; }
	 $s unique<S> = new S(); $s->f(replace($s));' => 'Argument may invalidate the unique method receiver',
	'class C {} $a = new C(); $b value<C> = $a;' => 'conversion from C to value<C>',
	'class C {} $a value<C> = new C(); $b C = $a;' => 'conversion from value<C> to C',
	'class C {} $a vector<value<C>> = [new C()];' => 'Unavailable runtime specialization',
	'class C {} $a result<result<value<C>>> = new C();' => 'Unavailable runtime specialization',
	'class C { public value<C> $field; }' => 'Recursive inline layout',
	'class C { private function __destruct() {} } $a value<C>;' => 'Inaccessible destructor',
	'class C {} class D extends C {} $a value<D>;' => 'Inline class storage requires',
	'struct S { public function f():void {} } $s unique<S> = new S(); $alias =& $s; $s->f();' => 'requires an unaliased owner',
] as $text => $message) {
	$source = new source_file('main', $text . ' return 0;', flavor::php);
	reject_struct_revision(fn() => $frontend->prepare_sources('main', ['main' => $source], $target), $message);
}

$directory = $argv[1];
$provider = $directory . '/provider.phs';
$cpp_defaults_file = $directory . '/inline_structs_cpp_defaults.cpp';
$js_defaults_file = $directory . '/inline_structs_js_defaults.js';
$enum_file = $directory . '/stage.phs';
[$enum, $record] = explode("\n\n", file_get_contents($provider), 2);
$cpp_defaults = file_get_contents($cpp_defaults_file);
$js_defaults = file_get_contents($js_defaults_file);
$manifest_path = $directory . '/module.json';
$manifest = json_decode(file_get_contents($manifest_path), true, flags: JSON_THROW_ON_ERROR);
$manifest['sources'][] = 'stage.phs';
file_put_contents($manifest_path, json_encode($manifest, JSON_THROW_ON_ERROR));
$compact = str_replace('case Warm = 256;', 'case Warm = 255;', $enum);
$float_sources = [$provider => $record, $cpp_defaults_file => $cpp_defaults, $js_defaults_file => $js_defaults];
$changed_defaults = array_map(fn(string $text): string => str_replace(
	['9007199254740993;', '3.75;'], ['9007199254740995;', '4.25;'], $text), $float_sources);
$private = str_replace('public int $ticks', 'private int $ticks', $record);
$missing = str_replace('case Cold = 0;', 'case Idle = 0;', $compact);
$output = $directory . '/resident';
$project = new Incremental_Project($directory, $output, $target);
$stamp = time();
$caller = null;
$record_ast = null;
$last_good = [];
$initial = [];
$revisions = [
	[[$enum_file => $enum, $provider => $record], null],
	[[$enum_file => $compact], null],
	[$changed_defaults, null],
	[[$provider => $private], 'Cannot access private field Gauge::ticks'],
	[[$enum_file => $missing, $provider => $record], 'Unknown enum case: Stage::Cold'],
];
$owner_method = str_replace('void { $this->n += $delta;', 'void { $published = $this->identity(); $this->n += $delta;', $record);
$revisions[] = [[$provider => $owner_method, $enum_file => $enum], 'Method requires an established receiver owner'];
$revisions[] = [[$provider => str_replace('class InlineCounter', 'struct InlineCounter', $record)], 'value requires one concrete class'];
$revisions[] = [[$provider => str_replace('class InlineLabel', 'class RemovedLabel', $record)], 'value requires one concrete class'];
$revisions[] = [[$provider => $record], null];
foreach ($float_sources as $path => $text) {
	$invalid_default = str_replace('9007199254740993;', '"invalid";', $text);
	$revisions[] = [[$path => $invalid_default, $enum_file => $enum] + $float_sources, 'Unsupported explicit conversion from string to float64'];
}
$revisions[] = [[$enum_file => $enum] + $float_sources, null];
foreach ($revisions as $index => [$changes, $message]) {
	foreach ($changes as $path => $text) {
		if (is_file($path) && file_get_contents($path) === $text) continue;
		file_put_contents($path, $text);
		touch($path, ++$stamp);
	}
	$fresh_output = $directory . '/fresh-' . $index;
	$fresh = new Incremental_Project($directory, $fresh_output, $target);
	if ($message !== null) {
		reject_struct_revision($project->run(...), $message);
		reject_struct_revision($project->run(...), $message);
		reject_struct_revision($fresh->run(...), $message);
		if (struct_artifacts($output) !== $last_good) throw new RuntimeException('Invalid struct revision replaced the native bundle');
		continue;
	}
	$report = $project->run();
	$fresh->run();
	$caller ??= $project->session()->entry->entry->ast;
	if ($caller !== $project->session()->entry->entry->ast) throw new RuntimeException('Unchanged struct caller was reparsed');
	$current_record = $project->session()->entry->sources['provider.phs']->ast;
	$record_ast ??= $current_record;
	if ($index === 1 && $record_ast !== $current_record) throw new RuntimeException('Enum-only edit reparsed the struct declaration');
	$emitted = struct_artifacts($output);
	if (!$emitted || $emitted !== struct_artifacts($fresh_output)) throw new RuntimeException('Struct recovery differs from fresh output');
	$initial = $initial ?: $emitted;
	if (($index === 1 || $index === 2) && ($emitted === $last_good || $report['preparation']['prepared'] === 0)) {
		throw new RuntimeException('Enum width or float default change did not rebuild the dependent struct');
	}
	$last_good = $emitted;
	if ($project->run()['preparation']['prepared'] !== 0) throw new RuntimeException('No-op prepared inline struct readers');
}
if ($initial !== $last_good) throw new RuntimeException('Restoring the struct changed emitted output');
