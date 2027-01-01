<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
// The caller discards the result. Its syntax and the input ABI are identical across all edits.
$main = 'probe<int>(2); probe<byte>(3); return 8;';
$header = 'function probe<T>(T $z):';
$nullable = $header . '?int where T:Integer {return null;}';
$present = $header . '?int where T:Integer {return 4;}';
$float = $header . 'float where T:Integer {return 1.5;}';
$record = 'struct Slot {public int $n=7;} ' . $header . 'Slot where T:Integer {$s Slot;return $s;}';
$managed = str_replace('public int $n=7;', 'public string $text="a managed string beyond inline capacity";', $record);
$changes = [
	[$nullable, $main, null],
	[$present, $main, null],
	[$float, $main, null],
	[$record, $main, null],
	[$managed, $main, null],
	[str_replace('return $s;', 'return $missing;', $managed), $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$managed, $main, null],
	[$nullable, $main, null],
	[$nullable, 'return 8;', null],
	[$nullable, $main, null],
];
$unchanged_through = 7;
require __DIR__ . '/../collection_edit_check.php';

foreach ($changes as $edit => [, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $path) $ir .= file_get_contents("$directory/$path");
	if (preg_match_all('/^define [^@\n]+@fn_g\.probe\(/m', $ir) !== (int)($entry === $main)
		|| str_contains($ir, '_generic_internal_5_probe_internal_')) {
		throw new \RuntimeException("Unexpected probe publication at edit $edit");
	}
}
echo count($changes), " shared result publications matched fresh compilation\n";
