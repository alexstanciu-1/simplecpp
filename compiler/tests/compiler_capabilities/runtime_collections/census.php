<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

// A concrete call signature or layout is permitted. A new concrete method
// implementation is not. Inspect preparation and lowering before native DCE.
$program = (new Program_Frontend())->prepare((new Module_Loader())->load($argv[1]), new entry_target(63));
$owners = $concrete = $methods = 0;
foreach ((new Lowering_Publication($program))->finish() as $unit) $owners += count($unit->algorithms);
foreach ($program->files as $file) {
	foreach ($file->generic_methods() as $method) {
		++$methods;
		if (!$method->shared_body) ++$concrete;
	}
	foreach ($file->functions() as $fn) {
		if (!$fn->is_generic_template()) continue;
		foreach ($file->generic_implementations($fn) as $implementation) {
			if (!$implementation->shared_body) ++$concrete;
		}
	}
}
echo "$argv[2] methods=$methods local-algorithms=$owners concrete=$concrete\n";
if (getenv('SCPP_SHARED_GENERICS') === '0') {
	if ($owners || $concrete !== (int)$argv[3]) throw new RuntimeException('Expected concrete control');
} elseif ($concrete || $owners !== (int)$argv[3]) {
	throw new RuntimeException("Unexpected implementations for $argv[2]");
}
