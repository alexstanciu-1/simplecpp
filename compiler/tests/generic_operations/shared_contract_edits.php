<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected work directory and staged Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = <<<'PHS'
function probe<T>(T $z):int where T:Integer {
    $items Pages<int>={item:2};
    $items[0]+=(int)$z;
    return $items[0];
}
echo probe<int>(3);
return 8;
PHS;
$model = <<<'PHS'
data struct Pages<X> implements List<X>,IndexReplaceable<X,int> {
    public X $item;
    public function size():int {return 1;}
    public function at(int $key):X {return $this->item;}
    public function replace(int $key,X $item):void {$this->item=$item;}
}
PHS;
$changed = str_replace('$this->item=$item;', 'echo "R";$this->item=$item;', $model);
$changes = [
	[$model, $main, null],
	[$changed, $main, null],
	[str_replace('function replace', 'function storeOther', $model), $main, 'Invalid or missing IndexReplaceable method'],
	[$changed, $main, null],
	[str_replace(',IndexReplaceable<X,int>', '', $model), $main, 'Indexed compounds require a mutable collection'],
	[$model, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

if ($products("$work/fresh-0") === $products("$work/fresh-1") || $products("$work/fresh-1") !== $products("$work/fresh-3")
	|| $products("$work/fresh-0") !== $products($out)) throw new \RuntimeException('Expected distinct and recoverable provider bodies');
