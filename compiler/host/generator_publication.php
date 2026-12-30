<?php

declare(strict_types=1);
namespace scpp\compiler;

/** POSIX generator commands run directly. One symlink exposes the complete selected tree. */
final class Generator_Publication
{
	public const string NULL_INPUT = '/dev/null';

	/** @return list<string> */
	public static function command(string $executable, bool $selector): array /** list<string> */
	{
		return is_executable($executable) ? [$executable] : [];
	}

	public static function current(string $directory): ?string
	{
		if (!is_link($directory) && !file_exists($directory)) return null;
		$target = is_link($directory) ? readlink($directory) : false;
		if ($target === false) throw new \RuntimeException('Generator output directory is already occupied');
		return $target;
	}

	public static function publish(string $directory, string $stage, string $target): void
	{
		if (!symlink($target, "$stage.link") || !rename("$stage.link", $directory)) {
			if (is_link("$stage.link")) unlink("$stage.link");
			throw new \RuntimeException('Cannot publish generator outputs');
		}
	}

	public static function source(string $path, string $target): string
	{
		return $path;
	}
}
