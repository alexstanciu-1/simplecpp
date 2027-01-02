<?php

declare(strict_types=1);
namespace scpp\compiler;

$model = 'function choose():bool {return true;} function increment(int &$n):void {$n++;}';
$main = '$x int=1; $y int=2; $saved=(choose() ? $x : $y)++; echo $saved,$x,$y; return 8;';
// A changed callback result invalidates the unchanged caller that binds the named target.
$selector = ' function selector(int $n):int {return $n;}';
$invalid_selector = ' function selector(int $n):void {return;}';
$recovered_selector = ' function selector(int $n):int {return $n+1;}';
$caller = 'function probe(callback<int,int> $test):bool {return $test(7) && choose();} '
	. str_replace('choose()', 'probe(selector(...))', $main);
$changes = [
	[$model . $selector, $caller, null],
	[str_replace('choose():bool {return true;', 'choose():void {return;', $model) . $selector, $caller, 'Void call'],
	[$model . $selector, $caller, null],
	[$model . $invalid_selector, $caller, 'Callback target signature mismatch: selector'],
	[$model . $recovered_selector, $caller, null],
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
$owner = 'struct Box {public int $n=3;} function replace(unique<Box> &$slot):int { $slot=new Box(); return 2; }'
	. '$u unique<Box> = new Box(); $n int=7; ';
$changes[] = [$model, $owner . '(true ? $u->n : $n) += 2; return 8;', null];
foreach (['(false ? $u->n : $n)', '(match(1){1=>$u->n,default=>$n})', '(++$u->n)'] as $target) {
	$changes[] = [$model, $owner . $target . ' += replace($u); return 8;', 'may invalidate the selected unique field owner'];
}
// Keep the selection unchanged while the callee alternates between borrowing and copying.
$cell = 'class Cell {public int $n=3;} $cell=new Cell();$x=1;increment(choose() ? $cell->n : $x);return 8;';
$changes[] = [$model, $cell, null];
$changes[] = [str_replace('int &$n', 'int $n', $model), $cell, null];
$changes[] = [str_replace('int &$n', 'byte &$n', $model), $cell, 'Reference argument requires exact storage type'];
$changes[] = [$model, $cell, null];
$changes[] = [$model, $main, null];
$unchanged_through = 4;
require __DIR__ . '/collection_edit_check.php';
