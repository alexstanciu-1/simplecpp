<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
use scpp\compiler\{Program_Loader, Project_Changes, change_status, flavor};

function verify(bool $ok, string $message): void
{
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$root = sys_get_temp_dir() . '/scpp-source-changes-' . bin2hex(random_bytes(8));
mkdir($root);
try
{
	file_put_contents($root . '/main.cpp', 'return 8;');
	file_put_contents($root . '/other.cpp', '// secondary');
	file_put_contents($root . '/facts.json', '{}');
	$session = Program_Loader::inventory($root, 'main.cpp', ['main.cpp' => flavor::cpp, 'other.cpp' => flavor::cpp]);
	$baseline = Project_Changes::capture($session, $root . '/facts.json', $root . '/out');
	verify(Project_Changes::mark($session, $baseline, null) === [], 'Initial removal');
	verify($session->entry->entry->status === change_status::added, 'Initial added status');
	verify($session->entry->entry->size === 9, 'Source size');
	Project_Changes::mark($session, $baseline, $baseline);
	verify($session->entry->entry->status === change_status::none, 'Unchanged status');
	// Mutate twice in one PHP process: capture must clear the stat cache.
	file_put_contents($root . '/main.cpp', 'return 80;');
	unlink($root . '/other.cpp');
	$session = Program_Loader::inventory($root, 'main.cpp', ['main.cpp' => flavor::cpp]);
	$current = Project_Changes::capture($session, $root . '/facts.json', $root . '/out');
	$removed = Project_Changes::mark($session, $current, $baseline);
	verify($session->entry->entry->status === change_status::changed, 'Changed status');
	verify((count($removed) === 1) && ($removed[0]->status === change_status::removed), 'Removed unit retained');
	verify(($removed[0]->path === 'other.cpp') && ($removed[0]->module === $session->entry),
		'Removed source identity');
	verify(count($session->units()) === 1, 'Removed source entered active compilation');
	verify(count(Project_Changes::mark($session, $current, $baseline)) === 1, 'Failure retry lost removal');
	verify(Project_Changes::mark($session, $current, $current) === [], 'Accepted baseline retained removal');
	verify($session->entry->entry->status === change_status::none, 'Accepted baseline retained changed status');
	verify(!Project_Changes::valid('old fingerprint'), 'Legacy hash baseline accepted');

	// The prior snapshot and the new session use different key spellings for main.cpp.
	$definitions = [
		'catalog' => ['root' => $root, 'entry' => 'main.cpp', 'sources' => ['main.cpp' => flavor::cpp], 'dependencies' => ['lib']],
		'lib' => ['root' => $root, 'sources' => [], 'dependencies' => []],
	];
	$multi = Program_Loader::modules($definitions, 'catalog');
	$held = $multi->entry->entry;
	$old_module = WeakReference::create($held->module);
	$old_snapshot = Project_Changes::capture($multi, "$root/facts.json", "$root/out");
	verify($multi->entry_key() === 'catalog/main.cpp', 'Old multi-module spelling');
	$multi->entry->sources['main.cpp'] = clone $held;
	verify($multi->entry->entry !== $held && $multi->entry->entry === $multi->entry->sources['main.cpp'], 'Stale entry selection');
	unset($multi->entry->sources['main.cpp']);
	verify($multi->entry->entry === null, 'Removed entry still visible');
	unset($multi);
	verify($old_module->get() === null && $held->module === null, 'Retained source kept its module alive');

	mkdir("$root/moved");
	file_put_contents("$root/moved/main.cpp", 'return 8;');
	$definitions['catalog']['root'] = "$root/moved";
	$definitions['catalog']['dependencies'] = [];
	$single = Program_Loader::modules($definitions, 'catalog');
	$new_snapshot = Project_Changes::capture($single, "$root/facts.json", "$root/out");
	$retired = Project_Changes::mark($single, $new_snapshot, $old_snapshot);
	verify(count($retired) === 1 && $retired[0]->module === null, 'Removed unit retained a synthetic module');
	verify($single->source_key($held) === 'catalog/main.cpp' && $retired[0]->key === $held->key, 'Lost published key');
	verify($retired[0]->disk_path === "$root/main.cpp" && $held->disk_path === $retired[0]->disk_path, 'Lost old removal path');
	verify($single->entry_key() === 'main.cpp' && $single->entry->entry->disk_path === "$root/moved/main.cpp", 'Replacement identity');

}
finally {
	if (is_dir("$root/moved")) {
		if (is_file("$root/moved/main.cpp")) unlink("$root/moved/main.cpp");
		rmdir("$root/moved");
	}
	foreach (glob($root . '/*') as $path) {
		unlink($path);
	}
	rmdir($root);
}
echo "Source-unit status, mtime/size, removed records and baseline acceptance passed\n";
