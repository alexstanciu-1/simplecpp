<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Verified input fingerprint and output digests for a published generator directory. */
final class source_generator_state
{
	public private(set) string $key;
	/** @var string[] */
	public private(set) array $outputs /** array<string,string> */;

	/**
	 * @param string[] $outputs
	 */
	public function __construct(string $key,
		array $outputs /** array<string,string> */)
	{
		$this->key = $key;
		$this->outputs = $outputs;
	}

	/** Read one completed generation. A missing or unreadable state requires regeneration. */
	public static function read(string $path): ?self
	{
		$row = json_decode((string)@file_get_contents($path), true);
		return is_string($row['key'] ?? null) && is_array($row['outputs'] ?? null)
			? new self($row['key'], $row['outputs']) : null;
	}
}

/** Publish an application generator's complete source and metadata tree before discovery. */
final class Source_Generator
{
	/** @return list<string> Published module-relative output paths. */
	public static function run(string $root, mixed $config, ?string &$published_target): array /** list<string> */
	{
		if (!$config instanceof \stdClass || array_diff(array_keys(get_object_vars($config)), ['executable','inputs','output_dir','outputs'])
			|| !is_string($config->executable ?? null) || !is_string($config->output_dir ?? null)
			|| !preg_match('/^\.?[A-Za-z0-9_][A-Za-z0-9_.-]*$/D', $config->output_dir)
			|| in_array($config->output_dir, ['.git','.scpp','.scpp-generations'], true)) {
			throw new \RuntimeException('Invalid source generator declaration');
		}
		$installed = json_decode(getenv('SCPP_SOURCE_GENERATORS') ?: '{}', true, flags: \JSON_THROW_ON_ERROR);
		$exe = $installed[$config->executable] ?? null;
		if (!is_string($exe) || !str_starts_with($exe,'/') || !is_file($exe) || !is_executable($exe)) {
			throw new \RuntimeException('Source generator is not installed: ' . $config->executable);
		}
		$base = "$root/.scpp-generations";
		if (is_link($base)) throw new \RuntimeException('Generator cache must be a module-local directory');
		if (!is_dir($base) && !@mkdir($base, 0700) && !is_dir($base)) throw new \RuntimeException('Cannot create generator cache');
		$lock = fopen("$base/lock", 'c');
		if (!$lock || !flock($lock, \LOCK_EX)) throw new \RuntimeException('Cannot lock generator cache');
		try {
			$inputs = self::files($root, $config->inputs ?? null);
			$key = self::input_fingerprint($config, $exe, $inputs);
			$link = "$root/$config->output_dir";
			clearstatcache(true);
			$current = is_link($link) ? readlink($link) : false;
			if ($current !== false && !preg_match('~^\.scpp-generations/gen-[0-9a-f]{24}/out$~D', $current)
				|| $current === false && file_exists($link)) throw new \RuntimeException('Generator output directory is already occupied');
			$state = $current === false ? null : source_generator_state::read(dirname("$root/$current") . '/state.json');
			if ($state?->key === $key && self::intact($link, $state->outputs)) {
				$published_target = $current;
				return self::published($config->output_dir, $state->outputs);
			}
			$name = 'gen-' . bin2hex(random_bytes(12));
			$stage = "$base/$name";
			if (!mkdir("$stage/out", 0700, true)) throw new \RuntimeException('Cannot stage generated output');
			try {
				$request = "$stage/inputs.json";
				if (file_put_contents($request, json_encode(array_keys($inputs), \JSON_THROW_ON_ERROR)) === false) throw new \RuntimeException('Cannot write generator inputs');
				$process = proc_open([$exe,$request,"$stage/out"], [0=>['file','/dev/null','r'],1=>['file',"$stage/log",'a'],2=>['file',"$stage/log",'a']], $pipes, $root);
				if (!is_resource($process) || proc_close($process) !== 0) throw new \RuntimeException('Source generator failed: ' . file_get_contents("$stage/log"));
				$outputs = self::files("$stage/out", $config->outputs ?? null);
				if (self::files($root, $config->inputs) !== $inputs || self::input_fingerprint($config, $exe, $inputs) !== $key) {
					throw new \RuntimeException('Generator inputs changed during execution');
				}
				if (file_put_contents("$stage/state.json",json_encode(new source_generator_state($key, $outputs),\JSON_THROW_ON_ERROR)) === false
					|| !symlink(".scpp-generations/$name/out", "$base/$name.link") || !rename("$base/$name.link", $link)) throw new \RuntimeException('Cannot publish generator outputs');
			} catch (\Throwable $error) {
				self::discard($stage);
				if (is_link("$base/$name.link")) unlink("$base/$name.link");
				throw $error;
			}
			clearstatcache(true);
			$published_target = ".scpp-generations/$name/out";
			return self::published($config->output_dir, $outputs);
		} finally {
			fclose($lock);
		}
	}

	/** Identify the generator and its declared inputs before reuse and again before publication. @param array<string,string> $inputs */
	private static function input_fingerprint(\stdClass $config, string $exe, array $inputs /** array<string,string> */): string
	{
		return hash('sha256', serialize([$config, $exe, Project_Changes::digest($exe), $inputs]));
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
				if (!is_file($path) || !str_starts_with((string)realpath($path), "$root/")) throw new \RuntimeException("Invalid generator file: $path");
				$files[substr($path,strlen($root)+1)] = Project_Changes::digest($path);
			}
		}
		ksort($files, \SORT_STRING);
		return $files;
	}

	/** A deleted or edited published file triggers regeneration. @param array<string,string> $outputs */
	private static function intact(string $root, array $outputs /** array<string,string> */): bool
	{
		foreach ($outputs as $path => $digest) {
			if (!is_file("$root/$path") || Project_Changes::digest("$root/$path") !== $digest) return false;
		}
		return true;
	}

	/** @param array<string,string> $outputs @return list<string> */
	private static function published(string $directory, array $outputs /** array<string,string> */): array /** list<string> */
	{
		return array_map(static fn(string $path): string => "$directory/$path", array_keys($outputs));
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
