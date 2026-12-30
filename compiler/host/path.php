<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical compiler host paths are independent of the selected application target. */
final class Host_Path
{
	/** Keep POSIX filename bytes and the spelling of directory components. */
	private static function separators(string $path): string
	{
		return DIRECTORY_SEPARATOR === '/' ? $path : str_replace('\\', '/', $path);
	}

	/** Recognize ordinary drive and UNC roots. Device namespaces need separate qualification. */
	private static function root(string $path): string
	{
		if (DIRECTORY_SEPARATOR === '/') return str_starts_with($path, '/') ? '/' : '';
		if (preg_match('~^[A-Za-z]:/~', $path) === 1) return strtoupper($path[0]) . ':/';
		if (!str_starts_with($path, '//')) return '';
		[$server, $share] = explode('/', substr($path, 2), 3) + ['', ''];
		if (in_array($server, ['', '.', '..', '?'], true) || in_array($share, ['', '.', '..'], true)) return '';
		return "//$server/$share";
	}

	/** Drive-relative and current-drive paths depend on process state. */
	public static function is_absolute(string $path): bool
	{
		return !str_contains($path, "\0") && self::root(self::separators($path)) !== '';
	}

	/** Compare the physical path without changing its components or accepting link redirection. */
	public static function is_canonical(string $path): bool
	{
		$physical = realpath($path);
		return $physical !== false && self::separators($physical) === self::separators($path);
	}

	/** Compare two realpath results with a complete component boundary. */
	public static function contains_file(string $directory, string $file): bool
	{
		$prefix = rtrim(self::separators($directory), '/') . '/';
		return str_starts_with(self::separators($file), $prefix);
	}

	/** Split canonical physical paths or relative artifact names without traversing across volumes.
	 * @return array{list<string>,list<string>}
	 */
	public static function relative_parts(string $directory, string $target): array /** array{list<string>,list<string>} */
	{
		$directory = self::separators($directory);
		$target = self::separators($target);
		$root = self::root($directory);
		if ($root !== self::root($target)) throw new \RuntimeException('Cannot compute a relative path across roots');
		$from = trim(substr($directory, strlen($root)), '/');
		$to = trim(substr($target, strlen($root)), '/');
		return [$from === '' ? [] : explode('/', $from), $to === '' ? [] : explode('/', $to)];
	}
}
