<?php

declare(strict_types=1);

require_once __DIR__ . '/observe.php';

// G4C.0 audit in operation order. A shared algorithm, emitted fallback, missing storage or unsupported lowering.
$baseline = [
	'EEEEEEEEEEEEEEEA' => ['int'],
	'EEEEEEEEEEEEEELA' => ['string'],
	'EEEELEELEEEEEEEE' => ['S'],
	'EEEELEEELEEEEEEE' => ['C'],
	'EEEELEEELLLEEELA' => ['vector<int>'],
	'EEEELEEELLLEEELE' => ['vector<string>'],
	'SSSSSSSSSSSSSSSS' => ['vector<S>', 'vector<C>', 'bool', '?int'],
	'EELLLEEELEEEEEEE' => ['weak<S>'],
	'EEEELEELLLLEELLE' => ['uint32'],
];
$shared = [
	'int' => 'AAAAAAAAAAAEAEEA',
	'string' => 'AAAAAAAAAAAEAEEA',
	'S' => 'AAEEAAAAAAAEAEEE',
	'vector<S>' => 'AAEEAAAAAAAEAEEE',
	'vector<C>' => 'AAEEAAAAAAAEAEEE',
	'bool' => 'AAAAAAAAAAAEALLE',
	'?int' => 'AAEEAAAAAAAEAEEE',
	'weak<S>' => 'AALLAAAAAAAEAEEE',
	'C' => 'AAEEAAAAAAAEAEEE',
	'vector<int>' => 'AAAAAAAAAAAEAEEA',
	'vector<string>' => 'AAAAAAAAAAAEAEEE',
	'uint32' => 'AAAAAAAAAAAEALLE',
];
$operations = [
	'count'=>['int','return count($a);'],
	'empty'=>['bool','return empty($a);'],
	'first'=>['T','return $a[0];'],
	'read'=>['T','return $a[$i];',',int $i'],
	'has'=>['bool','return $a->has($i);',',int $i'],
	'append'=>['void','$a[]=$v;',',T $v',1],
	'set'=>['void','$a[$i]=$v;',',int $i,T $v',1],
	'remove'=>['bool','return $a->remove($i);',',int $i',1],
	'reserve'=>['void','$a->reserve(9);','',1],
	'clear'=>['void','$a->clear();','',1],
	'resize'=>['void','$a->resize(7,$v);',',T $v',1],
	'compact'=>['void','$a->compact();','',1],
	'capacity'=>['int','return $a->capacity();'],
	'loop'=>['int','$n=0;foreach($a as $v){$n+=1;}return $n;'],
	'fill'=>['void','foreach($a as &$item){$item=$v;}',',T $v',1],
	'copy'=>['vector<T>','return $a;']
];
foreach ($baseline as $row => $types) foreach ($types as $t) {
	foreach (['concrete', 'spec', 'share', 'unified'] as $mode) {
		putenv('SCPP_SHARED_GENERICS=' . ($mode === 'unified' ? $mode : (int)($mode === 'share')));
		$seen = '';
		foreach ($operations as $op => $spec) {
			[$ret, $body] = $spec;
			$args = $spec[2] ?? '';
			$params = (isset($spec[3]) ? '' : 'const ') . 'vector<T> &$a' . $args;
			$pass = str_contains($args, '$i') ? ', $i' : '';
			if (str_contains($args, '$v')) $pass .= ', $v';
			$sig = "($params):$ret";
			$call = ($ret === 'void' ? '' : 'return ') . "f<$t>(\$a$pass);";
			$code = $mode === 'concrete' ? 'function g' . str_replace('T', $t, $sig . '{' . $body . '}')
				: 'function f<T>' . $sig . '{' . $body . '} function g' . str_replace('T', $t, $sig) . '{' . $call . '}';
			$seen .= observe($root, $code);
		}
		echo "$t $mode $seen\n";
		$expected = $mode === 'share' ? $shared[$t] : str_replace('A', 'E', $shared[$t]);
		if ($mode === 'unified') $expected = match ($t) {
			'int', 'string', 'vector<int>' => 'AAAAAAAAAAAAAAAA',
			'C', 'weak<S>', 'uint32', 'bool', 'vector<string>', '?int' => 'AAAAAAAAAAAAAAAE',
			'S', 'vector<S>', 'vector<C>' => 'AAEEAAAAAAAAAEEE',
			default => $shared[$t],
		};
		foreach (str_split($row) as $i => $old) {
			if ($old === 'E' && !str_contains('EA', $seen[$i])) throw new RuntimeException("Lost $t operation $i");
		}
		if ($seen !== $expected) throw new RuntimeException("Expected $expected");
	}
}
