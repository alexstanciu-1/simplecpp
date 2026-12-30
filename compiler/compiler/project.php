<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Owns project loading, change checks, compilation and publication; never writes host output. */
final class Project_Compiler
{
	/** PROPERTIES */
	private ?string $runtime;

	/** CONSTRUCTOR */
	/** @param string[] $native_models */
	public function __construct(?string $runtime = null, private readonly array $native_models = [])
	{
		$this->runtime = $runtime;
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
		require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
		return Lowered_Cpp_Program::emit($program, $previous, $changed, $this->native_models, $destination_plans, $prior_partitions);
	}

	/** Incremental analyzer entry point; never invokes preparation, lowering or native emission.
	 * @param array<string,array<string,provider_source_cache>> $provider_sites */
	public function frontend(string $path, ?compilation_session $previous = null, ?string $output_directory = null,
		array $provider_sites /** array<string,array<string,provider_source_cache>> */ = [], ?int $previous_read /** int64 */ = null,
		?compilation_session $candidate = null): compilation_session
	{
		$candidate ??= (new Module_Loader($this->runtime))->load($path, $output_directory);
		$candidate->entry->expressions?->restore_sites($provider_sites);
		$selection_changed = $previous !== null && (!$candidate->type_availability->same_as($previous->type_availability)
			|| $candidate->native_abi?->fingerprint !== $previous->native_abi?->fingerprint
			|| $candidate->independent_llvm !== $previous->independent_llvm
			|| $candidate->sdk_generation !== $previous->sdk_generation
			|| $candidate->value_abi() !== $previous->value_abi()
			|| $candidate->generated_target !== $previous->generated_target);
		// Providers may depend on any prepared model in their module.
		$selection_changed = $selection_changed || ($previous !== null && $candidate->entry->expressions?->fingerprint !== $previous->entry->expressions?->fingerprint);
		// After failed discovery, retained tokens may still refer to the failed process.
		if ($previous?->entry->expressions !== null && $previous->companions === []) {
			foreach ($previous->entry->sources as $unit) {
				if ($unit->ast !== null && Pipe_Provider::has_sites($unit->ast)) {
					$selection_changed = true;
					break;
				}
			}
		}
		$result = (new Incremental_Frontend())->collect($candidate, $selection_changed ? null : $previous, $previous_read);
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
	public function run(string $path, string $facts, string $directory, bool $force = false, array $optimize_functions /** list<string> */ = []): array /** array<string,mixed> */
	{
		return $this->run_report($path, $facts, $directory, $force, $optimize_functions)->fields();
	}

	/** @param string[] $optimize_functions */
	public function run_report(string $path, string $facts, string $directory, bool $force, array $optimize_functions /** list<string> */): project_build_report
	{
		$session = (new Module_Loader($this->runtime))->load($path, $directory);
		return $this->project_report($session, $facts, $directory, $force, $optimize_functions);
	}

	/**
	 * Compile the session whose dependency graph was loaded by the caller.
	 * @param string[] $optimize_functions
	 * @return mixed[]
	 */
	public function run_loaded(compilation_session $session, string $facts, string $directory, bool $force, array $optimize_functions /** list<string> */): array /** array<string,mixed> */
	{
		return $this->project_report($session, $facts, $directory, $force, $optimize_functions)->fields();
	}

	/** @param string[] $optimize_functions */
	public function project_report(compilation_session $session, string $facts, string $directory, bool $force,
		array $optimize_functions /** list<string> */): project_build_report
	{
		if ($session->type_availability->library !== null) throw new \RuntimeException("Use build to publish a library");
		$stamps = Project_Changes::capture($session, $facts, $directory, $optimize_functions);
		$decision = Cpp_Bundle::with_reader($directory,
			function (bool $present) use ($directory, $force, $stamps): project_reuse_decision {
				$snapshot = $present ? Cpp_Bundle::snapshot($directory) : new cpp_bundle_snapshot(new cpp_manifest_contents([]), null);
				$baseline = Cpp_Bundle::baseline($snapshot->manifest);
				$settled = [];
				$state = Project_Changes::confirm($stamps, $baseline, $settled);
				$cached = $force || $baseline === null ? null : Cpp_Bundle::reuse($directory, $state, $snapshot->manifest, $this->native_models);
				return new project_reuse_decision($snapshot, $baseline, $cached, $state, $settled);
			});
		$previous = $decision->previous;
		$cached = $decision->cached;
		$removed = Project_Changes::mark($session, $decision->state, $decision->baseline);
		$changes = [];
		foreach (array_merge(array_values($session->units()), $removed) as $unit) {
			if ($unit->status !== change_status::none) {
				$changes[$unit->disk_path] = $unit->status->name;
			}
		}
		if ($cached !== null) {
			if ($decision->settled !== []) {
				$retired = [];
				foreach ($decision->settled as $name => $paths) {
					foreach ($paths as $path) $retired[$name][$path] = null;
				}
				Cpp_Bundle::confirm_inputs($directory, $previous, $decision->state->with_digests($retired));
			}
			return new project_build_report($directory . '/manifest.json', count($cached->sources), count($cached->translation_units), false);
		}
		if (!$force) $session->entry->expressions?->restore_published_sites($previous->manifest->document['build']['provider_sites'] ?? []);
		return $this->compile_report($session, $facts, $directory, $stamps, $changes, $previous, $optimize_functions);
	}

	/**
	 * Both input adapters publish through the same preparation and bundle path.
	 *
	 * $state: captured input state.
	 * $changes: source path -> change status.
	 * $previous: pinned previous bundle snapshot or validated inventory.
	 * Return: compilation report; counts and source changes.
	 *
	 * @param string[] $changes
	 * @param string[] $optimize_functions
	 * @param mixed[]|cpp_bundle_prior|null $previous
	 * @return mixed[]
	 */
	public function compile(compilation_session $session, string $facts, string $directory, ?project_input_snapshot $state = null,
		array $changes /** array<string,string> */ = [],
		array|cpp_bundle_prior|null $previous /** array<string,mixed> */ = null, array $optimize_functions /** list<string> */ = []): array /** array<string,mixed> */
	{
		return $this->compile_report($session, $facts, $directory, $state, $changes,
			is_array($previous) ? new cpp_manifest_contents($previous) : $previous, $optimize_functions)->fields();
	}

	/** @param string[] $changes
	 * @param string[] $optimize_functions
	 */
	public function compile_report(compilation_session $session, string $facts, string $directory, ?project_input_snapshot $state = null,
		array $changes /** array<string,string> */ = [], ?cpp_bundle_prior $previous = null,
		array $optimize_functions /** list<string> */ = []): project_build_report
	{
		$target = Native_Target::load($facts);
		$read_started = time();
		$program = (new Program_Frontend())->prepare($session, $target);
		$output = $this->emit($program, destination_plans: Destination_Plan::select($program, $optimize_functions),
			prior_partitions: Cpp_Bundle::partition_history($previous?->contents()));
		$inputs = [$facts];
		foreach ($session->modules as $module) {
			if ($module->manifest !== null) {
				$inputs[] = $module->manifest;
			}
		}
		foreach ($program->files as $file) {
			$inputs[] = $file->tokens->source->path;
		}
		if (($state !== null) && (bundle_field_writer::record(Project_Changes::capture($session, $facts, $directory, $optimize_functions)) !== bundle_field_writer::record($state))) {
			throw new \RuntimeException('Project inputs changed during compilation; retry the build');
		}
		if ($state !== null) {
			$digests = [];
			foreach ($session->entry->sources as $unit) {
				$source = $state->modules[$session->entry->name]->sources[$unit->path];
				if (!Project_Changes::needs_confirmation($source->stat->mtime, $read_started)) continue;
				$snapshot = $program->files[$session->source_key($unit)]->tokens->source;
				$digest = hash('sha256', $snapshot->content);
				$verified = time();
				if (Project_Changes::digest($session->entry->root . '/' . $unit->path) !== $digest) {
					throw new \RuntimeException('Project inputs changed during compilation; retry the build');
				}
				if (Project_Changes::needs_confirmation($source->stat->mtime, $verified)) $digests[$session->entry->name][$unit->path] = $digest;
			}
			$state = $state->with_digests($digests);
		}
		Cpp_Bundle::write_expected($directory, $output, $inputs, $state, $previous, $session->entry->expressions?->published_sites() ?? []);
		return new project_build_report($directory . '/manifest.json', count($program->files), count($output->translation_units()), true, $changes);
	}

	/** STATIC METHODS */
	/** The CLI reuses a complete verified text bundle. Body-level reuse belongs to Incremental_Project.
	 * @param string[] $functions
	 */
	public static function llvm_report(string $path, string $facts, string $directory, bool $force,
		array $functions /** list<string> */, ?compilation_session $session = null, ?string $runtime_text_archive = null): project_build_report
	{
		require_once __DIR__ . '/../05_backend/emit_llvm/program.php';
		$session ??= (new Module_Loader())->load($path, $directory);
		if ($session->type_availability->library !== null) throw new \RuntimeException('Use build to publish a library');
		$bundle = new Llvm_Bundle($directory, independent: $session->independent_llvm);
		$archive = $runtime_text_archive !== null ? Llvm2_Text_Archive::selection($runtime_text_archive) : null;
		$key = self::llvm_inputs($session, $facts, $directory, $functions, $archive);
		$target = Native_Target::load($facts);
		if (!$force) {
			if (($cached = $bundle->reuse($key)) !== null) return $cached;
			$bundle->restore_sites($session);
		}
		$program = (new Program_Frontend())->prepare($session, $target);
		$output = new llvm_program_output($program, null, [], Destination_Plan::select($program, $functions));
		if (($runtime_text_archive !== null && Llvm2_Text_Archive::selection($runtime_text_archive) !== $archive)
			|| self::llvm_inputs($session, $facts, $directory, $functions, $archive) !== $key) {
			throw new \RuntimeException('Project inputs changed during LLVM emission; retry');
		}
		$bundle->publish($program, $output, $key, $archive);
		return new project_build_report($bundle->manifest, count($output->sources),
			count($output->sources) + (int)($output->bindings !== null), true, llvm_identity: $bundle->identity);
	}

	/** Include source content even when the filesystem reports the same second and size.
	 * @param string[] $functions
	 */
	private static function llvm_inputs(compilation_session $session, string $facts, string $directory,
		array $functions /** list<string> */, ?string $archive): string
	{
		$state = Project_Changes::capture($session, $facts, $directory, $functions);
		// The shared input scan covers compiler PHP. LLVM also embeds IR and support header text.
		$backend = __DIR__ . '/../05_backend';
		$digests = [array_column($session->optimization, 'digest'), Project_Changes::digest($facts),
			($session->runtime_2 || $session->primitives !== null) ? $session->sdk_generation : Project_Changes::digest($backend . '/emit_llvm/owner_fast_paths.json')];
		if ($session->independent_llvm) {
			$digests[] = ['installed-ir-only-v1', $session->fixed_operations];
			if ($archive !== null) $digests[] = ['runtime-text-archive', $archive];
		}
		else {
			foreach (glob($backend . '/native/*.hpp') as $header) {
				$digests[$header] = Project_Changes::digest($header);
			}
		}
		foreach ($session->units() as $unit) $digests[] = Project_Changes::digest($unit->disk_path);
		foreach ($session->modules as $module) {
			if ($module->manifest !== null) $digests[] = Project_Changes::digest($module->manifest);
		}
		return hash('sha256', json_encode([bundle_field_writer::record($state), $digests], \JSON_THROW_ON_ERROR));
	}
}
