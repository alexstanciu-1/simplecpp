<?php

declare(strict_types=1);
namespace scpp\compiler;

$plain = 'class Key {} class Index {public weak_key_map<Slot,Key> $m;} struct Slot {public int $n=7;}';
$managed = str_replace('int $n=7;', 'int $n=9; public string $s="default text";', $plain);
$main = '$i=new Index();$k=new Key();$v=$i->m->get($k);$i->m->put($k,$v);echo $v->n;return 8;';
// The signature alone must use the installed storage, even with no live weak-map operations.
$formals = 'class Key {} function accept(weak_key_map<int,Key> &$m, weak_key_map<bool,Key> &$flags, weak_key_map<string,Key> &$names):void ';
$unused = $formals . '{}';
$used = $formals . '{$m->prune_expired();}';
$caller = '$m weak_key_map<int,Key>;$flags weak_key_map<bool,Key>;$names weak_key_map<string,Key>;accept($m,$flags,$names);return 8;';
$changes = [
	[$plain, $main, null],
	[$managed, $main, null],
	[str_replace('public int $n=7;', 'public int $n; public function __construct(set:$n) {}', $plain), $main, 'DefaultConstructible'],
	[$managed, $main, null],
	[str_replace('public int $n=7;', '', $plain), $main, 'Unknown field Slot.n'],
	[$plain, $main, null],
	[$plain, '$dependencies weak_key_map<int,Key>;return 8;', null],
	[$plain, '$dependencies weak_key_map<int,Key>=[];return 8;', null],
	[$plain, '$dependencies weak_key_map<int,int>;return 8;', 'non-null shared class or interface key'],
	[$plain, '$m weak_key_map<int,shared<Slot>>;return 8;', 'non-null shared class or interface key'],
	[$plain, '$m weak_key_map<shared<Slot>,Key>;return 8;', 'snapshot and default-on-miss binding'],
	[$plain, '$dependencies weak_key_map<float,Key>;return 8;', 'snapshot and default-on-miss binding'],
	[$plain, $main, null],
	[$unused, $caller, null],
	[$used, $caller, null],
	[str_replace('weak_key_map', 'const weak_key_map', $used), $caller, 'Cannot write through read-only reference'],
	[str_replace('int,Key', 'byte,Key', $unused), $caller, 'snapshot and default-on-miss binding'],
	[str_replace('&$m', '$m', $unused), $caller, 'Copying an existing value requires Copyable'],
	[$unused, $caller, null],
];
$unchanged_through = 5;
require __DIR__ . '/collection_edit_check.php';
echo "Weak-key edits passed\n";
