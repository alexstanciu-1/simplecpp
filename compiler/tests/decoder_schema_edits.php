<?php

declare(strict_types=1);
namespace scpp\compiler;

// Run with a fresh work directory and a Runtime 2 SDK with the JSON structural reader.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
$runtime_modules = ['json'];
$main = '$x Row<int>=json_decode_as<Row<int>>(\'{"n":2}\');echo $x->s,$x->n,$x->id;return 8;';
$model = 'data struct Row<T> {public T $n;public string $s="abc";public int $id=7;}';
$changed = str_replace(['"abc"', '=7'], ['"def"', '=9'], $model);
$changes = [
	[$model, $main, null],
	[$changed, $main, null],
	[str_replace('int $id=9', 'float $id', $changed), $main, '::$id (float64)'],
	[$changed, $main, null],
	[$model, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/collection_edit_check.php';

$original = $products("$work/fresh-0");
$edited = $products("$work/fresh-1");
if ($original === $edited || $edited !== $products("$work/fresh-3") || $original !== $products("$work/fresh-4")) {
	throw new \RuntimeException('Expected changed decoder defaults and exact recovery');
}
