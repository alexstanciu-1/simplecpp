<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group};

require_once __DIR__ . '/observe.php';

// Physical transfer matrix. The first 15 shapes are the original 120 cases.
// Each row covers read, append, set, two removals, two resizes and sibling set.
$expected = [
	'int' => 'AAAAAAAA',
	'string' => 'AAAAAAAA',
	'S' => 'AAAAAAAA',
	'C' => 'AAAAAAAA',
	'weak<S>' => 'AAAAAAAA',
	'uint32' => 'AAAAAAAA',
	'bool' => 'AAAAAAAA',
	'float' => 'AAAAAAAA',
	'?int' => 'AAAAAAAA',
	'vector<int>' => 'AAAAAAAA',
	'vector<string>' => 'AAAAAAAA',
	'vector<S>' => 'AAAAAAAA',
	'vector<C>' => 'AAAAAAAA',
	'vector<bool>' => 'AAAAAAAA',
	'vector<?int>' => 'AAAAAAAA',
	'M' => 'AAAAAAAA',
	'H' => 'EEEAAEEE',
	// Regex publishes a distinct native vector which lacks parameter storage.
	'?string' => class_exists(\scpp\compiler\type_vector_nullable_string::class) ? 'SSSSSSSS' : 'EEEAAEEE',
	'int32' => 'AAAAAAAA',
	'byte' => 'PPPPPPPP',
	'shared<S>' => 'AAAAAAAA',
	'vector<vector<int>>' => 'AAAAAAAA',
];
$operations = [
	['T', 'return $a[$i];'],
	['void', '$a[]=$v;'],
	['void', '$a[$i]=$v;'],
	['bool', 'return $a->remove($i);'],
	['bool', 'return $a->remove(0);'],
	['void', '$a->resize($i,$v);'],
	['void', '$a->resize(7,$v);'],
	['void', '$a[$i]=$a[0];'],
];
foreach ($expected as $type => $row) {
	foreach (['concrete', 'spec', 'share'] as $mode) {
		$seen = '';
		foreach ($operations as [$result, $op]) {
			$index = str_contains($op, '$i');
			$fill = str_contains($op, '$v');
			$params = ($result === 'T' ? 'const ' : '') . 'vector<T> &$a' . ($index ? ',int $i' : '') . ($fill ? ',T $v' : '');
			$pass = '$a' . ($index ? ',$i' : '') . ($fill ? ',$v' : '');
			$sig = "($params):$result";
			$body = $sig . ' {' . $op . '}';
			$call = ($result === 'void' ? '' : 'return ') . "f<$type>($pass);";
			$code = $mode === 'concrete' ? 'function g' . str_replace('T', $type, $body)
				: ($mode === 'spec' ? '#[Specialize] ' : '') . 'function f<T>' . $body . ' function g' . str_replace('T', $type, $sig) . '{' . $call . '}';
			$code = 'struct M {public string $text;} struct H {public C $object;} ' . $code;
			if ($mode === 'share' && $row[strlen($seen)] === 'E') {
				reject_shared($root, $code, 'plan.provider');
				$code = specialize_fixture($code);
			}
			try {
				$seen .= observe($root, $code);
			} catch (diagnostic|diagnostic_group $e) {
				if (!str_contains($e->getMessage(), 'Unavailable runtime specialization: vector<byte>')) throw $e;
				$seen .= 'P';
			}
		}
		echo "$type $mode $seen\n";
		$want = $mode === 'share' ? $row : str_replace('A', 'E', $row);
		if ($mode !== 'share' && $type === 'weak<S>') $want = 'LEEEEEEL';
		if ($seen !== $want) throw new RuntimeException("Expected $want");
	}
}
