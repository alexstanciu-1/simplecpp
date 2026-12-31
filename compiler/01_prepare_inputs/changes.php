<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Normalize the implementation route separately from caller visibility. */
final class Generic_Policy
{
	/** One build invocation may select the required SDK storage convention. */
	private static ?bool $compact = null;
	private static bool $projected_locals = false;

	/** Internal qualification controls. Independent of source permissions. */
	private static int $sparse = 7;

	public static function projected_locals(): bool
	{
		return self::$projected_locals;
	}

	public static function select_projected_locals(bool $enabled): bool
	{
		$previous = self::$projected_locals;
		self::$projected_locals = $enabled;
		return $previous;
	}

	public static function select_compact(?bool $required): ?bool
	{
		$previous = self::$compact;
		self::$compact = $required;
		return $previous;
	}

	/** One physical convention per build, including forced concrete calls. */
	public static function compact_buffers(): bool
	{
		return self::$compact ?? (getenv('SCPP_COMPACT_BUFFER') === '1');
	}

	public static function select_sparse(bool $guard, bool $direct, bool $borrow): void
	{
		self::$sparse = (int)$guard | ((int)$direct << 1) | ((int)$borrow << 2);
	}

	public static function sparse_guard(): bool
	{
		return (bool)(self::$sparse & 1);
	}

	public static function sparse_direct(): bool
	{
		return (bool)(self::$sparse & 2);
	}

	public static function sparse_borrow(): bool
	{
		return (bool)(self::$sparse & 4);
	}

	public static function cache_key(string $policy): string
	{
		if (self::$sparse !== 7) $policy .= '-sparse-' . self::$sparse;
		// Older projects did not include declaration-level implementation policy.
		return self::compact_buffers() ? "physical-v2-compact-$policy" : "physical-v2-$policy";
	}

	public static function route(): string
	{
		return match (getenv('SCPP_SHARED_GENERICS')) {
			false, '', '1', 'unified' => 'unified',
			default => '',
		};
	}

	/** Both project caches include the resolved visibility policy. */
	public static function current(): string
	{
		$route = self::route();
		if ($route === '') return '';
		$mode = getenv('SCPP_GENERIC_VISIBILITY') ?: 'visible';
		return 'unified-' . ($mode === 'visible' || $mode === 'inline' ? $mode : 'shared');
	}
}

/** Filesystem metadata of a complete project invocation; no per-file reuse or dependency watches. */
final class Project_Changes
{
	/**
	 * Capture one module/source representation and a separate map for remaining inputs.
	 *
	 * Return: versioned saved input state.
	 *
	 * @param string[] $optimize_functions
	 */
	public static function capture(compilation_session $session, string $facts, string $output, array $optimize_functions /** list<string> */ = []): project_input_snapshot
	{
		if ($session->type_availability->interface_digest !== null) library_package::check_target($facts, $session->runtime_2);
		clearstatcache();
		$files = [];
		$modules = [];
		$source_paths = [];
		$visited = [];
		$output_path = realpath($output);
		$excluded = $output_path === false ? null : $output_path;
		$dependency_roots = [];
		foreach ($session->modules as $module) {
			if (($module !== $session->entry) && ($module->root !== $session->entry->root)) {
				$dependency_roots[$module->root] = true;
			}
		}
		if ($session->generated_directory !== null) {
			clearstatcache(true);
			if (Generator_Publication::current($session->generated_directory) !== $session->generated_target) throw new \RuntimeException('Generator output changed during compilation; retry');
			$dependency_roots[realpath($session->generated_directory)] = true;
			$dependency_roots[realpath($session->entry->root . '/.scpp-generations')] = true;
		}
		foreach ($session->modules as $name => $module)
		{
			if ($excluded === $module->root) {
				throw new \RuntimeException('Project output must not be a module root');
			}
			if ($module === $session->entry) {
				self::scan($module->root, $files, $excluded, $visited, false, $dependency_roots);
			}
			$sources = [];
			foreach (($module === $session->entry || $session->runtime_2) ? $module->sources : [] as $unit) {
				$path = $unit->disk_path;
				self::file($path, $files);
				$sources[$unit->path] = new project_source_stamp($unit->flavor, $files[$path], null);
				$source_paths[$path] = true;
			}
			$dependencies = array_keys($module->dependencies);
			sort($dependencies, \SORT_STRING);
			ksort($sources, \SORT_STRING);
			$modules[$name] = new project_module_inputs($module->root, $module->type, $module->manifest, $module->artifacts,
				$dependencies, $sources, $module === $session->entry ? $session->generated_target : null,
				$module === $session->entry ? $module->expressions?->fingerprint : null,
				$module === $session->entry ? $session->binding_digest() : null);
			if (($module === $session->entry) && ($module->manifest !== null)) {
				self::file($module->manifest, $files);
			}
		}
		if ($session->entry->expressions !== null) {
			foreach ($session->entry->expressions->inputs as $path => $digest) {
				if (self::digest($path) !== $digest) throw new \RuntimeException('Expression provider changed during compilation; retry');
			}
		}
		foreach ($session->native_abi?->inputs ?? [] as $input) self::file($input, $files);
		self::file($facts, $files);
		self::scan(dirname(__DIR__), $files, null, $visited, true, $dependency_roots);
		$other_inputs = array_diff_key($files, $source_paths);
		ksort($other_inputs, \SORT_STRING);
		ksort($modules, \SORT_STRING);
		sort($optimize_functions, \SORT_STRING);
		return new project_input_snapshot(\PHP_VERSION, $session->entry_key(), $session->reflection, $session->type_availability->general_api,
			$session->group_async_methods, $session->cpp_namespace, $modules, $other_inputs, array_values(array_unique($optimize_functions)), Generic_Policy::cache_key(Generic_Policy::current()));
	}

	/** The read second and the preceding second are ambiguous, as are future file timestamps. */
	public static function needs_confirmation(int $mtime, int $read_started): bool
	{
		return $mtime >= $read_started - 1;
	}

	/** Confirm ambiguous source stamps on a private snapshot. @param string[][] $settled */
	public static function confirm(project_input_snapshot $state, ?project_input_snapshot $baseline,
		array &$settled /** array<string,list<string>> */, ?compilation_session $session = null): project_input_snapshot
	{
		$digests = [];
		foreach ($baseline?->modules ?? [] as $name => $module) {
			foreach ($module->sources as $path => $old) {
				if ($old->sha256 === null) continue;
				$source = $state->modules[$name]->sources[$path] ?? null;
				if ($source === null || $old->stat->mtime !== $source->stat->mtime || $old->stat->size !== $source->stat->size) continue;
				$started = time();
				$disk = $session?->modules[$name]->sources[$path]->disk_path ?? $state->modules[$name]->root . '/' . $path;
				$digests[$name][$path] = self::digest($disk);
				if (!self::needs_confirmation($source->stat->mtime, $started)) $settled[$name][] = $path;
			}
		}
		return $state->with_digests($digests);
	}

	public static function digest(string $path): string
	{
		$digest = @hash_file('sha256', $path);
		if ($digest === false) throw new \RuntimeException('Cannot read project source: ' . $path);
		return $digest;
	}

	/** Index the captured sources by absolute path for this comparison. @return project_source_identity[] */
	private static function sources(?project_input_snapshot $state): array /** array<string,project_source_identity> */
	{
		$result = [];
		foreach ($state?->modules ?? [] as $name => $module) {
			foreach ($module->sources as $relative => $source) {
				$result[$module->root . '/' . $relative] = new project_source_identity($name, $module->root,
					$module->type, (string)$relative, $source);
			}
		}
		return $result;
	}

	/** Mark active units and retain removed units until the caller completes the rebuild. @return list<source_unit> */
	public static function mark(compilation_session $session, project_input_snapshot $current,
		?project_input_snapshot $previous): array /** list<source_unit> */
	{
		$current_sources = self::sources($current);
		$previous_sources = self::sources($previous);
		foreach ($session->units() as $unit)
		{
			$path = $unit->module->root . '/' . $unit->path;
			if (!isset($current_sources[$path])) {
				continue;
			}
			$source = $current_sources[$path];
			$unit->mtime = $source->stamp->stat->mtime;
			$unit->size = $source->stamp->stat->size;
			$unit->status = !isset($previous_sources[$path]) ? change_status::added
				: (!$source->same_as($previous_sources[$path]) ? change_status::changed : change_status::none);
		}
		/** @var list<source_unit> $removed */
		$removed = [];
		foreach (array_diff_key($previous_sources, $current_sources) as $source)
		{
			$owner = $session->modules[$source->module] ?? null;
			if (($owner === null) || ($owner->root !== $source->root)) {
				$owner = new module($source->module, $source->root, $source->type);
			}
			$unit = new source_unit($owner, $source->path, $source->stamp->flavor, count($previous->modules) !== 1);
			$unit->status = change_status::removed;
			$unit->mtime = $source->stamp->stat->mtime;
			$unit->size = $source->stamp->stat->size;
			$removed[] = $unit;
		}
		return $removed;
	}

	/** Reject old/corrupt saved layouts before reconstructing removed source units. */
	public static function valid(mixed $state): bool
	{
		if ((!is_array($state)) || (($state['version'] ?? null) !== 5)
			|| (!is_string($state['php'] ?? null)) || (!is_string($state['entry'] ?? null))
			|| (!is_array($state['modules'] ?? null)) || (!is_array($state['other_inputs'] ?? null))) {
			return false;
		}
		foreach ($state['other_inputs'] as $path => $stat) {
			if ((!is_string($path)) || (!self::valid_stat($stat))) {
				return false;
			}
		}
		foreach ($state['modules'] as $name => $module)
		{
			if ((!is_string($name)) || (!is_array($module)) || (!is_string($module['root'] ?? null))
				|| (!in_array($module['type'] ?? null, ['default', 'c++'], true))
				|| (!is_array($module['dependencies'] ?? null)) || (!is_array($module['sources'] ?? null))) {
				return false;
			}
			foreach ($module['sources'] as $path => $source) {
				if (((!is_string($path)) && (!is_int($path))) || (!self::valid_stat($source))
					|| (array_key_exists('sha256', $source) && (!is_string($source['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $source['sha256'])))
					|| (!is_string($source['flavor'] ?? null)) || (flavor::tryFrom($source['flavor']) === null)) {
					return false;
				}
			}
		}
		return true;
	}

	private static function valid_stat(mixed $stat): bool
	{
		return is_array($stat) && is_int($stat['mtime'] ?? null)
			&& is_int($stat['size'] ?? null) && ($stat['size'] >= 0);
	}

	/**
	 * Scan application/compiler inputs only; declared dependency trees are excluded.
	 *
	 * $visited: scan policy + canonical directory.
	 *
	 * @param file_stat[] $files
	 * @param bool[] $visited
	 * @param bool[] $dependency_roots
	 */
	private static function scan(string $directory, array &$files /** array<string,file_stat> */,
		?string $excluded, array &$visited /** array<string,bool> */,
		bool $compiler = false, array $dependency_roots /** array<string,bool> */ = []): void
	{
		$key = ($compiler ? 'compiler:' : 'module:') . (realpath($directory) ?: $directory);
		if (isset($visited[$key])) {
			return;
		}
		$visited[$key] = true;
		$entries = scandir($directory);
		if ($entries === false) {
			throw new \RuntimeException('Cannot inspect project inputs: ' . $directory);
		}
		foreach ($entries as $entry)
		{
			if (in_array($entry, ['.', '..', '.git', '.scpp', 'module.sources.json'], true)
				|| str_starts_with($entry, '.module-sources-')) {
				continue;
			}
			$path = $directory . '/' . $entry;
			if (is_dir($path))
			{
				$canonical = realpath($path);
				if (($canonical !== false && (isset($dependency_roots[$canonical]) || $canonical === $excluded))
					|| (strtolower($entry) === 'build')
					|| (($compiler) && ($entry === 'tests'))) {
					continue;
				}
				if (is_link($path)) {
					throw new \RuntimeException('Cannot track a symlinked input directory: ' . $path);
				}
				self::scan($path, $files, $excluded, $visited, $compiler, $dependency_roots);
			}
			elseif (is_file($path) && (!$compiler || pathinfo($path, \PATHINFO_EXTENSION) === 'php'
				|| $path === dirname(__DIR__) . '/types/sdk_roles.json')) {
				self::file($path, $files);
			}
		}
	}

	/**
	 * Capture one required input stamp, rejecting missing or unreadable files.
	 *
	 * @param file_stat[] $files
	 */
	private static function file(string $path, array &$files /** array<string,file_stat> */): void
	{
		if (isset($files[$path])) {
			return;
		}
		$stat = file_stat::read($path);
		if ($stat === null) {
			throw new \RuntimeException('Cannot stat project input: ' . $path);
		}
		$files[$path] = $stat;
	}
}
