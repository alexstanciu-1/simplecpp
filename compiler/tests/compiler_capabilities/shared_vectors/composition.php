<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, generic_call_binding, Generic_Requirements, Module_Loader, Program_Frontend};

require_once __DIR__ . '/observe.php';

// Distinguish an unavailable application from each gate to sharing. Never classify a diagnostic as specialization.
$cases = [
	['shared', 'int', str_repeat('$a[$i]=$v;', 50)],
	['shared', 'string', '$a[$i]=$v; $a[]=$v;'],
	['shared', 'int', 'if ($i>0) {$a[$i]=$v;}'],
	['shared', 'string', 'while ($i>0) {$i-=1; $a[$i]=$v;}'],
	['shared', 'int', '$a[$i]=$a[0];'],
	['shared', 'int', 'put<T>($a,$i,$v);'],
	['shared', 'uint32', '$a[$i]=$v + 10;'],
	['provider', 'H', '$a[$i]=$v;'],
	['shared', 'vector<vector<int>>', 'return $a[0];'],
	['publication', 'byte', '$a[$i]=$v;'],
];
foreach ($cases as [$expected, $type, $body]) {
	$read = str_starts_with($body, 'return ');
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
					!Generic_Requirements::supplies($fn->generic_summary, $binding) => 'physical',
					default => 'graph',
				};
			}
		}
	} catch (diagnostic|diagnostic_group $error) {
		$actual = match (true) {
			str_contains($error->getMessage(), 'Unavailable runtime specialization: vector<byte>') => 'publication',
			str_contains($error->getMessage(), 'Unavailable descriptor for probe<T=H>') && str_contains($error->getMessage(), 'plan.provider') => 'provider',
			default => throw $error,
		};
	}
	if ($actual !== $expected) throw new RuntimeException("$type expected $expected, got $actual");
	echo "$type $actual\n";
}

// Keep existing Integer and identity sharing separate from the pending local-storage work.
foreach (['return $v;' => 'A', '$x T=$v; return $x;' => 'A', 'return $v+10;' => 'A',
	'$x T=10; return $v+$x;' => 'A', 'return leaf<T>($v);' => 'A'] as $body => $expected) {
	$where = str_contains($body, '10') ? ' where T: Integer' : '';
	$code = 'function leaf<T>(T $x):T {return $x;} function probe<T>(T $v):T' . $where . ' {' . $body . '} '
		. 'function call_probe(int $v):int {return probe<int>($v);}';
	if (observe($root, $code) !== $expected) throw new RuntimeException("Unexpected sharing for $body");
}

// Exercise both routes over every admitted arithmetic operator and published Integer vector width.
foreach (['int', 'int32', 'uint16', 'uint32'] as $type) {
	$forms = ['return $a[$i];', 'return $a[$i]+10;', 'return (int)$a[$i];', '$a[$i]=$a[0];', '$a[$i]=(T)$i;',
		'$a[]=$v;', '$a[]=$v+10;', '$a[$i]=$v; return $a[$i];', '$a[$i]=$v; return $a[$i]+10;', '$a[$i]++;', '$a[$i]=(T)4294967296;'];
	foreach (['+', '-', '*', '/', '%'] as $op) {
		foreach (['$a[$i]=$v@10;', '$a[$i]@=10;', '$a[$i]@=$v;', 'return $a[$i]@$v;'] as $form) $forms[] = str_replace('@', $op, $form);
	}
	foreach ($forms as $body) {
		$params = (str_starts_with($body, 'return') ? 'const ' : '') . 'vector<T> &$a';
		$args = '$a';
		if (str_contains($body, '$i')) {
			$params .= ',int $i';
			$args .= ',$i';
		}
		if (str_contains($body, '$v')) {
			$params .= ',T $v';
			$args .= ',$v';
		}
		$return = str_contains($body, 'return');
		$result = $return ? (str_contains($body, '(int)') ? 'int' : 'T') : 'void';
		$code = "function probe<T>($params):$result where T: Integer { $body } function use_probe("
			. str_replace('T', $type, $params) . '):' . str_replace('T', $type, $result)
			. ' {' . ($return ? 'return ' : '') . "probe<$type>($args);}";
		$constant = str_contains($body, '4294967296');
		$error = $constant && $type !== 'int' ? "Conversion is outside $type range" : null;
		foreach ([0, 1] as $sharing) {
			try {
				$route = observe($root, $sharing ? $code : specialize_fixture($code));
				if ($error || $route !== ($sharing ? 'A' : 'E'))
					throw new RuntimeException("Unexpected $route for $type $body");
			} catch (diagnostic|diagnostic_group $e) {
				if (!$error || !str_contains($e->getMessage(), $error)) throw $e;
			}
		}
	}
}
