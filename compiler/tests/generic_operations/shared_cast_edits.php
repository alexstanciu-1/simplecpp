<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// The caller retains its syntax and signature symbol. Only the body selects
// the descriptor for the conversion, including a same-arity change from U to V.
$main = 'echo probe<int,byte,int>(2,34); return 8;';
$signature = 'function probe<T,U,V>(T $z,int $n):int where T:Integer,U:Integer,V:Integer {';
$header = $signature . 'return ';
$first = $header . '(int)(T)$n;}';
$second = $header . '(int)(U)$n;}';
$third = $header . '(int)(V)$n;}';
$named = $signature . '$saved U=$n+(int)$z;return (int)$saved;}';
$inline = $header . '(int)(U)($n+(int)$z);}';
$lazy = $header . '$z>0 ? (int)(U)($n+(int)$z) : (int)(V)$n;}';
$subtract = str_replace('$n+', '$n-', $lazy);
$changes = [
	[$first, $main, null],
	[$second, $main, null],
	[$third, $main, null],
	[$header . '(int)(U)256;}', $main, 'Conversion is outside uint8 range (constant 256 for U)'],
	[$second, $main, null],
	[$first, $main, null],
	// A fixed caller supplies a byte in the second binder. Both lazy arms must be checked.
	[$named, $main, null],
	[$inline, $main, null],
	[$lazy, $main, null],
	[$subtract, $main, null],
	[str_replace('(V)$n', '(U)256', $subtract), $main, 'Conversion is outside uint8 range (constant 256 for U)'],
	[$subtract, $main, null],
];
$unchanged_through = array_key_last($changes);
$changes[] = [$second, 'return 8;', null];
$changes[] = [$second, $main, null];
// Change the callee's descriptor while the caller fails. Only the caller is edited on recovery.
$changes[] = [$third, 'echo $missing;' . $main, 'Unknown or not-yet-initialized local/global: missing'];
$changes[] = [$third, $main, null];
require __DIR__ . '/../collection_edit_check.php';
// Fresh and retained builds could agree while both ignored the operator edit.
$versions = [];
foreach ($changes as $edit => [$source, , $error]) {
	if ($error || ($source !== $lazy && $source !== $subtract)) continue;
	$published = $products("$work/fresh-$edit");
	$versions[$source] ??= $published;
	if ($versions[$source] !== $published) throw new \RuntimeException('Recovery changed the lazy expression');
}
if ($versions[$lazy] === $versions[$subtract]) throw new \RuntimeException('Ignored arithmetic operator edit');
echo count($changes), " shared cast publications matched fresh compilation\n";
