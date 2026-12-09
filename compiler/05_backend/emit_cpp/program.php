<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../lowering/scalars.php';
require_once __DIR__ . '/../cpp_bundle_assembly.php';
require_once __DIR__ . '/unit.php';
require_once __DIR__ . '/native_models.php';

/** Emit a prepared application through Lowered IR for the C++ bundle writer and native build. */
final class Lowered_Cpp_Program
{
	/** Publish one translation unit per source and a separate process entry.
	 * @param array<string,array<string,Destination_Plan>> $destination_plans
	 * @param list<string> $native_models Public payloads requested by native C++ consumers.
	 * @param array<string,bool>|null $changed Preparation-selected sources; null requests full emission.
	 */
	public static function emit(prepared_program $program, ?cpp_program_output $previous = null, ?array $changed = null, array $native_models = [], array $destination_plans = []): cpp_program_output
	{
		$program->require_prepared();
		$root = $program->session?->cpp_namespace ?? 'App';
		$application_scope = $root === '' || $root === 'App' ? 'scpp_scalar' : $root . '::scpp_scalar';
		$exports = $native_models ? new Cpp_Native_Models($program, $native_models, $application_scope) : null;
		$can_reuse = ($previous?->files['units/native_models.hpp'] ?? null) === $exports?->header && $changed !== null && $previous?->lowering === cpp_bundle_lowering::lowered_ir
			&& $previous->entry_path === $program->entry_path && $previous->cpp_namespace === $root;
		$selected = [];
		$bodies = [];
		$namespaces = [];
		foreach ($program->files as $path => $file) {
			$scope = $file->scope->namespace;
			if ($scope !== null) $namespaces[$path] = $scope;
			$prior = $can_reuse ? ($previous->source_units[$path] ?? null) : null;
			if ($prior !== null && !isset($changed[$path])) $bodies[$path] = $previous->files[$prior];
			else $selected[$path] = true;
		}
		$units = $selected ? (new Lowering_Publication($program, $destination_plans))->finish($selected) : [];
		foreach ($units as $path => $unit) {
			$emitter = new Scalar_Cpp(cross_unit: true, native_models: $exports, application_scope: $application_scope);
			foreach ($unit->symbols as $symbol) {
				if ($symbol instanceof structured_function_symbol) {
					if (!$symbol->abstract) $emitter->function($symbol->body);
				} elseif ($symbol instanceof lowered_generator) $emitter->generator($symbol);
				elseif ($symbol instanceof lowered_destructor) $emitter->destructor($symbol);
				elseif ($symbol instanceof lowered_global) $emitter->storage($symbol);
				elseif (!$symbol instanceof structured_record_symbol && !$symbol instanceof lowered_constant) {
					throw new \LogicException('Unknown lowered C++ unit symbol ' . $symbol::class);
				}
			}
			$bodies[$path] = $emitter->finish(with_main: false);
		}
		$entry = "namespace $application_scope { int entry(); }\n" . Cpp_Bundle_Assembly::main_adapter($application_scope, 'entry');
		$output = Cpp_Bundle_Assembly::assemble($program->entry_path, $bodies, $root, $entry);
		[$native, $links] = Cpp_Bundle_Assembly::native_inputs($program);
		$files = $output->files;
		$source_root = null;
		foreach ($bodies as $body) {
			if (str_contains($body, '#define SCPP_SOURCE_ROOT_FROM_EXE')) {
				$source_root = $program->session?->entry->root;
				break;
			}
		}
		foreach ($bodies as $body) {
			if (!str_contains($body, '#define SCPP_IR_NATIVE_PARALLEL_HPP')) continue;
			$native_directory = __DIR__ . '/../native/';
			$files['units/support/parallel.cpp'] = file_get_contents($native_directory . 'parallel_impl.hpp');
			foreach (['parallel', 'sequence', 'application_hash'] as $header) {
				$files["units/support/$header.hpp"] = file_get_contents($native_directory . "$header.hpp");
			}
			break;
		}
		if ($exports !== null) {
			$files['units/native_models.hpp'] = $exports->header;
			if ($exports->constructors !== '') $files['units/native_model_constructors.cpp'] = $exports->constructors;
		}
		return new cpp_program_output($output->entry_path, $output->source_units, $files, $native, $links,
			array_keys($selected), $root, source_root: $source_root, source_namespaces: $namespaces, lowering: cpp_bundle_lowering::lowered_ir, native_models: $native_models);
	}
}
