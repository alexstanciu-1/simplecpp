<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Loads one source file into an immutable snapshot with the explicitly selected syntax flavor. */
final class File_Loader
{
	/** Read a complete source snapshot and report IO failures at the compiler boundary. */
	public static function load(string $path, flavor $flavor, ?string $logical_path = null, ?Expression_Providers $expressions = null,
		?string $content_digest = null): source_file
	{
		flavor::require_source_path($path, $flavor);
		if (!is_file($path)) {
			throw new \RuntimeException('Cannot read source file: ' . $path);
		}
		$content = @file_get_contents($path);
		if ($content === false) {
			throw new \RuntimeException('Cannot read source file: ' . $path);
		}
		if ($content_digest !== null && hash('sha256', $content) !== $content_digest) {
			throw new \RuntimeException('Installed source changed during compilation: ' . $path);
		}
		return new source_file($path, $content, $flavor, $logical_path, $expressions);
	}
}
