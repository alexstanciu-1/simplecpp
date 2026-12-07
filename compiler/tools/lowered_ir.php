<?php

declare(strict_types=1);

use scpp\compiler\{Cpp_Emitter, Cpp_Program, Program_Frontend, Scalar_Cpp, Scalar_Llvm, Scalar_Lowering, Source_Frontend, entry_target, flavor, source_file};

require_once __DIR__ . '/../boot.php';

if ($argc !== 4 || !in_array($argv[1], ['current-cpp', 'cpp', 'llvm', 'dump', 'structured-cpp', 'structured-llvm', 'structured-dump'], true)) {
	fwrite(STDERR, "Usage: php lowered_ir.php current-cpp|[structured-]cpp|[structured-]llvm|[structured-]dump source-file|project-dir output\n");
	exit(2);
}
[, $mode, $file, $destination] = $argv;
$structured = str_starts_with($mode, 'structured-');
if ($structured) $mode = substr($mode, 11);
try {
	if ($mode !== 'current-cpp') require_once __DIR__ . '/../05_backend/lowering/scalars.php';
	if ($mode === 'cpp') require_once __DIR__ . '/../05_backend/emit_cpp/unit.php';
	if ($mode === 'llvm') require_once __DIR__ . '/../05_backend/emit_llvm/unit.php';

	$project = is_dir($file);
	$target = new entry_target(31);
	if ($project) {
		$sources = [];
		foreach (glob("$file/*.phs") as $path) {
			$name = basename($path);
			$sources[$name] = new source_file($name, file_get_contents($path), flavor::php);
		}
		$prepared = (new Program_Frontend())->prepare_sources('main.phs', $sources, $target);
	} else {
		$extension = pathinfo($file, PATHINFO_EXTENSION);
		$syntax = flavor::tryFrom($extension) ?? flavor::php;
		$prepared = (new Source_Frontend())->prepare(new source_file($file, file_get_contents($file), $syntax), $target);
	}
	$process_peak_before = memory_get_peak_usage();
	memory_reset_peak_usage();
	$baseline = memory_get_usage();
	$start = hrtime(true);
	$lower_ns = 0;
	if ($mode === 'current-cpp') {
		$files = $project ? Cpp_Program::emit($prepared)->files : ['' => (new Cpp_Emitter())->emit($prepared)];
	} else {
		$files = [];
		$publication = new \scpp\compiler\Lowering_Publication($prepared);
		$publish_ns = hrtime(true) - $start;
		$units = $publication->finish();
		$lower_ns = hrtime(true) - $start;
		unset($publication, $prepared);
		foreach ($units as $path => $unit) {
			$functions = $unit->symbols;
			$emitter = match ($mode) {
				'cpp' => new Scalar_Cpp($project),
				'llvm' => new Scalar_Llvm($project),
				default => null,
			};
			$output = '';
			foreach ($functions as $identity => $function) {
				if ($emitter === null) $output .= "symbol $identity\n";
				if ($function instanceof \scpp\compiler\structured_function_symbol) {
					if ($function->abstract) {
						if ($emitter === null) $output .= "abstract method {$function->contract->name}\n";
						continue;
					}
					$function = $function->body;
				}
				if ($emitter === null) $output .= $function->dump();
				elseif ($function instanceof \scpp\compiler\lowered_generator) $emitter->generator($function);
				elseif ($function instanceof \scpp\compiler\lowered_destructor) $emitter->destructor($function);
				elseif ($function instanceof \scpp\compiler\structured_record_symbol || $function instanceof \scpp\compiler\lowered_constant) continue;
				elseif ($function instanceof \scpp\compiler\lowered_global) $emitter->storage($function);
				else $emitter->function($function);
				unset($function);
			}
			$extension = match ($mode) {
				'cpp' => '.cpp',
				'llvm' => '.ll',
				default => '.ir',
			};
			$name = $project ? pathinfo($path, PATHINFO_FILENAME) . $extension : '';
			$files[$name] = $emitter?->finish() ?? $output;
			unset($emitter);
		}
	}
	$total_ns = hrtime(true) - $start;
	$peak = memory_get_peak_usage();

	$publish = hrtime(true);
	$bytes = 0;
	foreach ($files as $name => $output) {
		$path = $project ? "$destination/$name" : $destination;
		if ($project && !is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
		if (file_put_contents($path, $output) !== strlen($output)) throw new RuntimeException("Cannot write $path");
		$bytes += strlen($output);
	}
	echo json_encode(['publication_ns' => $publish_ns ?? 0, 'body_ns' => $lower_ns - ($publish_ns ?? 0), 'lower_ns' => $lower_ns, 'emit_ns' => $total_ns - $lower_ns, 'total_ns' => $total_ns,
		'process_peak_bytes' => max($process_peak_before, $peak), 'backend_extra_peak_bytes' => $peak - $baseline,
		'write_ns' => hrtime(true) - $publish, 'output_bytes' => $bytes], JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
