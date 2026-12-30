<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical target facts for the private embedded archive publisher. */
final class Embedded_Target
{
	public const array TARGETS = [
		'android-x86_64-api35' => [
			'x86_64-unknown-linux-android35',
			'e-m:e-p270:32:32-p271:32:32-p272:64:64-i64:64-i128:128-f80:128-n8:16:32:64-S128',
			'elf',
		],
		'ios-arm64-simulator' => [
			'arm64-apple-ios15.0.0-simulator',
			'e-m:o-i64:64-i128:128-n32:64-S128',
			'macho',
		],
	];

	/** Keep the byte sequence of the existing desktop target for its SDK fingerprint. */
	public static function bytes(?string $target): string
	{
		$base = file_get_contents(__DIR__ . '/linux-x86_64.json');
		if ($base === false) throw new \RuntimeException('Missing compiler target facts');
		if ($target === null || $target === 'linux-x86_64') return $base;

		[$triple, $layout] = self::TARGETS[$target] ?? throw new \RuntimeException('Unknown embedded target');
		$facts = json_decode($base, true, flags: JSON_THROW_ON_ERROR);
		$facts['triple'] = $triple;
		$facts['layout'] = $layout;
		return json_encode($facts, JSON_THROW_ON_ERROR);
	}
}
