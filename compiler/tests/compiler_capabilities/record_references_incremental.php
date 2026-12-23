<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, Incremental_Project, Program_Frontend, source_file};

/** Admission errors must precede native publication. */
function reject_record_borrow(Closure $prepare, string $expected): void
{
	try {
		$prepare();
	} catch (diagnostic|diagnostic_group $e) {
		if (str_contains($e->getMessage(), $expected)) return;
		throw new RuntimeException($e->getMessage(), previous: $e);
	}
	throw new RuntimeException('Unexpected record borrow admission: ' . $expected);
}

/** Compare every emitted unit, including cross-file prototypes.
 * @return array<string,string>
 */
function record_bundle(string $root): array
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (in_array($file->getExtension(), ['cpp', 'hpp', 'll'], true)) $files[substr($file->getPathname(), strlen($root))] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return $files;
}

$target = new entry_target(31);
$frontend = new Program_Frontend();
$prefix = 'struct R { public int $n=1; } class C { public int $n=1; } function f(R &$a):void { $a->n++; } ';
foreach ([
	'f(new R());' => 'Reference argument requires stable variable storage',
	'$x shared<R> = new R(); f($x);' => 'Reference argument requires exact storage type',
	'$x ?R = null; f($x);' => 'Reference argument requires exact storage type',
	'function g(value<C> &$v):void {} $x C = new C(); g($x);' => 'Reference argument requires exact storage type',
	'function g(const R &$v):void { f($v); }' => 'Cannot write through read-only reference',
	'async function g(R &$v):void {}' => 'Async parameters require',
	'function g(R &$v):Iterator<int> { yield 1; }' => 'Yield producers require',
	'function &g(R &$v):R { $local R; return $local; }' => 'Reference return must originate',
	'function &g(R &$v, R &$w):R { return $v; }' => 'exactly one writable parameter',
	'function &g(R &$v):R { return $v; } class H { public R $r; } $h H = new H(); $a =& g($h->r);' => 'Reference argument requires stable variable storage',
	'function &g(R &$v):R { return $v; } function h(const R &$v):void { $a =& g($v); }' => 'Cannot write through read-only reference',
	'struct Locked { public readonly int $n = 1; } function g(Locked &$v):void { $v->n++; }' => 'Cannot modify readonly property',
] as $body => $expected) {
	$file = new source_file('main', $prefix . $body . ' return 0;', flavor::php);
	reject_record_borrow(fn() => $frontend->prepare_sources('main', ['main' => $file], $target), $expected);
}

$stamp = time();
foreach ([
	'phs' => 'function bump(R &$v):void { $v->n++; }',
	'cpp' => 'void bump(R &v) { v->n++; }',
	'js' => 'function bump(&v: R):void { v.n++; }',
] as $extension => $source) {
	$dir = $argv[1] . '/edit-' . $extension;
	mkdir($dir);
	$name = 'edit.' . $extension;
	$file = $dir . '/' . $name;
	file_put_contents($dir . '/module.json', json_encode(['entry' => 'main.phs', 'sources' => ['main.phs', $name]]));
	file_put_contents($dir . '/main.phs', 'struct R { public int $n=1; } $r R; bump($r); echo $r->n; return 0;');
	$project = new Incremental_Project($dir, $dir . '/resident', $target);
	$caller = $original = null;
	foreach ([$source, str_replace('&', '', $source), '', $source] as $index => $revision) {
		file_put_contents($file, $revision);
		touch($file, ++$stamp);
		$fresh = new Incremental_Project($dir, $dir . '/fresh-' . $index, $target);
		if ($revision === '') {
			reject_record_borrow($project->run(...), 'bump');
			reject_record_borrow($fresh->run(...), 'bump');
			if ($last !== record_bundle($dir . '/resident')) throw new RuntimeException('Error replaced live output');
			continue;
		}
		$project->run();
		$fresh->run();
		$caller ??= $project->session()->entry->entry->ast;
		if ($caller !== $project->session()->entry->entry->ast) throw new RuntimeException('Reparsed record caller');
		$last = record_bundle($dir . '/resident');
		if (!$last || $last !== record_bundle($dir . '/fresh-' . $index)) throw new RuntimeException('Stale reference output ' . $name);
		$original ??= $last;
		if (($last === $original) !== ($revision === $source)) throw new RuntimeException('Passing mode edit lost ' . $name);
	}
}

// Change the returned parameter index without editing the named caller.
foreach (['cpp', 'llvm'] as $backend) {
	$dir = $argv[1] . '/origin-' . $backend;
	mkdir($dir);
	file_put_contents($dir . '/module.json', '{"entry":"main.phs","sources":["main.phs","provider.phs"]}');
	file_put_contents($dir . '/main.phs', 'struct R { public int $n; } $r R; $a =& pick(v: $r, tag: 2); $a->n++; return $r->n;');
	$project = new Incremental_Project($dir, $dir . '/resident', $target, llvm: $backend === 'llvm');
	$first = 'function &pick(R &$v, int $tag):R { return $v; }';
	$second = 'function &pick(int $tag, R &$v):R { return $v; }';
	$original = null;
	foreach ([$first, $second, '', $first] as $index => $revision) {
		file_put_contents($dir . '/provider.phs', $revision);
		touch($dir . '/provider.phs', ++$stamp);
		$fresh = new Incremental_Project($dir, $dir . '/fresh-' . $index, $target, llvm: $backend === 'llvm');
		if ($revision === '') {
			reject_record_borrow($project->run(...), 'Named arguments require');
			reject_record_borrow($fresh->run(...), 'Named arguments require');
			if ($last !== record_bundle($dir . '/resident')) throw new RuntimeException('Lost previous origin');
			continue;
		}
		$project->run();
		$fresh->run();
		$last = record_bundle($dir . '/resident');
		if (!$last || $last !== record_bundle($dir . '/fresh-' . $index)) throw new RuntimeException('Stale origin ' . $backend);
		$original ??= $last;
		if (($last === $original) !== ($revision === $first)) throw new RuntimeException('Origin edit lost ' . $backend);
	}
}
