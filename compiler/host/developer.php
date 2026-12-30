<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../metadata/sdk_target.php';

require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../compiler/flavor.php';

/** Public developer commands select host defaults before entering the ordinary module pipeline. */
final class Developer_Command
{
	private const HELP = <<<'HELP'
Simple C++ developer commands
  scpp --version
  scpp new PATH
  scpp check [PROJECT]
  scpp build [PROJECT] [--release]
  scpp run [PROJECT|FILE|-] [--release] [-- ARG...]
  scpp test [PROJECT] [--release] [-- ARG...]
  scpp clean [PROJECT]
  scpp FILE|- [-- ARG...]

PROJECT defaults to the nearest module.json. Use --diagnostics=json for structured errors.
HELP;

	/** The trusted installation entry selects the runtime before command processing. @param string[] $args */
	public static function run(array $args /** list<string> */, bool $runtime_2 = false,
		?string $missing_sdk = null): int /** int32 */
	{
		if (!$args || $args === ['--help'] || $args === ['help']) {
			echo self::HELP, "\n";
			if ($runtime_2) echo "  scpp targets\n  scpp doctor\n  --target=ID selects an installed target for check, build, run or test.\n";
			return 0;
		}
		if ($args === ['--version'] || $args === ['version']) {
			$backend = $runtime_2 ? 'LLVM 2' : 'LLVM';
			$target = $runtime_2 ? Sdk_Target::descriptor()['display'] : 'x86_64-linux';
			echo "Simple C++ 0.2.0-dev\nTarget $target\nBackend $backend\n";
			return 0;
		}
		$split = array_search('--', $args, true);
		$tail = $split === false ? [] : array_splice($args, $split);
		$json = in_array('--diagnostics=json', $args, true);
		if ($runtime_2) {
			try {
				$selected = null;
				foreach ($args as $index => $argument) {
					if (!str_starts_with($argument, '--target=')) continue;
					if ($selected !== null) throw new \RuntimeException('Duplicate SDK target selection');
					$selected = substr($argument, 9);
					unset($args[$index]);
				}
				$args = array_values($args);
				if ($selected !== null && ($selected !== Sdk_Target::descriptor()['id']
					|| !in_array($args[0] ?? null, ['check', 'build', 'run', 'test', 'doctor'], true))) {
					throw new \RuntimeException('Expected an installed SDK target and a supported command. See scpp targets.');
				}
				if (!$tail && ($args === ['targets'] || $args === ['doctor'])) {
					if ($missing_sdk !== null) throw new \RuntimeException($missing_sdk);
					return self::with_host_tools(true, static fn(): int => self::inspect_target($args[0] === 'doctor'));
				}
			}
			catch (\RuntimeException|\JsonException $error) {
				Compiler_Cli::report_failure(new \RuntimeException($error->getMessage()), $json);
				return 1;
			}
		}
		$release = in_array('--release', $args, true);
		$words = array_values(array_diff($args, ['--diagnostics=json', '--release']));
		$command = array_shift($words);
		if ($command === '-' || ($command !== null && self::source($command))) {
			array_unshift($words, $command);
			$command = 'run';
		}
		$path = $words[0] ?? null;
		$exec = $command === 'run' || $command === 'test';
		if (count($words) > 1 || !in_array($command, ['build', 'check', 'run', 'test', 'clean', 'new'], true)
			|| ($tail && !$exec) || ($release && in_array($command, ['new', 'clean'], true))
			|| ($command === 'new' && $path === null)
			|| ($path !== null && str_starts_with($path, '-') && !($path === '-' && $command === 'run'))) {
			Compiler_Cli::report_failure(new \RuntimeException('Invalid arguments. See scpp --help.'), $json);
			return 2;
		}
		try {
			if ($command === 'new') {
				self::starter($path);
				return 0;
			}
			if ($runtime_2 && $exec && !Sdk_Target::native()) {
				throw new \RuntimeException('Cannot execute a foreign SDK target. Use scpp build and run the product on its target.');
			}
			if ($missing_sdk !== null && $command !== 'clean') throw new \RuntimeException($missing_sdk);
			return self::invoke($command, $path, $release ? 'release' : 'debug', array_slice($tail, 1), $runtime_2);
		}
		catch (\RuntimeException|\JsonException $error) {
			Compiler_Cli::report_failure($error instanceof \RuntimeException ? $error : new \RuntimeException($error->getMessage()), $json);
			return 1;
		}
	}

	/** Scope a packaged tool search to the compiler. Child applications inherit the caller's exact PATH.
	 * @template T
	 * @param \Closure(): T $action
	 * @return T
	 */
	private static function with_host_tools(bool $runtime_2, \Closure $action): int|string|null
	{
		$root = dirname(__DIR__, 2) . '/host-tools';
		if (!$runtime_2 || PHP_OS_FAMILY !== 'Linux' || PHP_BINARY !== "$root/bin/php") return $action();
		$bytes = @file_get_contents("$root/manifest.json");
		$checksums = @file("$root/SHA256SUMS", \FILE_IGNORE_NEW_LINES);
		$manifest = $bytes === false ? null : json_decode($bytes, true, flags: \JSON_THROW_ON_ERROR);
		if (($manifest['format'] ?? null) !== 'scpp-linux-host-tools-v1'
			|| ($manifest['machine'] ?? null) !== php_uname('m')
			|| ($manifest['php'][0] ?? null) !== PHP_VERSION
			|| $checksums === false || !in_array(hash('sha256', $bytes) . '  manifest.json', $checksums, true)) {
			throw new \RuntimeException('Expected a matching Linux host tools manifest');
		}
		if (str_contains($root, PATH_SEPARATOR)) throw new \RuntimeException('Host tools path contains a PATH separator');
		$previous = getenv('PATH');
		if (!putenv("PATH=$root/bin")) throw new \RuntimeException('Cannot select installed host tools');
		try {
			return $action();
		}
		finally {
			if (!putenv($previous === false ? 'PATH' : "PATH=$previous")) {
				throw new \RuntimeException('Cannot restore application PATH');
			}
		}
	}

	/** Report only the installed target. An embedded qualification profile is never an SDK. */
	private static function inspect_target(bool $doctor): int
	{
		$target = Sdk_Target::descriptor();
		$bytes = Sdk_Target::bytes();
		$stamp = @file_get_contents(dirname(__DIR__) . '/generated/fundamentals.json');
		$published = $stamp === false ? null : json_decode($stamp, true, flags: JSON_THROW_ON_ERROR);
		if (($published['target'] ?? null) !== hash('sha256', $bytes)
			|| ($published['sdk_target'] ?? null) !== Sdk_Target::fingerprint()) {
			throw new \RuntimeException('Republish the SDK target and generated compiler catalog together');
		}
		echo $target['id'], " ", $target['triple'], "\n";
		if (!$doctor) return 0;
		if (!Sdk_Target::buildable()) throw new \RuntimeException('SDK target has no toolchain for this host');
		require_once dirname(__DIR__) . '/boot.php';
		require_once __DIR__ . '/native_build.php';
		$clang = Native_Build::executable('clang');
		$probe = Native_Build::execute([$clang, '--target=' . $target['triple'], ...Sdk_Target::driver_flags(), '-dumpmachine'], getcwd());
		if ($probe->exit_code !== 0 || trim($probe->stdout) !== $target['triple']) {
			throw new \RuntimeException('Clang target does not match the SDK');
		}
		echo 'PHP ', PHP_VERSION, "\nClang ", $clang, "\nTarget catalog verified\n";
		return 0;
	}

	/** Dispose standalone projects after execution or failure.
	 * @param string[] $arguments
	 */
	private static function invoke(string $command, ?string $path, string $profile, array $arguments /** list<string> */, bool $runtime_2): int /** int32 */
	{
		$scratch = null;
		try {
			if ($command === 'run' && $path !== null && ($path === '-' || (self::source($path) && !is_dir($path)))) {
				$scratch = sys_get_temp_dir() . '/scpp-' . bin2hex(random_bytes(12));
				if (!@mkdir($scratch, 0700)) {
					$scratch = null;
					throw new \RuntimeException('Cannot create a temporary project. Check TMPDIR.');
				}
				$root = $scratch;
				$source = $path === '-' ? stream_get_contents(\STDIN)
					: (is_file($path) ? @file_get_contents($path) : false);
				if ($source === false) throw new \RuntimeException("Cannot read source $path");
				$file = $path === '-' ? 'stdin.phs' : basename($path);
				self::write($root, $file, $source, 'snippet');
			} else {
				$root = self::project($path);
			}
			if ($command === 'clean') {
				self::clean($root);
				if (!is_link("$root/tests") && is_file("$root/tests/module.json")) self::clean("$root/tests");
				return 0;
			}
			if ($command === 'test') {
				if (!is_file("$root/tests/module.json")) throw new \RuntimeException("Missing test project $root/tests/module.json");
				$root = self::project("$root/tests");
			}
			$product = self::with_host_tools($runtime_2,
				static fn(): ?string => self::compile($root, $profile, $command === 'check', $runtime_2));
			if ($command === 'run' || $command === 'test') return self::execute($product, $arguments, $scratch === null);
			if ($product !== null) echo $product, "\n";
			return 0;
		}
		finally {
			if ($scratch !== null) self::discard($scratch);
		}
	}

	/** Inherit all three streams and keep application arguments out of shell syntax.
	 * @param string[] $arguments
	 */
	private static function execute(string $program, array $arguments /** list<string> */, bool $replace): int /** int32 */
	{
		if (!is_file($program) || !is_executable($program)) throw new \RuntimeException('Expected an executable application.');
		if ($replace && function_exists('pcntl_exec')) {
			// A project needs no temporary cleanup and can receive signals directly.
			@pcntl_exec($program, $arguments);
			throw new \RuntimeException("Cannot execute $program");
		}
		$process = proc_open([$program, ...$arguments], [\STDIN, \STDOUT, \STDERR], $pipes);
		if (!$process) throw new \RuntimeException("Cannot execute $program");
		$status = proc_close($process);
		return $status < 0 ? 1 : $status;
	}

	/** Write ordinary explicit source inventories in a newly created directory. */
	private static function write(string $dir, string $file, string $text, string $name): void
	{
		$manifest = json_encode(['name'=>$name, 'entry'=>$file, 'general_api'=>true, 'sources'=>[$file]], \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR);
		if (@file_put_contents("$dir/$file", $text) !== strlen($text) || !@file_put_contents("$dir/module.json", "$manifest\n")) {
			throw new \RuntimeException("Cannot write project in $dir");
		}
	}

	/** Refuse an existing project even if the directory appears empty. */
	private static function starter(string $path): void
	{
		if (!@mkdir($path)) throw new \RuntimeException("Cannot create $path. Choose a new directory in a writable parent.");
		$name = basename($path);
		if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D', $name)) $name = 'app';
		self::write($path, 'main.phs', 'echo "Hello, world!\\n";' . "\nreturn 0;\n", $name);
		self::directory("$path/tests");
		self::write("$path/tests", 'main.phs', 'if (10 + 20 !== 30) { return 1; }' . "\nreturn 0;\n", 'app_tests');
		if (!@file_put_contents("$path/.gitignore", ".scpp/\nbuild/\nmodule.sources.json\n")) {
			throw new \RuntimeException("Cannot write project ignore rules in $path");
		}
		echo "Created $path\n";
	}

	/** Remove only the compiler's private tree, without following nested symlinks. */
	private static function discard(string $path): void
	{
		if (is_link($path) || !is_dir($path)) {
			if (!@unlink($path)) throw new \RuntimeException("Cannot remove $path");
			return;
		}
		foreach (new \FilesystemIterator($path) as $entry) self::discard($entry->getPathname());
		if (!@rmdir($path)) throw new \RuntimeException("Cannot remove $path");
	}

	/** Keep foreign build products and unmanaged caches untouched. */
	private static function clean(string $root): void
	{
		foreach (['debug', 'release'] as $profile) {
			$work = "$root/.scpp/$profile/compiler";
			if (is_link("$root/.scpp") || is_link(dirname($work)) || is_link($work) || is_link("$work/.scpp-owned") || !is_file("$work/.scpp-owned")) continue;
			$path = "$root/build/$profile/" . basename($root);
			if (DIRECTORY_SEPARATOR === '\\') {
				require_once __DIR__ . '/windows_publication.php';
				if (!is_link("$root/build") && !is_link(dirname($path))) Windows_Publication::clean($work, $path);
			} elseif (!is_link("$root/build") && !is_link(dirname($path)) && is_link($path)) {
				$target = "../../.scpp/$profile/compiler/native";
				if (in_array(readlink($path), [$target, "$target/program"], true) && !@unlink($path)) {
					throw new \RuntimeException("Cannot remove $path");
				}
			}
			self::discard($work);
		}
	}

	private static function source(string $path): bool
	{
		foreach (flavor::cases() as $flavor) {
			if (str_ends_with($path, '.' . $flavor->source_extension())) return true;
		}
		return false;
	}

	/** Only implicit selection walks up to a containing module. */
	private static function project(?string $path): string
	{
		$dir = realpath($path ?? '.');
		if ($dir !== false && is_file($dir) && basename($dir) === 'module.json') return dirname($dir);
		while ($dir !== false && is_dir($dir)) {
			if (is_file("$dir/module.json")) return $dir;
			if ($path !== null || dirname($dir) === $dir) break;
			$dir = dirname($dir);
		}
		throw new \RuntimeException('Cannot find module.json. Specify a project directory or use scpp new PATH.');
	}

	private static function directory(string $path): void
	{
		if (is_link($path) || (!is_dir($path) && !@mkdir($path) && !is_dir($path))) {
			throw new \RuntimeException("Expected a writable directory at $path");
		}
	}

	/** Bind the installed target, isolate profile state and expose the successful native generation. */
	private static function compile(string $root, string $profile, bool $check, bool $runtime_2): ?string
	{
		$compiler = dirname(__DIR__);
		if ($runtime_2 && (!is_readable("$compiler/generated/types/registry.php")
			|| !is_readable("$compiler/generated/bindings/entry.php"))) {
			throw new \RuntimeException('Republish the standalone runtime_2 compiler catalog');
		}
		require_once "$compiler/boot.php";
		require_once __DIR__ . '/program.php';
		require_once __DIR__ . '/native_build.php';
		$flags = $profile === 'debug' ? ['-O0', '-g'] : ['-O2'];
		if ($runtime_2) {
			$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>$flags, 'runtime_text_archive'=>$profile === 'release'],
				default_collections: true);
			$facts = Sdk_Target::path();
		} else {
			$config = Native_Build::consumer(['cxx'=>'clang++', 'flags'=>['-std=c++23', '-stdlib=libc++', ...$flags]]);
			$facts = $config->sdk . '/native-layout/facts.json';
		}
		$cache = "$root/.scpp/$profile";
		self::directory("$root/.scpp");
		self::directory($cache);
		$work = "$cache/compiler";
		if (!file_exists($work) && !is_link($work) && @mkdir($work)) {
			if (!@touch("$work/.scpp-owned")) throw new \RuntimeException("Cannot initialize $work");
		}
		if (is_link($work) || is_link("$work/.scpp-owned") || !is_file("$work/.scpp-owned")) throw new \RuntimeException("Foreign cache directory $work");
		$result = Program_Command::compile($root, $facts, "$work/generated", "$work/native", new program_options(false, []), $config, $check,
			installed_library_fields: $runtime_2);
		if ($check) return null;
		$dir = "$root/build/$profile";
		self::directory("$root/build");
		self::directory($dir);
		$path = $dir . '/' . basename($root);
		if (DIRECTORY_SEPARATOR === '\\') {
			require_once __DIR__ . '/windows_publication.php';
			return Windows_Publication::product($work, $path, $result['native']['executable'] ?? null);
		}
		$target = "../../.scpp/$profile/compiler/native" . (isset($result['native']) ? '/program' : '');
		if (is_link($path) && readlink($path) === $target) return $path;
		if (!@symlink($target, $path) && !(is_link($path) && readlink($path) === $target)) throw new \RuntimeException("Cannot publish $path. Check for an existing file.");
		return $path;
	}
}
