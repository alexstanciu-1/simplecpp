<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical target facts for the private embedded archive publisher. */
final class Embedded_Target
{
	/** Read only the trusted SDK's private LP64 smoke profile. */
	public static function binding(string $target): array
	{
		$path = dirname(__DIR__, 2) . '/runtime_2/platform/embedded.json';
		$catalog = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
		$row = $catalog['targets'][$target] ?? null;
		if (($catalog['revision'] ?? null) !== 1 || !is_array($row) || count($row) !== 3
			|| !is_string($row['triple'] ?? null) || !preg_match('/^[a-z0-9_]+(?:-[a-z0-9.]+)+$/D', $row['triple'])
			|| !is_string($row['layout'] ?? null) || !preg_match('/^e-m:[eo](-[a-z0-9A-Z:]+)+$/D', $row['layout'])
			|| !in_array($row['format'] ?? null, ['elf', 'macho'], true)) {
			throw new \RuntimeException('Unknown or invalid embedded target');
		}
		return $row;
	}

	/** Keep the byte sequence of the existing desktop target for its SDK fingerprint. */
	public static function bytes(?string $target): string
	{
		$base = file_get_contents(__DIR__ . '/linux-x86_64.json');
		if ($base === false) throw new \RuntimeException('Missing compiler target facts');
		if ($target === null || $target === 'linux-x86_64') return $base;

		['triple' => $triple, 'layout' => $layout] = self::binding($target);
		$facts = json_decode($base, true, flags: JSON_THROW_ON_ERROR);
		$facts['triple'] = $triple;
		$facts['layout'] = $layout;
		return json_encode($facts, JSON_THROW_ON_ERROR);
	}
}
