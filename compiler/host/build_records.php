<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Validated toolchain options. Relative cache and flag paths are interpreted in the native build directory. */
final readonly class native_toolchain_configuration
{
	public string $cxx;
	/** @var string[] */
	public array $flags /** list<string> */;
	/** @var string[] */
	public array $link_flags /** list<string> */;
	public ?string $cache;
	public string $ninja;
	public string $python;
	public int $jobs /** uint32 */;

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
		int $jobs /** uint32 */)
	{
		$this->cxx = $cxx;
		$this->flags = $flags;
		$this->link_flags = $link_flags;
		$this->cache = $cache;
		$this->ninja = $ninja;
		$this->python = $python;
		$this->jobs = $jobs;
	}

	/** Validate the decoded host input before publishing a reusable configuration. */
	public static function from_fields(mixed $config): native_toolchain_configuration
	{
		if (!is_array($config)) throw new \RuntimeException('Expected native toolchain configuration object');
		if (array_diff(array_keys($config), ['cxx', 'flags', 'link_flags', 'cache', 'ninja', 'python', 'jobs']) !== []) {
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
		return new native_toolchain_configuration(self::string($config['cxx'] ?? null, 'cxx'), $flags, $link_flags,
			isset($config['cache']) ? self::string($config['cache'], 'cache') : null, self::string($config['ninja'] ?? 'ninja', 'ninja'),
			self::string($config['python'] ?? 'python3', 'python'), $jobs);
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
final readonly class native_process_result
{
	public int $exit_code /** int32 */;
	public string $stdout;
	public string $stderr;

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
final readonly class native_build_report
{
	/** PROPERTIES */
	public ?string $graph;
	public ?native_process_result $process;
	public ?string $qualification;
	public ?string $qualification_key;
	public float $qualification_ms;
	public float $native_ms;
	public ?string $executable;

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
final readonly class project_build_report
{
	/** PROPERTIES */
	public string $manifest;
	public int $sources /** uint32 */;
	public int $translation_units /** uint32 */;
	public bool $rebuilt;
	/** @var string[]|null */
	public ?array $changes /** array<string,string>|null */;
	public ?native_build_report $native;

	/** CONSTRUCTOR */
	/**
	 * @param string[]|null $changes
	 */
	public function __construct(string $manifest,
		int $sources /** uint32 */,
		int $translation_units /** uint32 */,
		bool $rebuilt,
		?array $changes /** array<string,string>|null */ = null,
		?native_build_report $native = null)
	{
		$this->manifest = $manifest;
		$this->sources = $sources;
		$this->translation_units = $translation_units;
		$this->rebuilt = $rebuilt;
		$this->changes = $changes;
		$this->native = $native;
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
		return new self($this->manifest, $this->sources, $this->translation_units, $this->rebuilt, $this->changes, $native);
	}
}

/** Result of one successfully published resident compilation. */
final readonly class incremental_build_report
{
	/** PROPERTIES */
	public preparation_counts $preparation;
	/** @var string[] */
	public array $emitted_sources /** list<string> */;
	public string $manifest;

	/** CONSTRUCTOR */
	/** @param string[] $emitted_sources */
	public function __construct(preparation_counts $preparation, array $emitted_sources /** list<string> */, string $manifest)
	{
		$this->preparation = $preparation;
		$this->emitted_sources = $emitted_sources;
		$this->manifest = $manifest;
	}

	/** METHODS */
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
final readonly class frontend_service_status
{
	/** PROPERTIES */
	public bool $running;
	public ?int $pid /** int32 */;
	public ?string $application;
	public ?int $idle_seconds /** uint32 */;
	public ?int $generation /** uint32 */;
	public ?string $mode;
	public ?float $frontend_ms;
	public ?int $sources /** uint32 */;
	public ?int $symbols /** uint32 */;
	public ?frontend_change_counts $counts;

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
