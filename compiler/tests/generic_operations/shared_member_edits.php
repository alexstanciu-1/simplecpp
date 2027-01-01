<?php

declare(strict_types=1);
namespace scpp\compiler;

// Move the managed field across the binder without changing the caller, shared body or field count.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = <<<'PHS'
function probe<T>(vector<Row<T>> &$a,T $z):int where T:Integer {
    $a[0]->left=5;
    $a[0]->value+=$z;
    return $a[0]->right++;
}
$x Row<int>={left:1,value:3,right:7,text:"keep"};
$a vector<Row<int>>=[$x];
echo probe<int>($a,2),"|",$a[0]->left,":",$a[0]->value,":",$a[0]->right,":",$a[0]->text;
return 8;
PHS;
$after = 'data struct Row<T> {public int $left; public T $value; public int $right; public string $text;}';
$before = 'data struct Row<T> {public string $text; public int $left; public T $value; public int $right;}';
$changes = [
	[$after, $main, null],
	[$before, $main, null],
	[str_replace('public int $right', 'public readonly int $right', $before), $main, 'Cannot modify readonly property'],
	[$before, $main, null],
	[$after, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

$entry = static function (string $directory): string {
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	return file_get_contents($directory . '/' . $manifest['sources'][$manifest['entry']]);
};
$original = $entry("$work/fresh-0");
$changed = $entry("$work/fresh-1");
if ($original === $changed || $changed !== $entry("$work/fresh-3") || $original !== $entry($out)) {
	throw new \RuntimeException('The retained caller lost a changed row layout or its recovery');
}
foreach ([$original, $changed] as $ir) {
	if (substr_count($ir, 'define i64 @fn_g.probe(') !== 1 || str_contains($ir, '_generic_internal_5_probe_')) {
		throw new \RuntimeException('Expected a single shared row update after each layout change');
	}
}
