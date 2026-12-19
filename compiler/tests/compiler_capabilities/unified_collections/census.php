<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Generic_Policy, Lowering_Publication, Module_Loader, Program_Frontend, scalar_function};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

// Invoke in a fresh process for each policy. Report concrete methods separately.
foreach (['authored_generic_records', 'authored_generics', 'shared_generics', 'unified_generics',
	'composed_generics', 'shared_vectors', 'generic_collections', 'unified_collections'] as $name) {
	$app = "$argv[1]/$name";
	mkdir($app);
	$authored = str_starts_with($name, 'authored_');
	$dir = $authored ? __DIR__ . "/../../fixtures/lowered_ir/$name" : dirname(__DIR__) . "/$name";
	foreach (glob("$dir/*.phs") as $source) copy($source, "$app/" . basename($source));
	if ($authored) file_put_contents("$app/module.json", '{"entry":"main.phs"}');
	else copy("$dir/module.json", "$app/module.json");
	$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$app/module.json"), new entry_target(31));
	$ordinary = $other = $concrete = $methods = [];
	foreach ((new Lowering_Publication($program))->finish() as $unit) {
		foreach ($unit->algorithms as $key => $plan) {
			if ($unit->operations[$key] instanceof scalar_function) $ordinary[] = $key;
			else $other[] = $key;
		}
	}
	foreach ($program->files as $file) {
		foreach ($file->generic_methods() as $method) {
			if (!$method->shared_body) $methods[] = str_starts_with($method->short_name, ':generic_method:')
				? explode(':', $method->short_name)[2] : $method->short_name;
		}
		foreach ($file->functions() as $fn) {
			if (!$fn->is_generic_template()) continue;
			$count = 0;
			foreach ($file->generic_implementations($fn) as $implementation) {
				if (!$implementation->shared_body) ++$count;
			}
			if ($count) $concrete[$fn->name()] = $count;
		}
	}
	if ($other || count($ordinary) !== count(array_unique($ordinary))) throw new RuntimeException("Unexpected body in $name");
	if (Generic_Policy::route() && ($argv[2] ?? '') === '--verify') {
		$expected = match ($name) {
			'authored_generic_records' => [7, ['swap_binding'=>1, 'key_matches'=>1, 'apply_value'=>1, 'apply_vector'=>1,
				'map_values'=>1, 'locate_element'=>2, 'forward_payload'=>1, 'binding_for'=>2], []],
			'authored_generics' => [3, [], []],
			'shared_generics' => [8, [], []],
			'unified_generics' => [16, [], ['duplicate']],
			'composed_generics' => [10, [], []],
			'shared_vectors' => [7, [], []],
			'generic_collections' => [12, [], ['find']],
			'unified_collections' => [31, [], []],
		};
		if ([count($ordinary), $concrete, $methods] != $expected) throw new RuntimeException("Review implementation counts for $name");
	}
	echo json_encode(compact('name', 'ordinary', 'other', 'concrete', 'methods'), JSON_THROW_ON_ERROR), "\n";
}
