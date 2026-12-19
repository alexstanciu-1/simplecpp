<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend, Lowering_Publication, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../../../05_backend/emit_llvm/unit.php';

// G3 compatibility baseline. P is unavailable publication, L unavailable parameter storage, R unsupported weak read.
$rows = [
	'EEEEEE' => ['int', 'uint32', 'string', 'C', 'shared<S>'],
	'EEEEPP' => ['int32', 'S', 'vector<int>'],
	'PPEEPP' => ['byte'],
	'PPPPPP' => ['int8', 'unique<S>'],
	'PPLLEE' => ['uint64'],
	'LLEEPP' => ['bool', '?int', 'vector<C>'],
	'LLPPPP' => ['float'],
	'REEEPP' => ['weak<S>'],
	'EELLPP' => ['vector<vector<int>>'],
	'LLLLPP' => ['vector<S>', 'hash<int,int>', 'hash<S,string>'],
];
$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');

/** Match the exact failed phase or require successful emission by both backends. */
function observe(string $root, string $body): string
{
	file_put_contents("$root/main.phs", 'struct S {public int $n;} class C {public int $n;} ' . $body . ' return 0;');
	try {
		$p = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
	} catch (diagnostic|diagnostic_group $e) {
		if (!str_contains($e->getMessage(), 'Unavailable runtime specialization')) throw $e;
		return 'P';
	}
	try {
		$units = (new Lowering_Publication($p))->finish();
	} catch (diagnostic $e) {
		if (str_contains($e->getMessage(), 'Unavailable collection parameter storage')) return 'L';
		if (str_contains($e->getMessage(), 'Unsupported scalar lowering')) return 'R';
		throw $e;
	}
	foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
		$emitter = new $backend(true);
		foreach ($units as $unit) $emitter->unit($unit);
		$emitter->finish();
	}
	return 'E';
}

$results = '';
foreach ($rows as $expected => $types) {
	foreach ($types as $t) {
		$row = '';
		foreach (["vector<$t>", "hash<$t,int>", "hash<int,$t>"] as $i => $type) {
			$key = $i === 2 ? $t : 'int';
			$value = $i === 2 ? 'int' : $t;
			$index = $i ? '$k' : '';
			$row .= observe($root, "function f(const $type &\$x,$key \$k):$value {return \$x[\$k];}");
			$row .= observe($root, "function f($type &\$x,$key \$k,$value \$v):void {\$x[$index] = \$v;}");
		}
		if ($row !== $expected) throw new RuntimeException("$t expected $expected, got $row");
		$results .= $row;
	}
}
foreach (str_split('EPLR') as $stage) echo $stage, ' ', substr_count($results, $stage), "\n";
