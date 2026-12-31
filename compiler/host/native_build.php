<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/qualification.php';
require_once __DIR__ . '/path.php';

/** Owns the bounded Linux native-build invocation: bundle inputs, toolchain, qualification gate and Ninja. */
final class Native_Build
{
	private const CONTEXT_STAMP = '.scpp-native-context';

	/** Check selected prebuilt dependencies before preparing application source. */
	public static function check_dependencies(compilation_session $session): void
	{
		$runtime = dirname(__DIR__, 2) . '/runtime';
		foreach ($session->modules as $module) {
			if ($module === $session->entry) continue;
			$filesystem = $module->manifest === $runtime . '/filesystem.module.json';
			$setup = 'Run cmake --preset default -DSCPP_ENABLE_FILESYSTEM=ON and cmake --build --preset default --target scpp_filesystem.';
			if ($filesystem && !is_file($runtime . '/generated/private/filesystem_provider.hpp')) {
				throw new \RuntimeException('The selected filesystem module has no published runtime bindings. ' . $setup);
			}
			foreach ($module->artifacts as $artifact) {
				if (!is_file($artifact)) {
					throw new \RuntimeException("Missing prebuilt artifact for $module->name: $artifact. "
						. ($filesystem ? $setup : 'Build the dependency before building the application.'));
				}
			}
		}
	}

	/** Read an explicit host configuration; relative flag operands are interpreted in the native build directory. */
	public static function configuration(string $path, bool $llvm = true): native_toolchain_configuration
	{
		$text = @file_get_contents($path);
		if ($text === false) {
			throw new \RuntimeException('Cannot read native toolchain configuration: ' . $path);
		}
		try {
			$config = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $error) {
			throw new \RuntimeException('Invalid native toolchain configuration: ' . $error->getMessage());
		}
		return self::consumer($config, $llvm);
	}

	/** Resolve only host-owned build inputs. Provider publication uses from_fields directly. */
	public static function consumer(mixed $config, bool $llvm = true): native_toolchain_configuration
	{
		if (!is_array($config)) throw new \RuntimeException('Expected native toolchain configuration object');
		if (($config['runtime_provider'] ?? null) === 'runtime_2') {
			if (!$llvm) throw new \RuntimeException('runtime_2 requires LLVM');
			return native_toolchain_configuration::scalar_target($config);
		}
		if (array_key_exists('runtime_provider', $config)) {
			if ($config['runtime_provider'] !== 'native-reference' || array_key_exists('sdk', $config)) {
				throw new \RuntimeException('Expected native-reference without an SDK override');
			}
			unset($config['runtime_provider']);
			return native_toolchain_configuration::from_fields($config);
		}
		// The production SDK publishes its native services ahead of the application.
		// Only explicit reference profiles can opt into companion generation.
		if ($llvm && !array_key_exists('llvm_independent', $config)) $config['llvm_independent'] = true;
		if (array_key_exists('sdk', $config)) return native_toolchain_configuration::from_fields($config);
		$installation = dirname(__DIR__, 2);
		$root = is_dir("$installation/sdk") || is_link("$installation/sdk")
			? "$installation/sdk" : "$installation/build/clang/standard-sdk";
		$selection = json_decode((string)@file_get_contents("$root/selection.json"), true);
		if (!is_array($selection) || array_keys($selection) !== ['sha256']) {
			throw new \RuntimeException('Missing or invalid standard SDK selection. Build scpp_standard_sdk or reinstall the SDK.');
		}
		$config['sdk'] = ['root'=>$root, 'sha256'=>$selection['sha256']];
		$toolchain = native_toolchain_configuration::from_fields($config);
		if (!$toolchain->collections) throw new \RuntimeException('Standard SDK requires the authored collection provider');
		return $toolchain;
	}

	/**
	 * Call only after successful C++ publication. A retained compiler calls this directly, with no helper process.
	 * Return native status/output, or publish only the protected graph for a standalone driver.
	 * @param mixed[]|native_toolchain_configuration $config
	 * @return mixed[]
	 */
	public static function run(string $bundle, string $directory, array|native_toolchain_configuration $config, bool $publish_only = false): array /** array<string,mixed> */
	{
		return self::report($bundle, $directory, $config, $publish_only)->fields();
	}

	/** @param mixed[]|native_toolchain_configuration $config Host configuration at the public API boundary. */
	public static function report(string $bundle, string $directory, array|native_toolchain_configuration $config, bool $publish_only = false): native_build_report
	{
		$bundle = realpath($bundle);
		if ($bundle === false) {
			throw new \RuntimeException('Missing generated bundle');
		}
		return Cpp_Bundle::with_reader($bundle, static function (bool $present) use ($bundle, $directory, $config, $publish_only): native_build_report {
			if (!$present) throw new \RuntimeException('Missing generated bundle');
			$toolchain = is_array($config) ? native_toolchain_configuration::from_fields($config) : $config;
			if ($toolchain->llvm_independent) {
				throw new \RuntimeException('Independent LLVM requires --ir-llvm');
			}
			return self::run_with_bundle($bundle, $directory, $toolchain, $publish_only);
		});
	}

	/** The reader reservation spans manifest interpretation and all Ninja reads. */
	private static function run_with_bundle(string $bundle, string $directory,
		native_toolchain_configuration $toolchain, bool $publish_only): native_build_report
	{
		$contents = Cpp_Bundle::read($bundle);
		$manifest = $contents->document;
		if ($contents->translation_units === []) {
			throw new \RuntimeException('Native build requires a published executable bundle');
		}
		$units = array_map(static fn(string $path): string => $bundle . '/' . $path, $contents->translation_units);
		$units = array_merge($units, native_toolchain_configuration::string_list($manifest['native_sources'] ?? [], 'native_sources'));
		$libraries = native_toolchain_configuration::string_list($manifest['link_inputs'] ?? [], 'link_inputs');
		foreach (array_merge($units, $libraries) as $path) {
			if (!str_starts_with($path, '/') || !is_file($path)) {
				throw new \RuntimeException('Missing absolute native input: ' . $path);
			}
		}
		$flags = $toolchain->flags;
		if (!is_dir($directory) && !@mkdir($directory, 0777, true)) {
			throw new \RuntimeException('Cannot create native build directory');
		}
		$directory = realpath($directory);
		$previous = getcwd();
		if (($directory === false) || ($previous === false) || !chdir($directory)) {
			throw new \RuntimeException('Cannot enter native build directory');
		}
		try {
			if ($contents->source_root !== null) {
				$flags[] = '-DSCPP_SOURCE_ROOT_FROM_EXE=' . Cpp_String_Literals::bytes(Program_Loader::displacement($directory, $contents->source_root));
			}
			$preambles = [];
			foreach ($manifest['shared_preambles'] ?? [] as $header => $sources) {
				if (!in_array($header, $contents->headers, true)) throw new \RuntimeException('Unknown shared preamble');
				foreach ($sources as $path) {
					if (!in_array($path, $contents->translation_units, true)) throw new \RuntimeException('Unknown preamble consumer');
					$preambles[$bundle . '/' . $path] = $bundle . '/' . $header;
				}
			}
			foreach ($manifest['partitions'] ?? [] as $source => $partition) {
				if (!isset($partition['header'])) continue;
				$plan = Cpp_Partitions::restore($partition);
				if (!$plan instanceof cpp_split_partition) throw new \RuntimeException('Invalid partition plan');
				$header = $plan->header;
				if (!in_array($header, $contents->headers, true)) throw new \RuntimeException('Unknown partition header');
				foreach ([$manifest['sources'][$source], ...$plan->files] as $path) {
					if ($path !== $header && $path !== $plan->locations && in_array($path, $contents->translation_units, true)) {
						$preambles[$bundle . '/' . $path] = $bundle . '/' . $header;
					}
				}
			}
			return self::build($units, $libraries, $flags, $toolchain, $directory, $publish_only, $preambles);
		}
		finally {
			chdir($previous);
		}
	}

	/** Build the graph using the same options for qualification and Ninja.
	 * @param string[] $preambles
	 * @param string[] $units
	 * @param string[] $libraries
	 * @param string[] $flags
	 */
	private static function build(array $units /** list<string> */, array $libraries /** list<string> */,
		array $flags /** list<string> */, native_toolchain_configuration $config,
		string $directory, bool $publish_only, array $preambles /** array<string,string> */): native_build_report
	{
		$cxx = self::executable($config->cxx);
		$ninja = self::executable($config->ninja);
		$python = $config->python;
		$link_flags = $config->link_flags;
		$cache = $config->cache ?? $directory . '/qualification';
		if (!str_starts_with($cache, '/')) {
			$cache = $directory . '/' . $cache;
		}
		$probe = [$python, '-B', dirname(__DIR__, 2) . '/tools/layout_probe/qualification.py', '--cxx', $cxx, '--cache', $cache,
			'--context-stamp', self::CONTEXT_STAMP];
		foreach ($flags as $flag) {
			$probe[] = '--flag=' . $flag;
		}
		foreach ($link_flags as $flag) {
			$probe[] = '--link-flag=' . $flag;
		}
		$gate = 'build ' . self::CONTEXT_STAMP . ': qualify force-qualification';
		$lines = ['ninja_required_version = 1.10', 'rule qualify', '  command = ' . self::shell($probe),
			'  restat = 1', 'build force-qualification: phony', $gate, 'rule compile',
			'  command = ' . self::shell([$cxx, ...$flags]) . ' -MD -MF $out.d -c $in -o $out',
			'  depfile = $out.d', '  deps = gcc', 'rule link',
			'  command = ' . self::shell([$cxx, ...$flags]) . ' ' . implode(' ', $config->link_group(['$in'])) . ' ' . self::shell($link_flags) . ' -o $out'];
		$pch_files = [];
		if ($preambles !== [] && preg_match('/^clang(?:\+\+)?(?:-[0-9.]+)?$/D', basename($cxx))) {
			$command = self::shell([$cxx, ...$flags]);
			array_push($lines, 'rule precompile', '  command = ' . $command . ' -MD -MF $out.d -x c++-header $in -o $out',
				'  depfile = $out.d', '  deps = gcc', 'rule compile_part',
				'  command = ' . $command . ' -include-pch $pch -MD -MF $out.d -c $in -o $out',
				'  depfile = $out.d', '  deps = gcc');
			foreach (array_unique($preambles) as $header) {
				$name = 'preamble-' . hash('sha256', $header) . '.pch';
				$pch_files[$header] = $name;
				$lines[] = 'build ' . $name . ': precompile ' . self::ninja_path($header) . ' | ' . self::CONTEXT_STAMP;
			}
		}
		$objects = [];
		foreach (array_unique($units) as $unit) {
			$obj = 'unit-' . hash('sha256', $unit) . '.o';
			$objects[] = $obj;
			$pch = $pch_files[$preambles[$unit] ?? ''] ?? null;
			if ($pch !== null) {
				$lines[] = 'build ' . $obj . ': compile_part ' . self::ninja_path($unit) . ' | ' . $pch . ' ' . self::CONTEXT_STAMP;
				$lines[] = '  pch = ' . $pch;
				continue;
			}
			$lines[] = 'build ' . $obj . ': compile ' . self::ninja_path($unit) . ' | ' . self::CONTEXT_STAMP;
		}
		$lines[] = 'build program: link ' . implode(' ', $objects)
			. ' ' . implode(' ', array_map(self::ninja_path(...), $libraries)) . ' | ' . self::CONTEXT_STAMP;
		$lines[] = 'default program';
		// Standalone readers compare the ordered manifest inputs while holding both locks.
		// ninja_path above rejects embedded line breaks in every recorded path.
		$inputs = "# scpp build inputs v1\n";
		foreach ($units as $path) {
			$inputs .= "# source " . strlen($path) . " " . $path . "\n";
		}
		foreach ($libraries as $path) {
			$inputs .= "# library " . strlen($path) . " " . $path . "\n";
		}
		$graph = $inputs . "# end inputs\n" . implode("\n", $lines) . "\n";
		// Serializes publication and invocation for this build directory, including cold qualification.
		$lock = fopen($directory . '/.scpp-native.lock', 'c');
		if (($lock === false) || !flock($lock, \LOCK_EX)) {
			throw new \RuntimeException('Cannot lock native build directory');
		}
		$temporary = null;
		try
		{
			if (is_link('llvm-current') || is_link('program')) throw new \RuntimeException('Use a dedicated C++ build directory');
			Cpp_Publication::write($directory . '/build.ninja', $graph);
			if ($publish_only) {
				return native_build_report::graph($directory . '/build.ninja');
			}
			$start = hrtime(true);
			$key = Qualification_Cache::lookup($cxx, $flags, $link_flags, $cache);
			$lookup_ms = (hrtime(true) - $start) / 1e6;
			$invocation = 'build.ninja';
			if ($key !== null)
			{
				Cpp_Publication::write($directory . '/' . self::CONTEXT_STAMP, $key . "\n");
				$temporary = tempnam($directory, '.scpp-qualified-');
				if ($temporary === false) {
					throw new \RuntimeException('Cannot create qualified invocation');
				}
				Cpp_Publication::write($temporary, str_replace($gate . "\n", 'build ' . self::CONTEXT_STAMP . ": phony\n", $graph));
				$invocation = $temporary;
			}
			$start = hrtime(true);
			$result = self::execute([$ninja, '-j', (string) $config->jobs, '-f', $invocation], $directory);
			return native_build_report::completed($result, $key, $lookup_ms, (hrtime(true) - $start) / 1e6, $directory . '/program');
		}
		finally {
			if (is_string($temporary) && is_file($temporary)) {
				unlink($temporary);
			}
			fclose($lock);
		}
	}

	/** Files capture both streams without pipe deadlocks. @param string[] $command */
	public static function execute(array $command /** list<string> */, string $directory, ?string $input = null): native_process_result
	{
		$out = tmpfile();
		$err = tmpfile();
		if (($out === false) || ($err === false)) {
			throw new \RuntimeException('Cannot capture native build output');
		}
		try
		{
			$stdin = ['null'];
			if ($input !== null) {
				$stdin = tmpfile();
				if (!$stdin || fwrite($stdin, $input) !== strlen($input) || !rewind($stdin)) {
					throw new \RuntimeException('Cannot stage native request');
				}
			}
			$process = proc_open($command, [0 => $stdin, 1 => $out, 2 => $err], $pipes, $directory);
			if (!is_resource($process)) {
				throw new \RuntimeException('Cannot launch native build command');
			}
			$status = proc_close($process);
			rewind($out);
			rewind($err);
			$stdout = stream_get_contents($out);
			$stderr = stream_get_contents($err);
			if ($stdout === false || $stderr === false) throw new \RuntimeException('Cannot read native build output');
			return new native_process_result($status, $stdout, $stderr);
		}
		finally {
			if (is_resource($stdin)) fclose($stdin);
			fclose($out);
			fclose($err);
		}
	}

	/** Resolve executable spelling without invoking which/version tools and without collapsing symlink identity. */
	public static function executable(string $name): string
	{
		$windows = DIRECTORY_SEPARATOR === '\\';
		$explicit = str_contains($name, '/') || ($windows && strpbrk($name, '\\:') !== false);
		$paths = $explicit ? [''] : explode(PATH_SEPARATOR, getenv('PATH') ?: '');
		$suffixes = [''];
		if ($windows) {
			// Array-form proc_open starts native binaries directly. Never select a command script.
			if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['exe', 'com'], true)) {
				$suffixes = array_intersect(explode(';', strtolower(getenv('PATHEXT') ?: '.COM;.EXE')), ['.exe', '.com']);
			}
		}
		foreach ($paths as $directory) {
			if ($windows) $directory = trim($directory, '"');
			$base = $explicit ? $name : ($directory === '' ? '.' : $directory) . '/' . $name;
			if ($windows) $base = str_replace('\\', '/', $base);
			if (!Host_Path::is_absolute($base)) {
				if ($windows && (str_starts_with($base, '/') || str_contains($base, ':'))) continue;
				$base = getcwd() . '/' . $base;
			}
			foreach ($suffixes as $suffix) {
				$path = $base . $suffix;
				clearstatcache(true, $path);
				if (!is_file($path) || !is_executable($path)) continue;
				if ($windows) return str_replace('\\', '/', $path);
				return '/' . implode('/', array_filter(explode('/', $path),
					static fn(string $part): bool => ($part !== '') && ($part !== '.')));
			}
		}
		throw new \RuntimeException('Native executable not found: ' . $name);
	}

	/** @param string[] $arguments */
	public static function shell(array $arguments /** list<string> */): string
	{
		return str_replace('$', '$$', implode(' ', array_map('escapeshellarg', $arguments)));
	}

	/** Escape literal dollars first so Ninja interprets the prefixes on spaces and colons exactly once. */
	public static function ninja_path(string $path): string
	{
		// Quotes/backslashes in input names are not round-tripped by the current Ninja/Make depfile parser.
		if (strpbrk($path, "\"'\\|\r\n\0") !== false) {
			throw new \RuntimeException('Unsupported Ninja input path spelling: ' . $path);
		}
		$path = str_replace('$', '$$', $path);
		$path = str_replace(' ', '$ ', $path);
		return str_replace(':', '$:', $path);
	}
}
