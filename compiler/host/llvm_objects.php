<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A single ordinary Clang invocation. Each job writes a private object and diagnostic stream. */
final class llvm_compile_job
{
	/** PROPERTIES */
	private mixed $process /** process_handle */;
	private mixed $log /** file_handle */;
	private string $temporary;
	private string $output;

	/** CONSTRUCTOR */
	/** @param string[] $command */
	public function __construct(array $command, string $input, string $output)
	{
		$this->output = $output;
		$this->temporary = Cpp_Publication::reserve($output);
		try {
			$this->log = tmpfile();
			if (!$this->log) throw new \RuntimeException('Cannot capture Clang diagnostics');
			$this->process = proc_open([...$command, '-c', $input, '-o', $this->temporary],
				[['file', '/dev/null', 'r'], $this->log, $this->log], $pipes);
			if (!$this->process) throw new \RuntimeException('Cannot start Clang for ' . $input);
		}
		catch (\Throwable $error) {
			unlink($this->temporary);
			throw $error;
		}
	}

	/** METHODS */
	/** Join before publication or cleanup, including siblings of a failed job. */
	public function finish(Llvm_Store $store): void
	{
		try {
			$status = proc_close($this->process);
			if ($status !== 0) {
				rewind($this->log);
				throw new \RuntimeException('Clang failed (' . $status . '): ' . stream_get_contents($this->log));
			}
			$store->accept($this->temporary, $this->output);
		}
		finally {
			fclose($this->log);
			if (is_file($this->temporary)) unlink($this->temporary);
		}
	}

	/** STATIC METHODS */
	/** Run bounded groups and drain all children even if another unit fails.
	 * @param array<string,string> $dirty
	 */
	public static function batch(Llvm_Store $store, llvm_toolchain $tools, int $jobs /** uint32 */, array $dirty /** array<string,string> */): void
	{
		$command = [$tools->driver, ...$tools->flags, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir'];
		foreach (array_chunk($dirty, $jobs, true) as $group) {
			$active = [];
			$failure = null;
			try {
				foreach ($group as $input => $output) $active[] = new llvm_compile_job($command, $input, $output);
			}
			finally {
				foreach ($active as $job) {
					try {
						$job->finish($store);
					}
					catch (\Throwable $error) {
						$failure ??= $error;
					}
				}
			}
			if ($failure !== null) throw $failure;
		}
	}
}

/** Select IR objects independently of execution. Ninja owns native header watches and C++ recompilation. */
final class Llvm_Objects
{
	/** PROPERTIES */
	/** @var array<string,string> Input paths and their immutable object names in link order. */
	public private(set) array $planned = [];
	/** @var array<string,string> */
	public private(set) array $dirty = [];

	/** CONSTRUCTOR */
	/** @param array<string,mixed> $manifest */
	public function __construct(Llvm_Store $store, llvm_toolchain $tools, string $bundle, array $manifest)
	{
		foreach ($manifest['sources'] as $name) {
			$path = $bundle . '/' . $name;
			$key = llvm_toolchain::key([$tools->codegen, $path, $manifest['artifacts'][$name]]);
			$key = $tools->threaded?->imports?->plan($path, $key, $manifest['helper_calls'][$name] ?? []) ?? $key;
			$output = 'llvm-objects/' . $key . '.o';
			$this->planned[$path] = $output;
			if (!$store->reuse($output)) $this->dirty[$path] = $output;
		}
	}

	/** METHODS */
	/** Compile relocation data relative to the final executable, after the generation directory is known. */
	public function source_root(Llvm_Store $store, llvm_toolchain $tools, string $displacement): void
	{
		$bytes = $displacement . "\0";
		$literal = '\\' . implode('\\', str_split(bin2hex($bytes), 2));
		$text = '@scpp_source_root = constant [' . strlen($bytes) . ' x i8] c"' . $literal . '"' . "\n";
		$path = 'llvm-objects/source-root.ll';
		Cpp_Publication::write($path, $text);
		$output = 'llvm-objects/' . llvm_toolchain::key([$tools->codegen, $path, $text]) . '.o';
		$this->planned[$path] = $output;
		if (!$store->reuse($output)) {
			$this->dirty[$path] = $output;
		}
	}

	/** Dispatch only after the common planner has verified all reusable objects.
	 * @return array<string,float>
	 */
	public function compile(Llvm_Store $store, llvm_toolchain $tools, int $jobs /** uint32 */): array
	{
		if (!$this->dirty) return [];
		if ($tools->threaded !== null) return $tools->threaded->batch($store->accept(...), $this->dirty, $jobs);
		llvm_compile_job::batch($store, $tools, $jobs, $this->dirty);
		return [];
	}

	/** STATIC METHODS */
	/** Ninja's mutable outputs are private working files. The linker consumes verified immutable snapshots.
	 * @param string[] $sources
	 * @return string[]
	 */
	public static function cpp(Llvm_Store $store, llvm_toolchain $tools, native_toolchain_configuration $config,
		array $sources /** list<string> */, ?string $displacement = null): array /** list<string> */
	{
		$names = [];
		$graph = 'llvm-cpp/build.ninja';
		$flags = $tools->flags;
		if ($displacement !== null) $flags[] = '-DSCPP_SOURCE_ROOT_FROM_EXE=' . Cpp_String_Literals::bytes($displacement);
		$command = Native_Build::shell([$tools->driver, ...$flags]);
		$lines = ['ninja_required_version = 1.10', 'builddir = llvm-cpp', 'rule compile',
			'  command = ' . $command . ' -MD -MF $out.d -c $in -o $out',
			'  depfile = $out.d', '  deps = gcc'];
		foreach (array_unique($sources) as $source) {
			$name = 'llvm-cpp/' . hash('sha256', $source) . '.o';
			$names[] = $name;
			if (is_link($name) || is_link($name . '.sha256')) throw new \RuntimeException('Unsafe C++ output');
			if (is_file($name) && (!is_file($name . '.sha256') || file_get_contents($name . '.sha256') !== llvm_toolchain::digest($name))) {
				unlink($name);
			}
			$lines[] = 'build ' . $name . ': compile ' . Native_Build::ninja_path($source) . ' | llvm-cpp/context';
		}
		foreach (glob('llvm-cpp/*.o') as $path) {
			if (!in_array($path, $names, true) && preg_match('~^llvm-cpp/[a-f0-9]{64}\.o$~D', $path)) {
				unlink($path);
				if (is_file($path . '.sha256')) unlink($path . '.sha256');
			}
		}
		if (!$names) return [];
		$lines[] = 'build objects: phony ' . implode(' ', $names);
		Cpp_Publication::write('llvm-cpp/context', $tools->qualification);
		Cpp_Publication::write($graph, implode("\n", $lines) . "\n");
		$result = Native_Build::execute([Native_Build::executable($config->ninja), '-j', (string)$config->jobs,
			'-f', $graph, 'objects'], getcwd());
		if ($result->exit_code !== 0) throw new \RuntimeException('Native C++ compilation failed: ' . $result->stdout . $result->stderr);
		$objects = [];
		foreach ($names as $name) {
			$path = $store->snapshot($name);
			Cpp_Publication::write($name . '.sha256', $store->objects[$path]);
			$objects[] = $path;
		}
		return $objects;
	}
}
