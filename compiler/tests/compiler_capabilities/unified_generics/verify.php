<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Lowered_Declarations, Lowering_Publication, Module_Loader,
	Program_Frontend, Scalar_Function_Lowering, scalar_function};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

putenv('SCPP_SHARED_GENERICS=unified');
$load = static fn(string $file) => (new Program_Frontend())->prepare((new Module_Loader())->load($file), new entry_target(31));
$program = $load($argv[1] . '/input/module.json');
$unrequested = false;
foreach ($program->files as $file) foreach ($file->functions() as $fn) {
	if (!$fn->is_generic_template()) continue;
	if ($file->generic_implementations($fn)) throw new RuntimeException("Unexpected specialization of {$fn->name()}");
	if ($fn->name() !== 'unused') continue;
	if ($fn->shared_plan || !$fn->generic_summary?->ordinary) throw new RuntimeException('Unexpected unused publication');
	$lowered = (new Scalar_Function_Lowering([], new Lowered_Declarations()))->element_body($fn);
	$unrequested = (bool)$lowered->instructions;
}
$actual = [];
foreach ((new Lowering_Publication($program))->finish() as $unit) {
	foreach ($unit->algorithms as $name => $plan) {
		if (!$plan->ordinary || !$unit->operations[$name] instanceof scalar_function || count($plan->projections()) !== 1)
			throw new RuntimeException("Unexpected body for $name");
		$actual[] = $name;
	}
}
sort($actual);
if (!$unrequested || $actual !== ['add_ten', 'borrowed', 'change_to', 'choose_second', 'copy_only', 'diamond', 'identity', 'pass_integer', 'relay', 'reversed', 'rotate', 'select_value', 'snapshot', 'step_left', 'step_right', 'twice'])
	throw new RuntimeException('Incomplete coverage ' . implode(',', $actual));

$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
$scalar = 'function scalar(int $x):int {return probe<int>($x);}';
$rows = 'function rows(vector<int> $x):vector<int> {return probe<vector<int>>($x);}';
foreach ([$scalar . $rows, $rows . $scalar] as $calls) {
	file_put_contents("$root/main.phs", 'function probe<T>(T $x):T {return $x;}' . $calls . ' return 0;');
	$mixed = $load("$root/module.json");
	foreach ($mixed->files as $file) foreach ($file->functions() as $fn) {
		if ($fn->name() === 'probe' && (!$fn->shared_plan?->ordinary || $file->generic_implementations($fn)))
			throw new RuntimeException('Mixed callers must retain one shared declaration');
	}
}
// Only the root is called directly. The shared leaf is reached through two independent paths.
putenv('SCPP_GENERIC_VISIBILITY=visible');
file_put_contents("$root/module.json", '{"entry":"main.phs","sources":["main.phs","steps.phs"]}');
file_put_contents("$root/steps.phs", 'function leaf<T>(T $x):T {return $x;}
	function first_step<T>(T $x):T {return leaf<T>($x);}
	function second_step<T>(T $x):T {return leaf<T>($x);}
	function top_step<T>(T $x):T {return first_step<T>(second_step<T>($x));}');
file_put_contents("$root/main.phs", 'return top_step<int>(2);');
$visible = [];
foreach ((new Lowering_Publication($load("$root/module.json")))->finish() as $unit)
	$visible += $unit->visibility?->plans ?? [];
if (array_keys($visible) !== ['first_step', 'leaf', 'second_step', 'top_step'])
	throw new RuntimeException('Unexpected visible diamond ' . implode(',', array_keys($visible)));

file_put_contents("$root/main.phs", 'function bad<T>(T $x):T {return $x+10;} return 0;');
try {
	$load("$root/module.json");
	throw new RuntimeException('Accepted undeclared arithmetic');
} catch (diagnostic|diagnostic_group $e) {
	if (!str_contains($e->getMessage(), 'Unsupported binary operands')) throw $e;
}
