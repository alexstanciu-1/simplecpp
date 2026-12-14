<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

/**
 * Snapshot emitted native units and headers for incremental/fresh comparison.
 * @return array<string,string>
 */
function native_artifacts(string $directory): array /** array<string,string> */
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (!in_array($file->getExtension(), ['cpp', 'hpp'], true)) continue;
		$files[substr($file->getPathname(), strlen($directory) + 1)] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return $files;
}

/** Match preparation errors from a retained or fresh project. */
function rejects(Incremental_Project $project, string $message): void
{
	try {
		$project->run();
	} catch (diagnostic|diagnostic_group $error) {
		if (str_contains($error->getMessage(), $message)) return;
		throw new RuntimeException($error->getMessage());
	}
	throw new RuntimeException('Expected enum diagnostic: ' . $message);
}

$directory = $argv[1];
$provider = $directory . '/provider.phs';
$original = file_get_contents($provider);
$output = $directory . '/resident';
$target = new entry_target(31);
$project = new Incremental_Project($directory, $output, $target);
$stamp = time();
$caller = null;
$last_good = [];
$narrowed = preg_replace('/case High = 256;/', 'case High = 255;', $original, 1);
$expanded = preg_replace('/case High = 255;/', 'case High = 255; case Extra = 257;', $narrowed, 1);
foreach ([[$original, null], [$narrowed, null], [$expanded, 'Non-exhaustive match, missing enum cases: Compact::Extra'],
	['', 'Compact'], [$original, null]] as $index => [$text, $diagnostic]) {
	file_put_contents($provider, $text);
	touch($provider, ++$stamp);
	$fresh_output = $directory . '/fresh-' . $index;
	$fresh = new Incremental_Project($directory, $fresh_output, $target);
	if ($diagnostic !== null) {
		rejects($project, $diagnostic);
		rejects($project, $diagnostic);
		rejects($fresh, $diagnostic);
		if (native_artifacts($output) !== $last_good) throw new RuntimeException('Failed revision replaced the native bundle');
		continue;
	}
	$project->run();
	$fresh->run();
	$caller ??= $project->session()->entry->entry->ast;
	if ($caller !== $project->session()->entry->entry->ast) throw new RuntimeException('Unchanged enum caller was reparsed');
	$compact = $project->session()->entry->sources['provider.phs']->ast->declarations['class:Compact'];
	$expected_storage = $index === 1 ? 'uint8' : 'uint16';
	if ($compact->definition->storage()->name !== $expected_storage) throw new RuntimeException('Wrong compact storage after provider edit');
	$last_good = native_artifacts($output);
	if (!$last_good || $last_good !== native_artifacts($fresh_output)) throw new RuntimeException('Enum recovery differs from fresh output');
	if ($project->run()['preparation']['prepared'] !== 0) throw new RuntimeException('No-op prepared enum callers');
}
