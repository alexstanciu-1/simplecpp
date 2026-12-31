<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__ . '/provider.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';

// A concrete call signature or layout is permitted. A new concrete method
// implementation is not. Inspect preparation and lowering before native DCE.
$session = (new Module_Loader())->load($argv[1]);
if ($argv[2] === 'provider') {
	// Neither the module name nor compact storage grants private runtime operations.
	try {
		(new Program_Frontend())->prepare($session, new entry_target(63));
		throw new RuntimeException('An ordinary source library received runtime operations');
	}
	catch (scpp\compiler\compiler_diagnostic $error) {
		if (!str_contains($error->getMessage(), 'Unknown function: __runtime_bits')
			|| !str_contains($error->getMessage(), 'Unknown buffer method construct_repeated')) throw $error;
	}
}
if ($argv[2] === 'provider' || str_starts_with($argv[2], 'vector-')) $session = scpp\compiler\collection_fixture($argv[1]);
$program = (new Program_Frontend())->prepare($session, new entry_target(63));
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
if (str_starts_with($argv[2], 'vector-concrete-')) {
	if ($owners || $concrete !== (int)$argv[3]) throw new RuntimeException('Expected concrete control');
} elseif ($concrete || $owners !== (int)$argv[3]) {
	throw new RuntimeException("Unexpected implementations for $argv[2]");
}
