<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Qualify the installed IR driver and linker without reading SDK implementation sources. */
final class Llvm_Qualification
{
	private const PROBE = "define i32 @main() { ret i32 0 }\n";
	private const LAYOUT = 'e-m:e-p270:32:32-p271:32:32-p272:64:64-i64:64-i128:128-f80:128-n8:16:32:64-S128';

	/**
	 * Ask the driver for the actual jobs even on reuse. A wrapper, linker or compiler library can change in place.
	 * @return array{string,bool,string,array<string,mixed>}
	 */
	public static function qualify(llvm_toolchain $tools, string $cache, string $abi, string $linker,
		int $parallelism /** uint32 */): array /** array{string,bool,string,array<string,mixed>} */
	{
		clearstatcache(true);
		foreach (['CCC_OVERRIDE_OPTIONS', 'LD_PRELOAD'] as $name) {
			if ((string)getenv($name) !== '') {
				throw new \RuntimeException("Unsupported LLVM driver environment: $name");
			}
		}
		$runtime = str_starts_with($abi, 'runtime_2-');
		$facts = $runtime ? Llvm2_Target::facts() : null;
		$layout = $runtime ? $facts['layout'] : self::LAYOUT;
		$emulation = $runtime ? Sdk_Target::descriptor()['object']['emulation'] : 'elf_x86_64';
		$command = [$tools->driver, ...$tools->flags, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir', '-'];
		$plan = self::invoke([...$command, ...$tools->link, '-###'])->stderr;
		preg_match_all('/^ +"([^"]+)" (.*)$/m', $plan, $jobs, \PREG_SET_ORDER);
		if ((count($jobs) !== 2) || !str_contains($plan, 'clang version')
			|| !preg_match('/^Target: ([\w.-]+)$/m', $plan, $target)
			|| (!$runtime && !preg_match('/^x86_64-[\w-]+-linux-gnu$/D', $target[1]))
			|| !str_contains($jobs[0][2], '"-cc1" "-triple" "' . $target[1] . '"')
			|| !str_ends_with($jobs[0][2], '"-x" "ir" "-"') || ($jobs[1][1] !== $linker)
			|| !str_contains($jobs[1][2], '"' . $emulation . '"')) {
			throw new \RuntimeException('Expected matching Clang IR and linker jobs');
		}
		if ($runtime) {
			if ($target[1] !== $facts['triple']
				|| preg_match('/"-l(?:stdc\+\+|c\+\+|c\+\+abi)"/', $jobs[1][2])) {
				throw new \RuntimeException('Expected runtime_2 target with system C startup');
			}
		}
		// Clang chooses a new temporary object name on every dry run.
		if (!preg_match('/"-o" "([^"]+\.o)"/', $jobs[0][2], $output)) {
			throw new \RuntimeException('Missing Clang IR object output');
		}
		$libraries = self::libraries($jobs[0][1]);
		$components = self::components($tools->driver, $jobs[0][1], $libraries, $parallelism);
		$context = ['target' => $target[1], 'version' => strtok($plan, "\n"),
			'components' => $components, 'libraries' => $libraries];
		$codegen = llvm_toolchain::key(['installed-ir-v2', $abi, $components, $target[1], $layout,
			$context['version'], str_replace($output[1], '<object>', $jobs[0][2]), $tools->flags, getcwd()]);
		$key = llvm_toolchain::key([$codegen, self::PROBE, str_replace($output[1], '<object>', $plan),
			llvm_toolchain::digest($linker)]);
		$record = "$cache/llvm-ir-$key";
		if (!is_dir($cache) && !@mkdir($cache, 0777, true) && !is_dir($cache)) {
			throw new \RuntimeException('Cannot create LLVM qualification cache');
		}
		$lock = @fopen("$record.lock", 'c');
		if ($lock === false) {
			throw new \RuntimeException('Cannot open LLVM qualification lock');
		}
		try
		{
			if (!flock($lock, \LOCK_EX)) {
				throw new \RuntimeException('Cannot lock LLVM qualification record');
			}
			if (@file_get_contents($record) === $key) {
				return [$key, true, $codegen, $context];
			}
			$ir = self::invoke([...$command, '-S', '-emit-llvm', '-o', '-'])->stdout;
			if (!str_contains($ir, 'target datalayout = "' . $layout . '"')
				|| !str_contains($ir, 'target triple = "' . $target[1] . '"')) {
				throw new \RuntimeException('Incompatible LLVM IR data layout');
			}
			$binary = Cpp_Publication::reserve('llvm-probe');
			try {
				self::invoke([...$command, ...$tools->link, '-o', $binary]);
				if (!is_executable($binary) || !Llvm_Store::elf($binary, false)) {
					throw new \RuntimeException('LLVM IR probe did not produce a matching ELF executable');
				}
			}
			finally {
				if (is_file($binary)) {
					unlink($binary);
				}
			}
			Cpp_Publication::write($record, $key);
		}
		finally {
			fclose($lock);
		}
		return [$key, false, $codegen, $context];
	}

	/**
	 * Resolve the shared compiler components chosen by the system loader.
	 * @return array<string,string> Absolute paths keyed by soname.
	 */
	public static function libraries(string $binary): array /** array<string,string> */
	{
		$result = Native_Build::execute(['ldd', $binary], getcwd());
		if (str_contains($result->stdout, '=> not found')
			|| (($result->exit_code !== 0) && !str_contains($result->stderr . $result->stdout, 'not a dynamic executable'))) {
			throw new \RuntimeException('Cannot inspect LLVM compiler libraries: ' . $binary);
		}
		preg_match_all('/^\s*(lib(?:clang|LLVM)\S*) => (.+) \(0x/m', $result->stdout, $libraries);
		return array_combine($libraries[1], $libraries[2]);
	}

	/**
	 * Digest the selected tools and the shared libraries that implement IR code generation.
	 * @param array<string,string> $selected
	 * @return array<string,string>
	 */
	private static function components(string $driver, string $compiler, array $selected /** array<string,string> */,
		int $parallelism /** uint32 */): array /** array<string,string> */
	{
		$paths = [$driver => $driver, $compiler => $compiler];
		$libraries = array_values($selected);
		if (realpath($driver) !== realpath($compiler)) {
			array_push($libraries, ...array_values(self::libraries($driver)));
		}
		foreach ($libraries as $path) {
			$paths[$path] = $path;
		}
		// Aliases retain their original job names in the key. Share bytes only within this request.
		$files = [];
		$large = [];
		foreach ($paths as $name)
		{
			$path = realpath($name);
			if (!$path || !is_file($path)) {
				throw new \RuntimeException('Missing native input: ' . $name);
			}
			$paths[$name] = $path;
			if ((filesize($path) >= 1048576) && is_executable('/usr/bin/sha256sum')) {
				$large[$path] = $path;
			}
			else {
				$files[$path] ??= llvm_toolchain::digest($path);
			}
		}
		foreach (array_chunk($large, min(2, $parallelism)) as $group) {
			$files += self::digests($group);
		}
		return array_map(static fn(string $path): string => $files[$path], $paths);
	}

	/**
	 * Use the system SHA-256 implementation for large libraries. Always join all readers.
	 * @param string[] $paths
	 * @return array<string,string>
	 */
	private static function digests(array $paths /** list<string> */): array /** array<string,string> */
	{
		$active = [];
		$files = [];
		try
		{
			foreach ($paths as $path)
			{
				$process = proc_open(['/usr/bin/sha256sum'], [['file', $path, 'r'], ['pipe', 'w'], \STDERR], $pipes);
				if (!is_resource($process)) {
					throw new \RuntimeException('Cannot start SHA-256 reader');
				}
				$active[$path] = [$process, $pipes[1]];
			}
		}
		finally
		{
			foreach ($active as $path => [$process, $pipe])
			{
				$output = stream_get_contents($pipe);
				fclose($pipe);
				if ((proc_close($process) === 0) && is_string($output) && preg_match('/^([a-f0-9]{64})  -\n$/D', $output, $match)) {
					$files[$path] = $match[1];
				}
			}
		}
		if (count($files) !== count($paths)) {
			throw new \RuntimeException('Cannot digest LLVM components');
		}
		return $files;
	}

	/** @param string[] $command */
	private static function invoke(array $command /** list<string> */): native_process_result
	{
		$result = Native_Build::execute($command, getcwd(), self::PROBE);
		if ($result->exit_code !== 0) {
			throw new \RuntimeException('LLVM IR qualification failed: ' . $result->stderr);
		}
		return $result;
	}
}
