<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../specialize.php';

$specialize = in_array('--specialize', $argv, true);

// Grow the receiver and method domains independently, including coincident binders.
$values = ['int' => '42', 'string' => '"value"', 'float' => '2.5'];
foreach ([[1,1], [1,3], [3,1], [3,3]] as [$left, $right]) {
	$app = "$argv[1]/r$left$right";
	if ($specialize) {
		specialize_module(__DIR__, $app);
	} else {
		mkdir($app, 0777, true);
		foreach (['module.json', 'records.phs', 'ops.phs'] as $name) copy(__DIR__ . "/$name", "$app/$name");
	}
	$source = '';
	foreach (array_slice($values, 0, $left) as $t => $a) {
		$source .= "\$slot$t Slot<$t> = {value: $a};\n";
		foreach (array_slice($values, 0, $right) as $u => $b) {
			$source .= "echo \$slot{$t}->relay<$u>($b);\n";
			$source .= "\$pair$t$u = through<$t,$u>($a,$b); echo \$pair$t{$u}->left, \$pair$t{$u}->right;\n";
		}
	}
	file_put_contents("$app/main.phs", $source);
	$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$app/module.json"), new entry_target(31));
	$owners = $concrete = 0;
	foreach ((new Lowering_Publication($program))->finish() as $unit) $owners += count($unit->algorithms);
	foreach ($program->files as $file) {
		foreach ($file->generic_methods() as $method) if (!$method->shared_body) ++$concrete;
		foreach ($file->functions() as $fn) if ($fn->is_generic_template()) {
			foreach ($file->generic_implementations($fn) as $instance) if (!$instance->shared_body) ++$concrete;
		}
	}
	echo "$left x $right: $owners shared, $concrete concrete\n";
	// Relay and through use both binders. pair_of uses both orders, pass_through the union.
	$expected = $specialize ? [0, 5 * $left * $right - min($left, $right) ** 2 + max($left, $right)] : [5, 0];
	if ([$owners, $concrete] !== $expected) throw new RuntimeException('Implementation count changed');
}
