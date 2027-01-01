<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// The caller always supplies the same record and trailing input. Only the body
// determines which of the two identically typed field addresses are needed.
$pair = 'data struct Pair<T> {public T $left; public T $right;} ';
$main = '$r Pair<int>={left:2,right:7};echo probe<int>($r,3);return 8;';
$header = $pair . 'function probe<T>(const Pair<T> &$r,int $pad):int where T:Integer ';
$none = $header . '{return $pad;}';
$left = $header . '{return (int)$r->left+$pad;}';
$right = str_replace('->left', '->right', $left);
$both = $header . '{return (int)$r->left+(int)$r->right+$pad;}';
$changes = [
	[$none, $main, null],
	[$left, $main, null],
	[$right, $main, null],
	[$both, $main, null],
	[str_replace('->right', '->missing', $both), $main, 'Unknown field '],
	[$both, $main, null],
	[$right, $main, null],
	[$pair, $main, 'Type arguments require an authored generic function: probe'],
	[$right, $main, null],
	[$left, $main, null],
	[$none, $main, null],
];
$unchanged_through = array_key_last($changes);
$changes[] = [$both, 'return 8;', null];
$changes[] = [$both, $main, null];
// Only the provider changes. The omitted scalar must be rebound in the unchanged caller.
$omitted = str_replace('($r,3)', '($r)', $main);
$defaults = [];
foreach ([6, 9, 6] as $number) {
	$source = str_replace('int $pad', 'int $pad=' . $number, $right);
	$changes[] = [$source, $omitted, null];
	$defaults[$source] = $number;
}
require __DIR__ . '/../collection_edit_check.php';

// Fresh and retained builds could agree on the wrong address. Follow the
// caller's actual operands back to the field ordinals and trailing scalar.
$verified = [];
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
	$caller = file_get_contents("$directory/" . $manifest['sources'][$manifest['entry']]);
	$called = (int)($entry === $main || $entry === $omitted);
	if (preg_match_all('/^define [^@\n]+@fn_g\.probe\(([^)]*)\)/m', $ir, $definitions) !== $called
		|| preg_match_all('/call i64 @fn_g\.probe\(([^)]*)\)/', $caller, $calls) !== $called
		|| str_contains($ir, '_generic_internal_5_probe_')) {
		throw new \RuntimeException("Unexpected shared input publication at edit $edit");
	}
	if (!$called) continue;
	$scalar = $defaults[$source] ?? 3;
	$fields = match (isset($defaults[$source]) ? $right : $source) {
		$none => [],
		$left => [0],
		$right => [1],
		$both => [0, 1],
	};
	$parameters = $definitions[1][0];
	if (substr_count($parameters, 'ptr %p') !== count($fields) + 1
		|| substr_count($parameters, 'ptr %d') !== (int)(bool)$fields)
		throw new \RuntimeException("Incorrect input demand at edit $edit: $parameters");

	// The descriptor, when present, is a global. All data operands and the result are local addresses.
	preg_match_all('/ptr (%\w+)/', $calls[1][0], $inputs);
	$places = $inputs[1];
	if (count($places) !== count($fields) + 2 || !preg_match("/store i64 $scalar, ptr (%\w+)/", $caller, $pad)
		|| $places[count($fields)] !== $pad[1]) throw new \RuntimeException("Misplaced scalar at edit $edit");
	foreach ($fields as $i => $field) {
		$address = preg_quote($places[$i], '/');
		if (!preg_match("/^  $address = getelementptr [^,\n]+, ptr %\\w+, i32 0, i32 $field$/m", $caller))
			throw new \RuntimeException("Wrong field for physical input $i at edit $edit");
	}
}
echo count($changes), " shared input edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
