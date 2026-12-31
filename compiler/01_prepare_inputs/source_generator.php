<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../host/path.php';
require_once __DIR__ . '/../host/generator_publication.php';

/** Verified input fingerprint and output digests for a published generator directory. */
final class source_generator_state
{
	public private(set) string $key;
	/** @var string[] */
	public private(set) array $outputs /** array<string,string> */;
	/** @var array{generator:string,executable:string,executable_digest:string,sdk:string,inputs:array<string,string>}|null */
	public private(set) ?array $provenance;

	/**
	 * @param array<string,string> $outputs
	 * @param array{generator:string,executable:string,executable_digest:string,sdk:string,inputs:array<string,string>}|null $provenance
	 */
	public function __construct(string $key,
		array $outputs /** array<string,string> */, ?array $provenance)
	{
		$this->key = $key;
		$this->outputs = $outputs;
		$this->provenance = $provenance;
	}

	/** Read one completed generation. A missing or unreadable state requires regeneration. */
	public static function read(string $path): ?self
	{
		$row = json_decode((string)@file_get_contents($path), true);
		return is_string($row['key'] ?? null) && is_array($row['outputs'] ?? null)
			? new self($row['key'], $row['outputs'], is_array($row['provenance'] ?? null) ? $row['provenance'] : null) : null;
	}
}

/** Publish a root module generator's complete source and metadata tree before discovery. */
final class Source_Generator
{
	/** @return array<string,string> Module-relative output paths and verified content digests. */
	public static function run(string $root, mixed $config, ?string &$published_target, ?\Closure $sdk = null, bool $installed_selector = false): array /** array<string,string> */
	{
		if (!$config instanceof \stdClass || array_diff(array_keys(get_object_vars($config)), ['executable','inputs','output_dir','outputs'])
			|| !is_string($config->executable ?? null) || !is_string($config->output_dir ?? null)
			|| !preg_match('/^\.?[A-Za-z0-9_][A-Za-z0-9_.-]*$/D', $config->output_dir)
			|| in_array($config->output_dir, ['.git','.scpp','.scpp-generations'], true)) {
			throw new \RuntimeException('Invalid source generator declaration');
		}
		$exe = self::installed_executable($config->executable, $installed_selector);
		if (!is_string($exe) || !Host_Path::is_absolute($exe) || !is_file($exe)
			|| !($command = Generator_Publication::command($exe, $config->executable === 'scpp.selector'))) {
			throw new \RuntimeException('Source generator is not installed: ' . $config->executable);
		}
		$base = "$root/.scpp-generations";
		if (is_link($base)) throw new \RuntimeException('Generator cache must be a module-local directory');
		if (!is_dir($base) && !@mkdir($base, 0700) && !is_dir($base)) throw new \RuntimeException('Cannot create generator cache');
		$lock = fopen("$base/lock", 'c');
		if (!$lock || !flock($lock, \LOCK_EX)) throw new \RuntimeException('Cannot lock generator cache');
		try {
			$inputs = self::files($root, $config->inputs ?? null);
			$tool = Project_Changes::digest($exe);
			$provenance = $sdk === null ? null : [
				'generator'=>$config->executable, 'executable'=>$exe, 'executable_digest'=>$tool, 'sdk'=>$sdk(), 'inputs'=>$inputs,
			];
			$key = hash('sha256', serialize($sdk === null ? [$config, $exe, $tool, $inputs] : [$config, $provenance]));
			$link = "$root/$config->output_dir";
			clearstatcache(true);
			$current = Generator_Publication::current($link);
			if ($current !== null && !preg_match('~^\.scpp-generations/gen-[0-9a-f]{24}/out$~D', $current)) {
				throw new \RuntimeException('Generator output directory is already occupied');
			}
			$state = $current === null ? null : source_generator_state::read(dirname("$root/$current") . '/state.json');
			if ($state?->key === $key && $state->provenance === $provenance && self::intact("$root/$current", $config->outputs ?? null, $state->outputs)) {
				$published_target = $current;
				return self::published($config->output_dir, $state->outputs);
			}
			$name = 'gen-' . bin2hex(random_bytes(12));
			$stage = "$base/$name";
			if (!mkdir("$stage/out", 0700, true)) throw new \RuntimeException('Cannot stage generated output');
			try {
				$request = "$stage/inputs.json";
				if (file_put_contents($request, json_encode(array_keys($inputs), \JSON_THROW_ON_ERROR)) === false) throw new \RuntimeException('Cannot write generator inputs');
				$environment = $sdk === null ? null : array_replace(getenv(), ['SCPP_SOURCE_GENERATOR_COMPILER' => dirname(__DIR__)]);
				$process = proc_open([...$command,$request,"$stage/out"], [0=>['file',Generator_Publication::NULL_INPUT,'r'],1=>['file',"$stage/log",'a'],2=>['file',"$stage/log",'a']], $pipes, $root, $environment);
				if (!is_resource($process) || proc_close($process) !== 0) throw new \RuntimeException('Source generator failed: ' . file_get_contents("$stage/log"));
				$outputs = self::files("$stage/out", $config->outputs ?? null);
				if (self::files($root, $config->inputs) !== $inputs || Project_Changes::digest($exe) !== $tool
					|| ($sdk !== null && $sdk() !== $provenance['sdk'])) {
					throw new \RuntimeException('Generator inputs changed during execution');
				}
				if (file_put_contents("$stage/state.json",json_encode(new source_generator_state($key, $outputs, $provenance),\JSON_THROW_ON_ERROR)) === false) {
					throw new \RuntimeException('Cannot publish generator outputs');
				}
				Generator_Publication::publish($link, $stage, ".scpp-generations/$name/out");
			} catch (\Throwable $error) {
				self::discard($stage);
				throw $error;
			}
			clearstatcache(true);
			$published_target = ".scpp-generations/$name/out";
			return self::published($config->output_dir, $outputs);
		} finally {
			fclose($lock);
		}
	}

	/** Resolve the reserved SDK generator without widening the host's custom allowlist. */
	private static function installed_executable(string $name, bool $installed_selector): mixed
	{
		if ($name === 'scpp.selector') {
			$path = dirname(__DIR__, 2) . '/scpp-selector';
			return $installed_selector && Host_Path::is_canonical($path) ? $path : null;
		}
		$installed = json_decode(getenv('SCPP_SOURCE_GENERATORS') ?: '{}', true, flags: \JSON_THROW_ON_ERROR);
		return $installed[$name] ?? null;
	}

	/** Identify the installed preparation code, target facts and verified SDK selection.
	 * @param string[][] $selected Manifest digests and optional archive pins by dependency name.
	 */
	public static function sdk_identity(array $selected, ?string $facts, ?string $abi, ?string $collections): string
	{
		$compiler = dirname(__DIR__);
		$root = dirname($compiler);
		$files = [];
		foreach ([$compiler, "$root/tools/api_generator", "$root/runtime_2/collections"] as $directory) {
			if (!is_dir($directory)) continue;
			$iterator = new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS);
			$inputs = new \RecursiveCallbackFilterIterator($iterator, static function (\SplFileInfo $file): bool {
				if ($file->isDir()) return !in_array($file->getFilename(), ['tests', 'docs', 'examples', '.git'], true);
				return in_array($file->getExtension(), ['php', 'json', 'tpl', 'phs'], true);
			});
			foreach (new \RecursiveIteratorIterator($inputs) as $file) {
				$path = $file->getPathname();
				$files[substr($path, strlen($root) + 1)] = Project_Changes::digest($path);
			}
		}
		ksort($files, \SORT_STRING);
		return hash('sha256', serialize([$files, $selected, $facts === null ? null : Project_Changes::digest($facts), $abi, $collections]));
	}

	/** Expand regular file globs, allowing an empty wildcard match after the last model is removed. @return array<string,string> */
	private static function files(string $root, mixed $patterns): array /** array<string,string> */
	{
		if (!is_array($patterns) || !array_is_list($patterns)) throw new \RuntimeException('Generator paths require a list');
		$files = [];
		foreach ($patterns as $pattern) {
			if (!is_string($pattern) || $pattern === '' || str_starts_with($pattern,'/') || in_array('..',explode('/',$pattern),true)) throw new \RuntimeException('Invalid generator path');
			$matches = glob("$root/$pattern", \GLOB_NOSORT);
			if ($matches === false || $matches === [] && strpbrk($pattern,'*?[') === false) throw new \RuntimeException("Missing generator file: $pattern");
			foreach ($matches as $path) {
				if (!is_file($path) || !Host_Path::contains_file($root, (string)realpath($path))) throw new \RuntimeException("Invalid generator file: $path");
				$relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
				$files[$relative] = Project_Changes::digest($path);
			}
		}
		ksort($files, \SORT_STRING);
		return $files;
	}

	/** Verify the declared output inventory again before using a cached receipt.
	 * @param string[] $outputs Expected digest by output path.
	 */
	private static function intact(string $root, mixed $patterns, array $outputs /** array<string,string> */): bool
	{
		if (!Host_Path::is_canonical($root)) return false;
		try {
			return self::files($root, $patterns) === $outputs;
		} catch (\RuntimeException) {
			return false;
		}
	}

	/** @param array<string,string> $outputs @return array<string,string> */
	private static function published(string $directory, array $outputs /** array<string,string> */): array /** array<string,string> */
	{
		$published = [];
		foreach ($outputs as $path => $digest) $published["$directory/$path"] = $digest;
		return $published;
	}

	/** Remove only our unpublished staging tree, without following symlinks. */
	private static function discard(string $directory): void
	{
		foreach (new \FilesystemIterator($directory) as $item) {
			if ($item->isDir() && !$item->isLink()) self::discard($item->getPathname());
			else unlink($item->getPathname());
		}
		rmdir($directory);
	}
}
