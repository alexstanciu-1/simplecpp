<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Qualify the macOS ARM64 IR driver, its Xcode link inputs and its thin Mach-O outputs. */
final class Llvm_Macho
{
	private const TARGET = 'arm64-apple-macosx15.0.0';
	private const LAYOUT = 'e-m:o-i64:64-i128:128-n32:64-S128';
	private const PROBE = "define i32 @main() { ret i32 0 }\n";

	/**
	 * Resolve the Apple developer selection independently of the LLVM installation.
	 * @return array{flags:string[],link:string[],linker:string}
	 */
	public static function plan(): array /** array{flags:list<string>,link:list<string>,linker:string} */
	{
		$xcrun = ['/usr/bin/xcrun', '--sdk', 'macosx'];
		$sdk = trim(self::invoke([...$xcrun, '--show-sdk-path'])->stdout);
		$linker = trim(self::invoke([...$xcrun, '--find', 'ld'])->stdout);
		if (!is_file("$sdk/SDKSettings.json") || !is_executable($linker)) {
			throw new \RuntimeException('Expected macOS developer SDK and linker');
		}
		return ['flags' => ['--target=' . self::TARGET, '-isysroot', $sdk, '--sysroot=' . $sdk],
			'link' => ['--ld-path=' . $linker], 'linker' => $linker];
	}

	/** Require a thin ARM64 Mach-O with exactly one macOS 15.0 build version. */
	public static function binary(string $path, bool $object): bool
	{
		return self::image($path, $object ? 1 : 2, null);
	}

	/** Require a versioned dylib install name and a deployment target compatible with the SDK baseline. */
	public static function library(string $path, string $name, bool $relocatable = false): bool
	{
		return self::image($path, 6, $name, $relocatable);
	}

	/** Check the Mach-O CPU, file type and load command boundaries before consuming target facts. */
	private static function image(string $path, int $type, ?string $name, bool $relocatable = false): bool
	{
		if (!is_file($path) || is_link($path)) {
			return false;
		}
		$header = @file_get_contents($path, false, null, 0, 32);
		if (($header === false) || (strlen($header) !== 32)
			|| (substr($header, 0, 16) !== pack('V4', 0xfeedfacf, 0x0100000c, 0, $type))) {
			return false;
		}
		[$count, $length] = array_values(unpack('V2', $header, 16));
		if (($length < 24) || ($length > 16777216) || ($count > intdiv($length, 8))) {
			return false;
		}
		$data = @file_get_contents($path, false, null, 32, $length);
		if (($data === false) || (strlen($data) !== $length)) {
			return false;
		}
		$offset = 0;
		$found = false;
		$identity = false;
		for ($index = 0; $index < $count; ++$index)
		{
			if (($offset + 8) > $length) {
				return false;
			}
			[$command, $size] = array_values(unpack('V2', $data, $offset));
			if (($size < 8) || (($size % 8) !== 0) || (($offset + $size) > $length)) {
				return false;
			}
			if ($command === 0x32) {
				if ($found || $size < 24) return false;
				[$platform, $minimum] = array_values(unpack('V2', $data, $offset + 8));
				if ($platform !== 1 || !$minimum || ($name === null ? $minimum !== (15 << 16) : $minimum > (15 << 16))) {
					return false;
				}
				$found = true;
			}
			if ($command === 0x0d) {
				if ($identity || $name === null || $size < 24) return false;
				$start = unpack('V', $data, $offset + 8)[1];
				if ($start < 24 || $start >= $size) return false;
				$bytes = substr($data, $offset + $start, $size - $start);
				$end = strpos($bytes, "\0");
				if ($end === false || basename(substr($bytes, 0, $end)) !== $name) return false;
				if ($relocatable && substr($bytes, 0, $end) !== "@rpath/$name") return false;
				$identity = true;
			}
			$offset += $size;
		}
		return $found && ($name === null || $identity) && ($offset === $length);
	}

	/**
	 * Check the actual Clang jobs on reuse. Keep link-only inputs out of the object key.
	 * @param string[] $flags
	 * @param string[] $link
	 * @return array{string,bool,string,array<string,mixed>}
	 */
	public static function qualify(string $driver, array $flags /** list<string> */, array $link /** list<string> */,
		string $cache, string $abi, string $linker): array /** array{string,bool,string,array<string,mixed>} */
	{
		clearstatcache(true);
		foreach (['CCC_OVERRIDE_OPTIONS', 'DYLD_INSERT_LIBRARIES', 'DYLD_LIBRARY_PATH', 'DYLD_FRAMEWORK_PATH'] as $name) {
			if ((string)getenv($name) !== '') {
				throw new \RuntimeException("Unsupported LLVM driver environment: $name");
			}
		}
		$selection = self::plan();
		$sdk = $selection['flags'][2];
		// Match the installed split jobs. Compiling and linking IR in one debug command adds dsymutil.
		$base = [$driver, ...$flags];
		$command = [...$base, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir', '-'];
		$plan = self::invoke([...$command, '-c', '-o', '/dev/null', '-###'], self::PROBE)->stderr
			. self::invoke([...$base, '/dev/null', ...$link, '-###'])->stderr;
		preg_match_all('/^ +"([^"]+)" (.*)$/m', $plan, $jobs, \PREG_SET_ORDER);
		if (($linker !== $selection['linker']) || (count($jobs) !== 2)
			|| !preg_match('/clang version 18\./', $plan)
			|| !str_contains($jobs[0][2], '"-cc1" "-triple" "' . self::TARGET . '"')
			|| !str_contains($jobs[0][2], '"-target-cpu" "apple-m1"')
			|| !str_ends_with($jobs[0][2], '"-x" "ir" "-"')
			|| !str_contains($jobs[0][2], '"-o" "/dev/null"')
			|| ($jobs[1][1] !== $linker) || !str_contains($jobs[1][2], '"-arch" "arm64"')
			|| !str_contains($jobs[1][2], '"-syslibroot" "' . $sdk . '"')
			|| !str_contains($jobs[1][2], '"/dev/null"')
			|| !str_contains($jobs[1][2], '"-lSystem"') || preg_match('/"-l(?:stdc\+\+|c\+\+|c\+\+abi)"/', $jobs[1][2])) {
			throw new \RuntimeException("Expected macOS 15 ARM64 Clang 18 IR and Xcode linker jobs\n" . $plan);
		}
		$compiler = $jobs[0][1];
		$libraries = self::libraries($compiler);
		$components = self::components([$driver, $compiler, ...array_values($libraries), "$sdk/SDKSettings.json"]);
		$context = ['target' => self::TARGET, 'version' => strtok($plan, "\n"),
			'components' => $components, 'libraries' => $libraries];
		$codegen = llvm_toolchain::key(['macos-ir-v1', $abi, self::TARGET, self::LAYOUT, $context,
			$jobs[0][2], $flags, getcwd()]);
		preg_match_all('/"([^"]+\.(?:a|dylib))"/', $jobs[1][2], $archives);
		$inputs = self::components([$linker, "$sdk/usr/lib/libSystem.tbd", ...$archives[1]]);
		$key = llvm_toolchain::key([$codegen, self::PROBE, $plan, $inputs]);
		$record = "$cache/llvm-ir-$key";
		if (!is_dir($cache) && !@mkdir($cache, 0777, true) && !is_dir($cache)) {
			throw new \RuntimeException('Cannot create macOS LLVM qualification cache');
		}
		$lock = @fopen("$record.lock", 'c');
		if ($lock === false) {
			throw new \RuntimeException('Cannot open macOS LLVM qualification lock');
		}
		try
		{
			if (!flock($lock, \LOCK_EX)) {
				throw new \RuntimeException('Cannot lock macOS LLVM qualification record');
			}
			if (@file_get_contents($record) === $key) {
				return [$key, true, $codegen, $context];
			}
			self::probe($command, $base, $link);
			Cpp_Publication::write($record, $key);
		}
		finally {
			fclose($lock);
		}
		return [$key, false, $codegen, $context];
	}

	/**
	 * Validate the IR layout and both Mach-O products before recording the qualification.
	 * @param string[] $command
	 * @param string[] $base
	 * @param string[] $link
	 */
	private static function probe(array $command /** list<string> */, array $base /** list<string> */,
		array $link /** list<string> */): void
	{
		$ir = self::invoke([...$command, '-S', '-emit-llvm', '-o', '-'], self::PROBE)->stdout;
		if (!str_contains($ir, 'target datalayout = "' . self::LAYOUT . '"')
			|| !str_contains($ir, 'target triple = "' . self::TARGET . '"')) {
			throw new \RuntimeException('Incompatible macOS LLVM IR data layout');
		}
		$file = Cpp_Publication::reserve('llvm-probe');
		try
		{
			self::invoke([...$command, '-c', '-o', $file], self::PROBE);
			if (!self::binary($file, true)) {
				throw new \RuntimeException('Expected macOS ARM64 object');
			}
			$program = Cpp_Publication::reserve('llvm-program');
			try {
				self::invoke([...$base, $file, ...$link, '-o', $program]);
				clearstatcache(true, $program);
				if (!is_executable($program) || !self::binary($program, false)) {
					throw new \RuntimeException('Expected macOS ARM64 executable');
				}
			}
			finally {
				if (is_file($program)) {
					unlink($program);
				}
			}
		}
		finally {
			if (is_file($file)) {
				unlink($file);
			}
		}
	}

	/**
	 * Resolve LLVM dylibs from the driver install and its declared run paths.
	 * @return array<string,string>
	 */
	private static function libraries(string $compiler): array /** array<string,string> */
	{
		$binary = realpath($compiler);
		if ($binary === false) {
			throw new \RuntimeException("Missing LLVM compiler: $compiler");
		}
		$loads = self::invoke(['/usr/bin/otool', '-l', $binary])->stdout;
		preg_match_all('/cmd LC_RPATH\s+cmdsize \d+\s+path (.+) \(offset /', $loads, $paths);
		preg_match_all('/\bname (\S*\blib(?:clang|LLVM)\S*\.dylib) \(offset /', $loads, $names);
		$libraries = [];
		foreach ($names[1] as $name)
		{
			$candidates = str_starts_with($name, '@rpath/') ? $paths[1] : [''];
			foreach ($candidates as $path)
			{
				$full = str_replace(['@rpath', '@loader_path', '@executable_path'],
					[$path, dirname($binary), dirname($binary)], $name);
				if (is_file($full)) {
					$libraries[$name] = $full;
					continue 2;
				}
			}
			throw new \RuntimeException("Cannot resolve LLVM library: $name");
		}
		return $libraries;
	}

	/**
	 * Hash every selected tool or library, sharing digest work for aliases in this request.
	 * @param string[] $inputs
	 * @return array<string,string>
	 */
	private static function components(array $inputs /** list<string> */): array /** array<string,string> */
	{
		$result = [];
		$digests = [];
		foreach ($inputs as $input) {
			$path = realpath($input);
			if ($path === false) {
				throw new \RuntimeException("Missing macOS LLVM input: $input");
			}
			$result[$input] = $digests[$path] ??= llvm_toolchain::digest($path);
		}
		return $result;
	}

	/** @param string[] $command */
	private static function invoke(array $command /** list<string> */, ?string $input = null): native_process_result
	{
		$result = Native_Build::execute($command, getcwd(), $input);
		if ($result->exit_code !== 0) {
			throw new \RuntimeException('macOS LLVM qualification failed: ' . $result->stderr);
		}
		return $result;
	}
}
