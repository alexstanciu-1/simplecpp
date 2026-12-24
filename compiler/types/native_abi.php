<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Verified C signature and source projections. Only the SDK loader creates these bindings. */
final class native_abi_function extends runtime_function
{
	/** @param array<string,mixed> $plan @param string[] $headers */
	public function __construct(public private(set) array $plan, public private(set) array $headers, ?buffer_type_definition $output = null)
	{
		$parameters = array_map(static fn(string $kind): type_definition => match ($kind) {
			'int' => type_int64::instance(),
			'string', 'ReadableBytes' => type_string::instance(),
			'float64' => type_float64::instance(),
			'WritableBytes' => $output ?? type_uint8::instance()->buffer_type(),
		}, $plan['inputs']);
		parent::__construct(substr($plan['key'], 5), $parameters, type_int64::instance(), $plan['symbol'], $headers[0],
			reference_mask: isset($plan['output']) ? 1 << $plan['output']['parameter'] : 0);
	}

	/** Resolve the concrete owner policy without changing the cached SDK declaration. */
	public function bind_output(ast_expression $argument): self
	{
		$type = $argument->type_def();
		if (!$type instanceof buffer_type_definition || !$type->byte_storage() || !Generic_Policy::compact_buffers()) {
			throw new diagnostic($argument->source(), $argument->byte_start(), 'WritableBytes requires a dense descriptor-free byte buffer');
		}
		return new self($this->plan, $this->headers, $type);
	}
}

/** Internal SDK publication. An application manifest never selects its own privilege or bindings. */
final class native_abi_package
{
	/** PROPERTIES */
	/** @var array<string,native_abi_function> */
	private array $bindings = [];

	/** CONSTRUCTOR */
	/** @param string[] $inputs @param string[] $libraries @param array<string,mixed> $publication */
	private function __construct(public private(set) string $fingerprint, public private(set) array $inputs,
		public private(set) array $libraries, private array $publication)
	{
	}

	/** METHODS */
	public function allows(source_unit $unit): bool
	{
		return in_array($unit->path, $this->publication['units'], true) && realpath($unit->disk_path) === $unit->disk_path;
	}

	public function resolve(string $key): ?native_abi_function
	{
		if (!isset($this->publication['calls'][$key])) return null;
		return $this->bindings[$key] ??= new native_abi_function($this->publication['calls'][$key], $this->publication['headers']);
	}

	/** STATIC METHODS */
	/** The runtime publisher links these operations into its core archive.
	 * @param array<string,mixed> $plan
	 * @param string[] $inputs
	 */
	public static function embedded(array $plan /** array<string,mixed> */, array $inputs /** string[] */): self
	{
		$digest = hash('sha256', json_encode([$plan, array_map(static fn(string $file): string => hash_file('sha256', $file), $inputs)], JSON_THROW_ON_ERROR));
		return new self($digest, $inputs, [], $plan);
	}

	/** Resolve only installed SDK manifests and check the offline qualification digest. */
	public static function load(module $entry): ?self
	{
		$root = dirname(__DIR__, 2);
		$sdk = $root . '/runtime_next';
		if ($entry->manifest === null || dirname($entry->root) !== $sdk . '/src') return null;
		$profile = basename($entry->root);
		if (!in_array($entry->manifest, [$entry->root . '/module.json', $entry->root . '/library.json'], true) || $entry->name !== 'sdk-' . $profile) return null;
		$metadata = "$sdk/metadata/$profile.json";
		$path = "$root/build/clang/runtime_next/$profile/abi.json";
		if (!is_file($path)) throw new \RuntimeException("Build scpp_abi_$profile before compiling the SDK module");
		$bytes = file_get_contents($path);
		$plan = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		if (hash_file('sha256', $metadata) !== $plan['digest']
			|| hash_file('sha256', "$sdk/qualify.php") !== $plan['qualifier']) throw new \RuntimeException("Stale ABI publication for $profile");
		return new self(hash('sha256', $bytes), [$metadata, $path], $plan['libraries'], $plan);
	}
}
