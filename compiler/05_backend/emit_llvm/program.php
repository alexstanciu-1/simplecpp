<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../lowering/scalars.php';
require_once __DIR__ . '/../cpp_bundle_assembly.php';
require_once __DIR__ . '/bundle.php';

/** One source's immutable text and rendered adapter contributions, independent of the AST generation. */
final class llvm_source_output
{
	public private(set) Runtime_Requirements $requirements;
	public private(set) string $text;
	public private(set) bool $source_path;
	/** @var list<string> Direct native calls, independent of the installed SDK policy. */
	public private(set) array $helper_calls;
	/** @var array<string,true> */
	public private(set) array $provider_calls;
	/** @var array<string,true> Cursor frame and cleanup contracts used by this source. */
	public private(set) array $cursor_uses = [];
	/** @var array<string,array{array<string,string>,string,array<string,bool>}> */
	public private(set) array $parts;

	/** @param array<string,array> $fixed Qualified provider operations by link symbol.
	 * @param array<string,array> $optimization Selected optimizer-visible bodies.
	 */
	public function __construct(structured_unit $unit, array $optimization = [], array $fixed = [], bool $independent = false,
		bool $runtime_2 = false, string $source = '', ?llvm2_sparse_scope $sparse = null, bool $publish_stdout = false)
	{
		if ($runtime_2) {
			require_once __DIR__ . '/../emit_llvm_2/renderer.php';
			$emitter = new Llvm2_Renderer(trusted_sparse: isset($unit->requirements->all()[Llvm2_Sparse_Provider::SERVICE]) ? $sparse : null,
				publish_stdout: $publish_stdout);
			$this->text = $emitter->render($unit, $source);
			$this->requirements = $emitter->requirements;
			$this->cursor_uses = $emitter->cursor_uses;
			$this->parts = $this->provider_calls = $this->helper_calls = [];
			$this->source_path = false;
			return;
		}
		require_once __DIR__ . '/unit.php';
		$emitter = new Scalar_Llvm(true, fixed: $fixed, independent: $independent);
		$emitter->unit($unit);
		$this->text = $emitter->finish($optimization);
		$this->requirements = $unit->requirements;
		$this->provider_calls = $emitter->provider_calls;
		$this->helper_calls = array_keys(array_filter($emitter->owner_uses));
		$this->source_path = $emitter->source_path;
		if ($independent && $emitter->runtime_calls) {
			$missing = [];
			foreach ($emitter->runtime_calls as $symbol => $binding) {
				$missing[] = $binding instanceof lowered_runtime_call
					? $binding->operation . '(' . implode(', ', array_column($binding->arguments, 'kind')) . ')'
					: $symbol;
			}
			throw new \RuntimeException('Unpublished LLVM operations: ' . implode(', ', array_unique($missing)));
		}
		$this->parts = Scalar_Llvm::adapter_parts($emitter->runtime_calls);
	}
}

/** Retain emitted sources, never lowered units or prepared handles. Build the aggregate from live contributors. */
final class llvm_program_output
{
	public private(set) string $entry_path;
	/** @var array<string,llvm_source_output> */
	public private(set) array $sources = [];
	/** @var string[] */
	public private(set) array $emitted_sources = [];
	/** @var string[] */
	private array $slots;
	/** @var array<string,string> */
	private array $optimization = [];
	/** @var array<string,array> Provider changes invalidate the retained adapter partition. */
	private array $fixed;
	private bool $independent;
	/** @var array<string,lowered_cursor_frame_plan> */
	private array $cursor_plans = [];
	private ?string $sparse_generation;
	private bool $archive_stdout;
	private bool $buffered_stdout;
	/** @var list<array{string,string,?string,?string}> Ordered app entry storage outside the source body. */
	private array $startup_shape;
	public private(set) bool $source_path = false;
	public private(set) ?string $bindings = null;

	/** @param array<string,bool> $changed
	 * @param array<string,array<string,Destination_Plan>> $plans
	 */
	public function __construct(prepared_program $program, ?self $previous, array $changed, array $plans)
	{
		$program->require_prepared();
		if ($program->entry->target->digits !== 31) throw new \RuntimeException('LLVM entry requires 31 signed int value bits');
		$this->entry_path = $program->entry_path;
		// The entry embeds the count and callers embed traversal-order indices. Compare stable target paths.
		$slots = [];
		foreach ($program->files as $file) {
			foreach ($file->file_calls as $call) {
				if ($call->once) $slots[$call->function_def()->symbol_key()] = true;
			}
		}
		$this->slots = array_keys($slots);
		foreach ($program->session?->optimization ?? [] as $name => $record) $this->optimization[$name] = $record['digest'];
		$this->independent = $program->session?->independent_llvm ?? false;
		$this->fixed = $program->session?->fixed_operations ?? [];
		$this->sparse_generation = $program->session?->sparse_cursor_generation;
		$this->buffered_stdout = isset($program->session?->services[Runtime_Requirements::IO_STDIO]);
		$this->archive_stdout = array_any($program->session?->library_services ?? [],
			static fn(?array $uses): bool => in_array(Runtime_Requirements::ARCHIVE_STDOUT, $uses ?? [], true));
		if ($previous?->entry_path !== $this->entry_path || $previous->independent !== $this->independent || $previous->fixed !== $this->fixed
			|| $previous->slots !== $this->slots || $previous->sparse_generation !== $this->sparse_generation
			|| $previous->buffered_stdout !== $this->buffered_stdout) $previous = null;
		$selected = [];
		foreach ($program->files as $path => $_) {
			$old = $previous->sources[$path] ?? null;
			if (!$old || isset($changed[$path]) || array_intersect_key($previous->optimization, $old->provider_calls)
				!== array_intersect_key($this->optimization, $old->provider_calls)) $selected[$path] = true;
		}
		if ($previous && $previous->archive_stdout !== $this->archive_stdout) $selected[$this->entry_path] = true;
		$runtime_2 = $program->session?->runtime_2 ?? false;
		$startup_inputs_changed = $runtime_2 && $previous !== null
			&& array_keys($previous->sources) !== array_keys($program->files);
		$publication = $selected || $startup_inputs_changed
			? new Lowering_Publication($program, $plans, entry_startup: $runtime_2) : null;
		$this->startup_shape = $publication?->startup_shape() ?? $previous?->startup_shape ?? [];
		if ($previous && $this->startup_shape !== $previous->startup_shape) $selected[$this->entry_path] = true;
		if ($program->session?->runtime_2) {
			$retained = $previous?->cursor_plans ?? [];
			$this->cursor_plans = $publication === null ? $retained : $publication->cursor_plans($selected, $retained);
			foreach ($program->files as $path => $_) {
				$uses = $previous->sources[$path]->cursor_uses ?? [];
				if (array_intersect_key($retained, $uses) != array_intersect_key($this->cursor_plans, $uses)) {
					$selected[$path] = true;
				}
			}
		}
		$units = $publication?->finish($selected) ?? [];
		$sparse = null;
		if ($this->sparse_generation !== null && array_any($units, static fn(structured_unit $unit): bool =>
			isset($unit->requirements->all()[Llvm2_Sparse_Provider::SERVICE]))) {
			require_once __DIR__ . '/../emit_llvm_2/sparse.php';
			$sparse = new llvm2_sparse_scope($units, archive: $program->session?->sparse_cursor_archive !== null);
		}
		$this->emitted_sources = array_keys($units);
		foreach ($program->files as $path => $_) {
			$this->sources[$path] = isset($units[$path]) ? new llvm_source_output($units[$path], $program->session?->optimization ?? [],
				$this->fixed, $this->independent, $program->session?->runtime_2 ?? false, $path, $sparse,
				$this->archive_stdout && $path === $this->entry_path) : $previous->sources[$path];
			$this->sources[$path]->requirements->validate($program->session?->services, $path);
			if ($this->sources[$path]->source_path) $this->source_path = true;
		}
		if ($this->sources === $previous?->sources) {
			$this->bindings = $previous->bindings;
			return;
		}
		$parts = [];
		foreach ($this->sources as $source) {
			foreach ($source->parts as $symbol => $part) {
				if (isset($parts[$symbol]) && $parts[$symbol] !== $part) {
					throw new \RuntimeException('Conflicting LLVM runtime adapter: ' . $symbol);
				}
				$parts[$symbol] = $part;
			}
		}
		if ($parts) $this->bindings = Scalar_Llvm::assemble_adapters($parts);
	}
}
