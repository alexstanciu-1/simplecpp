<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Module_Loader, Program_Frontend, Lowering_Publication};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

foreach ([0, 1] as $sharing) {
	putenv("SCPP_SHARED_GENERICS=$sharing");
	$program = (new Program_Frontend())->prepare((new Module_Loader())->load($argv[1]), new entry_target(31));
	$units = (new Lowering_Publication($program))->finish();
	$bindings = $bodies = $calls = $algorithms = 0;
	$descriptors = [];
	foreach ($program->files as $file) foreach ($file->functions() as $fn) {
		foreach ($file->generic_implementations($fn) as $binding) {
			++$bindings;
			if ($binding->optional_body() !== null) ++$bodies;
		}
	}
	foreach ($units as $unit) {
		foreach ($unit->algorithms as $plan) {
			++$algorithms;
			$expected = in_array($plan->name, ['vat', 'vfirst', 'vpush'], true) ? [0] : [];
			if ($plan->needs !== $expected) throw new RuntimeException("Unexpected descriptors in $plan->name");
		}
		$descriptors += $unit->descriptors;
		foreach ($unit->symbols as $symbol) $calls += count($symbol->body->shared_calls ?? []);
	}
	$seen = [$bindings, $bodies, $algorithms, count($descriptors), $calls];
	echo "sharing $sharing signatures bodies algorithms projections calls " . json_encode($seen) . "\n";
	if ($seen !== ($sharing ? [0, 0, 7, 4, 31] : [23, 23, 0, 0, 0])) throw new RuntimeException("Unexpected vector implementation counts");
}
