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
	'enum Mode { case Ready = 0; } data struct A { public Mode $mode; public int $n = 0; } $a A = {n:1};' => 'Missing required argument: mode',
] as $text => $message) {
	$source = new source_file('main', $text . ' return 0;', flavor::php);
	reject_struct_revision(fn() => $frontend->prepare_sources('main', ['main' => $source], $target), $message);
}

$directory = $argv[1];
$provider = $directory . '/provider.phs';
$enum_file = $directory . '/stage.phs';
[$enum, $record] = explode("\n\n", file_get_contents($provider), 2);
$manifest_path = $directory . '/module.json';
$manifest = json_decode(file_get_contents($manifest_path), true, flags: JSON_THROW_ON_ERROR);
$manifest['sources'][] = 'stage.phs';
file_put_contents($manifest_path, json_encode($manifest, JSON_THROW_ON_ERROR));
$compact = str_replace('case Warm = 256;', 'case Warm = 255;', $enum);
$private = str_replace('public int $ticks', 'private int $ticks', $record);
$missing = str_replace('case Cold = 0;', 'case Idle = 0;', $compact);
$output = $directory . '/resident';
$project = new Incremental_Project($directory, $output, $target);
$stamp = time();
$caller = null;
$record_ast = null;
$last_good = [];
$initial = [];
foreach ([[$enum, $record, null], [$compact, $record, null], [$compact, $private, 'Cannot access private field Gauge::ticks'],
	[$missing, $record, 'Unknown enum case: Stage::Cold'], [$enum, $record, null]] as $index => [$enum_text, $record_text, $message]) {
	foreach ([$enum_file => $enum_text, $provider => $record_text] as $path => $text) {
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
	$last_good = struct_artifacts($output);
	if (!$last_good || $last_good !== struct_artifacts($fresh_output)) throw new RuntimeException('Struct recovery differs from fresh output');
	$initial = $initial ?: $last_good;
	if ($index === 1 && ($last_good === $initial || $report['preparation']['prepared'] === 0)) {
		throw new RuntimeException('Enum width change did not rebuild the dependent struct');
	}
	if ($project->run()['preparation']['prepared'] !== 0) throw new RuntimeException('No-op prepared inline struct readers');
}
if ($initial !== $last_good) throw new RuntimeException('Restoring the struct changed emitted output');
