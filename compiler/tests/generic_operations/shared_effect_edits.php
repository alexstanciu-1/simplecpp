<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = 'echo probe<int>(2); return 8;';
$worker = <<<'PHS'
function observe(read_segment<int> $items):int {
    $n=$items[0];
    return probe<int>($n);
}
$items vector<int>=[4,8];
$out=mt_join(observe(segment($items,1,1)));
echo $out[0];
return 8;
PHS;
$model = <<<'PHS'
struct Slot {
    public string $text="a managed string beyond inline capacity";
    public function __destruct() {echo $this->text;}
}
function leaf<T>(T $x):T where T:Element {BODY return $x;}
function probe<T>(T $x):T where T:Element {return leaf<T>($x);}
PHS;
$plain = str_replace('BODY', '', $model);
$text = str_replace('BODY', '$label="a managed string beyond inline capacity";', $model);
$cleanup = str_replace('BODY', '$row Slot;', $model);
$scalar = str_replace('BODY', '$copy=$x; $n=2;', $model);
$observer = str_replace('BODY', '$n=strlen("abc");', $model);
$output = str_replace('BODY', 'echo 1;', $model);
$callback = str_replace('BODY', '$f=fn(int $i):int=>$i+1; $n=$f(2);', $model);
$invalid = str_replace('$i+1', '$missing+1', $callback);
$reject = 'MT safety: worker helper requires scalar or segment parameters';
// The caller and both signatures stay fixed. Only the leaf body changes.
$changes = [
	[$plain, $main, null],
	[$cleanup, $main, null],
	[$text, $main, null],
	[$callback, $main, null],
	[$invalid, $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$callback, $main, null],
	[$callback, 'return 8;', null],
	[$callback, $main, null],
	[$plain, $main, null],
	// The same three bodies are ineligible through the worker's transitive call.
	[$plain, $worker, null],
	[$cleanup, $worker, $reject],
	[$plain, $worker, null],
	[$text, $worker, $reject],
	[$plain, $worker, null],
	[$callback, $worker, $reject],
	[$plain, $worker, null],
	[$scalar, $worker, null],
	[$observer, $worker, $reject],
	[$scalar, $worker, null],
	[$output, $worker, $reject],
	[$plain, $worker, null],
];
$unchanged_through = 5;
require __DIR__ . '/../collection_edit_check.php';

// Verify each publication independently of the fresh-versus-retained comparison.
$seen = [];
foreach ($changes as $edit => [$source, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$key = $source . $entry;
	$published = $products($directory);
	$seen[$key] ??= $published;
	if ($published !== $seen[$key]) throw new \RuntimeException("Different output after recovery at edit $edit");
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $path) $ir .= file_get_contents("$directory/$path");
	$demand = $entry !== 'return 8;';
	foreach (['probe', 'leaf'] as $name) {
		if (substr_count($ir, "define i64 @fn_g.$name(") !== (int)$demand
			|| substr_count($ir, "call i64 @fn_g.$name(") !== (int)$demand
			|| str_contains($ir, '_generic_internal_' . strlen($name) . "_{$name}_")) {
			throw new \RuntimeException("Incorrect $name publication at edit $edit");
		}
	}
	$lambda = (int)($demand && $source === $callback);
	if (preg_match_all('/^define [^@\n]+@fn_Q_lambda_\w+\(/m', $ir) !== $lambda
		|| preg_match_all('/call [^@\n]+@fn_Q_lambda_\w+\(/', $ir) !== $lambda) {
		throw new \RuntimeException("Incorrect callback publication at edit $edit");
	}
	// The constructed Slot must be retired on successful delivery and failed result copy.
	$destructions = $demand && $source === $cleanup ? 2 : 0;
	if (substr_count($ir, 'call void @destroy.r_Slot(') !== $destructions) {
		throw new \RuntimeException("Incorrect Slot cleanup at edit $edit");
	}
}
