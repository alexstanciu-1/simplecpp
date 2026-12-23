<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, lowered_cleanup_edge, collection_leaf, lowered_element_layout, lowered_element, element_action, scalar_function, Module_Loader, Program_Frontend, Lowering_Publication};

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
			$body = $unit->operations[$plan->name];
			if (!$body instanceof scalar_function) throw new RuntimeException("Expected ordinary lowering in $plan->name");
			if (($argv[2] ?? '') === 'compose') {
				$operations = [];
				foreach ($body->instructions as $step) {
					if ($step instanceof lowered_cleanup_edge) $step = $step->step;
					if ($step instanceof collection_leaf) $operations[] = $step->op;
				}
				$expected = match ($plan->name) {
					'rebuild' => ['clear', 'reserve', 'resize', 'slot', 'append', 'append'],
					'append_set' => ['append', 'slot'],
					'twice' => ['slot', 'slot'],
				};
				if ($operations !== $expected) throw new RuntimeException("Unexpected order in $plan->name");
			}
			if (($argv[2] ?? '') === 'locals') {
				$copies = array_filter($body->instructions, static fn($step): bool =>
					$step instanceof lowered_element && $step->action === element_action::copy);
				$expected = in_array($plan->name, ['computed', 'reset_one'], true) ? 0 : 1;
				if (count($copies) !== $expected) throw new RuntimeException("Unexpected outer copies in $plan->name");
			}
		}
		$descriptors += $unit->descriptors;
		foreach ($unit->symbols as $symbol) foreach ($symbol->body->shared_calls ?? [] as $call) {
			++$calls;

		}
	}
	$seen = [$bindings, $bodies, $algorithms, count($descriptors), $calls];
	echo "sharing $sharing signatures bodies algorithms projections calls " . json_encode($seen) . "\n";
	$expected = match ($argv[2] ?? 'main') {
		'locals' => $sharing ? [0, 0, 12, 16, 40] : [37, 37, 0, 0, 0],
		'integer' => $sharing ? [0, 0, 12, 7, 28] : [24, 24, 0, 0, 0],
		'compose' => $sharing ? [0, 0, 3, 6, 7] : [7, 7, 0, 0, 0],
		'main' => $sharing ? [0, 0, 7, 8, 36] : [28, 28, 0, 0, 0],
		'parameters' => $sharing ? [0, 0, 5, 2, 40] : [39, 39, 0, 0, 0],
		'mutate' => $sharing ? [0, 0, 4, 21, 48] : [46, 46, 0, 0, 0],
		'transfer' => $sharing ? [1, 1, 7, 22, 76] : [48, 48, 0, 0, 0],
	};
	if ($sharing && ($argv[2] ?? '') === 'transfer') {
		foreach (['u8' => 1, 'i32' => 4, 'u32' => 4, 'i64' => 8, 'string' => 24] as $kind => $stride) {
			$layout = $descriptors["element_$kind"] ?? null;
			if (!$layout instanceof lowered_element_layout || $layout->stride !== $stride || $layout->alignment !== min(8, $stride))
				throw new RuntimeException("Unexpected physical slot layout $kind");
		}
	}
	if ($seen !== $expected) throw new RuntimeException("Unexpected vector implementation counts");
}
