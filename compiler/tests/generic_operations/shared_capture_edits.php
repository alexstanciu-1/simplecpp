<?php

declare(strict_types=1);
namespace scpp\compiler;

// Only the probe and its helper change. The caller retains its original syntax.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = 'echo probe<int>(2); return 8;';
$helper = 'function readValue<U>(U $n):int where U:Integer {return (int)$n;} ';
$direct = 'function probe<T>(T $z):int where T:Integer {$f=fn():int=>(int)$z; return $f();}';
$nested = <<<'PHS'
function probe<T>(T $z):int where T:Integer {
    $outer=function() use ($z):int {
        $inner=fn():int=>readValue<T>($z);
        return $inner();
    };
    return $outer();
}
PHS;
$changed = str_replace('(int)$n;', '(int)$n+1;', $helper);
$changes = [
	[$helper . $direct, $main, null],
	[$helper . $nested, $main, null],
	[$changed . $nested, $main, null],
	[$nested, $main, 'Type arguments require an authored generic function: readValue'],
	[$helper . $nested, $main, null],
	[$helper . $direct, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

$versions = [];
foreach ($changes as $edit => [$source, , $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $file) $ir .= file_get_contents("$directory/$file");
	$demand = (int)str_ends_with($source, $nested);
	if ($demand) $versions[] = hash('sha256', $ir);
	if (preg_match_all('/^define internal [^@\n]+@fn_Q_lambda_\w+\(/m', $ir) !== 1 + $demand
		|| preg_match_all('/^define [^@\n]+@fn_g\.readValue\(/m', $ir) !== $demand
		|| preg_match_all('/^define [^@\n]+@fn_g\.probe\(/m', $ir) !== 1
		|| str_contains($ir, '_generic_internal_5_probe_')) {
		throw new \RuntimeException("Unexpected closure or helper demand at edit $edit");
	}
}

if ($versions[0] === $versions[1] || $versions[0] !== $versions[2]) {
	throw new \RuntimeException('Expected changed helper output and exact recovery after repair');
}
