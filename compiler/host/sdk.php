<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Trusted toolchain selection of an immutable runtime. No application import grants SDK privileges. */
final class Installed_Sdk
{
	public const array COLLECTIONS = ['vector'=>'RuntimeVector', 'hash'=>'RuntimeHash'];
	/** Standard family evidence is separate from the provider's private method bodies. */
	private const array COLLECTION_SHAPES = [
		'vector'=>[
			'binders'=>['T'=>'Element'], 'fields'=>['items'=>'T'],
			'roles'=>['List'=>['T'], 'Appendable'=>['T'], 'IndexReplaceable'=>['T','int']],
			'methods'=>['size'=>['int'], 'capacity'=>['int'], 'has'=>['bool','int'], 'reserve'=>['void','int'],
				'append'=>['void','T'], 'at'=>['T','int'], 'replace'=>['void','int','T'], 'clear'=>['void'],
				'resize'=>['void','int','T'], 'remove'=>['bool','int']],
		],
		'hash'=>[
			'binders'=>['V'=>'Element', 'K'=>'HashKey'], 'fields'=>['keys'=>'K','values'=>'V','hashes'=>'int','buckets'=>'int'],
			'roles'=>['Map'=>['V','K'], 'IndexInsertable'=>['V','K']],
			'methods'=>['size'=>['int'], 'key_at'=>['K','int'], 'value_at'=>['V','int'], 'has'=>['bool','K'],
				'at'=>['V','K'], 'reserve'=>['void','int'], 'put'=>['void','K','V'], 'remove'=>['bool','K'], 'clear'=>['void']],
		],
	];
	/** Read-only record, writable receiver, integer and checked byte in physical argument order. */
	public const array ROLES = ['size'=>'r', 'read'=>'ri', 'compare'=>'rr', 'write'=>'ibw', 'push'=>'bw',
		'append_all'=>'rw', 'append'=>'riiw', 'reserve'=>'iw', 'truncate'=>'iw', 'clear'=>'w'];
	/** Fresh slot, mutable slot, read view, move source, static bytes and byte count. */
	private const array BRIDGES = ['empty'=>'f', 'bytes'=>'fpn', 'join'=>'fpnpn', 'append_literal'=>'wpn',
		'copy'=>'fr', 'move'=>'fm', 'drop'=>'w', 'assign'=>'wr', 'replace'=>'wm', 'data'=>'r'];
	public const array HEADERS = ['entry.hpp', 'output.hpp', 'vectors.hpp', 'core/scalars.hpp',
		'detail/vector_application_storage.hpp', 'detail/shared_vector_storage.hpp', 'detail/collection_operations.hpp'];

	/** @return array<string,mixed> */
	public static function contract(): array
	{
		$operations = [];
		foreach (self::ROLES + self::BRIDGES as $name => $args) {
			$result = isset(self::ROLES[$name]) && !str_ends_with($args, 'w') ? 'int64_t' : 'void';
			$operations[$name] = ['symbol'=>'sdk_text_' . $name, 'arguments'=>$args,
				'result'=>$name === 'data' ? 'const char*' : $result,
				'nounwind'=>in_array($name, ['empty', 'move', 'drop', 'replace', 'data'], true)];
		}
		$slot = type_registry::STRING_PROVIDER;
		return ['identity'=>'string', 'profile'=>'inline_terminated_bytes_v2', 'size'=>24, 'alignment'=>8,
			'storage'=>['element'=>'u8', 'inline'=>23, 'counter_bits'=>64],
			'reservation'=>[$slot['size'], $slot['alignment']], 'failure'=>'static-unwind-v1',
			'lifetime'=>'activate-on-success-drop-once-v1', 'operations'=>$operations];
	}

	/** @return list<string> */
	public static function files(): array
	{
		$files = ['provider.a', 'libscpp_llvm_support.a', 'module.json', 'native-layout/facts.json',
			'sdk_text.h', 'string.hpp', 'boot.hpp', 'scpp/detail/buffer_boot.hpp', 'scpp/detail/qualification_scalar.hpp', 'scpp/string.hpp', 'scpp/string/type.hpp'];
		foreach (self::HEADERS as $name) $files[] = 'scpp/' . $name;
		return $files;
	}

	/** The caller supplies the pin independently of any mutable publication pointer. */
	public static function resolve(mixed $selection): string
	{
		$pin = $selection['sha256'] ?? null;
		$root = $selection['root'] ?? null;
		if (!is_string($root) || !str_starts_with($root, '/') || !is_string($pin) || !preg_match('/^[a-f0-9]{64}$/D', $pin)) {
			throw new \RuntimeException('Expected absolute SDK root and SHA-256 pin');
		}
		$dir = realpath("$root/$pin");
		if (!$dir || basename($dir) !== $pin || !is_file("$dir/interface.json")) throw new \RuntimeException('Missing pinned SDK');
		$bytes = file_get_contents("$dir/interface.json");
		if (hash('sha256', $bytes) !== $pin) throw new \RuntimeException('SDK pin mismatch');
		$api = json_decode($bytes, true);
		$contract = self::contract();
		if (($api['schema'] ?? null) !== 2 || ($api['target'] ?? null) !== library_package::target()
			|| ($api['supplies'] ?? null) !== ['string'=>self::fingerprint()]
			|| ($api['contract'] ?? null) !== $contract || ($api['requires'] ?? null) !== []
			|| ($api['functions'] ?? null) !== [] || ($api['module'] ?? null) !== 'runtime'
			|| !in_array($api['backend'] ?? null, ['cpp','llvm'], true)
			|| !is_array($api['files'] ?? null) || array_keys($api['files']) !== self::files()) throw new \RuntimeException('Incompatible string SDK');
		foreach ($api['files'] as $name => $hash) {
			$file = "$dir/$name";
			if (realpath($file) !== $file || !is_file($file) || hash_file('sha256', $file) !== $hash) {
				throw new \RuntimeException("Incompatible string SDK artifact $name");
			}
		}
		if (json_decode(file_get_contents("$dir/module.json"), true) !== self::manifest()) throw new \RuntimeException('SDK dependency conflict');
		if (array_key_exists('collections', $api)) self::validate_collections($dir, $api['collections']);
		return $dir;
	}

	/** @return array<string,mixed> */
	private static function interface_data(string $dir): array
	{
		$bytes = file_get_contents("$dir/interface.json");
		if (hash('sha256', $bytes) !== basename($dir)) throw new \RuntimeException('SDK pin mismatch');
		return json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
	}

	/** @return array<string,string> */
	public static function collections(string $dir): array
	{
		return self::interface_data($dir)['collections']['bindings'] ?? [];
	}

	public static function collection_pin(string $dir): string
	{
		return self::interface_data($dir)['collections']['publication'];
	}

	private static function validate_collections(string $dir, mixed $profile): void
	{
		$root = "$dir/collections";
		$pin = $profile['publication'] ?? null;
		$manifest = "$root/module.json";
		if (!is_string($pin) || ($profile['storage'] ?? null) !== 'compact32' || ($profile['bindings'] ?? null) !== self::COLLECTIONS
			|| realpath($manifest) !== $manifest || json_decode(file_get_contents($manifest), true) !==
				['name'=>'collections', 'kind'=>'archive', 'publication'=>$pin]) throw new \RuntimeException('Incompatible SDK collections binding');
		$package = library_package::load($root, 'collections', $pin, self::fingerprint());
		if ($package->providers !== ['collections'=>$pin] || $package->exports || count($package->records) !== count(self::COLLECTIONS)) {
			throw new \RuntimeException('Unexpected SDK collections closure');
		}
		foreach (["$root/$pin/interface.json", ...$package->artifacts] as $path) {
			if (realpath($path) !== $path) throw new \RuntimeException('Unexpected SDK collection artifact path');
		}
		foreach (self::COLLECTIONS as $family => $name) {
			$row = $package->records[$name] ?? [];
			$shape = self::COLLECTION_SHAPES[$family];
			if (($row['version'] ?? null) !== 1 || ($row['storage'] ?? null) !== 'compact32'
				|| ($row['binders'] ?? null) !== $shape['binders'] || ($row['fields'] ?? null) !== $shape['fields']
				|| ($row['roles'] ?? null) !== $shape['roles']) throw new \RuntimeException("Invalid SDK record: $name");
			foreach ($shape['methods'] as $method => $expected) {
				$api = $row['methods'][$method] ?? [];
				$parameters = $api['parameters'] ?? null;
				if (!is_array($parameters) || ($api['result'] ?? null) !== $expected[0]
					|| array_values($parameters) !== array_map(static fn(string $type) => [$type, 'value'], array_slice($expected, 1))) {
					throw new \RuntimeException("Invalid SDK operation: $name::$method");
				}
			}
		}
	}

	/** @return array<string,mixed> */
	public static function manifest(): array
	{
		return ['name'=>'runtime', 'type'=>'c++', 'sources'=>[], 'artifacts'=>['provider.a']];
	}

	/** Stable include paths allow implementation-only generations to relink existing objects. */
	public static function headers(string $dir, string $cache): string
	{
		$api = self::interface_data($dir);
		$headers = array_filter($api['files'], static fn(string $name): bool =>
			str_ends_with($name, '.hpp') || str_ends_with($name, '.h'), ARRAY_FILTER_USE_KEY);
		$base = $cache . '/sdk-' . hash('sha256', json_encode([$api['supplies'], $headers], JSON_THROW_ON_ERROR));
		foreach ($headers as $name => $digest) {
			$file = "$base/$name";
			$parent = dirname($file);
			if (!is_dir($parent) && !@mkdir($parent, 0777, true) && !is_dir($parent)) throw new \RuntimeException('Cannot cache SDK headers');
			if (!is_file($file)) Library_Build::write($file, file_get_contents("$dir/$name"));
			if (is_link($file) || hash_file('sha256', $file) !== $digest) throw new \RuntimeException('Incompatible cached SDK header');
		}
		return realpath($base);
	}

	public static function fingerprint(): string
	{
		return hash('sha256', json_encode(self::contract(), JSON_THROW_ON_ERROR));
	}

	public static function check_layout(string $dir, string $facts): void
	{
		library_package::check_target($facts);
		if (json_decode(file_get_contents("$dir/native-layout/facts.json"), true) != json_decode(file_get_contents($facts), true)) {
			throw new \RuntimeException('SDK target mismatch');
		}
	}
}
