<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// A finalizer can cancel the return. The unchanged caller must adopt the
// guarded string result convention and revert when the finalizer disappears.
$main = 'echo probe<int>(2); return 8;';
$header = 'function probe<T>(T $z):string where T:Integer {$s="large string beyond inline storage";';
$direct = $header . 'return $s;}';
$pending = $header . 'try {return $s;} finally {$s="replacement text beyond inline storage";}}';
$cancel = $header . 'try {return $s;} finally {throw new Exception("cancel");}}';
$changes = [
	[$direct, $main, null],
	[$pending, $main, null],
	[$cancel, $main, null],
	[$header . 'try {return $s;} finally {return $s;}}', $main, 'Return cannot leave a finally block'],
	[$pending, $main, null],
	[$direct, $main, null],
	[$pending, 'return 8;', null],
	[$pending, $main, null],
];
$unchanged_through = 5;
require __DIR__ . '/../collection_edit_check.php';

// Fresh and retained builds can agree on the same faulty convention. Check
// that the pending result uses ordinary guarded delivery even without Valgrind.
foreach ($changes as $edit => [$model, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $path) $ir .= file_get_contents("$directory/$path");
	$count = preg_match_all('/^define [^@\n]+@fn_g\.probe\(([^)]*)\)/m', $ir, $matches);
	if ($count !== (int)($entry === $main)
		|| ($count && str_starts_with($matches[1][0], 'ptr %out,') !== ($model !== $direct))) {
		throw new \RuntimeException("Incorrect string result convention at edit $edit");
	}
}
echo count($changes), " pending string publications matched fresh compilation\n";
