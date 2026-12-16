<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

/** Return the diagnostic or emitted source for the current generator revision. */
function revision(Incremental_Project $project, string $output): string
{
	try {
		$project->run();
	} catch (diagnostic|diagnostic_group $error) {
		return $error->getMessage();
	}
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($output)) as $file) {
		if ($file->getExtension() === 'cpp') $files[$file->getFilename()] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return implode('', $files);
}

$work = $argv[1];
$app = $work . '/edits';
mkdir($app);
file_put_contents($app . '/module.json', '{"entry":"main.phs","sources":["main.phs","provider.phs"]}');
file_put_contents($app . '/main.phs', 'foreach (items() as $v) {echo $v; break;} return 0;');
$target = new entry_target(31);
$resident = new Incremental_Project($app, $work . '/kept', $target);
$stamp = time();
$caller = null;
$valid = 'try { yield 1; } finally { echo "F"; }';
foreach ([
	[$valid, 'cursor_finish_items'],
	['yield 2;', 'cursor_close_items'],
	['try { yield 1; } finally { yield 2; }', 'Cannot yield inside finally'],
	['try { yield 1; } catch (Exception $e) {}', 'Catch arms in yield producers are deferred'],
	['try { yield 1; } finally { return; }', 'Return cannot leave a finally block'],
	['while (true) { try { yield 1; } finally { break; } }', 'cannot leave a finally block'],
	['while (true) { try { yield 1; } finally { continue; } }', 'cannot leave a finally block'],
	[null, 'items'],
	[$valid, 'cursor_finish_items'],
] as $i => [$body, $expected]) {
	$provider = $app . '/provider.phs';
	file_put_contents($provider, $body === null ? '' : "function items():Iterator<int> { $body }");
	touch($provider, ++$stamp);
	$output = $work . '/clean' . $i;
	$actual = revision($resident, $work . '/kept');
	$fresh = revision(new Incremental_Project($app, $output, $target), $output);
	if ($actual !== $fresh || !str_contains($actual, $expected)) throw new RuntimeException("Revision $i: " . substr($actual, 0, 180));
	$caller ??= $resident->session()->entry->entry->ast;
	if ($caller !== $resident->session()->entry->entry->ast) throw new RuntimeException('Caller reparsed');
}
