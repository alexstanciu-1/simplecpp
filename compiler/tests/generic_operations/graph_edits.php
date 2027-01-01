<?php

declare(strict_types=1);
namespace scpp\compiler;

// Keep the caller untouched through body, promise, forwarded operation and deletion edits.
putenv('SCPP_GENERIC_VISIBILITY=visible');
$main = 'return relay<int>(8);';
$relay = 'function relay<T>(T $x):T where T:Integer {return leaf<T>($x);}';
$leaf = 'function leaf<T>(T $x):T where T:Integer {return $x+1;}';
$model = $leaf . "\n" . $relay;
$changes = [
	[$model, $main, null],
	[str_replace('+1', '-1', $model), $main, null],
	[str_replace('+1', '', $model), $main, null],
	[str_replace('Integer', 'Element', $model), $main, 'Unsupported binary'],
	[$model, $main, null],
	[str_replace('return $x+1;', '$read=fn(int $ignored):T=>$x; return $read(0)+1;', $model), $main, null],
	[str_replace('return $x+1;', '$read=fn(int $ignored=0):T=>$x; return $read()+1;', $model), $main, null],
	[str_replace('return $x+1;', '$read=fn(int ...$ignored):T=>$x; return $read(0)+1;', $model), $main, 'relay -> leaf'],
	[$model, $main, null],
	[$relay, $main, 'Type arguments require an authored generic function: leaf'],
	[$model, $main, null],
];
$unchanged_through = array_key_last($changes);
$changes[] = [$model, 'return 8;', null];
$changes[] = [$model, $main, null];

$work = sys_get_temp_dir() . '/scpp-graph-' . bin2hex(random_bytes(8));
mkdir($work);
array_splice($argv, 1, 0, [$work]);
try {
	// The driver checks diagnostics, retained output on failure, caller identity, fresh units and no-op builds.
	require __DIR__ . '/../collection_edit_check.php';
	if ($products("$work/fresh-0") !== $products($out)) throw new \RuntimeException('Recovery changed the original output');
	if ($products("$work/fresh-0") === $products("$work/fresh-1")) throw new \RuntimeException('Same-cost operation edit was ignored');
} finally {
	$files = new \RecursiveDirectoryIterator($work, \FilesystemIterator::SKIP_DOTS);
	foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
		if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
		else unlink($file->getPathname());
	}
	rmdir($work);
}
