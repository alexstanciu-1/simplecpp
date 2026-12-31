<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../specialize.php';

$load = static fn(string $file) => (new Program_Frontend())->prepare((new Module_Loader())->load($file), new entry_target(31));
$program = $load($argv[1] . '/input/module.json');
$ordinary = 0;
foreach ($program->files as $file) foreach ($file->functions() as $fn) {
	if (!$fn->is_generic_template()) continue;
	if (!$fn->shared_plan || $file->generic_implementations($fn)) throw new RuntimeException("Unexpected specialization of " . $fn->name());
	++$ordinary;
}
if ($ordinary !== 31) throw new RuntimeException('Unexpected collection implementation counts');
$control = $load($argv[1] . '/spec/module.json');
$marked = 0;
foreach ($control->files as $file) foreach ($file->functions() as $fn) {
	if (!$fn->is_generic_template()) continue;
	if (!$fn->physical_specialization || $fn->shared_plan) throw new RuntimeException("Expected specialization of " . $fn->name());
	++$marked;
}
if ($marked !== $ordinary) throw new RuntimeException('Mismatched collection declarations');
$root = $argv[1] . '/worker';
mkdir($root);
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
// A worker must reject a reference further down an otherwise by-value chain.
$worker = <<<'PHS'
function borrowed<T>(const T &$x):T {return $x;}
function relay<T>(T $x):T {return borrowed<T>($x);}
$n vector<int> = [3];
$jobs vector<int> = parallel {
    job (read: $seg = segment($n,0,1)) {return relay<int>($seg[0]);}
};
return 0;
PHS;
foreach ([specialize_fixture($worker), $worker] as $source) {
	file_put_contents("$root/main.phs", $source);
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

// Check sharing at both ends of each edge. A shared leaf alone can hide a specialized wrapper.
foreach (['emit_cpp','emit_llvm'] as $backend) require_once __DIR__ . "/../../../05_backend/$backend/unit.php";
$pairs = $argv[1] . '/pairs';
mkdir($pairs);
copy("$root/module.json", "$pairs/module.json");
foreach (['int','S','C','uint32','vector<int>'] as $type) {
	foreach ([['int','count($a)'], ['T','$a[0]'], ['vector<T>','$a']] as [$result, $expression]) {
		$source = 'struct S {public int $n;} class C {public int $n;} '
			. 'function leaf<T>(const vector<T> &$a):' . $result . ' {return ' . $expression . ';}';
		foreach (['leaf','relay'] as $callee) {
			if ($callee === 'relay') $source .= 'function relay<T>(const vector<T> &$a):' . $result . ' {return leaf<T>($a);}';
			$check = 'function check(const vector<' . $type . '> &$x):' . str_replace('T', $type, $result)
				. ' {return ' . $callee . '<' . $type . '>($x);} return 0;';
			file_put_contents("$pairs/main.phs", $source . $check);
			$prepared = $load("$pairs/module.json");
			$units = (new Lowering_Publication($prepared))->finish();
			foreach ($units as $unit) {
				if (count($unit->algorithms) !== ($callee === 'leaf' ? 1 : 2)) throw new RuntimeException("Lost sharing for $callee $expression $type");
				if ($result === 'int') foreach ($unit->algorithms as $plan) {
					if ($plan->projections()) throw new RuntimeException('Header observation requested an element');
				}
			}
			foreach ([scpp\compiler\Scalar_Cpp::class, scpp\compiler\Scalar_Llvm::class] as $backend) {
				$emitter = new $backend(true);
				foreach ($units as $unit) $emitter->unit($unit);
				$emitter->finish();
			}
		}
	}
}
