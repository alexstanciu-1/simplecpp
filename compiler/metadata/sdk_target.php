<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the installed SDK's physical facts independently of the current application. */
final class Sdk_Target
{
	/** @return array<string,mixed> */
	public static function descriptor(): array
	{
		static $descriptor;
		if ($descriptor !== null) return $descriptor;
		$path = __DIR__ . '/installed-target.json';
		if (!file_exists($path) && !is_link($path)) {
			// A checkout and the older standalone Linux SDK predate installation receipts.
			$path = __DIR__ . '/linux-x86_64.sdk.json';
		}
		$bytes = @file_get_contents($path);
		if ($bytes === false) throw new \RuntimeException('Missing SDK target descriptor');
		$row = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		$host = $row['host'] ?? null;
		$object = $row['object'] ?? null;
		if (($row['revision'] ?? null) !== 1 || !self::identifier($row['id'] ?? null)
			|| !self::identifier($row['display'] ?? null) || !self::identifier($row['triple'] ?? null)
			|| !self::identifier($host['family'] ?? null) || !is_array($host['machines'] ?? null)
			|| !array_is_list($host['machines']) || !$host['machines'] || !array_all($host['machines'], self::identifier(...))
			|| ($object['format'] ?? null) !== 'elf' || !is_int($object['machine'] ?? null)
			|| $object['machine'] < 1 || $object['machine'] > 65535 || !self::identifier($object['emulation'] ?? null)) {
			throw new \RuntimeException('Invalid SDK target descriptor');
		}
		return $descriptor = $row;
	}

	private static function identifier(mixed $value): bool
	{
		return is_string($value) && preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', $value) === 1;
	}

	public static function path(): string
	{
		return __DIR__ . '/' . self::descriptor()['id'] . '.json';
	}

	/** Check the selected file against the installed target without changing its fingerprint. */
	public static function bytes(): string
	{
		$bytes = @file_get_contents(self::path());
		$facts = $bytes === false ? null : json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		if (($facts['triple'] ?? null) !== self::descriptor()['triple'] || ($facts['schema'] ?? null) !== 1
			|| ($facts['pointer_bytes'] ?? null) !== 8 || ($facts['char_bits'] ?? null) !== 8) {
			throw new \RuntimeException('Incompatible SDK target facts');
		}
		return $bytes;
	}

	public static function native(): bool
	{
		$host = self::descriptor()['host'];
		return PHP_OS_FAMILY === $host['family'] && in_array(php_uname('m'), $host['machines'], true);
	}
}
