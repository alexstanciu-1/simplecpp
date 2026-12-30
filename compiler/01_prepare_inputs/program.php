<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../host/path.php';

/** Input inventory for one module before graph and source validation. */
final class module_definition
{
	public private(set) string $root;
	/** @var array<string,flavor> */
	public array $sources /** array<string,flavor> */;
	/** @var array<string,string> Verified generated source digests by logical path. */
	public array $source_digests /** array<string,string> */ = [];
	/** @var array<string,string> Physical source locations keyed by generated module-relative path. */
	public array $generated_paths /** array<string,string> */ = [];
	/** @var list<string> */
	public array $dependencies /** list<string> */;
	public ?string $entry;
	public private(set) string $type;
	public private(set) ?string $manifest;
	/** @var list<string> */
	public private(set) array $artifacts /** list<string> */;

	/** Build an inventory before graph validation.
	 * @param array<string,flavor> $sources
	 * @param string[] $dependencies
	 * @param string[] $artifacts
	 */
	public function __construct(string $root,
		array $sources /** array<string,flavor> */,
		array $dependencies /** list<string> */ = [],
		?string $entry = null,
		string $type = 'default',
		?string $manifest = null,
		array $artifacts /** list<string> */ = [])
	{
		$this->root = $root;
		$this->sources = $sources;
		$this->dependencies = $dependencies;
		$this->entry = $entry;
		$this->type = $type;
		$this->manifest = $manifest;
		$this->artifacts = $artifacts;
	}
}

/** Validates root-relative project inventory and entry selection before individual source files are read. */
final class Program_Loader
{
	/** Reject ambiguous logical spellings rather than guessing identity through path normalization. */
	public static function require_relative(string $path): void
	{
		if (($path === '') || str_starts_with($path, '/') || str_contains($path, '\\')
			|| str_contains($path, "\0") || str_contains($path, ':')) {
			throw new \RuntimeException('Expected a root-relative source path: ' . $path);
		}
		foreach (explode('/', $path) as $part) {
			if (in_array($part, ['', '.', '..'], true)) {
				throw new \RuntimeException('Source paths must have canonical relative spelling: ' . $path);
			}
		}
	}

	/**
	 * Existing CLI inventory is a single application module.
	 *
	 * @param flavor[] $requests
	 */
	public static function inventory(string $root, string $entry,
		array $requests /** array<string,flavor> */): compilation_session
	{
		return self::modules(['app' => new module_definition($root, $requests, entry: $entry)], 'app');
	}

	/**
	 * Same membership/graph path for caller-supplied snapshots; no disk reads or retained duplicate snapshots.
	 *
	 * @param source_file[] $sources
	 */
	public static function memory(string $entry, array $sources /** array<string,source_file> */): compilation_session
	{
		$requests = [];
		foreach ($sources as $path => $source) {
			$requests[$path] = $source->flavor;
		}
		return self::modules(['app' => new module_definition('', $requests, entry: $entry)], 'app', false);
	}

	/**
	 * Resolve a selected dependency closure privately before publishing the session.
	 * @param array<string,module_definition|array{root:string,sources:array<string,flavor>,dependencies:list<string>,entry?:string,type?:string,manifest?:string,artifacts?:list<string>}> $definitions
	 * The caller selects disk validation; both paths create identical ownership records.
	 *
	 * $selected: additional activation roots.
	 *
	 * @param string[] $selected
	 */
	public static function modules(array $definitions /** array<string,module_definition|array{root:string,sources:array<string,flavor>,dependencies:list<string>,entry?:string,type?:string,manifest?:string,artifacts?:list<string>}> */,
		string $entry, bool $disk = true,
		array $selected /** list<string> */ = [], string $cpp_namespace = 'App', bool $group_async_methods = false, bool $general_api = false, bool $reflection = false, bool $library = false): compilation_session
	{
		$definition = static function (string $name) use ($definitions): ?module_definition {
			$input = $definitions[$name] ?? null;
			if (!is_array($input)) return $input;
			return new module_definition($input['root'], $input['sources'], $input['dependencies'],
				$input['entry'] ?? null, $input['type'] ?? 'default', $input['manifest'] ?? null, $input['artifacts'] ?? []);
		};
		/** @var module[] $modules */
		$modules = [];
		$active = [];
		$physical = [];
		$main = self::visit_module($entry, $definition, $disk, $modules, $active, $physical, array_diff($selected, [$entry]) !== []);
		foreach ($selected as $name) {
			self::visit_module($name, $definition, $disk, $modules, $active, $physical, true);
		}
		if ($main->type !== 'default') {
			throw new \RuntimeException('Executable entry must be a default module');
		}
		if (!$library && $main->entry === null) {
			throw new \RuntimeException('Entry module requires an entry source: ' . $entry);
		}
		return new compilation_session($modules, $main, $cpp_namespace, $group_async_methods, $general_api, $reflection);
	}

	/**
	 * Resolve one module in dependency order. The boundary adapter reads only reached definitions.
	 * @param \Closure(string):?module_definition $definition
	 * @param module[] $modules
	 * @param bool[] $active
	 * @param bool[] $physical
	 */
	private static function visit_module(string $name,
		\Closure $definition,
		bool $disk, array &$modules /** array<string,module> */, array &$active /** array<string,bool> */,
		array &$physical /** array<string,bool> */, bool $qualified): module
	{
		if (isset($active[$name])) {
			throw new \RuntimeException('Module dependency cycle: ' . $name);
		}
		if (isset($modules[$name])) {
			return $modules[$name];
		}
		if ((preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D', $name) !== 1) || (($input = $definition($name)) === null)) {
			throw new \RuntimeException('Unknown or invalid module: ' . $name);
		}
		$active[$name] = true;
		$root = $disk ? realpath($input->root) : $input->root;
		if (($root === false) || (($disk) && (!is_dir($root)))) {
			throw new \RuntimeException('Source root is not a directory: ' . $input->root);
		}
		$type = $input->type;
		if (!in_array($type, ['default', 'c++'], true)) {
			throw new \RuntimeException('Unknown module type: ' . $type);
		}
		$module = new module($name, $root, $type, $input->manifest, $input->artifacts);
		foreach ($input->dependencies as $dependency) {
			if (isset($module->dependencies[$dependency])) {
				continue;
			}
			$module->dependencies[$dependency] = self::visit_module($dependency, $definition, $disk, $modules, $active, $physical, true);
		}
		foreach ($input->sources as $path => $flavor)
		{
			$path = (string) $path;
			self::require_relative($path);
			flavor::require_source_path($path, $flavor);
			$unit = new source_unit($module, $path, $flavor, $qualified || $module->dependencies !== [],
				$input->source_digests[$path] ?? null, $input->generated_paths[$path] ?? null);
			if ($disk) {
				$resolved = self::disk_path($unit);
				if (isset($physical[$resolved])) {
					throw new \RuntimeException('Duplicate physical source: ' . $path);
				}
				$physical[$resolved] = true;
			}
			$module->sources[$path] = $unit;
		}
		if (isset($input->entry)) {
			self::require_relative($input->entry);
			if (!isset($module->sources[$input->entry])) throw new \RuntimeException('Selected entry is not in the source inventory: ' . $input->entry);
			$module->entry_path = $input->entry;
		}
		unset($active[$name]);
		$modules[$name] = $module;
		return $module;
	}

	/** Lexical displacement between canonical host paths or relative artifact names. */
	public static function displacement(string $directory, string $target): string
	{
		[$from, $to] = Host_Path::relative_parts($directory, $target);
		$i = 0;
		while (isset($from[$i], $to[$i]) && $from[$i] === $to[$i]) ++$i;
		$parts = array_merge(array_fill(0, count($from) - $i, '..'), array_slice($to, $i));
		return $parts === [] ? '.' : implode('/', $parts);
	}

	/** Validate containment again at read time; module membership remains relative. */
	private static function disk_path(source_unit $unit): string
	{
		$resolved = realpath($unit->disk_path);
		if (($resolved === false) || (!is_file($resolved))
			|| !Host_Path::contains_file($unit->module->root, $resolved)) {
			throw new \RuntimeException('Source must exist within its root: ' . $unit->path);
		}
		return $resolved;
	}

	public static function load(source_unit $unit): source_file
	{
		return File_Loader::load(self::disk_path($unit), $unit->flavor, $unit->module->name . '/' . $unit->path,
			$unit->module->expressions, $unit->content_digest);
	}
}
