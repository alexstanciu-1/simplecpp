<?php

declare(strict_types=1);
namespace scpp\compiler;

// The compatibility spelling is visible only with the explicit collection source profile.
$runtime_sources = ['collections'];
$main = '$p RuntimeVector<int>;$v vector<int>=[31];echo $p->size(),"|",$v[0];';
$absent = "// SDK compatibility alias\n";
$local = 'data struct RuntimeVector<T>{public T $item;public function size():int{return 77;}}';
$missing = 'data struct RuntimeVector<T>{public T $item;}';
$changes = [
	[$absent, $main, null],
	[$local, $main, null],
	[$missing, $main, 'Unknown method :generic_record:RuntimeVector'],
	[$local, $main, null],
	[$absent, $main, null],
];
$unchanged_through = array_key_last($changes);
$inspect_edit = static function (Incremental_Project $resident, int $i, int $prepared, array $emitted): void {
	if (!$prepared || !in_array('main.phs', $emitted, true))
		throw new \RuntimeException("Caller was not automatically revisited at edit $i");
};
require __DIR__ . '/../collection_edit_check.php';
