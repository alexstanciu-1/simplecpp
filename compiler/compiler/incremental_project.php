<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Retains one app's frontend and emitted bundle across edits; native compilation is a separate step.
 * Example: run(), edit a source, run() again; unchanged source units retain their text.
 */
final class Incremental_Project
{
	/** PROPERTIES */
	/** Native owning; one sequential current generation, including recoverable preparation failures. */
	private ?compilation_session $session = null;
	private string $sharing = '';
	/** @var array<string,generic_visibility> Only successful emissions advance this comparison. */
	private array $visibility = [];
	/** @var array<string,array<string,string>> Published call conventions by consumer. */
	private array $routes = [];
	/** Native owning; last successfully published text, not a second AST or preparation model. */
	private cpp_program_output|llvm_program_output|null $output = null;
	private ?bool $llvm;
	public private(set) ?string $llvm_identity = null;
	/** Executable builds confirm recent same-size edits against the last adopted frontend generation. */
	private ?int $previous_read /** int64 */ = null;
	/** @var array<string,array<string,Destination_Plan>> Last successfully published selection. */
	private array $destination_plans /** array<string,array<string,Destination_Plan>> */ = [];
	/** @var array<string,array<string,provider_source_cache>> Handle-free provider records from the last successful build. */
	private array $provider_sites /** array<string,array<string,provider_source_cache>> */ = [];
	private Project_Compiler $compiler;
	private string $application;
	private string $directory;
	/** Native shared-owning immutable target facts; changing the target requires a new build context. */
	private entry_target $target;

	/** CONSTRUCTOR */
	/** @param string[] $native_models */
	public function __construct(string $application, string $directory, entry_target $target, ?string $runtime = null,
		array $native_models = [], ?bool $llvm = null)
	{
		if ($llvm && $native_models) throw new \InvalidArgumentException('Native model exports require C++ emission');
		$this->llvm = $native_models ? false : $llvm;
		$this->application = $application;
		$this->directory = $directory;
		$this->target = $target;
		$this->compiler = new Project_Compiler($runtime, $native_models);
	}

	/** METHODS */
	/**
	 * Publish only after all preparation and emission succeeds; failed native builds retry the published bundle.
	 * @param string[] $optimize_functions
	 * @return mixed[]
	 */
	public function run(array $optimize_functions /** list<string> */ = [], ?compilation_session $candidate = null): array /** array<string,mixed> */
	{
		// Bind once. An installed consumer follows its session, while a standalone
		// checkout-only coordinator retains the development reference convention.
		$this->llvm ??= $candidate?->independent_llvm ?? false;
		if ($candidate?->independent_llvm && !$this->llvm) throw new \LogicException('Independent LLVM requires LLVM emission');
		if ($this->llvm) require_once __DIR__ . '/../05_backend/emit_llvm/program.php';
		$started = time();
		$sharing = Generic_Policy::cache_key(Generic_Policy::route()) . $candidate?->sdk_generation;
		$previous = $this->sharing === $sharing ? $this->session : null;
		$this->session = $this->compiler->frontend($this->application, $previous, $this->directory,
			$this->provider_sites, $this->previous_read, $candidate);
		if ($this->sharing !== $sharing) {
			$this->output = null;
			$this->destination_plans = $this->visibility = $this->routes = [];
			$this->sharing = $sharing;
		}
		$this->previous_read = $started;
		$session = $this->session;
		try {
			return $this->compile($session, $optimize_functions)->fields();
		}
		catch (\Throwable $error) {
			Generation_Cleanup::failed($session);
			throw $error;
		}
	}

	/** Continue a published frontend generation; only successful output acknowledges downstream work.
	 * @param string[] $optimize_functions
	 */
	private function compile(compilation_session $session, array $optimize_functions /** list<string> */): incremental_build_report
	{
		$report = Incremental_Preparation::prepare($session, $this->target);
		$files = $session->prepared_files();
		$entry = $session->entry_key();
		$program = new prepared_program($entry, $files, new prepared_entry($files[$entry], $this->target), $session);
		$changed = $session->preparation_work->emission_sources();
		$visibility = $program->dependencies->generic_functions()?->visibility ?? [];
		$routes = [];
		$program->dependencies->generic_functions()?->collect_routes($routes);
		$program->dependencies->generic_record_methods()?->collect_routes($routes);
		foreach ($routes + $this->routes as $path => $_) {
			if (($routes[$path] ?? []) != ($this->routes[$path] ?? [])) $changed[$path] = true;
		}
		// A visible body can change while its physical requirements and cost stay identical.
		$owners = $changed;
		foreach ($visibility + $this->visibility as $path => $_) {
			if (($visibility[$path] ?? null) != ($this->visibility[$path] ?? null)
				|| array_any($visibility[$path]->sources, static fn(string $owner): bool => isset($owners[$owner]))) $changed[$path] = true;
		}
		if (($this->output !== null) && ($this->output->entry_path !== $entry)) {
			$changed[$entry] = true;
			$changed[$this->output->entry_path] = true;
		}
		$plans = Destination_Plan::select($program, $optimize_functions, $this->destination_plans);
		foreach ($plans + $this->destination_plans as $path => $_) {
			if (($plans[$path] ?? []) !== ($this->destination_plans[$path] ?? [])) $changed[$path] = true;
		}
		if ($this->llvm) {
			$bundle = new Llvm_Bundle($this->directory, independent: $session->independent_llvm);
			$output = new llvm_program_output($program, $session->previous === null ? null : $this->output, $changed, $plans);
			$bundle->publish($program, $output);
			$manifest = $bundle->manifest;
			$this->llvm_identity = $bundle->identity;
		} else {
			$prior_partitions = $this->output === null ? Cpp_Bundle::with_reader($this->directory,
				fn(bool $present): array => $present ? Cpp_Bundle::partition_history(Cpp_Bundle::read($this->directory)) : []) : [];
			$output = $this->compiler->emit($program, $this->output, $changed, $plans, $prior_partitions);
			$inputs = array_map(static fn(ast_file_node $file): string => $file->source()->path, $files);
			Cpp_Bundle::write($this->directory, $output, array_values($inputs));
			$manifest = $this->directory . '/manifest.json';
		}
		if ($session->previous === null) $this->provider_sites = $session->entry->expressions?->saved_sites() ?? [];
		$this->visibility = $visibility;
		$this->routes = $routes;
		$this->destination_plans = $plans;
		$this->output = $output;
		$session->preparation_work->complete_emission();
		Generation_Cleanup::close($session);
		return new incremental_build_report($report, $output->emitted_sources, $manifest);
	}

	/** Current analysis state remains available after a preparation error; a parse failure retains the prior generation. */
	public function session(): ?compilation_session
	{
		return $this->session;
	}
}
