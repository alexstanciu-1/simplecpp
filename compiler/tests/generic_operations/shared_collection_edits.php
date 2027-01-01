<?php

declare(strict_types=1);
namespace scpp\compiler;

// Only the shared body demands collection operations. The caller stays unchanged.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = 'echo probe<int>(2); return 8;';
$header = 'struct Slot {public int $n=1;} function probe<T>(T $z):int where T:Integer {';
$plain = $header . 'return (int)$z;}';
$vector = $header . <<<'PHS'
    $x Slot;
    $rows vector<Slot>=[];
    $rows[]=$x;
    foreach ($rows as &$item) {$item->n++;}
    return $rows[0]->n;
}
PHS;
$hash = $header . <<<'PHS'
    $x Slot;
    $rows hash<Slot,string>=[];
    $rows["entry"]=$x;
    $rows["entry"]->n=5;
    return $rows["entry"]->n;
}
PHS;
$weak = 'class Key {} ' . $header . <<<'PHS'
    $map weak_key_map<Slot,Key>;
    $key=new Key();
    $value=$map->get($key);
    $value->n=7;
    $map->put($key,$value);
    $copy=$map->get($key);
    return $copy->n;
}
PHS;
$changes = [
	[$plain, $main, null],
	[$vector, $main, null],
	[str_replace('$item->n++;', '$rows=[];', $vector), $main, 'during writable foreach'],
	[$vector, $main, null],
	[$hash, $main, null],
	[$weak, $main, null],
	[$plain, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

if ($products("$work/fresh-1") !== $products("$work/fresh-3") || $products("$work/fresh-0") !== $products($out)) {
	throw new \RuntimeException('Recovery or removal left stale collection operations');
}

// Agreement with a fresh build alone would miss a provider that neither build retired.
foreach ([0=>null, 1=>'RuntimeVector', 3=>'RuntimeVector', 4=>'RuntimeHash', 5=>'Weak', 6=>null] as $edit => $owner) {
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	if (isset($manifest['sources']['r2_collections/weak_identity.phs']) !== ($owner === 'Weak')) {
		throw new \RuntimeException("Incorrect weak-key provider demand at edit $edit");
	}
	$ir = '';
	foreach ($manifest['sources'] as $file) $ir .= file_get_contents("$directory/$file");
	if (substr_count($ir, 'define i64 @fn_g.probe(') !== 1 || str_contains($ir, '_generic_internal_5_probe_')) {
		throw new \RuntimeException("Expected one shared collection probe at edit $edit");
	}
	foreach (['RuntimeVector'=>'append', 'RuntimeHash'=>'put'] as $family => $operation) {
		$symbol = '@fn_g.Q_' . strlen($family) . "_{$family}_member_" . strlen($operation) . "_$operation(";
		// The weak identity provider stores its entries through the runtime hash.
		$needed = $family === $owner || ($owner === 'Weak' && $family === 'RuntimeHash');
		if (substr_count($ir, "define i64 $symbol") !== (int)$needed
			|| str_contains($ir, "call i64 $symbol") !== $needed) {
			throw new \RuntimeException("Incorrect $family demand at edit $edit");
		}
	}
}
