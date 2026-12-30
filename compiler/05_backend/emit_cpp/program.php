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
	/** Render a standalone source and its process adapter in one translation unit. */
	public static function standalone(prepared_entry $entry): string
	{
		$units = (new Lowering_Publication($entry))->finish();
		$emitter = new Scalar_Cpp(cross_unit: true, entry_digits: $entry->target->digits);
		$emitter->unit($units['']);
		return $emitter->finish_standalone();
	}

	/** Publish a native structural decoder in the same unit as its prepared models.
	 * @param record_type_definition[] $schemas Checked structural schemas including embedded dependencies.
	 * @param Lowered_Selector[] $selectors Native catalogs sharing these concrete model layouts.
	 */
	public static function native_structural_decoder(prepared_entry $entry, array $schemas, array $selectors = [], bool $json = false): string
	{
		$publication = new Lowering_Publication($entry);
		$emitter = new Scalar_Cpp(cross_unit: true, entry_digits: $entry->target->digits);
		$emitter->unit($publication->finish()['']);
		$pending = [];
		foreach ($schemas as $type) {
			$schema = $publication->native_decoder($type);
			$pending[$schema->layout->name] = $schema;
		}
		$published = [];
		while ($pending) {
			$ready = [];
			foreach ($pending as $name => $schema) {
				foreach ($schema->fields as $field) {
					if ($field->reader === null && !isset($published[$field->record_element ?? $field->storage])) continue 2;
				}
				$ready[$name] = $schema;
			}
			if (!$ready) throw new \LogicException('Unresolved embedded structural decoder');
			foreach ($ready as $name => $schema) {
				$emitter->record_decoder($schema);
				if ($json) $emitter->nominal_json_codec($schema);
				$published[$name] = true;
			}
			$pending = array_diff_key($pending, $ready);
		}
		foreach ($selectors as $selector) $emitter->selector($selector);
		return $emitter->finish(with_main: false);
	}

	/** Publish source units, private partitions and a separate process entry.
	 * @param array<string,array<string,Destination_Plan>> $destination_plans
	 * @param list<string> $native_models Public payloads requested by native C++ consumers.
	 * @param array<string,bool>|null $changed Preparation-selected sources; null requests full emission.
	 * @param array<string,array> $prior_partitions Plans recovered from the on-disk bundle.
	 */
	public static function emit(prepared_program $program, ?cpp_program_output $previous = null, ?array $changed = null, array $native_models = [], array $destination_plans = [], array $prior_partitions = []): cpp_program_output
	{
		$program->require_prepared();
		$root = $program->session?->cpp_namespace ?? 'App';
		$application_scope = $root === '' || $root === 'App' ? 'scpp_scalar' : $root . '::scpp_scalar';
		$exports = $native_models ? new Cpp_Native_Models($program, $native_models, $application_scope) : null;
		$can_reuse = ($previous?->files['units/native_models.hpp'] ?? null) === $exports?->header && $changed !== null && $previous !== null
			&& $previous->entry_path === $program->entry_path && $previous->cpp_namespace === $root;
		$selected = [];
		$requirements = [];
		$bodies = [];
		$partitions = [];
		$partition_files = [];
		$namespaces = [];
		foreach ($program->files as $path => $file) {
			$scope = $file->scope->namespace;
			if ($scope !== null) $namespaces[$path] = $scope;
			$prior = $can_reuse ? ($previous->source_units[$path] ?? null) : null;
			if ($prior === null || !isset($previous->requirements[$path]) || isset($changed[$path])) {
				$selected[$path] = true;
				continue;
			}
			$requirements[$path] = $previous->requirements[$path];
			$bodies[$path] = $previous->files[$prior];
			if (isset($previous->partitions[$path])) {
				$partitions[$path] = $previous->partitions[$path];
				foreach ($partitions[$path] instanceof cpp_split_partition ? $partitions[$path]->files : [] as $name) $partition_files[$name] = $previous->files[$name];
			}
		}
		$units = $selected ? (new Lowering_Publication($program, $destination_plans))->finish($selected) : [];
		foreach ($units as $path => $unit) {
			$partitionable = $path !== $program->entry_path && self::partitionable($unit);
			$emitter = new Scalar_Cpp(cross_unit: true, native_models: $exports, application_scope: $application_scope,
				partitionable: $partitionable, entry_digits: $program->entry->target->digits);
			$emitter->unit($unit);
			$requirements[$path] = $unit->requirements;
			if ($path === $program->entry_path) $unit->requirements->need('entry', 'C++ process adapter');
			if (!$partitionable) {
				$bodies[$path] = $emitter->finish(with_main: false);
				continue;
			}
			[$bodies[$path], $recipe] = $emitter->finish_partitionable();
			$prior = $previous?->partitions[$path] ?? $prior_partitions[$path] ?? null;
			$plan = Cpp_Partitions::plan((string) $path, $application_scope, $bodies[$path], $recipe, $prior, $partition_files);
			if ($plan !== null) $partitions[$path] = $plan;
		}
		foreach ($requirements as $path => $uses) $uses->validate($program->session?->services, (string)$path);
		$entry = "namespace $application_scope { int entry(); }\n" . Cpp_Bundle_Assembly::main_adapter($application_scope, 'entry');
		$output = Cpp_Bundle_Assembly::assemble($program->entry_path, $bodies, $root, $entry);
		[$native, $links] = Cpp_Bundle_Assembly::native_inputs($program);
		$files = $output->files + $partition_files;
		$source_root = array_any($requirements, static fn(Runtime_Requirements $uses): bool => isset($uses->all()['source-path']))
			? $program->session?->entry->root : null;
		if (!$program->session?->type_availability->segment_storage
			&& array_any($requirements, static fn(Runtime_Requirements $uses): bool => isset($uses->all()['parallel']))) {
			$native_directory = __DIR__ . '/../native/';
			$files['units/support/parallel.cpp'] = file_get_contents($native_directory . 'parallel_impl.hpp');
			foreach (['parallel', 'parallel_jobs', 'sequence', 'application_hash_core', 'application_hash'] as $header) {
				$files["units/support/$header.hpp"] = file_get_contents($native_directory . "$header.hpp");
			}
		}
		if ($exports !== null) {
			$files['units/native_models.hpp'] = $exports->header;
			if ($exports->constructors !== '') $files['units/native_model_constructors.cpp'] = $exports->constructors;
		}
		return new cpp_program_output($output->entry_path, $output->source_units, $files, $native, $links,
			array_keys($selected), $root, source_root: $source_root, partitions: $partitions, source_namespaces: $namespaces, native_models: $native_models, requirements: $requirements);
	}

	/** Partition synchronous definitions with no source-owned storage or cursor machinery. */
	private static function partitionable(structured_unit $unit): bool
	{
		if ($unit->algorithms || $unit->shared_imports) return false;
		$count = 0;
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof lowered_global || $symbol instanceof lowered_generator) return false;
			if (!$symbol instanceof structured_function_symbol || $symbol->abstract) continue;
			if ($symbol->body->signature->async || $symbol->body->closures) return false;
			if (array_any($symbol->body->instructions, static fn($step): bool => $step instanceof lowered_json_record_decode)) return false;
			++$count;
		}
		return $count >= 4;
	}
}
