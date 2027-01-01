<?php

declare(strict_types=1);
namespace scpp\compiler;

// Reorder the same two argument providers while retaining the caller and the child signature.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = 'echo relay<int>(9);return 8;';
$child = 'function child<A,B>(A $a,B $b):int where A:Integer,B:Integer {return (int)$a-(int)$b;}';
$relay = 'function relay<T>(T $x):int where T:Integer {return child<T,int>($x,5);}';
$model = $child . "\n" . $relay;
$changes = [
	[$model, $main, null],
	[str_replace('child<T,int>($x,5)', 'child<int,T>(5,$x)', $model), $main, null],
	[$relay, $main, 'Type arguments require an authored generic function: child'],
	[$model, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';
if ($products("$work/fresh-0") === $products("$work/fresh-1") || $products("$work/fresh-0") !== $products($out)) {
	throw new \RuntimeException('Mixed provider ordering or recovery was lost');
}
