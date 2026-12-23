<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/program.php';
require_once __DIR__ . '/native_build.php';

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

	/** @param string[] $args */
	public static function run(array $args /** list<string> */): int /** int32 */
	{
		if (!$args || $args === ['--help'] || $args === ['help']) {
			echo self::HELP, "\n";
			return 0;
		}
		if ($args === ['--version'] || $args === ['version']) {
			echo "Simple C++ 0.2.0-dev\nTarget x86_64-linux\nBackend LLVM\n";
			return 0;
		}
		$split = array_search('--', $args, true);
		$tail = $split === false ? [] : array_splice($args, $split);
		$json = in_array('--diagnostics=json', $args, true);
		$release = in_array('--release', $args, true);
		$words = array_values(array_diff($args, ['--diagnostics=json', '--release']));
		$command = array_shift($words);
		if ($command === '-' || ($command !== null && self::source($command))) {
			array_unshift($words, $command);
			$command = 'run';
		}
		$path = $words[0] ?? null;
		if (count($words) > 1 || !in_array($command, ['build', 'check'], true) || $tail
			|| ($path !== null && str_starts_with($path, '-'))) {
			Compiler_Cli::report_failure(new \RuntimeException("Invalid arguments. See scpp --help."), $json);
			return 2;
		}
		try {
			$root = self::project($path);
			$product = self::compile($root, $release ? 'release' : 'debug', $command === 'check');
			if ($product !== null) echo $product, "\n";
			return 0;
		}
		catch (\RuntimeException $error) {
			Compiler_Cli::report_failure($error, $json);
			return 1;
		}
	}

	private static function source(string $path): bool
	{
		foreach (flavor::cases() as $flavor) {
			if (str_ends_with($path, '.' . $flavor->source_extension())) return true;
		}
		return false;
	}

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

	private static function compile(string $root, string $profile, bool $check): ?string
	{
		$flags = ['-std=c++23', '-stdlib=libc++', ...($profile === 'debug' ? ['-O0', '-g'] : ['-O2'])];
		$config = Native_Build::consumer(['cxx'=>'clang++', 'flags'=>$flags]);
		$facts = $config->sdk . '/native-layout/facts.json';
		$cache = "$root/.scpp/$profile";
		self::directory("$root/.scpp");
		self::directory($cache);
		$work = "$cache/compiler";
		if (!file_exists($work)) {
			self::directory($work);
			if (!@touch("$work/.scpp-owned")) throw new \RuntimeException("Cannot initialize $work");
		}
		if (is_link($work) || !is_file("$work/.scpp-owned")) throw new \RuntimeException("Foreign cache directory $work");
		$result = Program_Command::compile($root, $facts, "$work/generated", "$work/native", new program_options(false, []), $config, $check);
		if ($check) return null;
		$dir = "$root/build/$profile";
		self::directory("$root/build");
		self::directory($dir);
		$path = $dir . '/' . basename($root);
		$target = "../../.scpp/$profile/compiler/native" . (isset($result['native']) ? '/program' : '');
		if (is_link($path) && readlink($path) === $target) return $path;
		if (!@symlink($target, $path)) throw new \RuntimeException("Cannot publish $path. Check for an existing file.");
		return $path;
	}
}
