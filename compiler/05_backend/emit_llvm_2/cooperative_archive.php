<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolve the application-only direct task archive selected by the staged installer.
 * Stage 3 M14 validate the installed task archive against the selected execution role.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::TARGET, Responsibility::VERIFICATION)]
#[MigrationPending('M14')]
final class Llvm2_Cooperative_Archive
{
	private const string FORMAT = 'private-runtime-2-cooperative-archive-v3';

	public static function root(): string
	{
		return dirname(__DIR__, 2) . '/generated/private-cooperative';
	}

	/** Preserve a damaged receipt as a selected error for applications that use it. */
	public static function selection(): ?string
	{
		$active = self::root() . '/active';
		clearstatcache(true, $active);
		if (is_link($active)) return '';
		if (!file_exists($active)) return null;
		return @file_get_contents($active) ?: '';
	}

	/** @return array{format:string,abi:string,target:string,archive:string} */
	public static function interface(string $digest): array
	{
		return ['format' => self::FORMAT, 'abi' => Llvm2_Target::abi(),
			'target' => Llvm2_Target::facts()['triple'], 'archive' => $digest];
	}

	/** @return array{string,string} */
	public static function archive(string $pin, bool $active = true): array
	{
		if (!preg_match('/\A([a-f0-9]{64})\n\z/', $pin, $id)) {
			throw new \RuntimeException('Missing or damaged private Runtime 2 cooperative selection');
		}
		if ($active && $pin !== self::selection()) {
			throw new \RuntimeException('Private Runtime 2 cooperative selection changed, retry');
		}
		$root = self::root();
		$generation = "$root/{$id[1]}";
		$path = "$generation/interface.json";
		clearstatcache(true, $path);
		$bytes = is_link($root) || is_link($generation) || is_link($path) ? false : @file_get_contents($path);
		if ($bytes === false || hash('sha256', $bytes) !== $id[1]) {
			throw new \RuntimeException('Missing or damaged private Runtime 2 cooperative interface');
		}
		$interface = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		$digest = $interface['archive'] ?? null;
		if (!is_string($digest) || !preg_match('/\A[a-f0-9]{64}\z/', $digest) || $interface !== self::interface($digest)) {
			throw new \RuntimeException('Incompatible private Runtime 2 cooperative interface');
		}
		$archive = "$generation/$digest.a";
		clearstatcache(true, $archive);
		if (is_link($archive) || !is_file($archive) || @hash_file('sha256', $archive) !== $digest) {
			throw new \RuntimeException('Missing or stale private Runtime 2 cooperative archive');
		}
		return [$archive, $digest];
	}
}
