<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3 || $argv[2] === '') throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');

// Both the selecting caller and the intervening wrapper stay in the unchanged
// entry file. Only helper bodies change, so a signature watch alone cannot
// establish that the previously selected element remains live.
$setup = <<<'PHS'
struct Slot { public int $n=1; }
class Session { public static ?self $current=null; public vector<Slot> $rows; }
function wrap():int {return two();}
$s=new Session();
Session::$current=$s;
$x Slot;
$s->rows[]=$x;
PHS;
$main = $setup . "\n" . <<<'PHS'
$s->rows[0]->n=direct();
$s->rows[0]->n=wrap();
echo $s->rows[0]->n;
return 8;
PHS;
$safe = <<<'PHS'
function direct():int {return 1;}
function two():int {return 2;}
function leaf():int {return 3;}
PHS;
$hazard = '$alias=Session::$current ?? new Session(); $alias->rows=[]; return 4;';
$chain = str_replace('return 2;', 'return leaf();', $safe);
$conflict = 'Cannot prove the selected element survives the call to ';
$changes = [
	[$safe, $main, null],
	[str_replace('return 1;', $hazard, $safe), $main, $conflict . 'direct()'],
	[$safe, $main, null],
	[str_replace('return 2;', $hazard, $safe), $main, $conflict . 'wrap()'],
	[$chain, $main, null],
	[str_replace('return 3;', $hazard, $chain), $main, $conflict . 'wrap()'],
	[$chain, $main, null],
	// Removing the edge makes the same hazardous leaf irrelevant to the proof.
	[str_replace('return 3;', $hazard, $safe), $main, null],
	[$safe, $main, null],
];
$unchanged_through = count($changes) - 1;

// Replace the selecting statements once. A helper reached through a loop
// condition, a nested traversal or a finalizer can now invalidate the row.
// Keep the loop source unchanged while each conflicting helper is repaired.
$nested = $setup . "\n" . <<<'PHS'
$steps vector<int>=[1,2];
foreach ($s->rows as &$item) {
    while ($item->n<wrap()) {$item->n++;}
    foreach ($steps as $step) {
        try {if (direct()) $item->n+=$step;}
        finally {if (leaf()) $item->n++;}
    }
}
echo $s->rows[0]->n;
return 8;
PHS;
$changes[] = [$safe, $nested, null];
foreach (['return 2;'=>'wrap', 'return 1;'=>'direct', 'return 3;'=>'leaf'] as $body => $callee) {
	$changes[] = [str_replace($body, $hazard, $safe), $nested, $conflict . $callee . '()'];
	$changes[] = [$safe, $nested, null];
}
require __DIR__ . '/collection_edit_check.php';
echo count($changes), " selection and nested traversal edits matched fresh compilation\n";
