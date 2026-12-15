<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/emit_llvm/unit.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project, Lowering_Publication, prepared_entry, prepared_program, Scalar_Llvm};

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

/** Capture one frontend generation for LLVM emission. */
function string_program(Incremental_Project $project, entry_target $target): prepared_program
{
	$session = $project->session();
	$files = $session->files();
	$entry = $session->entry_key();
	return new prepared_program($entry, $files, new prepared_entry($files[$entry], $target), $session);
}

/**
 * Emit LLVM units and the adapter companion from the successfully prepared generation.
 * @return array<string,string>
 */
function string_llvm(prepared_program $program): array /** array<string,string> */
{
	$artifacts = [];
	$adapters = [];
	foreach ((new Lowering_Publication($program))->finish() as $path => $unit) {
		$emitter = new Scalar_Llvm(cross_unit: true);
		$emitter->unit($unit);
		$artifacts[$path . '.ll'] = $emitter->finish();
		$adapters += $emitter->runtime_calls;
	}
	if ($adapters !== []) $artifacts['runtime_bindings.cpp'] = Scalar_Llvm::runtime_adapters($adapters);
	ksort($artifacts);
	return $artifacts;
}

$directory = $argv[1];
$provider = $directory . '/provider.phs';
$entry_file = $directory . '/main.phs';
$main = file_get_contents($entry_file);
$provider_source = file_get_contents($provider);
$original = $provider_source . <<<'PHS'

final class ResidentStringLabel implements Stringable {
	public override function to_string(): string { return "before"; }
}
PHS;
file_put_contents($entry_file, "echo new ResidentStringLabel();\n" . $main);
$changed = str_replace('01234567890123456789012', 'abcdefghijklmnopqrstuvw', $original);
$changed = str_replace('"+007"', '"+008"', $changed);
$changed = str_replace('owned namespace global:', 'updated namespace global:', $changed);
$changed_formatter = str_replace('return "before";', 'return "after";', $changed);
$bad_signature = str_replace('to_string(): string { return "after"; }', 'to_string(): int { return 7; }', $changed_formatter);
$no_contract = str_replace([' implements Stringable', 'public override function'], ['', 'public function'], $changed_formatter);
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

$revisions = [
	'initial' => [$original, null],
	'edit-values' => [$changed, null],
	'invalid-constant' => [$invalid_decimal, 'Invalid decimal integer text'],
	'missing-constant' => [$missing, 'ORIGINAL_TEXT'],
	'missing-global' => [$missing_global, 'owned_banner'],
	'edit-formatter' => [$changed_formatter, null],
	'invalid-signature' => [$bad_signature, 'signature must match'],
	'missing-contract' => [$no_contract, 'printable scalar or Stringable'],
	'restore-contract' => [$changed_formatter, null],
	'restore-original' => [$original, null],
];
foreach ($revisions as $revision => [$text, $expected_error]) {
	file_put_contents($provider, $text);
	touch($provider, ++$stamp);
	try {
		$project->run();
	} catch (diagnostic|diagnostic_group $error) {
		if ($expected_error === null || !str_contains($error->getMessage(), $expected_error)) throw $error;
		if (string_artifacts($output) !== $last_good['cpp']) throw new RuntimeException('Invalid string revision replaced native output');
		try {
			string_llvm(string_program($project, $target));
		} catch (LogicException $stale) {
			if (!in_array($stale->getMessage(), ['Source preparation is not complete', 'Stale module compilation'], true)) throw $stale;
			continue;
		}
		throw new RuntimeException('Invalid string revision was available to the LLVM emitter');
	}
	if ($expected_error !== null) throw new RuntimeException('Invalid string revision still compiled');
	$caller ??= $project->session()->entry->entry->ast;
	if ($caller !== $project->session()->entry->entry->ast) throw new RuntimeException('Unchanged string caller was reparsed');
	$emitted = ['cpp' => string_artifacts($output), 'llvm' => string_llvm(string_program($project, $target))];
	$fresh_output = $directory . '/fresh-' . $revision;
	$fresh = new Incremental_Project($directory, $fresh_output, $target);
	$fresh->run();
	if (!$emitted['cpp'] || $emitted['cpp'] !== string_artifacts($fresh_output)) throw new RuntimeException('Resident C++ string output differs from fresh output');
	if (!$emitted['llvm'] || $emitted['llvm'] !== string_llvm(string_program($fresh, $target))) throw new RuntimeException('Resident LLVM string output differs from fresh output');
	$initial = $initial ?: $emitted;
	if (in_array($revision, ['edit-values', 'edit-formatter'], true)
		&& ($emitted['cpp'] === $last_good['cpp'] || $emitted['llvm'] === $last_good['llvm'])) {
		throw new RuntimeException('String revision did not change both native outputs');
	}
	if ($revision === 'restore-contract' && $last_good !== $emitted) throw new RuntimeException('Restoring the formatter contract changed native output');
	$last_good = $emitted;
}
if ($initial !== $last_good) throw new RuntimeException('Restoring the original string declarations changed native output');
file_put_contents($entry_file, $main);
file_put_contents($provider, $provider_source);
