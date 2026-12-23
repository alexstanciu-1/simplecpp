<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../lowering/scalars.php';
require_once __DIR__ . '/../cpp_bundle_assembly.php';
require_once __DIR__ . '/unit.php';
require_once __DIR__ . '/bundle.php';

/** One source's immutable text and rendered adapter contributions, independent of the AST generation. */
final class llvm_source_output
{
	public private(set) string $text;
	/** @var list<string> Direct native calls, independent of the installed SDK policy. */
	public private(set) array $helper_calls;
	/** @var array<string,true> */
	public private(set) array $provider_calls;
	/** @var array<string,array{array<string,string>,string,array<string,bool>}> */
	public private(set) array $parts;

	/** @param array<string,array> $fixed Qualified provider operations by link symbol.
	 * @param array<string,array> $optimization Selected optimizer-visible bodies.
	 */
	public function __construct(structured_unit $unit, array $optimization = [], array $fixed = [])
	{
		$emitter = new Scalar_Llvm(true, fixed: $fixed);
		$emitter->unit($unit);
		$this->text = $emitter->finish($optimization);
		$this->provider_calls = $emitter->provider_calls;
		$this->helper_calls = array_keys(array_filter($emitter->owner_uses));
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
		$this->fixed = $program->session?->fixed_operations ?? [];
		if ($previous?->entry_path !== $this->entry_path || $previous->fixed !== $this->fixed || $previous->slots !== $this->slots) $previous = null;
		$selected = [];
		foreach ($program->files as $path => $_) {
			$old = $previous->sources[$path] ?? null;
			if (!$old || isset($changed[$path]) || array_intersect_key($previous->optimization, $old->provider_calls)
				!== array_intersect_key($this->optimization, $old->provider_calls)) $selected[$path] = true;
		}
		$units = $selected ? (new Lowering_Publication($program, $plans))->finish($selected) : [];
		$this->emitted_sources = array_keys($units);
		foreach ($program->files as $path => $_) {
			$this->sources[$path] = isset($units[$path]) ? new llvm_source_output($units[$path], $program->session?->optimization ?? [], $this->fixed) : $previous->sources[$path];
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
