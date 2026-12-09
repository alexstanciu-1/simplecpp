<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Owns project loading, change checks, compilation and publication; never writes host output. */
final class Project_Compiler
{
	/** PROPERTIES */
	private readonly ?string $runtime;

	/** CONSTRUCTOR */
	/** @param string[] $native_models */
	public function __construct(?string $runtime = null, private readonly cpp_bundle_lowering $lowering = cpp_bundle_lowering::DEFAULT,
		private readonly array $native_models = [])
	{
		$this->runtime = $runtime;
		if ($native_models && $lowering !== cpp_bundle_lowering::lowered_ir) throw new \InvalidArgumentException('Native model exports require IR C++ lowering');
	}

	/** METHODS */
	/**
	 * The cache and both project drivers use the same emitter identity.
	 * @param array<string,bool>|null $changed
	 * @param array<string,array<string,Destination_Plan>> $destination_plans
	 * @param array<string,array> $prior_partitions
	 */
	public function emit(prepared_program $program, ?cpp_program_output $previous = null, ?array $changed = null,
		array $destination_plans = [], array $prior_partitions = []): cpp_program_output
	{
		if ($this->lowering === cpp_bundle_lowering::lowered_ir) {
			require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
			return Lowered_Cpp_Program::emit($program, $previous, $changed, $this->native_models, $destination_plans, $prior_partitions);
		}
		return Cpp_Program::emit($program, $previous, $changed, $destination_plans, $prior_partitions);
	}

	/** Incremental analyzer entry point; never invokes preparation, lowering or native emission.
	 * @param array<string,array> $provider_sites */
	public function frontend(string $path, ?compilation_session $previous = null, ?string $output_directory = null,
		array $provider_sites /** array<string,array> */ = []): compilation_session
	{
		$candidate = (new Module_Loader($this->runtime))->load($path, $output_directory);
		$candidate->entry->expressions?->restore_sites($provider_sites);
		$selection_changed = $previous !== null && (!$candidate->type_availability->same_as($previous->type_availability)
			|| $candidate->generated_target !== $previous->generated_target);
		// Providers may depend on any prepared model in their module.
		$selection_changed = $selection_changed || ($previous !== null && $candidate->entry->expressions?->fingerprint !== $previous->entry->expressions?->fingerprint);
		// After failed discovery, retained tokens may still refer to the failed process.
		if ($previous?->entry->expressions !== null && $previous->companions === []) {
			foreach ($previous->entry->sources as $unit) {
				if ($unit->ast !== null && array_any($unit->ast->tokens->expression_blocks,static fn($s): bool => $s instanceof pipe_syntax)) {
					$selection_changed = true;
					break;
				}
			}
		}
		$result = (new Incremental_Frontend())->collect($candidate, $selection_changed ? null : $previous);
		if ($selection_changed) $previous->is_current = false;
		return $result;
	}

	/**
	 * Compile the selected application; dependencies contribute metadata and prebuilt link inputs
	 * only.
	 *
	 * Return: compilation report.
	 *
	 * @param string[] $optimize_functions
	 * @return mixed[]
	 */
	public function run(string $path, string $facts, string $directory, bool $force = false, array $optimize_functions = []): array /** array<string,mixed> */
	{
		$session = (new Module_Loader($this->runtime))->load($path, $directory);
		return $this->run_loaded($session, $facts, $directory, $force, $optimize_functions);
	}

	/**
	 * Compile the session whose dependency graph was loaded by the caller.
	 * @param string[] $optimize_functions
	 * @return mixed[]
	 */
	public function run_loaded(compilation_session $session, string $facts, string $directory, bool $force, array $optimize_functions /** list<string> */): array /** array<string,mixed> */
	{
		$stamps = Project_Changes::capture($session, $facts, $directory, $optimize_functions);
		[$previous, $cached, $state, $settled] = Cpp_Bundle::with_reader($directory,
			function (bool $present) use ($directory, $force, $stamps): array {
				$snapshot = $present ? Cpp_Bundle::snapshot($directory) : new cpp_bundle_snapshot([], null);
				$baseline = Cpp_Bundle::baseline($snapshot->manifest);
				$state = $stamps;
				$settled = [];
				Project_Changes::confirm($state, $baseline, $settled);
				$cached = $force || $baseline === null ? null : Cpp_Bundle::reuse($directory, $state, $snapshot->manifest, $this->lowering, $this->native_models);
				return [$snapshot, $cached, $state, $settled];
			});
		$removed = Project_Changes::mark($session, $state, Cpp_Bundle::baseline($previous->manifest));
		$changes = [];
		foreach (array_merge(array_values($session->units()), $removed) as $unit) {
			if ($unit->status !== change_status::none) {
				$changes[$unit->module->root . '/' . $unit->path] = $unit->status->name;
			}
		}
		if ($cached !== null) {
			if ($settled !== []) {
				foreach ($settled as $name => $paths) {
					foreach ($paths as $path) unset($state['modules'][$name]['sources'][$path]['sha256']);
				}
				Cpp_Bundle::confirm_inputs($directory, $previous, $state);
			}
			return ['manifest' => $directory . '/manifest.json',
				'sources' => count($cached['sources']), 'translation_units' => count($cached['translation_units']),
				'rebuilt' => false];
		}
		if (!$force) $session->entry->expressions?->restore_sites($previous->manifest['build']['provider_sites'] ?? []);
		return $this->compile($session, $facts, $directory, $stamps, $changes, $previous, $optimize_functions);
	}

	/**
	 * Both input adapters publish through the same preparation and bundle path.
	 *
	 * $state: captured input state.
	 * $changes: source path -> change status.
	 * $previous: pinned previous bundle snapshot or validated inventory.
	 * Return: compilation report; counts and source changes.
	 *
	 * @param mixed[]|null $state
	 * @param string[] $changes
	 * @param string[] $optimize_functions
	 * @param mixed[]|cpp_bundle_snapshot|null $previous
	 * @return mixed[]
	 */
	public function compile(compilation_session $session, string $facts, string $directory, ?array $state /** array<string,mixed> */ = null,
		array $changes /** array<string,string> */ = [],
		array|cpp_bundle_snapshot|null $previous /** array<string,mixed> */ = null, array $optimize_functions = []): array /** array<string,mixed> */
	{
		$target = Native_Target::load($facts);
		$read_started = time();
		$program = (new Program_Frontend())->prepare($session, $target);
		$output = $this->emit($program, destination_plans: Destination_Plan::select($program, $optimize_functions),
			prior_partitions: Cpp_Bundle::partition_history($previous instanceof cpp_bundle_snapshot ? $previous->manifest : ($previous ?? []), $this->lowering));
		$inputs = [$facts];
		foreach ($session->modules as $module) {
			if ($module->manifest !== null) {
				$inputs[] = $module->manifest;
			}
		}
		foreach ($program->files as $file) {
			$inputs[] = $file->tokens->source->path;
		}
		if (($state !== null) && (Project_Changes::capture($session, $facts, $directory, $optimize_functions) !== $state)) {
			throw new \RuntimeException('Project inputs changed during compilation; retry the build');
		}
		if ($state !== null) {
			foreach ($session->entry->sources as $unit) {
				$source = &$state['modules'][$session->entry->name]['sources'][$unit->path];
				if (!Project_Changes::needs_confirmation($source['mtime'], $read_started)) continue;
				$snapshot = $program->files[$session->source_key($unit)]->tokens->source;
				$digest = hash('sha256', $snapshot->content);
				$verified = time();
				if (Project_Changes::digest($session->entry->root . '/' . $unit->path) !== $digest) {
					throw new \RuntimeException('Project inputs changed during compilation; retry the build');
				}
				if (Project_Changes::needs_confirmation($source['mtime'], $verified)) $source['sha256'] = $digest;
			}
			unset($source);
		}
		Cpp_Bundle::write($directory, $output, $inputs, $state, $previous, $session->entry->expressions?->saved_sites() ?? []);
		return ['manifest' => $directory . '/manifest.json',
			'sources' => count($program->files), 'translation_units' => count($output->translation_units()), 'rebuilt' => true,
			'changes' => $changes];
	}
}
