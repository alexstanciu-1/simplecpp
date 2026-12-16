<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, Incremental_Project};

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
$narrowed = preg_replace('/case High = 256;/', 'case High = 254;', $original, 1);
$expanded = preg_replace('/case High = 254;/', 'case High = 254; case Extra = 257;', $narrowed, 1);
$overflow = str_replace('case High = 4294967295;', 'case High = 4294967296;', $original);
foreach ([[$original, null], [$narrowed, null], [$expanded, 'Non-exhaustive match, missing enum cases: Compact::Extra'],
	[$overflow, 'outside uint32 range'], ['', 'Compact'], [$original, null]] as $index => [$text, $diagnostic]) {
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
	$tag = $index === 1 ? 254 : 256;
	$native = implode('', $last_good);
	if (!str_contains($native, "g_initial = INT64_C($tag);") || substr_count($native, "case {$tag}LL:") !== 2) {
		throw new RuntimeException('Global initializer or helper retained a stale case tag');
	}
	if ($project->run()['preparation']['prepared'] !== 0) throw new RuntimeException('No-op prepared enum callers');
}

$main = $directory . '/main.phs';
$original_main = file_get_contents($main);
foreach ([
	'echo Compact::High < Peer::High;',
	'echo Peer::Zero <=> Compact::Zero;',
	'echo Compact::Zero <= 1;',
	'echo 1 > Compact::Zero;',
	'echo Compact::Zero + Compact::High;',
	'echo Compact::High & Compact::Zero;',
	'enum Text : string { case A = "z"; case B = "a"; } echo Text::A >= Text::B;',
	'enum Variant { case Some(int); case None; } echo Variant::None <=> Variant::None;',
	'$x ?Compact = Compact::Zero; echo $x < Compact::High;',
] as $code) {
	file_put_contents($main, str_replace('$calls = 0;', $code . ' $calls = 0;', $original_main));
	touch($main, ++$stamp);
	rejects($project, 'Unsupported binary operands');
}
foreach ([
	[str_replace('$initial Compact = Compact::High;', '$initial Compact = Peer::High;', $original_main), 'Global initializer requires a case of Compact'],
	['enum Text : string { case Ready = "ready"; } global $text = Text::Ready;' . "\n" . $original_main, 'Global initializer requires an integer-backed enum case'],
] as [$code, $diagnostic]) {
	file_put_contents($main, $code);
	touch($main, ++$stamp);
	rejects($project, $diagnostic);
	rejects($project, $diagnostic);
	if (native_artifacts($output) !== $last_good) throw new RuntimeException('Invalid enum global replaced the native bundle');
}
file_put_contents($main, $original_main);
touch($main, ++$stamp);
$project->run();
if (native_artifacts($output) !== $last_good) throw new RuntimeException('Enum global did not recover its emitted definition');

// Keep the namespace and case provider in independent source units for each additional frontend.
foreach ([flavor::cpp, flavor::js] as $flavor) {
	$project_path = $directory . '/' . $flavor->name . '-globals';
	mkdir($project_path);
	$extension = $flavor->source_extension();
	$entry = 'main.' . $extension;
	$state = 'state.' . $extension;
	$store = 'store.' . $extension;
	file_put_contents($project_path . '/module.json', json_encode(['entry' => $entry, 'sources' => [$entry, $state, $store]], JSON_THROW_ON_ERROR));
	$cpp = $flavor === flavor::cpp;
	$read = $cpp ? 'Store::state' : 'Store.state';
	$inferred = $cpp ? 'Store::inferred' : 'Store.inferred';
	$slot = $cpp ? 'global State state = State::Selected; global auto inferred = State::Zero;'
		: 'global let state: State = State.Selected; global let inferred = State.Zero;';
	file_put_contents($project_path . '/' . $entry, "if ($read > $inferred) { echo enum_value($read), enum_value($inferred), $read <=> $inferred; } return 0;");
	file_put_contents($project_path . '/' . $store, "namespace Store { $slot }");
	$provider = $project_path . '/' . $state;
	$old = 'namespace Store { enum State { Zero = 0, Selected = 126 }' . ($cpp ? ';' : '') . ' }';
	$output = $project_path . '/resident';
	$project = new Incremental_Project($project_path, $output, $target);
	$last_good = [];
	foreach ([$old, str_replace('126', '256', $old), str_replace('Selected', 'Other', $old), $old] as $revision => $code) {
		file_put_contents($provider, $code);
		touch($provider, ++$stamp);
		$fresh_output = $project_path . '/fresh-' . $revision;
		$fresh = new Incremental_Project($project_path, $fresh_output, $target);
		if ($revision === 2) {
			rejects($project, 'Unknown enum case:');
			rejects($project, 'Unknown enum case:');
			rejects($fresh, 'Unknown enum case:');
			if (native_artifacts($output) !== $last_good) throw new RuntimeException('Missing enum case replaced the native bundle');
			continue;
		}
		$project->run();
		$fresh->run();
		$last_good = native_artifacts($output);
		$tag = $revision === 1 ? 256 : 126;
		if ($last_good !== native_artifacts($fresh_output) || !str_contains(implode('', $last_good), " = INT64_C($tag);")) {
			throw new RuntimeException('Enum namespace global differs from fresh output or has a stale tag');
		}
	}
}
