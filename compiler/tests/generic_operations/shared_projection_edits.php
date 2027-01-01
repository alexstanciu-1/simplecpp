<?php

declare(strict_types=1);
namespace scpp\compiler;

// The caller remains in place while the implementation changes and recovers.
if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$prelude = 'struct Slot {public int $n=1;} function relay<T>(T $x):T {return $x;} ';
$identity = 'function id<T>(T $x):T {return $x;}';
$unsafe = 'function id<T>(T $x):T {return relay<T>($x);}';
$main = '$x Slot; $a vector<Slot>=[$x]; $a[0]->n=id<int>(2); echo $a[0]->n; return 8;';
$changes = [];
foreach (['', "#[Specialize]\n"] as $policy) {
	$changes[] = [$prelude . $policy . $identity, $main, null];
	$changes[] = [$prelude . $policy . $unsafe, $main, 'Cannot prove the selected element survives the call to id()'];
	$changes[] = [$prelude . $policy . $identity, $main, null];
}
$unchanged_through = array_key_last($changes);

// The physical body can replace the selected collection through another path.
$session = $prelude . 'class Session { public static ?self $current=null; public vector<Slot> $rows; }' . "\n#[Specialize]\n";
$selected = '$s=new Session(); Session::$current=$s; $x Slot; $s->rows[]=$x; $s->rows[0]->n=id<int>(2); return 8;';
$replace = 'function id<T>(T $x):T {$alias=Session::$current ?? new Session(); $alias->rows=[]; return $x;}';
$changes[] = [$session . $identity, $selected, null];
$changes[] = [$session . $replace, $selected, 'Cannot prove the selected element survives the call to id()'];
$changes[] = [$session . $identity, $selected, null];

$changes[] = [$prelude . 'function id<T>(T $x):int {return 2;}', str_replace('id<int>(2)', 'id<Slot>($x)', $main),
	'Cannot prove the selected collection element survives the right-hand side'];

$changes[] = [$prelude . 'function id<T>(int $x):int {return $x;}', str_replace('id<int>', 'id<Slot>', $main),
	'Cannot prove the selected collection element survives the right-hand side'];
require __DIR__ . '/../collection_edit_check.php';
