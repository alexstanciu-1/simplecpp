<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Injective symbol encoding shared by interface validation and emission. */
final class Link_Identity
{
	/** Distinguish qualified names, separators and user names beginning with Q_. */
	public static function symbol(string $name): string
	{
		if (!str_contains($name, '\\') && !str_contains($name, ':') && !str_starts_with($name, 'Q_')) return $name;
		$parts = preg_split('/(\\\\|::|:)/', $name, flags: PREG_SPLIT_DELIM_CAPTURE);
		return 'Q_' . implode('_', array_map(static fn($part) => match ($part) {
			'\\' => 'ns',
			'::' => 'member',
			':' => 'internal',
			default => strlen($part) . '_' . $part,
		}, $parts));
	}
}

/** Imported declarations use ordinary published parameter binding and direct call delivery. */
final class library_function extends runtime_function
{
	/** @param list<string> $labels */
	public function __construct(string $module, string $name, public private(set) array $labels)
	{
		$int = type_registry::integer();
		parent::__construct($name, array_fill(0, count($labels), $int), $int, self::identity($module, $name), '', parameter_names: $labels);
	}

	/** Injective and independent of installation directory or backend. */
	public static function identity(string $module, string $name, bool $public = true): string
	{
		return ($public ? 'Q_export_' : 'Q_local_') . bin2hex($module) . '_' . bin2hex($name);
	}
}

/** A checked immutable generation. Only the direct owner contributes source names. */
final class library_package
{
	/** CONSTANTS */
	/** R2/R3 archives predate explicit value ABI requirements. Their physical contract is frozen. */
	private const string LEGACY_STRING_ABI = '740a7bef808d194be55a7abb29dc40243d0e2b87e120a24bfc574fe0d378ef27';

	public const array VALUE_ABIS = ['string' => type_registry::STRING_PROVIDER['fingerprint']];

	/** CONSTRUCTOR */
	/** @param array<string,library_function|library_generic> $exports @param list<string> $artifacts @param array<string,string> $providers @param array<string,array> $records */
	private function __construct(public private(set) array $exports, public private(set) array $artifacts,
		public private(set) array $providers, public private(set) array $records)
	{
	}

	/** STATIC METHODS */
	public static function target(): string
	{
		return PHP_OS_FAMILY . '-' . php_uname('m') . '-lp64-c-i64-v1';
	}

	/** R2 publishes host objects only. Reject incompatible native facts before compilation. */
	public static function check_target(string $path): void
	{
		$facts = json_decode(file_get_contents($path), true);
		if (($facts['char_bits'] ?? null) !== 8 || ($facts['pointer_bytes'] ?? null) !== 8
			|| ($facts['native_integers']['long']['size'] ?? null) !== 8 || ($facts['native_integers']['int']['size'] ?? null) !== 4) {
			throw new \RuntimeException("Incompatible library target facts in $path. Regenerate layout facts for " . self::target() . '.');
		}
	}

	/** Load without consulting the provider checkout or its private bindings. */
	public static function load(string $root, string $name, string $digest, ?string $string_abi = null): self
	{
		if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) {
			throw new \RuntimeException("Invalid library generation: $name. Restore $root/module.json from the published package.");
		}
		try {
			return self::verify($root, $name, $digest, $string_abi);
		}
		catch (\RuntimeException $error) {
			throw new \RuntimeException($error->getMessage() . " (library $name at $root/$digest). "
				. "Reinstall $name or rebuild it with the selected SDK and target.", previous: $error);
		}
	}

	/** Validate the interface, archive identities and transitive closure together. */
	private static function verify(string $root, string $name, string $digest, ?string $string_abi): self
	{
		$bytes = @file_get_contents("$root/$digest/interface.json");
		if ($bytes === false || hash('sha256', $bytes) !== $digest) {
			$reason = $bytes === false ? 'missing or unreadable' : 'SHA-256 mismatch';
			throw new \RuntimeException("Stale library interface: $name (interface.json $reason)");
		}
		$meta = json_decode($bytes, true);
		if (($meta['target'] ?? null) !== self::target()) {
			throw new \RuntimeException("Incompatible library: $name. Expected target " . self::target());
		}
		if (($meta['schema'] ?? null) !== 1 || ($meta['module'] ?? null) !== $name
			|| empty($meta['archives']) || !is_array($meta['archives']) || !array_is_list($meta['archives'])
			|| (empty($meta['functions']) && empty($meta['records'])) || !is_array($meta['functions'] ?? null)) throw new \RuntimeException("Incompatible library: $name");
		$required = array_key_exists('value_abis', $meta) ? $meta['value_abis'] : ['string' => self::LEGACY_STRING_ABI];
		if ($required !== ['string'=>$string_abi ?? self::VALUE_ABIS['string']]) throw new \RuntimeException("Incompatible canonical value ABI: $name");
		$exports = $artifacts = [];
		foreach ($meta['functions'] as $key => $row) {
			if (!is_string($key) || !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*(?:\\\\[a-zA-Z_][a-zA-Z_0-9]*)*$/D', $key)
				|| str_starts_with($key, 'scpp\\native\\') || !is_array($row)) throw new \RuntimeException("Invalid exported signature in $name");
			if (isset($row['generic'])) {
				require_once __DIR__ . '/library_generic.php';
				$exports["func:$key"] = new library_generic($name, $key, $row);
				continue;
			}
			if (($row['result'] ?? null) !== 'int64'
				|| !is_array($row['parameters'] ?? null) || !array_is_list($row['parameters'])) {
				throw new \RuntimeException("Invalid exported signature in $name");
			}
			$labels = [];
			foreach ($row['parameters'] as $slot) {
				if ($slot['type'] !== 'int64' || $slot['mode'] !== 'value' || !is_string($slot['name']) || in_array($slot['name'], $labels, true)) {
					throw new \RuntimeException("Invalid parameter in $key");
				}
				$labels[] = $slot['name'];
			}
			$fn = new library_function($name, $key, $labels);
			if ($row['symbol'] !== 'fn_' . $fn->symbol) throw new \RuntimeException("Invalid link symbol for $key");
			$exports["func:$key"] = $fn;
		}
		foreach ($meta['archives'] as $hash) {
			if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) throw new \RuntimeException('Invalid archive identity');
			$path = "$root/$digest/$hash.a";
			if (!is_file($path) || @hash_file('sha256', $path) !== $hash) {
				throw new \RuntimeException("Missing or stale archive for $name ($hash.a)");
			}
			$artifacts[] = $path;
		}
		$providers = [$name => $digest];
		if (!is_array($meta['requires'] ?? null)) throw new \RuntimeException("Incomplete link closure: $name");
		foreach ($meta['requires'] as $owner => $generation) {
			if (!is_string($owner) || isset($providers[$owner]) || !is_string($generation) || !preg_match('/^[a-f0-9]{64}$/D', $generation)) {
				throw new \RuntimeException("Invalid dependency identity in $name");
			}
			$providers[$owner] = $generation;
		}
		$records = $meta['records'] ?? [];
		if ($records) require_once __DIR__ . '/library_record.php';
		return new self($exports, $artifacts, $providers, $records);
	}
}
