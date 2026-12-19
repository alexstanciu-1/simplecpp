<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, generic_place_op, generic_place_use, lowered_word_read, Module_Loader, Program_Frontend, Lowering_Publication};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

foreach ([0, 1] as $sharing) {
	putenv("SCPP_SHARED_GENERICS=$sharing");
	$program = (new Program_Frontend())->prepare((new Module_Loader())->load($argv[1]), new entry_target(31));
	$units = (new Lowering_Publication($program))->finish();
	$bindings = $bodies = $calls = $algorithms = 0;
	$descriptors = [];
	$direct = $retained = 0;
	foreach ($program->files as $file) foreach ($file->functions() as $fn) {
		foreach ($file->generic_implementations($fn) as $binding) {
			++$bindings;
			if ($binding->optional_body() !== null) ++$bodies;
		}
	}
	foreach ($units as $unit) {
		foreach ($unit->algorithms as $plan) {
			++$algorithms;
			if (($argv[2] ?? '') === 'compose') {
				$required = ['a0', 'r0'];
				$steps = $plan->name === 'rebuild' ? 6 : 2;
				if (array_keys($plan->projections()) !== $required || count($unit->operations[$plan->name]) !== $steps)
					throw new RuntimeException("Unexpected operation stream in $plan->name");
			}
			if (($argv[2] ?? '') === 'locals') {
				$copies = array_filter($unit->operations[$plan->name], static fn($step): bool =>
					$step instanceof generic_place_use && $step->op === generic_place_op::acquire);
				$wanted = match ($plan->name) {
					'pair' => 2, 'replace_twice', 'changed', 'exchange', 'guarded', 'keep' => 1, default => 0,
				};
				if ($plan->name === 'picked' && array_keys($plan->projections()) !== ['q0'])
					throw new RuntimeException('Immediate return retained a snapshot descriptor');
				if ($plan->name === 'reset_one') {
					[, $first, $second] = $unit->operations[$plan->name];
					if (!$first->empty_append || $second->empty_append) throw new RuntimeException('Stale size after append');
				}
				if ($plan->locals !== $wanted || count($copies) !== $wanted) throw new RuntimeException("Unexpected snapshots in $plan->name");
			}
			if ($plan->name === 'inc_at' && array_keys($plan->projections()) !== ['d0', 'q0', 'r0'])
				throw new RuntimeException('Read must supply layout alongside range and replacement');
			$expected = ($argv[2] ?? '') === 'locals' || ($argv[2] ?? '') === 'integer' || in_array($plan->name, ['vat', 'vfirst', 'vpush', 'vset', 'vhead', 'twice', 'append_set', 'rebuild'], true) ? [0] : [];
			if ($plan->needs !== $expected) throw new RuntimeException("Unexpected descriptors in $plan->name");
		}
		$descriptors += $unit->descriptors;
		foreach ($unit->symbols as $symbol) foreach ($symbol->body->shared_calls ?? [] as $call) {
			++$calls;
			if ($call->shared->name !== 'vpush') continue;
			if ($call->descriptors === [null]) ++$retained;
			else ++$direct;
		}
	}
	$seen = [$bindings, $bodies, $algorithms, count($descriptors), $calls];
	echo "sharing $sharing signatures bodies algorithms projections calls " . json_encode($seen) . "\n";
	$expected = match ($argv[2] ?? 'main') {
		'locals' => $sharing ? [0, 0, 12, 20, 40] : [37, 37, 0, 0, 0],
		'integer' => $sharing ? [0, 0, 12, 12, 28] : [24, 24, 0, 0, 0],
		'compose' => $sharing ? [0, 0, 3, 6, 7] : [7, 7, 0, 0, 0],
		'main' => $sharing ? [0, 0, 7, 4, 36] : [28, 28, 0, 0, 0],
		'parameters' => $sharing ? [0, 0, 5, 2, 40] : [39, 39, 0, 0, 0],
		'mutate' => $sharing ? [0, 0, 4, 0, 48] : [46, 46, 0, 0, 0],
		'transfer' => $sharing ? [2, 2, 7, 19, 75] : [48, 48, 0, 0, 0],
	};
	if ($sharing && ($argv[2] ?? '') === 'transfer') {
		if ([$direct, $retained] !== [15, 10]) throw new RuntimeException("Unexpected append projection counts");
		foreach ([1, 4, 8, 24] as $stride) {
			$alignment = $stride === 24 ? 8 : $stride;
			$layout = $descriptors["layout_{$stride}_$alignment"] ?? null;
			if (!$layout || $layout->stride !== $stride || $layout->alignment !== $alignment || $layout->copy_bytes)
				throw new RuntimeException("Unexpected physical slot layout $stride");
			if ($stride >= 8) continue;
			$copy = $descriptors["copy_$stride"] ?? null;
			if (!$copy?->copy_bytes || $copy->stride !== $stride) throw new RuntimeException("Unexpected physical copy $stride");
		}
		foreach (['read_u8' => [8, false], 'read_u32' => [32, false], 'read_i32' => [32, true]] as $name => $layout) {
			$read = $descriptors[$name] ?? null;
			if (!$read instanceof lowered_word_read || [$read->bits, $read->signed] !== $layout)
				throw new RuntimeException("Unexpected word projection for $name");
		}
	}
	if ($seen !== $expected) throw new RuntimeException("Unexpected vector implementation counts");
}
