<?php

declare(strict_types=1);
namespace scpp\compiler;

$model = 'function choose():bool {return true;} function increment(int &$n):void {$n++;}';
$main = '$x int=1; $y int=2; $saved=(choose() ? $x : $y)++; echo $saved,$x,$y; return 8;';
$changes = [
	[$model, $main, null],
	[str_replace('choose():bool {return true;', 'choose():void {return;', $model), $main, 'Void call'],
	[$model, $main, null],
];
foreach (['true ? $x : 3', 'true ? $x : $y++', 'match(1){1=>$x,default=>$y++}'] as $invalid) {
	$changes[] = [$model, str_replace('choose() ? $x : $y', $invalid, $main), 'Selection requires a writable destination'];
}
$changes[] = [$model, '$b byte=1; $x int=2; (false ? $b : $x)=7; return 8;', 'conversion from int64 to uint8'];
$ref = '$x int=1; $y int=2; increment(choose() ? $x : $y); return 8;';
$changes[] = [$model, $ref, null];
$changes[] = [$model, str_replace('$y int', '$y byte', $ref), 'Reference argument requires exact storage type'];
$changes[] = [$model, '$v vector<int> = [2]; ' . str_replace(': $y)', ': $v[0])', $ref), 'stable variable storage'];
$changes[] = [$model, $ref, null];
$changes[] = [$model, $main, null];
$unchanged_through = 2;
require __DIR__ . '/collection_edit_check.php';
