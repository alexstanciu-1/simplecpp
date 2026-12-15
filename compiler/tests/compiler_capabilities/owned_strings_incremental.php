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
$changed = str_replace('"+007"', '"+008"', $changed);
$changed = str_replace('owned namespace global:', 'updated namespace global:', $changed);
$invalid_decimal = str_replace('"+008"', '"+8x"', $changed);
$missing = str_replace('const string ORIGINAL_TEXT', 'const string RENAMED_TEXT', $changed);
$missing_global = str_replace('global $owned_banner', 'global $renamed_banner', $changed);
$target = new entry_target(31);
$output = $directory . '/resident';
$project = new Incremental_Project($directory, $output, $target);
$stamp = time();
$caller = null;
$initial = [];
$last_good = [];

foreach ([$original, $changed, $invalid_decimal, $missing, $missing_global, $original] as $revision => $text) {
	$expected_error = match ($revision) {
		2 => 'Invalid decimal integer text',
		3 => 'ORIGINAL_TEXT',
		4 => 'owned_banner',
		default => null,
	};
	file_put_contents($provider, $text);
	touch($provider, ++$stamp);
	try {
		$project->run();
	} catch (diagnostic|diagnostic_group $error) {
		if ($expected_error === null || !str_contains($error->getMessage(), $expected_error)) throw $error;
		if (string_artifacts($output) !== $last_good) throw new RuntimeException('Invalid string revision replaced native output');
		continue;
	}
	if ($expected_error !== null) throw new RuntimeException('Invalid string revision still compiled');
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
