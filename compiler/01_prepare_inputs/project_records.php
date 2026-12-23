<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit fields in their persisted order at the bundle boundary. */
interface bundle_record
{
	public function fields(bundle_field_writer $out): void;
}

/** Collect named fields in the order specified by a bundle record. */
final class bundle_field_writer
{
	/** @var mixed[] */
	private array $values /** array<string,mixed> */ = [];

	public function field(string $key, mixed $value): void
	{
		$this->values[$key] = $value;
	}

	/**
	 * Materialize one ordered record for comparison or publication.
	 *
	 * @return mixed[]
	 */
	public static function record(bundle_record $row): array /** array<string,mixed> */
	{
		$out = new self();
		$row->fields($out);
		return $out->values;
	}
}

/** One captured source and its optional timestamp-confirmation digest. */
final class project_source_stamp implements bundle_record
{
	public private(set) flavor $flavor;
	public private(set) file_stat $stat;
	public private(set) ?string $sha256;

	public function __construct(flavor $flavor,
		file_stat $stat,
		?string $sha256)
	{
		$this->flavor = $flavor;
		$this->stat = $stat;
		$this->sha256 = $sha256;
	}

	public function fields(bundle_field_writer $out): void
	{
		$out->field('flavor', $this->flavor->value);
		$out->field('mtime', $this->stat->mtime);
		$out->field('size', $this->stat->size);
		if ($this->sha256 !== null) $out->field('sha256', $this->sha256);
	}
}

/** Captured module inputs in the version-5 project snapshot. */
final class project_module_inputs implements bundle_record
{
	/** PROPERTIES */
	public private(set) string $root;
	public private(set) string $type;
	public private(set) ?string $manifest;
	/** @var string[] */
	public private(set) array $artifacts /** list<string> */;
	/** @var string[] */
	public private(set) array $dependencies /** list<string> */;
	/** @var project_source_stamp[] */
	public private(set) array $sources /** array<string,project_source_stamp> */;
	public private(set) ?string $generated_target;
	public private(set) ?string $expression_version;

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
		?string $expression_version, public private(set) ?string $native_abi_version = null)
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
	/** Write the module inputs used to decide whether project discovery can be reused. */
	public function fields(bundle_field_writer $out): void
	{
		$out->field('root', $this->root);
		$out->field('type', $this->type);
		$out->field('manifest', $this->manifest);
		$out->field('artifacts', $this->artifacts);
		$out->field('dependencies', $this->dependencies);
		$out->field('sources', array_map(bundle_field_writer::record(...), $this->sources));
		if ($this->generated_target !== null) $out->field('generated_target', $this->generated_target);
		if ($this->native_abi_version !== null) $out->field('native_abi_version', $this->native_abi_version);
		if ($this->expression_version !== null) $out->field('expression_version', $this->expression_version);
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
			$sources, $this->generated_target, $this->expression_version, $this->native_abi_version);
	}
}

/** Project inputs captured for reuse and checked again before publication. */
final class project_input_snapshot implements bundle_record
{
	/** PROPERTIES */
	public private(set) string $php;
	public private(set) string $entry;
	public private(set) bool $reflection;
	public private(set) bool $general_api;
	public private(set) bool $group_async_methods;
	public private(set) string $cpp_namespace;
	/** @var project_module_inputs[] */
	public private(set) array $modules /** array<string,project_module_inputs> */;
	/** @var file_stat[] */
	public private(set) array $other_inputs /** array<string,file_stat> */;
	/** @var string[] */
	public private(set) array $optimize_functions /** list<string> */;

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
		array $optimize_functions /** list<string> */, public private(set) string $generic_policy = '')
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
	/** Publish the source inventory and other inputs needed to validate a project snapshot. */
	public function fields(bundle_field_writer $out): void
	{
		if ($this->generic_policy !== '') $out->field('generic_policy', $this->generic_policy);
		if ($this->optimize_functions !== []) $out->field('optimize_functions', $this->optimize_functions);
		$out->field('version', 5);
		$out->field('php', $this->php);
		$out->field('entry', $this->entry);
		$out->field('reflection', $this->reflection);
		$out->field('general_api', $this->general_api);
		$out->field('group_async_methods', $this->group_async_methods);
		$out->field('cpp_namespace', $this->cpp_namespace);
		$out->field('modules', array_map(bundle_field_writer::record(...), $this->modules));
		$out->field('other_inputs', array_map(static fn(file_stat $stat): array => $stat->fields(), $this->other_inputs));
	}

	/** Replace only source stamps whose content digest has changed. @param array<string,array<string,string|null>> $digests */
	public function with_digests(array $digests /** array<string,array<string,string|null>> */): self
	{
		if ($digests === []) return $this;
		$modules = $this->modules;
		foreach ($digests as $name => $paths) $modules[$name] = $modules[$name]->with_digests($paths);
		return new self($this->php, $this->entry, $this->reflection, $this->general_api, $this->group_async_methods,
			$this->cpp_namespace, $modules, $this->other_inputs, $this->optimize_functions, $this->generic_policy);
	}

	/** STATIC METHODS */
	/** Reconstruct records only after checking the versioned input boundary. */
	public static function restore(mixed $row): ?self
	{
		if (!Project_Changes::valid($row) || !is_bool($row['reflection'] ?? null) || !is_bool($row['general_api'] ?? null)
			|| !is_bool($row['group_async_methods'] ?? null) || !is_string($row['cpp_namespace'] ?? null)
			|| !is_string($row['generic_policy'] ?? '') || !is_array($row['optimize_functions'] ?? [])) return null;
		$modules = [];
		foreach ($row['modules'] as $name => $module) {
			if (!is_array($module['artifacts'] ?? null) || (isset($module['manifest']) && !is_string($module['manifest']))
				|| (isset($module['generated_target']) && !is_string($module['generated_target']))
				|| (isset($module['native_abi_version']) && !is_string($module['native_abi_version']))
				|| (isset($module['expression_version']) && !is_string($module['expression_version']))) return null;
			$sources = [];
			foreach ($module['sources'] as $path => $source) {
				$sources[$path] = new project_source_stamp(flavor::from($source['flavor']),
					new file_stat($source['mtime'], $source['size']), $source['sha256'] ?? null);
			}
			$modules[$name] = new project_module_inputs($module['root'], $module['type'], $module['manifest'] ?? null,
				$module['artifacts'], $module['dependencies'], $sources, $module['generated_target'] ?? null, $module['expression_version'] ?? null, $module['native_abi_version'] ?? null);
		}
		$other = array_map(static fn(array $stat /** array{mtime:int,size:int} */): file_stat => new file_stat($stat['mtime'], $stat['size']), $row['other_inputs']);
		return new self($row['php'], $row['entry'], $row['reflection'], $row['general_api'], $row['group_async_methods'],
			$row['cpp_namespace'], $modules, $other, $row['optimize_functions'] ?? [], $row['generic_policy'] ?? '');
	}
}

/** Source identity in the transient absolute-path index used to classify edits and removals. */
final class project_source_identity
{
	/** PROPERTIES */
	public private(set) string $module;
	public private(set) string $root;
	public private(set) string $type;
	public private(set) string $path;
	public private(set) project_source_stamp $stamp;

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
			&& $this->path === $other->path && $this->stamp->flavor === $other->stamp->flavor
			&& $this->stamp->stat->mtime === $other->stamp->stat->mtime && $this->stamp->stat->size === $other->stamp->stat->size
			&& $this->stamp->sha256 === $other->stamp->sha256;
	}
}

/** Reader decision retaining the pinned snapshot through confirmation or publication. */
final class project_reuse_decision
{
	public private(set) cpp_bundle_snapshot $previous;
	public private(set) ?project_input_snapshot $baseline;
	public private(set) ?cpp_published_inventory $cached;
	public private(set) project_input_snapshot $state;
	/** @var string[][] */
	public private(set) array $settled /** array<string,list<string>> */;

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
