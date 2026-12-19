<?php

declare(strict_types=1);

require_once __DIR__ . '/observe.php';

// Each signature returns a constant to distinguish delivery from use in the callee.
$probes = [
	'$a V = [];',
	'function f(const V &$a):int {return 1;}',
	'function f(V &$a):int {return 1;}',
	'function f(V $a):int {return 1;}',
	'function f():V {$a V = [];return $a;}',
	'function f(const V &$a):int {return count($a);} $a V = []; f($a);',
	'function f(V &$a):void {$a->clear();} $a V = []; f($a);',
	'function f(V $a):int {return count($a);} $a V = []; f($a);',
	'function f<T>(const vector<T> &$a):int {return count($a);} $a V = []; f<X>($a);',
	'function f<T>(const vector<T> &$a):int {return $a->capacity();} $a V = []; f<X>($a);',
	'function f<T>(const vector<T> &$a):T {return $a[0];} $a V = []; f<X>($a);',
	'function f(V $a):int {return 1;} $a V = []; f($a);',
	'function f(V $a):int {return count($a);}',
	'$a V = []; count($a);',
	'$a V = []; $n=count($a);',
	'$a V = []; $b V = $a;',
	'$a V = []; $n=$a->capacity();',
	'$a V = []; $n=$a->has(0);',
	'$a V = []; $n=$a[0];',
	'$a V = []; $a[]=$a[0];',
	'$a V = []; $a->clear();',
	'function f(const V &$a):V {return $a;}',
	'function f(const V &$a):int {return $a->capacity();}',
];
// G4C.1 evidence. Each column is independent, including the body-only and actual call probes.
$baseline = [
	'EEEEEEEEAAAEEEEEEEEEEEE' => ['int', 'string'],
	'ESSELSSLSSSELLLEELEELSS' => ['bool', 'float'],
	'ESSSLSSSSSSSSEEEELEELSS' => ['?int'],
	'EEEEEEEEAAEEEEEEELEEEEE' => ['S', 'C'],
	'EEEEEEEEEELEEEEEELLLEEE' => ['weak<S>'],
	'EEEEEELEAAEEEEEEELEELEE' => ['uint32'],
	'EEEEEELEAAAEEEEEELEELEE' => ['vector<int>', 'vector<string>'],
	'ESSSLSSSSSSSSLLEELEELSS' => ['vector<S>', 'vector<C>', 'vector<bool>', 'vector<?int>'],
];
$expected = [
	'EEEEEEEEAAAEEEEEEEEEEEE' => ['int', 'string'],
	'EEEEEEEEAAEEEEEEEEEEEEE' => ['S', 'C', 'bool', 'float'],
	'EEEEEEEEAALEEEEEEELLEEE' => ['weak<S>'],
	'EEEEEELEAAAEEEEEEEEELEE' => ['vector<int>', 'vector<string>'],
	'EEEEEELEAAEEEEEEEEEELEE' => ['uint32', '?int', 'vector<S>', 'vector<C>', 'vector<bool>', 'vector<?int>'],
];
putenv('SCPP_SHARED_GENERICS=1');
foreach ($baseline as $row => $types) foreach ($types as $t) {
	$seen = '';
	foreach ($probes as $i => $probe) {
		$native = in_array($t, ['int', 'string', 'bool', 'float'], true) && in_array($i, [5, 8, 9, 14, 16, 17], true);
		$seen .= observe($argv[1], strtr($probe, ['V' => "vector<$t>", 'X' => $t]), $native);
	}
	echo "$t $seen\n";
	if (!in_array($t, $expected[$seen] ?? [], true)) throw new RuntimeException("Unexpected boundary results for $t");
	foreach (str_split($row) as $i => $old) {
		if ($old === 'E' && !str_contains('EA', $seen[$i])) throw new RuntimeException("Lost $t probe $i");
	}
}
