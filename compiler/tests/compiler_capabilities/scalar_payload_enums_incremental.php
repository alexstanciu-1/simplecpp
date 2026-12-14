<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, Incremental_Project, Program_Frontend, source_file};

/** Snapshot all emitted text from the source units for incremental comparison.
 * @return array<string,string>
 */
function payload_enum_artifacts(string $directory): array
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (!in_array($file->getExtension(), ['cpp', 'hpp'], true)) continue;
		$files[substr($file->getPathname(), strlen($directory) + 1)] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return $files;
}

/** Require a source diagnostic before any replacement bundle is committed. */
function reject_payload_revision(Closure $prepare, string $message): void
{
	try {
		$prepare();
	} catch (diagnostic|diagnostic_group $error) {
		if (str_contains($error->getMessage(), $message)) return;
		throw new RuntimeException($error->getMessage());
	}
	throw new RuntimeException('Expected payload enum diagnostic: ' . $message);
}

$directory = $argv[1];
$provider = $directory . '/provider.phs';
$original = file_get_contents($provider);
$reordered = str_replace("    case Idle;\n    case Sample(int", "    case Sample(int", $original);
$reordered = str_replace("bool, float, byte, uint16);\n", "bool, float, byte, uint16);\n    case Idle;\n", $reordered);
$widened = str_replace('bool, float, byte, uint16);', 'bool, float, uint16, uint16);', $reordered);
$expanded = preg_replace('/case Discarded;/', 'case Discarded; case Missing;', $widened, 1);
$ineligible = [];
foreach (['int8', 'uint32'] as $type) {
	$ineligible[] = [str_replace('bool, float, byte, uint16);', "bool, float, byte, $type);", $original),
		'Unsupported enum payload type: ' . $type];
}
$output = $directory . '/resident';
$target = new entry_target(31);
$frontend = new Program_Frontend();
$probe = 'enum Probe { case None; case Current(int); } $value = Probe::Current(1); ';
foreach ([
	'echo $value + 1;' => 'Unsupported binary operands',
	'echo (int)$value;' => 'Unsupported explicit conversion',
	'echo enum_value($value);' => 'enum_value requires an enum',
	'switch ($value) { case Probe::None: break; }' => 'Switch subject requires constant-label dispatch',
	'echo match ($value) { Probe::Current($a,$b) => $a, Probe::None => 0 };' => 'Incorrect number of payload bindings',
	'echo match ($value) { Probe::Current($a) => $a, Probe::Current => 0, Probe::None => 0 };' => 'Duplicate match label',
	'$copy = Probe::Current;' => 'Enum case requires a payload',
] as $statement => $message) {
	$source = new source_file('main', $probe . $statement . ' return 0;', flavor::php);
	reject_payload_revision(fn() => $frontend->prepare_sources('main', ['main' => $source], $target), $message);
}
$without_numeric = new source_file('main', 'enum Probe { case Current(uint16); } return 0;', flavor::php);
reject_payload_revision(fn() => $frontend->prepare_sources('main', ['main' => $without_numeric], $target), 'Type uint16 requires module runtime-numeric');
$project = new Incremental_Project($directory, $output, $target);
$last_good = [];
$initial = [];
$caller = null;
$stamp = time();
foreach ([[$original, null], [$reordered, null], [$widened, null], [$expanded, 'Non-exhaustive match, missing enum cases: Reading::Missing'],
	...$ineligible, ['', 'Reading'], [$original, null]] as $index => [$source, $diagnostic]) {
	file_put_contents($provider, $source);
	touch($provider, ++$stamp);
	$fresh_output = $directory . '/fresh-' . $index;
	$fresh = new Incremental_Project($directory, $fresh_output, $target);
	if ($diagnostic !== null) {
		reject_payload_revision($project->run(...), $diagnostic);
		reject_payload_revision($project->run(...), $diagnostic);
		reject_payload_revision($fresh->run(...), $diagnostic);
		if (payload_enum_artifacts($output) !== $last_good) throw new RuntimeException('Invalid revision replaced the payload enum bundle');
		continue;
	}
	$report = $project->run();
	$fresh->run();
	$caller ??= $project->session()->entry->entry->ast;
	if ($caller !== $project->session()->entry->entry->ast) throw new RuntimeException('Unchanged payload enum caller was reparsed');
	$emitted = payload_enum_artifacts($output);
	if (!$emitted || $emitted !== payload_enum_artifacts($fresh_output)) throw new RuntimeException('Payload enum recovery differs from fresh output');
	$initial = $initial ?: $emitted;
	if (($index === 1 || $index === 2) && ($emitted === $last_good || $report['preparation']['prepared'] === 0)) {
		throw new RuntimeException('Case order or payload type edit did not rebuild the payload enum');
	}
	$last_good = $emitted;
	if ($project->run()['preparation']['prepared'] !== 0) throw new RuntimeException('No-op prepared payload enum callers');
}
if ($initial !== $last_good) throw new RuntimeException('Restoring the original cases changed emitted output');
file_put_contents($provider, $original);
