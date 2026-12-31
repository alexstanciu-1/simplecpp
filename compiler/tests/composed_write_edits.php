<?php

declare(strict_types=1);
namespace scpp\compiler;

$model = 'function key():int { return 0; }';
$main = '$x int = 3; $a vector<int> = [4]; $y = ($a[key()] += 2)++; echo $y; return 8;';
$changes = [
	[$model, $main, null],
	['function key():string { return "bad"; }', $main, 'index'],
	[$model, $main, null],
];
foreach (['($x++)++', '($a[key()]++)++'] as $invalid) {
	$changes[] = [$model, str_replace('($a[key()] += 2)++', $invalid, $main), 'Update requires a writable destination'];
}
$changes[] = [$model, str_replace('($a[key()] += 2)++', '($x++)=1', $main), 'Assignment requires a writable destination'];
$unique = 'struct Box { public int $n; } $p unique<Box> = new Box(); ';
$changes[] = [$model, $unique . '($p=new Box()); return 8;', null];
$changes[] = [$model, $unique . '$q=($p=new Box()); return 8;', 'Assignment result requires copyable storage'];
$changes[] = [$model, $main, null];
$unchanged_through = 2;
require __DIR__ . '/collection_edit_check.php';
