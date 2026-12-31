<?php

declare(strict_types=1);

require_once __DIR__ . '/observe.php';

// G4C.2 dynamic counts, indexed fill and compact control, before sharing.
$baseline = [
	'EEEEE' => ['int', 'string', 'S'],
	'LEEEE' => ['C'],
	'LEELE' => ['weak<S>'],
	'LLLLE' => ['uint32', 'vector<int>', 'vector<string>', 'vector<S>', 'vector<C>', 'vector<bool>', 'vector<?int>'],
	'LELLE' => ['bool', 'float'],
	'ELEEE' => ['?int'],
];
foreach ($baseline as $row => $types) foreach ($types as $t) {
	foreach (['concrete', 'spec', 'share'] as $mode) {
		$seen = '';
		foreach (['reserve($n)', 'clear()', 'resize($n,$v)', 'resize($n,$a[0])', 'compact($n)'] as $op) {
			$count = str_contains($op, '$n');
			$fill = str_contains($op, '$v');
			$params = 'vector<T> &$a' . ($count ? ',int $n' : '') . ($fill ? ',T $v' : '');
			$pass = '$a' . ($count ? ',$n' : '') . ($fill ? ',$v' : '');
			$body = '(' . $params . '):void {$a->' . $op . ';}';
			$code = $mode === 'concrete' ? 'function g' . str_replace('T', $t, $body)
				: ($mode === 'spec' ? '#[Specialize] ' : '') . 'function f<T>' . $body . ' function g(' . str_replace('T', $t, $params) . '):void {f<' . $t . '>(' . $pass . ');}';
			if ($mode === 'share' && $op === 'compact($n)') {
				reject_shared($root, $code, 'element.call_target');
				$code = specialize_fixture($code);
			}
			$seen .= observe($root, $code);
		}
		echo "$t $mode $seen\n";
		foreach (str_split($row) as $i => $old) {
			if ($old === 'E' && !str_contains('EA', $seen[$i])) throw new RuntimeException("Lost $t mutation $i");
		}
		$expected = $t === 'weak<S>' ? 'EEELE' : 'EEEEE';
		if ($mode === 'share') $expected = 'AAAAE';
		if ($seen !== $expected) throw new RuntimeException("Expected $expected");
	}
}
