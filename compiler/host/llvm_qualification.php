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
	 * @return array{string,bool,string}
	 */
	public static function qualify(llvm_toolchain $tools, string $cache, string $abi, string $linker): array
	{
		foreach (['CCC_OVERRIDE_OPTIONS', 'LD_PRELOAD'] as $name) {
			if ((string)getenv($name) !== '') {
				throw new \RuntimeException("Unsupported LLVM driver environment: $name");
			}
		}
		$command = [$tools->driver, ...$tools->flags, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir', '-'];
		$plan = self::invoke([...$command, ...$tools->link, '-###'])->stderr;
		preg_match_all('/^ +"([^"]+)" (.*)$/m', $plan, $jobs, \PREG_SET_ORDER);
		if ((count($jobs) !== 2) || !str_contains($plan, 'clang version')
			|| !preg_match('/^Target: (x86_64-[\w-]+-linux-gnu)$/m', $plan, $target)
			|| !str_contains($jobs[0][2], '"-cc1" "-triple" "' . $target[1] . '"')
			|| !str_ends_with($jobs[0][2], '"-x" "ir" "-"') || ($jobs[1][1] !== $linker)
			|| !str_contains($jobs[1][2], '"elf_x86_64"')) {
			throw new \RuntimeException('Expected Linux x86-64 Clang IR and linker jobs');
		}
		$components = self::components($tools->driver, $jobs[0][1]);
		$codegen = llvm_toolchain::key(['installed-ir-v1', $abi, $components, $target[1], self::LAYOUT,
			strtok($plan, "\n"), $tools->flags, getcwd()]);
		// Clang chooses a new temporary object name on every dry run.
		if (!preg_match('/"-o" "([^"]+\.o)"/', $jobs[0][2], $output)) {
			throw new \RuntimeException('Missing Clang IR object output');
		}
		$key = llvm_toolchain::key([$codegen, self::PROBE, str_replace($output[1], '<object>', $plan),
			llvm_toolchain::digest($linker)]);
		$record = "$cache/llvm-ir-$key";
		$cached = @file_get_contents($record) === $key;
		if (!$cached)
		{
			$ir = self::invoke([...$command, '-S', '-emit-llvm', '-o', '-'])->stdout;
			if (!str_contains($ir, 'target datalayout = "' . self::LAYOUT . '"')
				|| !str_contains($ir, 'target triple = "' . $target[1] . '"')) {
				throw new \RuntimeException('Incompatible LLVM IR data layout');
			}
			$binary = Cpp_Publication::reserve('llvm-probe');
			try {
				self::invoke([...$command, ...$tools->link, '-o', $binary]);
				if (!is_executable($binary) || !Llvm_Store::elf($binary, false)) {
					throw new \RuntimeException('LLVM IR probe did not produce a Linux x86-64 executable');
				}
			}
			finally {
				if (is_file($binary)) {
					unlink($binary);
				}
			}
			Cpp_Publication::write($record, $key);
		}
		return [$key, $cached, $codegen];
	}

	/**
	 * Digest the selected tools and the shared libraries that implement IR code generation.
	 * @return array<string,string>
	 */
	private static function components(string $driver, string $compiler): array
	{
		$paths = [$driver => $driver, $compiler => $compiler];
		$result = Native_Build::execute(['ldd', $compiler], getcwd());
		if (($result->exit_code !== 0) && !str_contains($result->stderr . $result->stdout, 'not a dynamic executable')) {
			throw new \RuntimeException('Cannot inspect LLVM compiler libraries');
		}
		preg_match_all('/^\s*lib(?:clang|LLVM)\S* => (.+) \(0x/m', $result->stdout, $libraries);
		foreach ($libraries[1] as $path) {
			$paths[$path] = $path;
		}
		return array_map(llvm_toolchain::digest(...), $paths);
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
