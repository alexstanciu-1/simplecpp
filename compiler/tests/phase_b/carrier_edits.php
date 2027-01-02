<?php

declare(strict_types=1);
namespace scpp\compiler;

$runtime_modules = ['numeric'];
$changes = [];
foreach (['?T'=>'nullable', 'result<T>'=>'result'] as $wrapper => $family) {
	$leaf = "#[Specialize]\nfunction wrap<T>(T \$x):$wrapper where T:Integer {return \$x;}\n";
	$outer = str_replace('T', 'U', $wrapper);
	$relay = "#[Specialize]\nfunction forward<U>(U \$x):$outer where U:Integer {return wrap(\$x);}";
	$main = '$x int32=0; $v=forward($x); $n int32=$v; echo (int)$n;';
	$changes[] = [$leaf . $relay, $main, null];
	$changes[] = [str_replace('return $x;', '$y=$x; return $y;', $leaf) . $relay, $main, null];
	$changes[] = [str_replace(['Integer', 'return $x;'], ['Element', 'return $x+1;'], $leaf) . $relay, $main, 'Unsupported binary operands or operator'];
	$changes[] = [$leaf . $relay, $main, null];
	$changes[] = [$relay, $main, 'Unknown function: wrap'];
	$changes[] = [$leaf . $relay, $main, null];
}
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';
