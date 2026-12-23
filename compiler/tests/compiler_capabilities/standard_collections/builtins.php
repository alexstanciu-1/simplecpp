<?php
declare(strict_types=1);
namespace scpp\compiler;

// Inputs to boundaries.php SDK OUT --builtins. Keep each diagnostic isolated.
$cases = [];
foreach ([
	'array_keys($a)', 'array_values($a)', 'array_column($a,"field")', 'array_reverse($a)',
	'array_sum($a)', 'array_product($a)', 'array_unique($a)', 'array_slice($a,0)', 'array_merge($a,$a)',
	'array_key_exists(1,$a)', 'key_exists(1,$a)', 'array_search(1,$a)', 'array_find($a,fn($x)=>$x>1)',
	'array_pop($a)', 'array_shift($a)', 'array_push($a,1)', 'array_unshift($a,1)',
	'sort($a)', 'rsort($a)', 'asort($a)', 'ksort($a)', 'usort($a,fn($a,$b):int=>$a<=>$b)',
	'all($a)', 'any($a)', 'array_any($a,fn($x)=>$x>1)', 'array_all($a,fn($x)=>$x>1)',
	'collection_any($a,fn($x)=>$x>1)', 'collection_all($a,fn($x)=>$x>1)',
	'contains($a,1)', 'min($a)', 'max($a)', 'sizeof($a)',
] as $expr) {
	$cases['function-' . strstr($expr, '(', true)] = '$a vector<int>=[2,1];' . $expr . ';';
}
foreach (['int'=>'2', 'byte'=>'(byte)2', 'float64'=>'2.5', 'bool'=>'true', 'string'=>'"two"', '?int'=>'2', '?string'=>'"two"'] as $type => $value) {
	foreach ([
		'list'=>["vector<$type>=[$value]", '0', 'sequence'],
		'map'=>["hash<$type,string>=[\"s\"=>$value]", '"s"', 'keyed'],
		'sparse'=>["hash<$type,int>=[5=>$value]", '5', 'keyed'],
	] as $family => [$init,$key,$operation]) {
		foreach ([
			'count'=>'echo count($a);',
			'empty'=>'echo empty($a);',
			'isset'=>'echo isset($a[' . $key . ']);',
			'has'=>'echo $a->has(' . $key . ');',
			'contains'=>'echo hash_contains($a,' . $key . ');',
			'member'=>'echo in_array(' . $value . ',$a,true);',
			'array_map'=>'$x=array_map(fn($e):' . $type . '=>$e,$a);echo count($x);',
			'implicit'=>'$x=array_filter($a);echo count($x);',
			'array_filter'=>'$x=array_filter($a,fn($e)=>true);echo count($x);',
			'collection_map'=>'$x=collection_map($a,fn($e):' . $type . '=>$e);echo count($x);',
			'collection_filter'=>'$x=collection_filter($a,fn($e)=>true);echo count($x);',
			'map'=>'$x=' . $operation . '_map($a,fn($e):' . $type . '=>$e);echo count($x);',
			'filter'=>'$x=' . $operation . '_filter($a,fn($e)=>true);echo count($x);',
		] as $name => $expr) {
			$cases["$family-$type-$name"] = '$a ' . $init . ';' . $expr;
		}
	}
}
foreach ([
	'member'=>'echo in_array((byte)2,$a);',
	'map'=>'$x=array_map(fn(byte $e):int=>(int)$e,$a);echo count($x);',
	'implicit'=>'$x=array_filter($a);echo count($x);',
	'filter'=>'$x=array_filter($a,fn(byte $e)=>(int)$e>0);echo count($x);',
	'general'=>'$x=collection_filter($a,fn(byte $e)=>true);echo count($x);',
] as $name => $expr) {
	$cases["fixed-$name"] = '$a fixed_array<byte,2>=[2,3];' . $expr;
}
return $cases;
