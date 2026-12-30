<?php

declare(strict_types=1);
namespace scpp\compiler;

/** An installed Windows SDK selects immutable output trees without symlink privileges. */
final class Generator_Publication
{
	public const string NULL_INPUT = 'NUL';
	private const string POINTER = '.scpp-current';

	/** @return list<string> */
	public static function command(string $executable, bool $selector): array /** list<string> */
	{
		if ($selector) return [PHP_BINARY, '-n', $executable];
		return is_executable($executable) ? [$executable] : [];
	}

	public static function current(string $directory): ?string
	{
		if (!is_link($directory) && !file_exists($directory)) return null;
		$pointer = $directory . '/' . self::POINTER;
		if (!Host_Path::is_canonical($directory) || !is_dir($directory) || !Host_Path::is_canonical($pointer)
			|| !is_file($pointer) || ($target = @file_get_contents($pointer)) === false) {
			throw new \RuntimeException('Generator output directory is already occupied');
		}
		return $target;
	}

	/** The first publication installs a complete directory. Replacements switch only its owned file. */
	public static function publish(string $directory, string $stage, string $target): void
	{
		$first = self::current($directory) === null;
		$scratch = "$stage/selection";
		$pointer = $scratch . '/' . self::POINTER;
		if (!mkdir($scratch) || file_put_contents($pointer, $target) !== strlen($target)
			|| !($first ? rename($scratch, $directory) : rename($pointer, $directory . '/' . self::POINTER))) {
			throw new \RuntimeException('Cannot publish generator outputs');
		}
		if (!$first) @rmdir($scratch);
	}

	/** Only the physical source path follows the selected tree. The logical name stays stable. */
	public static function source(string $path, string $target): string
	{
		return $target . substr($path, strpos($path, '/'));
	}
}
