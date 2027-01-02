<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3 || $argv[2] === '') throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');

// Only the leaf changes. The selected destination and forwarding call stay in the same source generation.
$main = <<<'PHS'
struct Slot {public int $n=1;}
class Session {public static ?self $current=null; public vector<Slot> $rows;}
function relay(int &$counter):int {return advance($counter);}
$s=new Session();
Session::$current=$s;
$x Slot;
$s->rows[]=$x;
$counter=3;
$s->rows[0]->n=relay($counter);
echo $s->rows[0]->n,$counter;
return 8;
PHS;
$safe = 'function advance(int &$counter):int {$counter++;return $counter;}';
$hazard = '$alias=Session::$current ?? new Session();$alias->rows=[];';
$changes = [
	[$safe, $main, null],
	[str_replace('$counter++;', $hazard, $safe), $main, 'Cannot prove the selected element survives the call to relay()'],
	[$safe, $main, null],
	[str_replace('$counter++;', '$counter+=2;', $safe), $main, null],
];
$unchanged_through = count($changes) - 1;
require __DIR__ . '/collection_edit_check.php';
echo "Reference relay edits matched fresh compilation\n";
