<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// The caller retains its syntax and signature symbol. Only the body selects
// the descriptor for the conversion, including a same-arity change from U to V.
$main = 'echo probe<int,byte,int>(2,34); return 8;';
$header = 'function probe<T,U,V>(T $z,int $n):int where T:Integer,U:Integer,V:Integer {return ';
$first = $header . '(int)(T)$n;}';
$second = $header . '(int)(U)$n;}';
$third = $header . '(int)(V)$n;}';
$changes = [
	[$first, $main, null],
	[$second, $main, null],
	[$third, $main, null],
	[$header . '(int)(U)256;}', $main, 'Conversion is outside uint8 range (constant 256 for U)'],
	[$second, $main, null],
	[$first, $main, null],
	[$second, 'return 8;', null],
	[$second, $main, null],
	// Change the callee's descriptor while the caller fails. Only the caller is edited on recovery.
	[$third, 'echo $missing;' . $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$third, $main, null],
];
$unchanged_through = 5;
require __DIR__ . '/../collection_edit_check.php';
echo count($changes), " shared cast publications matched fresh compilation\n";
