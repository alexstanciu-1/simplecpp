<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publishes one complete generated text artifact through a staged file and atomic rename. */
final class Cpp_Publication
{
	/** Preserve identical text; commit-marker writes can skip the extra content read. */
	public static function write(string $path, string $text, bool $compare_existing = true): void
	{
		$temporary = self::stage($path, $text, $compare_existing);
		if ($temporary === null) return;
		try {
			self::replace($temporary, $path);
		}
		finally {
			if (is_file($temporary)) unlink($temporary);
		}
	}

	/** Caller owns the complete staged file on return. Null means the final file is already identical. */
	public static function stage(string $path, string $text, bool $compare_existing = true): ?string
	{
		if ($compare_existing && is_file($path) && !is_link($path) && (file_get_contents($path) === $text)) {
			return null;
		}
		$directory = dirname($path);
		if ((!is_dir($directory)) && (!@mkdir($directory, 0777, true)) && !is_dir($directory)) {
			throw new \RuntimeException('Cannot create output directory: ' . $directory);
		}
		$temporary = self::reserve($path);
		try {
			if (@file_put_contents($temporary, $text) !== strlen($text)) {
				throw new \RuntimeException('Cannot write complete C++ output: ' . $path);
			}
			return $temporary;
		}
		catch (\Throwable $error) {
			@unlink($temporary);
			throw $error;
		}
	}

	/** Keep temporary files on the same filesystem as their destination. */
	public static function reserve(string $path): string
	{
		$directory = realpath(dirname($path));
		if ($directory === false) {
			throw new \RuntimeException('Cannot resolve output directory: ' . dirname($path));
		}
		$temporary = @tempnam($directory, '.scpp-entry-');
		if ($temporary === false) {
			throw new \RuntimeException('Cannot create output staging file: ' . $path);
		}
		if (dirname($temporary) !== $directory) {
			@unlink($temporary);
			throw new \RuntimeException('Cannot stage output in its destination directory: ' . $path);
		}
		return $temporary;
	}

	public static function replace(string $from, string $to): void
	{
		if (!@rename($from, $to)) throw new \RuntimeException('Cannot publish C++ output: ' . $to);
	}

	/** Caller holds the exclusive bundle reservation. Commit the manifest last and undo failed replacements.
	 * @param array<string,string> $staged
	 * @param string[] $withdrawn
	 */
	public static function commit(string $manifest, string $text, array &$staged /** array<string,string> */,
		array $withdrawn /** list<string> */): void
	{
		$backups = [];
		$undo = [];
		try {
			$manifest_stage = self::stage($manifest, $text, false);
			$targets = array_merge(array_keys($staged), $withdrawn);
			$staged[$manifest] = $manifest_stage;
			foreach ($targets as $target) {
				if (is_file($target)) {
					$backup = self::reserve($target);
					$backups[$target] = $backup;
					self::replace($target, $backup);
					$undo[$target] = $backup;
				}
				if (isset($staged[$target])) {
					self::replace($staged[$target], $target);
					$undo[$target] ??= null;
					unset($staged[$target]);
				}
			}
			self::replace($manifest_stage, $manifest);
			unset($staged[$manifest]);
		}
		catch (\Throwable $error) {
			$failed = [];
			foreach (array_reverse($undo, true) as $target => $backup) {
				$restored = $backup === null ? @unlink($target) : @rename($backup, $target);
				if (!$restored) {
					$failed[] = $backup ?? $target;
					unset($backups[$target]); // Preserve a backup when rollback could not restore it.
				}
			}
			if ($failed !== []) {
				throw new \RuntimeException('Cannot roll back program bundle: ' . implode(', ', $failed), previous: $error);
			}
			throw $error;
		}
		finally {
			foreach ($backups as $temporary) {
				if (is_file($temporary)) @unlink($temporary);
			}
		}
	}
}
