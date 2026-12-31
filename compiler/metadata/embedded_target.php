<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_target.php';

/** Physical target facts for the private embedded archive publisher. */
final class Embedded_Target
{
	/** Read only the trusted SDK's private smoke profile. @return array<string,string> */
	public static function binding(string $target): array
	{
		$path = dirname(__DIR__, 2) . '/runtime_2/platform/embedded.json';
		$catalog = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
		$row = $catalog['targets'][$target] ?? null;
		if (($catalog['revision'] ?? null) !== 1 || !is_array($row) || array_diff_key($row, array_flip(['triple', 'layout', 'format', 'data_model']))
			|| (array_key_exists('data_model', $row) && $row['data_model'] !== 'LLP64')
			|| !is_string($row['triple'] ?? null) || !preg_match('/^[a-z0-9_]+(?:-[a-z0-9.]+)+$/D', $row['triple'])
			|| !is_string($row['layout'] ?? null) || !preg_match('/^e-m:[eow](-[a-z0-9A-Z:]+)+$/D', $row['layout'])
			|| !isset($row['format'])
			|| $row['format'] !== ['e' => 'elf', 'o' => 'macho', 'w' => 'coff'][$row['layout'][4]]
			|| ($row['format'] === 'coff') !== isset($row['data_model'])) {
			throw new \RuntimeException('Unknown or invalid embedded target');
		}
		return $row;
	}

	/** Keep the byte sequence of the existing desktop target for its SDK fingerprint. */
	public static function bytes(?string $target): string
	{
		if ($target === null) return Sdk_Target::bytes();
		$base = file_get_contents(__DIR__ . '/linux-x86_64.json');
		if ($base === false) throw new \RuntimeException('Missing compiler target facts');
		if ($target === 'linux-x86_64') return $base;

		$binding = self::binding($target);
		$facts = json_decode($base, true, flags: JSON_THROW_ON_ERROR);
		$facts['triple'] = $binding['triple'];
		$facts['layout'] = $binding['layout'];
		if ($binding['format'] === 'coff') $facts['odr_comdat'] = true;
		if (($binding['data_model'] ?? 'LP64') === 'LLP64') {
			$facts['native_integers']['long'] = $facts['native_integers']['int'];
			$facts['fixed_integers']['int64']['native_name'] = 'long long';
			$facts['fixed_integers']['uint64']['native_name'] = 'unsigned long long';
		}
		return json_encode($facts, JSON_THROW_ON_ERROR);
	}
}
