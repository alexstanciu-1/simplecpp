<?php

declare(strict_types=1);
namespace scpp\compiler;

// Edit only the local's declaration. The shared body and its caller retain their syntax.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = <<<'PHS'
function probe<T>(T $z):int where T:Integer {
    $local Slot;
    return $local->n;
}
echo probe<int>(2);
return 8;
PHS;
$plain = 'struct Slot {public int $n=3;}';
$managed = <<<'PHS'
struct Slot {
    public string $text="a managed field before the integer";
    public int $n=3;
    public function __destruct() {echo $this->text;}
}
PHS;
$changes = [
	[$plain, $main, null],
	[$managed, $main, null],
	[str_replace('public function', 'private function', $managed), $main, 'Inaccessible destructor: Slot'],
	[$managed, $main, null],
	[$plain, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

$entry = static function (string $directory): string {
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	return file_get_contents($directory . '/' . $manifest['sources'][$manifest['entry']]);
};
$before = $entry("$work/fresh-0");
$changed = $entry("$work/fresh-1");
if ($before === $changed || $changed !== $entry("$work/fresh-3") || $before !== $entry($out)) {
	throw new \RuntimeException('The retained shared body lost its local layout or lifetime change');
}
foreach ([$before, $changed] as $ir) {
	if (substr_count($ir, 'define i64 @fn_g.probe(') !== 1 || str_contains($ir, '_generic_internal_5_probe_')
		|| !str_contains($ir, 'alloca %r_Slot,')) {
		throw new \RuntimeException('Expected one shared probe with an ordinary Slot local');
	}
}
if (str_contains($before, '@destroy.r_Slot(') || substr_count($changed, 'call void @destroy.r_Slot(') !== 1) {
	throw new \RuntimeException('Expected one cleanup only for the managed local');
}
