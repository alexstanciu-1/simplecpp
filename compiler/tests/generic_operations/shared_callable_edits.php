<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// Exchange the widths of both binders without changing the caller during entry edits.
$main = '$n byte=200; echo probe<int,byte>(7,$n),"|",probe<byte,int>($n,7); return 8;';
$header = 'function probe<A,B>(A $a,B $b):int where A:Integer,B:Integer ';
$direct = $header . '{return (int)$a;}';
$input = $header . '{$f=fn(B $y):int=>(int)$y;return $f($b);}';
$output = $header . '{$f=fn(int $x):A=>$a;$a++;return (int)$f(0);}';
$defaulted = str_replace(['int $x', '$f(0)'], ['int $x=7', '$f()'], $output);
$both = $header . '{$f=fn(B $y,A $x):A=>$x;return (int)$f($b,$a);}';
$snapshot = $header . '{$f=function(B $y) use ($a):A {echo (int)$y;return $a;};$a++;return (int)$f($b);}';
$reference = str_replace('use ($a)', 'use (&$a)', $snapshot);
$write = str_replace('return $a;', '$a++;return $a;', $reference);
$changes = [
	[$direct, $main, null],
	[$input, $main, null],
	[$output, $main, null],
	[$defaulted, $main, null],
	[str_replace('int $x', 'int ...$x', $output), $main, 'element.callback_signature'],
	[$defaulted, $main, null],
	[$output, $main, null],
	[$both, $main, null],
	[$snapshot, $main, null],
	[$reference, $main, null],
	[$write, $main, null],
	[str_replace('return $a;', 'return $missing;', $write), $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$write, $main, null],
	[$snapshot, $main, null],
	[$direct, $main, null],
];
$unchanged_through = array_key_last($changes);
$changes[] = [$both, 'return 8;', null];
$changes[] = [$both, $main, null];
require __DIR__ . '/../collection_edit_check.php';

$versions = $verified = [];
foreach ($changes as $edit => [$source, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $path) {
		$text = file_get_contents("$directory/$path");
		$ir .= $text;
		$key = hash('sha256', $text);
		if (isset($verified[$key])) continue;
		$verify = proc_open(['opt-18', '-passes=verify', '-disable-output', "$directory/$path"], [], $pipes);
		if (!is_resource($verify) || proc_close($verify) !== 0)
			throw new \RuntimeException("Invalid LLVM IR at edit $edit in $path");
		$verified[$key] = true;
	}
	$called = $entry === $main;
	if (preg_match_all('/^define [^@\n]+@fn_g\.probe\(/m', $ir) !== (int)$called
		|| preg_match_all('/^define [^@\n]+@fn_Q_lambda_\w+\(/m', $ir) !== (int)($called && $source !== $direct)
		|| str_contains($ir, '_generic_internal_5_probe_')) {
		throw new \RuntimeException("Unexpected callable publication at edit $edit");
	}
	// Entry descriptors follow first use, independent of the outer binder order.
	if ($called && $source !== $direct) {
		$expected = match ($source) {
			$input => ['1'],
			$output, $defaulted => ['0'],
			default => ['1', '0'],
		};
		if (preg_match_all('/call [^@\n]+@fn_Q_lambda_\w+\(([^)]*)\)/', $ir, $calls) !== 1)
			throw new \RuntimeException("Missing or repeated callable invocation at edit $edit");
		preg_match_all('/ptr %d(\d+)/', $calls[1][0], $providers);
		if ($providers[1] !== $expected) throw new \RuntimeException("Wrong callable descriptors at edit $edit");
	}
	if (!$called) continue;
	$hash = hash('sha256', $ir);
	$versions[$source] ??= $hash;
	if ($versions[$source] !== $hash) throw new \RuntimeException("Callable recovery changed output at edit $edit");
}
if (count(array_unique($versions)) !== count($versions)) throw new \RuntimeException('A callable edit had no effect');
echo count($changes), " shared callable edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
