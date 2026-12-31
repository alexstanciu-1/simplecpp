<?php

declare(strict_types=1);

require_once __DIR__ . '/observe.php';

// Each letter requires successful emission on both backends, except S (no collection parameter storage).
$types = ['int', 'uint16', 'string', 'vector<int>', 'vector<string>', 'vector<vector<int>>', 'S', 'M', 'C', '?int', 'hash<int,int>'];
$forms = [
	['T $v', 'T', 'return $v;', 'AAAAAAEEEEA'],
	['T $v', 'T', '$x T=$v;return $x;', 'AAAAAAEEEEA'],
	['const T &$v', 'T', '$x T=$v;return $x;', 'AAAAAAEEEEA'],
	['T $v', 'T', '$x T=$v;$x=$v;return $x;', 'AAAAAAEEEEA'],
	['const vector<T> &$a', 'T', 'return $a[0];', 'AAAAAAEEEES'],
	['const vector<T> &$a', 'T', '$x T=$a[0];return $x;', 'AAAAAAEEEES'],
	['vector<T> &$a', 'void', '$a[1]=$a[0];', 'AAAAAAAAAAS'],
	['vector<T> &$a', 'void', '$a[0]=$a[0];', 'AAAAAAAAAAS'],
	['vector<T> &$a', 'void', '$a[]=$a[0];', 'AAAAAAAAAAS'],
	['vector<T> &$a', 'void', '$x T=$a[0];$a->clear();$a[]=$x;', 'AAAAAAEEEES'],
	['vector<T> &$a', 'void', '$x T=$a[0];$a[0]=$a[1];$a[1]=$x;', 'AAAAAAEEEES'],
	['vector<T> &$a', 'void', '$x T=$a[0];if (count($a)>1) {return;} $a[]=$x;', 'AAAAAAEEEES'],
];
foreach ([0, 'unified'] as $sharing) {
	$counts = [];
	foreach ($forms as [$params, $result, $body, $expected]) {
		$argument = str_contains($params, '$a') ? '$a' : '$v';
		if ($sharing === 'unified' && $argument === '$v') $expected = 'AAAAAAAAAAA';
		if ($sharing === 'unified' && $argument === '$a' && $expected === 'AAAAAAEEEES') $expected = 'AAAAAAAAAAS';
		$prefix = $result === 'void' ? '' : 'return ';
		foreach ($types as $i => $type) {
			$code = 'struct M {public string $text;} ' . "function probe<T>($params):$result { $body } "
				. 'function call_probe' . str_replace('T', $type, "($params):$result") . " { {$prefix}probe<$type>($argument); }";
			if ($sharing && $type === 'hash<int,int>' && $argument === '$a') {
				reject_shared($root, $code, 'plan.provider');
				$counts['D'] = ($counts['D'] ?? 0) + 1;
				continue;
			}
			$seen = observe($root, $sharing ? $code : specialize_fixture($code));
			if ($seen !== ($sharing ? $expected[$i] : str_replace('A', 'E', $expected[$i])))
				throw new RuntimeException("Unexpected $seen for $type $body");
			$counts[$seen] = ($counts[$seen] ?? 0) + 1;
		}
	}
	echo "sharing $sharing " . json_encode($counts) . "\n";
}
$body = '';
foreach (range(1, 86) as $i) {
	$body .= '$v' . $i . ' T=$v;';
	if ($i < 85) continue;
	$code = 'function probe<T>(T $v):T {' . $body . 'return $v1;} function test(string $s):string {return probe<string>($s);}';
	if ($i === 86) {
		reject_shared($root, $code, 'element.scratch_limit');
		$code = specialize_fixture($code);
	}
	if (observe($root, $code) !== ($i === 85 ? 'A' : 'E')) throw new RuntimeException("Unexpected scratch boundary $i");
}
