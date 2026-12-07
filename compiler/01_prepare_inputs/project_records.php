<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One captured source and its optional timestamp-confirmation digest. */
final readonly class project_source_stamp
{
	public flavor $flavor;
	public file_stat $stat;
	public ?string $sha256;

	public function __construct(flavor $flavor,
		file_stat $stat,
		?string $sha256)
	{
		$this->flavor = $flavor;
		$this->stat = $stat;
		$this->sha256 = $sha256;
	}

	/** @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		$row = ['flavor' => $this->flavor->value, 'mtime' => $this->stat->mtime, 'size' => $this->stat->size];
		if ($this->sha256 !== null) $row['sha256'] = $this->sha256;
		return $row;
	}
}

/** Captured module inputs in the version-5 project snapshot. */
final readonly class project_module_inputs
{
	/** PROPERTIES */
	public string $root;
	public string $type;
	public ?string $manifest;
	/** @var string[] */
	public array $artifacts /** list<string> */;
	/** @var string[] */
	public array $dependencies /** list<string> */;
	/** @var project_source_stamp[] */
	public array $sources /** array<string,project_source_stamp> */;
	public ?string $generated_target;
	public ?string $expression_version;

	/** CONSTRUCTOR */
	/**
	 * @param string[] $artifacts
	 * @param string[] $dependencies
	 * @param project_source_stamp[] $sources
	 */
	public function __construct(string $root,
		string $type,
		?string $manifest,
		array $artifacts /** list<string> */,
		array $dependencies /** list<string> */,
		array $sources /** array<string,project_source_stamp> */,
		?string $generated_target,
		?string $expression_version)
	{
		$this->root = $root;
		$this->type = $type;
		$this->manifest = $manifest;
		$this->artifacts = $artifacts;
		$this->dependencies = $dependencies;
		$this->sources = $sources;
		$this->generated_target = $generated_target;
		$this->expression_version = $expression_version;
	}

	/** METHODS */
	/** @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		$row = ['root' => $this->root, 'type' => $this->type, 'manifest' => $this->manifest,
			'artifacts' => $this->artifacts, 'dependencies' => $this->dependencies,
			'sources' => array_map(static fn(project_source_stamp $source): array => $source->fields(), $this->sources)];
		if ($this->generated_target !== null) $row['generated_target'] = $this->generated_target;
		if ($this->expression_version !== null) $row['expression_version'] = $this->expression_version;
		return $row;
	}

	/** @param (string|null)[] $digests */
	public function with_digests(array $digests /** array<string,string|null> */): self
	{
		$sources = $this->sources;
		foreach ($digests as $path => $digest) {
			$stamp = $sources[$path];
			$sources[$path] = new project_source_stamp($stamp->flavor, $stamp->stat, $digest);
		}
		return new self($this->root, $this->type, $this->manifest, $this->artifacts, $this->dependencies,
			$sources, $this->generated_target, $this->expression_version);
	}
}

/** Project inputs captured for reuse and checked again before publication. */
final readonly class project_input_snapshot
{
	/** PROPERTIES */
	public string $php;
	public string $entry;
	public bool $reflection;
	public bool $general_api;
	public bool $group_async_methods;
	public string $cpp_namespace;
	/** @var project_module_inputs[] */
	public array $modules /** array<string,project_module_inputs> */;
	/** @var file_stat[] */
	public array $other_inputs /** array<string,file_stat> */;
	/** @var string[] */
	public array $optimize_functions /** list<string> */;

	/** CONSTRUCTOR */
	/**
	 * @param project_module_inputs[] $modules
	 * @param file_stat[] $other_inputs
	 * @param string[] $optimize_functions
	 */
	public function __construct(string $php,
		string $entry,
		bool $reflection,
		bool $general_api,
		bool $group_async_methods,
		string $cpp_namespace,
		array $modules /** array<string,project_module_inputs> */,
		array $other_inputs /** array<string,file_stat> */,
		array $optimize_functions /** list<string> */)
	{
		$this->php = $php;
		$this->entry = $entry;
		$this->reflection = $reflection;
		$this->general_api = $general_api;
		$this->group_async_methods = $group_async_methods;
		$this->cpp_namespace = $cpp_namespace;
		$this->modules = $modules;
		$this->other_inputs = $other_inputs;
		$this->optimize_functions = $optimize_functions;
	}

	/** METHODS */
	/** Preserve v5 field order for strict equality with independently decoded manifests. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return ($this->optimize_functions === [] ? [] : ['optimize_functions' => $this->optimize_functions])
			+ ['version' => 5, 'php' => $this->php, 'entry' => $this->entry, 'reflection' => $this->reflection,
				'general_api' => $this->general_api, 'group_async_methods' => $this->group_async_methods,
				'cpp_namespace' => $this->cpp_namespace,
				'modules' => array_map(static fn(project_module_inputs $module): array => $module->fields(), $this->modules),
				'other_inputs' => array_map(static fn(file_stat $stat): array => $stat->fields(), $this->other_inputs)];
	}

	/** Replace only source stamps whose content digest has changed. @param array<string,array<string,string|null>> $digests */
	public function with_digests(array $digests /** array<string,array<string,string|null>> */): self
	{
		if ($digests === []) return $this;
		$modules = $this->modules;
		foreach ($digests as $name => $paths) $modules[$name] = $modules[$name]->with_digests($paths);
		return new self($this->php, $this->entry, $this->reflection, $this->general_api, $this->group_async_methods,
			$this->cpp_namespace, $modules, $this->other_inputs, $this->optimize_functions);
	}

	/** STATIC METHODS */
	/** Reconstruct records only after checking the versioned input boundary. */
	public static function restore(mixed $row): ?self
	{
		if (!Project_Changes::valid($row) || !is_bool($row['reflection'] ?? null) || !is_bool($row['general_api'] ?? null)
			|| !is_bool($row['group_async_methods'] ?? null) || !is_string($row['cpp_namespace'] ?? null)
			|| !is_array($row['optimize_functions'] ?? [])) return null;
		$modules = [];
		foreach ($row['modules'] as $name => $module) {
			if (!is_array($module['artifacts'] ?? null) || (isset($module['manifest']) && !is_string($module['manifest']))
				|| (isset($module['generated_target']) && !is_string($module['generated_target']))
				|| (isset($module['expression_version']) && !is_string($module['expression_version']))) return null;
			$sources = [];
			foreach ($module['sources'] as $path => $source) {
				$sources[$path] = new project_source_stamp(flavor::from($source['flavor']),
					new file_stat($source['mtime'], $source['size']), $source['sha256'] ?? null);
			}
			$modules[$name] = new project_module_inputs($module['root'], $module['type'], $module['manifest'] ?? null,
				$module['artifacts'], $module['dependencies'], $sources, $module['generated_target'] ?? null, $module['expression_version'] ?? null);
		}
		$other = array_map(static fn(array $stat /** array{mtime:int,size:int} */): file_stat => new file_stat($stat['mtime'], $stat['size']), $row['other_inputs']);
		return new self($row['php'], $row['entry'], $row['reflection'], $row['general_api'], $row['group_async_methods'],
			$row['cpp_namespace'], $modules, $other, $row['optimize_functions'] ?? []);
	}
}

/** Source identity in the transient absolute-path index used to classify edits and removals. */
final readonly class project_source_identity
{
	/** PROPERTIES */
	public string $module;
	public string $root;
	public string $type;
	public string $path;
	public project_source_stamp $stamp;

	/** CONSTRUCTOR */
	public function __construct(string $module,
		string $root,
		string $type,
		string $path,
		project_source_stamp $stamp)
	{
		$this->module = $module;
		$this->root = $root;
		$this->type = $type;
		$this->path = $path;
		$this->stamp = $stamp;
	}

	/** METHODS */
	/** Compare two independent captures, including the optional content digest. */
	public function same_as(self $other): bool
	{
		return $this->module === $other->module && $this->root === $other->root && $this->type === $other->type
			&& $this->path === $other->path && $this->stamp->fields() === $other->stamp->fields();
	}
}

/** Reader decision retaining the pinned snapshot through confirmation or publication. */
final readonly class project_reuse_decision
{
	public cpp_bundle_snapshot $previous;
	public ?project_input_snapshot $baseline;
	public ?cpp_published_inventory $cached;
	public project_input_snapshot $state;
	/** @var string[][] */
	public array $settled /** array<string,list<string>> */;

	/**
	 * @param string[][] $settled
	 */
	public function __construct(cpp_bundle_snapshot $previous,
		?project_input_snapshot $baseline,
		?cpp_published_inventory $cached,
		project_input_snapshot $state,
		array $settled /** array<string,list<string>> */)
	{
		$this->previous = $previous;
		$this->baseline = $baseline;
		$this->cached = $cached;
		$this->state = $state;
		$this->settled = $settled;
	}
}
