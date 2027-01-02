<?php

declare(strict_types=1);
namespace scpp\compiler;

// The specialized target and the shared caller live in separate files. Changing the marker alone must rebind the caller.
putenv('SCPP_GENERIC_VISIBILITY=shared');
$runtime_modules = ['numeric'];
$plain = 'function twice<T>(T $x):T where T:Integer {return $x+$x;}';
$typed = "#[Specialize]\n" . $plain;
$relay = 'function calculate<T>(T $x):T where T:Integer {return twice<T>($x);}';
$main = $relay . 'echo calculate<uint8>(130), "|", calculate<uint16>(130);';
$one = $relay . 'echo calculate<uint16>(130);';
$none = $relay . 'return 0;';
$changes = [
	[$plain, $main, null],
	[$typed, $main, null],
	[$plain, $main, null],
	[$typed, $main, null],
	[str_replace('Integer', 'Element', $typed), $main, 'Unsupported binary operands or operator'],
	[$typed, $main, null],
	[$typed, $one, null],
	[$typed, $none, null],
	[$typed, $main, null],
	[$plain, $main, null],
];
$unchanged_through = 5;
require __DIR__ . '/../collection_edit_check.php';

foreach ($changes as $edit => [$source, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $file) $ir .= file_get_contents("$directory/$file");
	$demand = $entry === $none ? 0 : ($entry === $one ? 1 : 2);
	$typed_count = $source === $typed ? $demand : 0;
	if (substr_count($ir, 'define i64 @fn_g.calculate(') !== (int)($demand > 0)
		|| str_contains($ir, '_generic_internal_9_calculate_')
		|| substr_count($ir, 'define i64 @fn_g.twice(') !== (int)($source === $plain && $demand)
		|| preg_match_all('/^define [^@\n]+@[^ (]*_generic_internal_5_twice_internal_64_/m', $ir) !== $typed_count
		|| substr_count($ir, 'call { i64, i64 } %adapter0(') !== (int)($typed_count > 0)) {
		throw new \RuntimeException("Wrong adapter or implementation count at edit $edit");
	}
}
