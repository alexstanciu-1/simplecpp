<?php

declare(strict_types=1);
namespace scpp\compiler;

// One fresh process per sample. Load the selected checkout, including its generated publication.
[, $root, $backend, $input, $destination] = $argv;
require_once "$root/compiler/boot.php";
require_once "$root/compiler/05_backend/lowering/scalars.php";
require_once "$root/compiler/05_backend/emit_$backend/unit.php";

$input = (new Module_Loader())->load("$input/module.json");
$start = hrtime(true);
$program = (new Program_Frontend())->prepare($input, new entry_target(31));
$prepared = hrtime(true);
$units = (new Lowering_Publication($program))->finish();
$lowered = hrtime(true);
$files = [];
$bodies = 0;
foreach ($units as $source => $unit) {
	$bodies += count($unit->algorithms);
	$emitter = $backend === 'cpp' ? new Scalar_Cpp(true) : new Scalar_Llvm(true);
	$emitter->unit($unit);
	$files[basename($source, '.phs') . ($backend === 'cpp' ? '.cpp' : '.ll')] = $emitter->finish();
	if ($backend === 'llvm' && $emitter->runtime_calls) throw new \RuntimeException('Benchmark requires a binding-free workload');
}
$emitted = hrtime(true);
if (count($files) !== 2 || $bodies !== 3) throw new \RuntimeException('Expected two sources and three shared algorithms');
foreach ($files as $name => $contents) {
	if (file_put_contents("$destination/$name", $contents) !== strlen($contents)) throw new \RuntimeException("Write failed for $name");
}
echo json_encode([
	'prepare_ms'=>($prepared - $start) / 1e6, 'lower_ms'=>($lowered - $prepared) / 1e6,
	'emit_ms'=>($emitted - $lowered) / 1e6, 'peak_bytes'=>memory_get_peak_usage(), 'bodies'=>$bodies,
], JSON_THROW_ON_ERROR);
