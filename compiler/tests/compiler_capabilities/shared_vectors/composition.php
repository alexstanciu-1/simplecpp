<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, generic_call_binding, Module_Loader, Program_Frontend};

require_once __DIR__ . '/observe.php';

// Distinguish an unavailable application from each gate to sharing. Never classify a diagnostic as specialization.
putenv('SCPP_SHARED_GENERICS=1');
$cases = [
	['shared', 'int', str_repeat('$a[$i]=$v;', 50)],
	['shared', 'string', '$a[$i]=$v; $a[]=$v;'],
	['body', 'int', 'if ($i>0) {$a[$i]=$v;}'],
	['body', 'string', 'while ($i>0) {$i-=1; $a[$i]=$v;}'],
	['body', 'int', '$a[$i]=$a[0];'],
	['body', 'int', 'put<T>($a,$i,$v);'],
	['body', 'uint32', '$a[$i]=$v + 10;'],
	['signature', 'H', '$a[$i]=$v;'],
	['physical', 'vector<vector<int>>', 'return $a[0];'],
	['publication', 'byte', '$a[$i]=$v;'],
];
foreach ($cases as [$expected, $type, $body]) {
	$read = $expected === 'physical';
	$params = $read ? 'const vector<T> &$a' : 'vector<T> &$a,int $i,T $v';
	$result = $read ? 'T' : 'void';
	$args = $read ? '$a' : '$a,$i,$v';
	$where = str_contains($body, '+ 10') ? ' where T: Integer' : '';
	$code = 'struct H {public C $object;} function put<T>(vector<T> &$a,int $i,T $v):void {$a[$i]=$v;} '
		. "function probe<T>($params):$result$where {{$body}} "
		. 'function use_probe(' . str_replace('T', $type, $params) . '):' . str_replace('T', $type, $result)
		. ' {' . ($read ? 'return ' : '') . "probe<$type>($args);}";
	try {
		$route = observe($root, $code);
		if (!in_array($route, ['A', 'E'], true)) throw new RuntimeException("Unexpected lowering outcome $route");
		$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
		$actual = null;
		foreach ($program->files as $file) foreach ($file->functions() as $fn) {
			if ($fn->name() !== 'probe') continue;
			$actual = 'shared';
			foreach ($file->generic_implementations($fn) as $instance) {
				$binding = generic_call_binding::bind($fn->root()->scope->parent->entry($fn->symbol_key()), $fn, array_values($instance->generic_arguments));
				$actual = match (true) {
					!$binding => 'signature',
					!$fn->generic_summary => 'body',
					!$binding->supplies($fn->generic_summary) => 'physical',
					default => 'graph',
				};
			}
		}
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), 'Unavailable runtime specialization: vector<byte>')) throw $error;
		$actual = 'publication';
	}
	if ($actual !== $expected) throw new RuntimeException("$type expected $expected, got $actual");
	echo "$type $actual\n";
}

// Keep existing Integer and identity sharing separate from the pending local-storage work.
foreach (['return $v;' => 'A', '$x T=$v; return $x;' => 'E', 'return $v+10;' => 'A',
	'$x T=10; return $v+$x;' => 'E', 'return leaf<T>($v);' => 'A'] as $body => $expected) {
	$where = str_contains($body, '10') ? ' where T: Integer' : '';
	$code = 'function leaf<T>(T $x):T {return $x;} function probe<T>(T $v):T' . $where . ' {' . $body . '} '
		. 'function call_probe(int $v):int {return probe<int>($v);}';
	if (observe($root, $code) !== $expected) throw new RuntimeException("Unexpected sharing for $body");
}
