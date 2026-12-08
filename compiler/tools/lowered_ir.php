<?php

declare(strict_types=1);

use scpp\compiler\{Cpp_Artifact_Names, Cpp_Emitter, Cpp_Program, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm, Scalar_Lowering, Source_Frontend, entry_target, flavor, source_file};

require_once __DIR__ . '/../boot.php';

$selected_functions = [];
while (count($argv) > 4 && str_starts_with(end($argv), '--optimize-function=')) {
	$name = substr(array_pop($argv), strlen('--optimize-function='));
	if ($name === '') {
		fwrite(\STDERR, "Expected a function name after --optimize-function=\n");
		exit(2);
	}
	$selected_functions[] = $name;
}
$argc = count($argv);
if (!in_array($argc, [4, 5], true) || !in_array($argv[1], ['current-cpp', 'cpp', 'llvm', 'dump', 'structured-cpp', 'structured-llvm', 'structured-dump'], true)) {
	fwrite(STDERR, "Usage: php lowered_ir.php current-cpp|[structured-]cpp|[structured-]llvm|[structured-]dump source-file|project-dir|module.json output [selector.phs] [--optimize-function=NAME ...]\n");
	exit(2);
}
[, $mode, $file, $destination] = $argv;
$structured = str_starts_with($mode, 'structured-');
if ($structured) $mode = substr($mode, 11);
try {
	if ($mode !== 'current-cpp') require_once __DIR__ . '/../05_backend/lowering/scalars.php';
	if ($mode === 'cpp') require_once __DIR__ . '/../05_backend/emit_cpp/unit.php';
	if ($mode === 'llvm') require_once __DIR__ . '/../05_backend/emit_llvm/unit.php';

	$manifest = is_file($file) && basename($file) === 'module.json';
	$project = $manifest || is_dir($file);
	if ($argc === 5 && (!$project || !in_array($mode, ['cpp', 'llvm'], true))) throw new RuntimeException('Selector handles require a lowered C++ or LLVM project');
	if ($selected_functions && !$project) throw new RuntimeException('Function selection requires a project');
	$target = new entry_target(31);
	if ($manifest) {
		$prepared = (new Program_Frontend())->prepare((new Module_Loader())->load($file), $target);
	} elseif ($project) {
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
	$plans = $selected_functions ? \scpp\compiler\Destination_Plan::select($prepared, $selected_functions) : [];
	if ($mode === 'current-cpp') {
		$files = $project ? ($bundle = Cpp_Program::emit($prepared, destination_plans: $plans))->files : ['' => (new Cpp_Emitter())->emit($prepared)];
	} else {
		$files = [];
		$runtime_calls = [];
		$publication = new \scpp\compiler\Lowering_Publication($prepared, $plans);
		$publish_ns = hrtime(true) - $start;
		$units = $publication->finish();
		$lower_ns = hrtime(true) - $start;
		if ($argc === 5) {
			require_once __DIR__ . '/../05_backend/lowering/selectors.php';
			require_once __DIR__ . '/../05_backend/native/selector_header.php';
			$selector = new \scpp\compiler\Lowered_Selector($argv[4], $prepared, $units);
			$adapter = $mode === 'cpp' ? new Scalar_Cpp(true) : new Scalar_Llvm(true);
			$adapter->selector($selector);
			$files['selectors/' . $selector->catalog . ($mode === 'cpp' ? '.cpp' : '.ll')] = $adapter->finish();
			$files['selectors/' . $selector->catalog . '.hpp'] = \scpp\compiler\Selector_Handle_Header::emit($selector);
		}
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
			$name = $project ? substr($path, 0, -strlen(pathinfo($path, PATHINFO_EXTENSION)) - 1) . $extension : '';
			$files[$name] = $emitter?->finish() ?? $output;
			if ($emitter instanceof Scalar_Llvm) $runtime_calls += $emitter->runtime_calls;
			unset($emitter);
		}
		if ($runtime_calls) $files[$project ? 'runtime_bindings.cpp' : '.bindings.cpp'] = Scalar_Llvm::runtime_adapters($runtime_calls);
	}
	$total_ns = hrtime(true) - $start;
	$peak = memory_get_peak_usage();

	$publish = hrtime(true);
	$bytes = 0;
	$paths = isset($bundle) ? Cpp_Artifact_Names::paths($bundle, []) : [];
	foreach ($files as $name => $output) {
		if ($paths) {
			$name = $paths[$name];
			$output = Cpp_Artifact_Names::includes($output, $name, $paths);
		}
		$path = $project ? "$destination/$name" : $destination . $name;
		if ($project && !is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
		if (file_put_contents($path, $output) !== strlen($output)) throw new RuntimeException("Cannot write $path");
		$bytes += strlen($output);
	}
	if ($mode === 'llvm' && !$runtime_calls) {
		$companion = $project ? "$destination/runtime_bindings.cpp" : $destination . '.bindings.cpp';
		if (is_file($companion) && str_starts_with(file_get_contents($companion), "// Generated by lowered_ir LLVM runtime bindings.\n")) {
			if (!unlink($companion)) throw new RuntimeException("Cannot retire $companion");
		}
	}
	echo json_encode(['publication_ns' => $publish_ns ?? 0, 'body_ns' => $lower_ns - ($publish_ns ?? 0), 'lower_ns' => $lower_ns, 'emit_ns' => $total_ns - $lower_ns, 'total_ns' => $total_ns,
		'process_peak_bytes' => max($process_peak_before, $peak), 'backend_extra_peak_bytes' => $peak - $baseline,
		'write_ns' => hrtime(true) - $publish, 'output_bytes' => $bytes], JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
