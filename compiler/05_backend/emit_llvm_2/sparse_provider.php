<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Verify the selected installation's content-addressed checked sparse source package. */
final class Llvm2_Sparse_Provider
{
	public const string ALIAS = 'sparse-cursor';
	public const string MODULE = 'runtime-sparse-cursor';
	public const string SERVICE = 'sparse-storage';
	private const string FORMAT = 'private-runtime-2-sparse-cursor-v1';

	/** @return array{format:string,abi:string,target:string,service:string,source:string} */
	public static function interface(string $digest): array
	{
		return ['format'=>self::FORMAT, 'abi'=>Llvm2_Target::abi(), 'target'=>Llvm2_Target::facts()['triple'],
			'service'=>self::SERVICE, 'source'=>$digest];
	}

	/** Only the installed module catalog can point at this fixed publication root.
	 * @return array{string,string} Generation pin and exact source digest. */
	public static function verify(string $root): array
	{
		$manifest = self::read("$root/module.json");
		$module = json_decode($manifest, true);
		$pin = $module['publication'] ?? null;
		if (!is_string($pin) || !preg_match('/\A[a-f0-9]{64}\z/', $pin)
			|| $module !== ['name'=>self::MODULE, 'publication'=>$pin]) {
			throw new \RuntimeException('Incompatible Runtime 2 sparse cursor selection');
		}
		$generation = "$root/$pin";
		$bytes = self::read("$generation/interface.json");
		if (hash('sha256', $bytes) !== $pin) throw new \RuntimeException('Damaged Runtime 2 sparse cursor interface');
		$interface = json_decode($bytes, true);
		$digest = $interface['source'] ?? null;
		if (!is_string($digest) || !preg_match('/\A[a-f0-9]{64}\z/', $digest) || $interface !== self::interface($digest)) {
			throw new \RuntimeException('Incompatible Runtime 2 sparse cursor interface');
		}
		if (hash('sha256', self::read("$generation/table.phs")) !== $digest) {
			throw new \RuntimeException('Damaged Runtime 2 sparse cursor source');
		}
		return [$pin, $digest];
	}

	/** Refuse symlink substitution in a selected provider publication. */
	private static function read(string $path): string
	{
		clearstatcache(true, $path);
		$bytes = realpath($path) === $path && is_file($path) ? @file_get_contents($path) : false;
		if ($bytes === false) throw new \RuntimeException('Missing or damaged Runtime 2 sparse cursor publication: ' . basename($path));
		return $bytes;
	}
}
