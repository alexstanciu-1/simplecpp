<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Validated toolchain options. Relative cache and flag paths are interpreted in the native build directory. */
final class native_toolchain_configuration
{
	/** PROPERTIES */
	public private(set) string $cxx;
	/** @var string[] */
	public private(set) array $flags /** list<string> */;
	/** @var string[] */
	public private(set) array $link_flags /** list<string> */;
	public private(set) ?string $cache;
	public private(set) string $ninja;
	public private(set) string $python;
	public private(set) int $jobs /** uint32 */;
	public private(set) string $llvm_executor;
	public private(set) ?string $llvm_executor_path = null;
	public private(set) bool $llvm_independent = false;
	public private(set) bool $runtime_2 = false;
	public private(set) ?string $runtime_text_archive = null;
	/** @var list<string> Validated, ordered source packages from the compiler installation. */
	public private(set) array $runtime_sources = [];
	public private(set) bool $runtime_2_default_collections = false;
	public private(set) bool $bootstrap = false;
	public private(set) ?string $llvm_imports;
	public private(set) ?string $sdk = null;
	/** @var array<string,mixed> Pinned family contracts selected once for this build. */
	public private(set) array $collections = [];
	/** @var array<string,array{body:string,declarations:array<string,string>,digest:string}> */
	public private(set) array $optimization = [];

	/** CONSTRUCTOR */
	/**
	 * @param string[] $flags
	 * @param string[] $link_flags
	 */
	private function __construct(string $cxx,
		array $flags /** list<string> */,
		array $link_flags /** list<string> */,
		?string $cache,
		string $ninja,
		string $python,
		int $jobs /** uint32 */, string $executor, ?string $imports)
	{
		$this->cxx = $cxx;
		$this->flags = $flags;
		$this->link_flags = $link_flags;
		$this->cache = $cache;
		$this->ninja = $ninja;
		$this->python = $python;
		$this->jobs = $jobs;
		$this->llvm_executor = $executor;
		$this->llvm_imports = $imports;
	}

	/** METHODS */
	/** One physical convention for the entire dependency walk, including failed builds. */
	public function with_storage(\Closure $compile): mixed
	{
		$locals = Generic_Policy::select_projected_locals($this->runtime_2);
		$previous = Generic_Policy::select_compact($this->runtime_2 || $this->bootstrap || $this->collections !== []);
		try {
			return $compile();
		} finally {
			Generic_Policy::select_compact($previous);
			Generic_Policy::select_projected_locals($locals);
		}
	}

	/** Verify the target before staging headers for consumers that can run the native frontend. */
	public function bind_sdk(string $facts, string $directory): void
	{
		if ($this->runtime_2) Llvm2_Target::facts($facts);
		if ($this->sdk === null) return;
		Installed_Sdk::check_layout($this->sdk, $facts);
		if ($this->llvm_independent) {
			return;
		}
		$this->flags = ['-I', Installed_Sdk::headers($this->sdk, $directory), ...$this->flags];
	}

	/** Installed runtime and collection archives can reference one another. Keep the
	 * ordered inputs and their build dependencies unique while allowing ELF rescans.
	 * @param list<string> $inputs @return list<string>
	 */
	public function link_group(array $inputs): array
	{
		return $this->sdk === null ? $inputs : ['-Wl,--start-group', ...$inputs, '-Wl,--end-group'];
	}

	/** STATIC METHODS */
	/**
	 * Validate the Runtime 2 driver inputs and select its per-build physical profile.
	 * @param mixed[] $config Decoded runtime toolchain options indexed by field.
	 */
	public static function scalar_target(array $config, bool $default_collections = false): self
	{
		require_once __DIR__ . '/../05_backend/emit_llvm_2/target.php';
		$sources = $config['runtime_sources'] ?? [];
		if (!in_array($sources, [[], ['collections'], ['collections', 'fields']], true)) throw new \RuntimeException('Unknown runtime_2 source package');
		$text_archive = array_key_exists('runtime_text_archive', $config) ? $config['runtime_text_archive'] : false;
		if (!is_bool($text_archive)) throw new \RuntimeException('Expected boolean runtime_text_archive');
		unset($config['runtime_provider'], $config['runtime_sources'], $config['runtime_text_archive']);
		if (array_diff(array_keys($config), ['cxx', 'flags', 'cache', 'jobs', 'ninja'])) {
			throw new \RuntimeException('Unexpected runtime_2 build inputs');
		}
		$result = self::from_fields($config);
		if (!preg_match('/^clang(-[0-9]+)?(\.exe)?$/D', basename($result->cxx))
			|| array_diff($result->flags, ['-O0','-O1','-O2','-O3','-Os','-Oz','-g','-g0'])) {
			throw new \RuntimeException('Expected a plain Clang IR driver and optimization or debug flags');
		}
		$result->llvm_independent = true;
		$result->runtime_2 = true;
		$result->runtime_sources = $sources;
		$result->runtime_2_default_collections = $default_collections;
		if ($text_archive && in_array($result->flags, [['-O1'], ['-O2']], true)) {
			$result->runtime_text_archive = $result->flags[0];
		}
		return $result;
	}

	/** Compile the private authored text provider with one ELF section per function and data item. */
	public static function runtime_text_publisher(string $optimization): self
	{
		$config = self::scalar_target(['cxx'=>'clang', 'flags'=>[$optimization]]);
		$config->flags = [...$config->flags, '-ffunction-sections', '-fdata-sections'];
		return $config;
	}

	/** Validate the decoded host input before publishing a reusable configuration. */
	public static function from_fields(mixed $config): native_toolchain_configuration
	{
		if (!is_array($config)) throw new \RuntimeException('Expected native toolchain configuration object');
		if (array_diff(array_keys($config), ['cxx', 'flags', 'link_flags', 'cache', 'ninja', 'python', 'jobs', 'llvm_executor',
			'llvm_executor_path', 'llvm_imports', 'llvm_independent', 'sdk']) !== []) {
			throw new \RuntimeException('Unknown native toolchain configuration field');
		}
		$flags = self::string_list($config['flags'] ?? null, 'flags');
		$link_flags = self::string_list($config['link_flags'] ?? [], 'link_flags');
		foreach ($flags as $flag) {
			if (($flag === '-include-pch') || str_starts_with($flag, '-include-pch=') || ($flag === '-fpch-preprocess')) {
				throw new \RuntimeException('Remove explicit PCH flags when using compiler-managed private headers');
			}
		}
		$jobs = $config['jobs'] ?? 4;
		if (!is_int($jobs) || ($jobs < 1) || ($jobs > 1024)) {
			throw new \RuntimeException('Native jobs must be in 1..1024');
		}
		$executor = array_key_exists('llvm_executor', $config) ? $config['llvm_executor'] : 'clang';
		if (!in_array($executor, ['clang', 'threaded'], true)) throw new \RuntimeException('Expected clang or threaded LLVM executor');
		$imports = array_key_exists('llvm_imports', $config) ? self::string($config['llvm_imports'], 'llvm_imports') : null;
		if ($imports !== null && $executor !== 'threaded') throw new \RuntimeException('LLVM imports require the threaded executor');
		$toolchain = new native_toolchain_configuration(self::string($config['cxx'] ?? null, 'cxx'), $flags, $link_flags,
			isset($config['cache']) ? self::string($config['cache'], 'cache') : null, self::string($config['ninja'] ?? 'ninja', 'ninja'),
			self::string($config['python'] ?? 'python3', 'python'), $jobs, $executor, $imports);
		if (array_key_exists('llvm_independent', $config))
		{
			if (!is_bool($config['llvm_independent'])) {
				throw new \RuntimeException('Expected boolean llvm_independent');
			}
			$toolchain->llvm_independent = $config['llvm_independent'];
			if ($toolchain->llvm_independent && !isset($config['sdk'])) {
				throw new \RuntimeException('Independent LLVM requires a pinned SDK');
			}
		}
		if ($toolchain->llvm_independent && ($executor === 'threaded')) {
			$path = self::string($config['llvm_executor_path'] ?? null, 'llvm_executor_path');
			if (!str_starts_with($path, '/') || ($imports !== null)) {
				throw new \RuntimeException('Expected absolute installed LLVM executor path without imports');
			}
			$toolchain->llvm_executor_path = $path;
		}
		elseif (array_key_exists('llvm_executor_path', $config)) {
			throw new \RuntimeException('Only independent threaded LLVM accepts llvm_executor_path');
		}
		if (array_key_exists('sdk', $config)) {
			require_once __DIR__ . '/sdk.php';
			if ($link_flags || (!$toolchain->llvm_independent && ($executor !== 'clang'))) {
				throw new \RuntimeException('Expected an isolated SDK link without custom flags and a supported executor');
			}
			$toolchain->sdk = Installed_Sdk::resolve($config['sdk']);
			$toolchain->collections = Installed_Sdk::collections($toolchain->sdk);
			$toolchain->bootstrap = Installed_Sdk::bootstrap($toolchain->sdk);
			if ($toolchain->llvm_independent && !$toolchain->bootstrap && !isset($toolchain->collections['independent'])) {
				throw new \RuntimeException('Missing independent LLVM SDK operations');
			}
			$toolchain->optimization = Installed_Sdk::optimization($toolchain->sdk, $toolchain->cxx);
		}
		return $toolchain;
	}

	private static function string(mixed $value, string $name): string
	{
		if (!is_string($value) || ($value === '') || (strpbrk($value, "\0\r\n") !== false)) {
			throw new \RuntimeException('Expected nonempty single-line string: ' . $name);
		}
		return $value;
	}

	/** Validate host configuration and manifest lists before constructing commands or graph syntax. @return string[] */
	public static function string_list(mixed $value, string $name): array /** list<string> */
	{
		if (!is_array($value) || !array_is_list($value)) {
			throw new \RuntimeException('Expected string list: ' . $name);
		}
		// Copy validated values so reference slots in PHP input cannot mutate a retained configuration.
		$strings = [];
		foreach ($value as $item) {
			$strings[] = self::string($item, $name);
		}
		return $strings;
	}
}

/** Exit status and captured streams from a completed Ninja invocation. */
final class native_process_result
{
	public private(set) int $exit_code /** int32 */;
	public private(set) string $stdout;
	public private(set) string $stderr;

	public function __construct(int $exit_code /** int32 */,
		string $stdout,
		string $stderr)
	{
		$this->exit_code = $exit_code;
		$this->stdout = $stdout;
		$this->stderr = $stderr;
	}
}

/** Graph publication or completed native build with qualification timings. */
final class native_build_report
{
	/** PROPERTIES */
	public private(set) ?string $graph;
	public private(set) ?native_process_result $process;
	public private(set) ?string $qualification;
	public private(set) ?string $qualification_key;
	public private(set) float $qualification_ms;
	public private(set) float $native_ms;
	public private(set) ?string $executable;

	/** CONSTRUCTOR */
	/** Retain the graph path or the completed process and its qualification measurements. */
	private function __construct(?string $graph,
		?native_process_result $process = null,
		?string $qualification = null,
		?string $qualification_key = null,
		float $qualification_ms = 0.0,
		float $native_ms = 0.0,
		?string $executable = null)
	{
		$this->graph = $graph;
		$this->process = $process;
		$this->qualification = $qualification;
		$this->qualification_key = $qualification_key;
		$this->qualification_ms = $qualification_ms;
		$this->native_ms = $native_ms;
		$this->executable = $executable;
	}

	/** METHODS */
	/** Preserve the host API and CLI field order. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		require_once __DIR__ . '/inspection_writer.php';
		if ($this->graph !== null) return (new inspection_writer(['graph' => $this->graph]))->fields;
		$row = new inspection_writer(['exit_code' => $this->process->exit_code, 'stdout' => $this->process->stdout, 'stderr' => $this->process->stderr,
			'qualification' => $this->qualification, 'qualification_key' => $this->qualification_key,
			'qualification_ms' => $this->qualification_ms, 'native_ms' => $this->native_ms]);
		if ($this->executable !== null) $row->field('executable', $this->executable);
		return $row->fields;
	}

	/** STATIC METHODS */
	public static function graph(string $path): self
	{
		return new self($path);
	}

	public static function completed(native_process_result $process, ?string $qualification_key, float $qualification_ms,
		float $native_ms, string $executable): self
	{
		return new self(null, $process, $qualification_key === null ? 'probe-gate' : 'in-process-cache', $qualification_key,
			$qualification_ms, $native_ms, $process->exit_code === 0 ? $executable : null);
	}
}

/** Project publication result. A rebuild carries a change map even when empty. */
final class project_build_report
{
	/** PROPERTIES */
	public private(set) string $manifest;
	public private(set) int $sources /** uint32 */;
	public private(set) int $translation_units /** uint32 */;
	public private(set) bool $rebuilt;
	/** @var string[]|null */
	public private(set) ?array $changes /** array<string,string>|null */;
	public private(set) ?native_build_report $native;
	public private(set) ?string $llvm_identity;

	/** CONSTRUCTOR */
	/**
	 * @param string[]|null $changes
	 */
	public function __construct(string $manifest,
		int $sources /** uint32 */,
		int $translation_units /** uint32 */,
		bool $rebuilt,
		?array $changes /** array<string,string>|null */ = null,
		?native_build_report $native = null, ?string $llvm_identity = null)
	{
		$this->manifest = $manifest;
		$this->sources = $sources;
		$this->translation_units = $translation_units;
		$this->rebuilt = $rebuilt;
		$this->changes = $changes;
		$this->native = $native;
		$this->llvm_identity = $llvm_identity;
	}

	/** METHODS */
	/** @return mixed[] */
	public function fields(bool $json_changes = false): array /** array<string,mixed> */
	{
		require_once __DIR__ . '/inspection_writer.php';
		$row = new inspection_writer(['manifest' => $this->manifest, 'sources' => $this->sources, 'translation_units' => $this->translation_units,
			'rebuilt' => $this->rebuilt]);
		if ($this->changes !== null) $row->field('changes', $json_changes ? (object)$this->changes : $this->changes);
		if ($this->native !== null) $row->field('native', $this->native->fields());
		return $row->fields;
	}

	public function with_native(native_build_report $native): self
	{
		return new self($this->manifest, $this->sources, $this->translation_units, $this->rebuilt, $this->changes, $native, $this->llvm_identity);
	}
}

/** Result of one successfully published resident compilation. */
final class incremental_build_report
{
	public private(set) preparation_counts $preparation;
	/** @var string[] */
	public private(set) array $emitted_sources /** list<string> */;
	public private(set) string $manifest;

	/** @param string[] $emitted_sources */
	public function __construct(preparation_counts $preparation, array $emitted_sources /** list<string> */, string $manifest)
	{
		$this->preparation = $preparation;
		$this->emitted_sources = $emitted_sources;
		$this->manifest = $manifest;
	}

	/**
	 * Collect the incremental build results for the report consumer.
	 * @return mixed[]
	 */
	public function fields(): array /** array<string,mixed> */
	{
		require_once __DIR__ . '/inspection_writer.php';
		return (new inspection_writer([
			'preparation' => ['prepared' => $this->preparation->prepared, 'reused' => $this->preparation->reused],
			'emitted_sources' => $this->emitted_sources, 'manifest' => $this->manifest,
		]))->fields;
	}
}

/** Source outcomes in a successfully published frontend generation. */
final class frontend_change_counts
{
	public int $added /** uint32 */;
	public int $changed /** uint32 */;
	public int $removed /** uint32 */;
	public int $reused /** uint32 */;

	public function __construct(int $added /** uint32 */,
		int $changed /** uint32 */,
		int $removed /** uint32 */,
		int $reused /** uint32 */)
	{
		$this->added = $added;
		$this->changed = $changed;
		$this->removed = $removed;
		$this->reused = $reused;
	}
}

/** Status reply for an absent or live service, optionally carrying one frontend publication. */
final class frontend_service_status
{
	/** PROPERTIES */
	public private(set) bool $running;
	public private(set) ?int $pid /** int32 */;
	public private(set) ?string $application;
	public private(set) ?int $idle_seconds /** uint32 */;
	public private(set) ?int $generation /** uint32 */;
	public private(set) ?string $mode;
	public private(set) ?float $frontend_ms;
	public private(set) ?int $sources /** uint32 */;
	public private(set) ?int $symbols /** uint32 */;
	public private(set) ?frontend_change_counts $counts;

	/** CONSTRUCTOR */
	/** Keep daemon identity and update statistics only when the corresponding operation supplied them. */
	public function __construct(bool $running,
		?int $pid /** int32 */ = null,
		?string $application = null,
		?int $idle_seconds /** uint32 */ = null,
		?int $generation /** uint32 */ = null,
		?string $mode = null,
		?float $frontend_ms = null,
		?int $sources /** uint32 */ = null,
		?int $symbols /** uint32 */ = null,
		?frontend_change_counts $counts = null)
	{
		$this->running = $running;
		$this->pid = $pid;
		$this->application = $application;
		$this->idle_seconds = $idle_seconds;
		$this->generation = $generation;
		$this->mode = $mode;
		$this->frontend_ms = $frontend_ms;
		$this->sources = $sources;
		$this->symbols = $symbols;
		$this->counts = $counts;
	}

	/** METHODS */
	/** Omit fields which do not apply to this command. @return mixed[] */
	public function fields(): array /** array<string,mixed> */
	{
		return $this->ordered_fields()->fields;
	}

	/** Preserve the service status field order for inspection and serialization. */
	public function ordered_fields(): inspection_writer
	{
		require_once __DIR__ . '/inspection_writer.php';
		$row = new inspection_writer(['running' => $this->running]);
		if ($this->pid === null) return $row;
		$row->field('pid', $this->pid);
		$row->field('application', $this->application);
		$row->field('idle_seconds', $this->idle_seconds);
		$row->field('generation', $this->generation);
		if ($this->counts !== null) {
			$row->field('mode', $this->mode);
			$row->field('frontend_ms', $this->frontend_ms);
			$row->field('sources', $this->sources);
			$row->field('symbols', $this->symbols);
			$row->field('counts', $this->counts);
		}
		return $row;
	}
}
