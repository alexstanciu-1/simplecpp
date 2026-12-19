<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

putenv('SCPP_SHARED_GENERICS=unified');
$load = static fn(string $file) => (new Program_Frontend())->prepare((new Module_Loader())->load($file), new entry_target(31));
$program = $load($argv[1] . '/input/module.json');
$ordinary = $primitive = 0;
foreach ($program->files as $file) foreach ($file->functions() as $fn) {
	if (!$fn->is_generic_template()) continue;
	if (!$fn->shared_plan || $file->generic_implementations($fn)) throw new RuntimeException("Unexpected specialization of " . $fn->name());
	if ($fn->shared_plan->ordinary) ++$ordinary;
	else ++$primitive;
}
if ($ordinary !== 18 || $primitive !== 1) throw new RuntimeException('Unexpected collection implementation counts');
$root = $argv[1] . '/worker';
mkdir($root);
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
// A worker must reject a reference further down an otherwise by-value chain.
file_put_contents("$root/main.phs", <<<'PHS'
function borrowed<T>(const T &$x):T {return $x;}
function relay<T>(T $x):T {return borrowed<T>($x);}
$n vector<int> = [3];
$jobs vector<int> = parallel {
    job (read: $seg = segment($n,0,1)) {return relay<int>($seg[0]);}
};
return 0;
PHS);
foreach ([0, 'unified'] as $mode) {
	putenv("SCPP_SHARED_GENERICS=$mode");
	try {
		(new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
		throw new RuntimeException('Worker accepted a forwarded borrow');
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), 'worker helper requires scalar or segment parameters')) throw $error;
	}
}

// A cycle through the value argument must close once, without executing the recursion.
file_put_contents("$root/main.phs", <<<'PHS'
function cycle<T>(const T &$x):T {return recur<T>($x);}
function recur<U>(U $x):U {return cycle<U>($x);}
function first<T>(const vector<T> &$a):T {return recur<T>($a[0]);}
function check(const vector<int> &$a):int {return first<int>($a);}
return 0;
PHS);
$units = (new Lowering_Publication($load("$root/module.json")))->finish();
foreach ($units as $unit) {
	if (count($unit->algorithms) !== 3) throw new RuntimeException('Unexpected recursive implementation count');
}
