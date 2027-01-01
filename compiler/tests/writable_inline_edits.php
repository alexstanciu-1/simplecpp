<?php

declare(strict_types=1);
namespace scpp\compiler;

$plain = 'struct Slot {public int $n;} class Tree {public vector<Slot> $nodes; public function __construct() {$r Slot; $this->nodes=[$r];}}';
$managed = str_replace('int $n;', 'string $name; public int $n;', $plain);
$main = '$t=new Tree(); $t->nodes[0]->n++; echo $t->nodes[0]->n; return 8;';
$unstable = 'Cannot prove the selected collection element survives the right-hand side';
$changes = [
	[$plain, $main, null],
	[$managed, $main, null],
	[str_replace('public vector', 'public readonly vector', $managed), $main, 'Cannot modify readonly property nodes'],
	[str_replace('public int', 'public private(set) int', $managed), $main, 'Cannot modify private(set) property n'],
	[$managed, $main, null],
	[$plain, $main, null],
	[$managed, 'function replace(Tree $t):int {$r Slot; $t->nodes[0]=$r; return 2;}' . str_replace('n++;', 'n+=replace($t);', $main), $unstable],
	[$managed, 'function remove(Tree $t):string {$t->nodes=[];return "x";}' . str_replace('n++;', 'name=remove($t);', $main), $unstable],
	[$managed, '$r Slot; $v vector<Slot>=[$r]; foreach ($v as &$n) {$v[0]->n++;}', 'during writable foreach'],
	[$managed, 'function key():int {return 0;} $r Slot; $v vector<Slot>=[$r]; $rows vector<vector<Slot>>=[$v]; $rows[0][key()]->n++;', null],
	[$managed, 'function reset(vector<vector<Slot>> &$rows):int {$rows=[];return 0;} $r Slot; $v vector<Slot>=[$r]; '
		. '$rows vector<vector<Slot>>=[$v]; $rows[0][reset($rows)]->n++;',
		'Cannot prove the selected collection element survives the next index'],
	[str_replace('public vector', 'public private(set) vector', $managed), $main, 'Cannot modify private(set) property nodes'],
	[$managed, 'function deny(const vector<Slot> &$v):void {$v[0]->n++;}', 'Cannot write through read-only reference'],
	[$managed, '$z=2; $flag=true; ' . str_replace('n++;', 'n=$flag ? (int)$z : -$z;', $main), null],
	[$managed, 'function resetRows(Tree $t):int {$t->nodes=[];return 0;} $flag=true; '
		. str_replace('n++;', 'n=$flag ? 2 : resetRows($t);', $main), $unstable],
	[$managed, '$z=2; $flag=true; ' . str_replace('n++;', 'n=$flag ? (int)$z : -$z;', $main), null],
	[$managed, $main, null],
];
$unchanged_through = 5;
require __DIR__ . '/collection_edit_check.php';
echo "Writable inline edits passed\n";
