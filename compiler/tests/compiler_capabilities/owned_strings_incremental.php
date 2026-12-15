<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

/**
 * Snapshot native source files so failed and recovered revisions can be compared.
 * @return array<string,string>
 */
function string_artifacts(string $directory): array /** array<string,string> */
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (!in_array($file->getExtension(), ['cpp', 'hpp'], true)) continue;
		$files[substr($file->getPathname(), strlen($directory) + 1)] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return $files;
}

$directory = $argv[1];
$provider = $directory . '/provider.phs';
$original = file_get_contents($provider);
$changed = str_replace('01234567890123456789012', 'abcdefghijklmnopqrstuvw', $original);
$missing = str_replace('const string ORIGINAL_TEXT', 'const string RENAMED_TEXT', $changed);
$target = new entry_target(31);
$output = $directory . '/resident';
$project = new Incremental_Project($directory, $output, $target);
$stamp = time();
$caller = null;
$initial = [];
$last_good = [];

foreach ([$original, $changed, $missing, $original] as $revision => $text) {
	file_put_contents($provider, $text);
	touch($provider, ++$stamp);
	try {
		$project->run();
	} catch (diagnostic|diagnostic_group $error) {
		if ($revision !== 2 || !str_contains($error->getMessage(), 'ORIGINAL_TEXT')) throw $error;
		if (string_artifacts($output) !== $last_good) throw new RuntimeException('Invalid string revision replaced native output');
		continue;
	}
	if ($revision === 2) throw new RuntimeException('Removed string constant still resolved');
	$caller ??= $project->session()->entry->entry->ast;
	if ($caller !== $project->session()->entry->entry->ast) throw new RuntimeException('Unchanged string caller was reparsed');
	$emitted = string_artifacts($output);
	$fresh_output = $directory . '/fresh-' . $revision;
	(new Incremental_Project($directory, $fresh_output, $target))->run();
	if (!$emitted || $emitted !== string_artifacts($fresh_output)) throw new RuntimeException('Resident string output differs from fresh output');
	$initial = $initial ?: $emitted;
	if ($revision === 1 && $initial === $emitted) throw new RuntimeException('String constant edit did not change native output');
	$last_good = $emitted;
}
if ($initial !== $last_good) throw new RuntimeException('Restoring the string constant changed native output');
