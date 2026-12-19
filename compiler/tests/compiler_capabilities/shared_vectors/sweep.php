<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend, Lowering_Publication, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../../../boot.php';
foreach (['lowering/scalars', 'emit_cpp/unit', 'emit_llvm/unit'] as $file) require_once __DIR__ . "/../../../05_backend/$file.php";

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
	'int' => 'AAAAAAEEEEEEAEEA',
	'string' => 'AAAAAAEEEEEEAELA',
	'S' => 'AAEEAEELEEEEAEEE',
	'C' => 'AAEEAEEELEEEAEEE',
	'vector<int>' => 'AAAAAAEELLLEAELA',
	'vector<string>' => 'AAAAAAEELLLEAELE',
	'uint32' => 'AAEEAEELLLLEALLE',
];
$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');

/** Prepare once and require both emitters to complete for each lowered unit. */
function observe(string $root, string $code): string
{
	file_put_contents("$root/main.phs", 'struct S {public int $n;} class C {public int $n;} ' . $code . ' return 0;');
	$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
	try {
		$units = (new Lowering_Publication($program))->finish();
	} catch (diagnostic|diagnostic_group $e) {
		if (str_contains($e->getMessage(), 'Unavailable collection parameter storage')) return 'S';
		if (str_contains($e->getMessage(), 'Unsupported scalar lowering')) return 'L';
		throw $e;
	}
	foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
		$emitter = new $backend(true);
		foreach ($units as $unit) $emitter->unit($unit);
		$emitter->finish();
	}
	return $unit->algorithms ? 'A' : 'E';
}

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
	foreach (['concrete', 'spec', 'share'] as $mode) {
		putenv('SCPP_SHARED_GENERICS=' . (int)($mode === 'share'));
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
		$expected = $mode === 'share' ? ($shared[$t] ?? $row) : str_replace('A', 'E', $row);
		if ($seen !== $expected) throw new RuntimeException("Expected $expected");
	}
}
