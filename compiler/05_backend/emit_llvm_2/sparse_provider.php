<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../host/path.php';

/**
 * Verify the selected installation's content-addressed checked sparse source package.
 * Stage 3 M12 validate the published sparse package once for both access paths.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::VERIFICATION, Responsibility::TARGET)]
#[MigrationPending('M12')]
final class Llvm2_Sparse_Provider
{
	public const string ALIAS = 'sparse-cursor';
	public const string MODULE = 'runtime-sparse-cursor';
	public const string SERVICE = 'sparse-storage';
	public const string RECORD = 'SparseProbe';
	private const string FORMAT = 'private-runtime-2-sparse-cursor-v1';
	private const string ARCHIVE_FORMAT = 'private-runtime-2-sparse-archive-v1';
	private const array ARCHIVE_SERVICES = ['buffer-element:i64', 'compact-buffers', 'composed-elements',
		'generic-storage', self::SERVICE, 'storage:element', 'storage:i64'];

	/** The compact sparse owner and relocation plan use compiler-generated retirement. */
	private const array OWNERSHIP = ['slots'=>'deep-copy-occupied-int-pairs-and-controls', 'plan'=>'compact-int-buffer',
		'drop'=>'release-control-data-and-plan'];
	private const array PHYSICAL = ['owner'=>[40, 8], 'slots'=>[0, 24], 'plan'=>[24, 16],
		'sparse_header'=>[0, 8, 16, 20], 'entry'=>[16, 8], 'key'=>0, 'value'=>8];

	/** Bind one exact record header and archive to the checked traversal and ownership contract.
	 * @param array<string,mixed> $record @return array<string,mixed> */
	public static function archive_receipt(array $record, string $archive): array
	{
		if (($record['version'] ?? null) !== 3 || ($record['storage'] ?? null) !== 'physical32'
			|| ($record['roles'] ?? null) !== [] || ($record['binders'] ?? null) !== ['V'=>'Element', 'K'=>'HashKey']
			|| ($record['fields'] ?? null) !== [
				'slots'=>['owner'=>'sparse', 'element'=>['fields'=>['key'=>['binder'=>'K'], 'value'=>['binder'=>'V']]]],
				'plan'=>['owner'=>'dense', 'element'=>['fixed'=>'int']],
			] || !preg_match('/\A[a-f0-9]{64}\z/', $archive)) {
			throw new \RuntimeException('Incompatible Runtime 2 sparse archive layout');
		}
		$entries = [];
		foreach (['iteration_capacity'=>['int', []], 'next_live'=>['int', [['int', 'value']]],
			'key_at'=>['K', [['int', 'value']]], 'value_at'=>['V', [['int', 'value']]]] as $name => [$result, $parameters]) {
			$method = $record['methods'][$name] ?? [];
			$symbol = 'fn_g.' . Link_Identity::symbol(library_function::identity(self::MODULE, self::RECORD . '::' . $name));
			if (($method['result'] ?? null) !== $result || !is_array($method['parameters'] ?? null)
				|| array_values($method['parameters']) !== $parameters || ($method['symbol'] ?? null) !== $symbol
				|| ($method['projection']['mutates_receiver'] ?? null) !== false) {
				throw new \RuntimeException('Incompatible Runtime 2 sparse archive entry: ' . $name);
			}
			$entries[$name] = $symbol;
		}
		return ['format'=>self::ARCHIVE_FORMAT, 'abi'=>Llvm2_Target::abi(), 'specialization'=>[self::RECORD, 'int', 'int'],
			'archive'=>$archive, 'record'=>hash('sha256', json_encode($record, JSON_THROW_ON_ERROR)),
			'physical'=>self::PHYSICAL, 'ownership'=>self::OWNERSHIP, 'traversal'=>$entries];
	}

	/** The receipt and the selected archive must be inside the same verified generation. */
	public static function archive_input(string $pin, string $root): string
	{
		if (!preg_match('/\A[a-f0-9]{64}\z/', $pin)) throw new \RuntimeException('Invalid Runtime 2 sparse archive pin');
		$bytes = self::read("$root/$pin/interface.json");
		if (hash('sha256', $bytes) !== $pin) throw new \RuntimeException('Damaged Runtime 2 sparse archive interface');
		$meta = json_decode($bytes, true);
		$record = $meta['records'][self::RECORD] ?? null;
		$archive = $meta['archives'][0] ?? null;
		if (!is_array($record) || array_keys($meta['records']) !== [self::RECORD] || !is_string($archive)
			|| $meta['archives'] !== [$archive] || ($meta['functions'] ?? null) !== [] || ($meta['requires'] ?? null) !== []
			|| ($meta['module'] ?? null) !== self::MODULE || ($meta['schema'] ?? null) !== 1
			|| ($meta['target'] ?? null) !== library_package::target(Llvm2_Target::abi()) || ($meta['services'] ?? null) !== self::ARCHIVE_SERVICES
			|| ($meta['sparse_cursor'] ?? null) !== self::archive_receipt($record, $archive)) {
			throw new \RuntimeException('Incompatible Runtime 2 sparse archive receipt');
		}
		$file = "$root/$pin/$archive.a";
		if (hash('sha256', self::read($file)) !== $archive) throw new \RuntimeException('Damaged Runtime 2 sparse archive');
		return $file;
	}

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
		$bytes = Host_Path::is_canonical($path) && is_file($path) ? @file_get_contents($path) : false;
		if ($bytes === false) throw new \RuntimeException('Missing or damaged Runtime 2 sparse cursor publication: ' . basename($path));
		return $bytes;
	}
}
