<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group};

require_once __DIR__ . '/observe.php';

// Physical transfer matrix. The first 15 shapes are the original 120 cases.
// Each row covers read, append, set, two removals, two resizes and sibling set.
$expected = [
	'int' => 'AAAAAAAA',
	'string' => 'AAAAAAAA',
	'S' => 'EAAAAAAA',
	'C' => 'EAAAAAAA',
	'weak<S>' => 'LAAAAAAL',
	'uint32' => 'AAAAAAAA',
	'bool' => 'AAAAAAAA',
	'float' => 'AAAAAAAA',
	'?int' => 'EAAAAAAA',
	'vector<int>' => 'AAAAAAAA',
	'vector<string>' => 'AAAAAAAA',
	'vector<S>' => 'EAAAAAAA',
	'vector<C>' => 'EAAAAAAA',
	'vector<bool>' => 'EAAAAAAA',
	'vector<?int>' => 'EAAAAAAA',
	'M' => 'EAAAAAAA',
	'H' => 'EEEAAEEE',
	// Regex publishes a distinct native vector which lacks parameter storage.
	'?string' => class_exists(\scpp\compiler\type_vector_nullable_string::class) ? 'SSSSSSSS' : 'EAAAAAAA',
	'int32' => 'AAAAAAAA',
	'byte' => 'PPPPPPPP',
	'shared<S>' => 'EAAAAAAA',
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
		putenv('SCPP_SHARED_GENERICS=' . (int)($mode === 'share'));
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
				: 'function f<T>' . $body . ' function g' . str_replace('T', $type, $sig) . '{' . $call . '}';
			try {
				$seen .= observe($root, 'struct M {public string $text;} struct H {public C $object;} ' . $code);
			} catch (diagnostic|diagnostic_group $e) {
				if (!str_contains($e->getMessage(), 'Unavailable runtime specialization: vector<byte>')) throw $e;
				$seen .= 'P';
			}
		}
		echo "$type $mode $seen\n";
		$want = $mode === 'share' ? $row : str_replace('A', 'E', $row);
		if ($seen !== $want) throw new RuntimeException("Expected $want");
	}
}
