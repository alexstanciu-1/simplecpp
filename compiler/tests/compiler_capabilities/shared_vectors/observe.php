<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend, Lowering_Publication, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../specialize.php';
require_once __DIR__ . '/../../../boot.php';
foreach (['lowering/scalars', 'emit_cpp/unit', 'emit_llvm/unit'] as $file) require_once __DIR__ . "/../../../05_backend/$file.php";

$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","sources":["main.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');

/** Prepare once and require both emitters to complete for each lowered unit. */
function observe(string $root, string $code, bool $native_header_only = false): string
{
	file_put_contents("$root/main.phs", 'struct S {public int $n;} class C {public int $n;} ' . $code . ' return 0;');
	$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
	try {
		$units = (new Lowering_Publication($program))->finish();
	} catch (diagnostic|diagnostic_group $e) {
		if (str_contains($e->getMessage(), 'Unavailable collection parameter storage')) return 'S';
		if (str_contains($e->getMessage(), 'Unsupported scalar lowering')) return 'L';
		throw $e;
	}
	foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
		$emitter = new $backend(true);
		foreach ($units as $unit) $emitter->unit($unit);
		$output = $emitter->finish();
		if ($native_header_only && $backend === Scalar_Cpp::class && str_contains($output, 'SCPP_IR_SEQUENCE_HPP'))
			throw new RuntimeException("Native vector observation pulled in application sequences");
	}
	return $unit->algorithms ? 'A' : 'E';
}

/** A rejected shared call is distinct from an emitted explicit specialization. */
function reject_shared(string $root, string $code, string $reason): void
{
	try {
		observe($root, $code);
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), "($reason at ")) throw $error;
		return;
	}
	throw new RuntimeException("Expected $reason");
}
