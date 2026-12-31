<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/bootstrap_sdk.php';
require_once __DIR__ . '/sdk_modules.php';
require_once __DIR__ . '/sdk_text.php';

/** Trusted toolchain selection of an immutable runtime. No application import grants SDK privileges. */
final class Installed_Sdk
{
	/** Ordered arguments and required adoptions of the two standard source families. */
	private const array FAMILIES = type_registry::STANDARD_COLLECTIONS;
	/** Read-only record, writable receiver, integer and checked byte in physical argument order. */
	public const array ROLES = ['size'=>'r', 'read'=>'ri', 'compare'=>'rr', 'write'=>'ibw', 'push'=>'bw',
		'append_all'=>'rw', 'append'=>'riiw', 'reserve'=>'iw', 'truncate'=>'iw', 'clear'=>'w'];
	/** Fresh slot, mutable slot, read view, move source, static bytes and byte count. */
	private const array BRIDGES = ['empty'=>'f', 'bytes'=>'fpn', 'join'=>'fpnpn', 'append_literal'=>'wpn',
		'copy'=>'fr', 'move'=>'fm', 'drop'=>'w', 'assign'=>'wr', 'replace'=>'wm', 'data'=>'r'];
	public const array TASK_HEADERS = ['async/frame.hpp', 'async_timer.hpp'];
	public const array HEADERS = ['entry.hpp', 'output.hpp', 'vectors.hpp', 'core/scalars.hpp', 'numeric/scalars.hpp', 'conversions.hpp', 'arithmetic.hpp',
		'detail/physical_storage.hpp', 'detail/vector_application_storage.hpp', 'detail/shared_vector_storage.hpp', 'detail/collection_operations.hpp'];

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

	/** Reconstruct each complete, ordered group from its anchor file. Only known groups may contribute paths.
	 * @param array<string,array> $modules @param array<string,bool|string> $selected @return list<string> */
	public static function files(bool $collections, array $modules, array $selected): array
	{
		$files = ['provider.a', 'libscpp_llvm_support.a', 'module.json', 'native-layout/facts.json',
			'sdk_text.h', 'string.hpp', 'boot.hpp', 'scpp/detail/buffer_boot.hpp', 'scpp/detail/qualification_scalar.hpp', 'scpp/string.hpp', 'scpp/string/type.hpp'];
		foreach (self::HEADERS as $name) $files[] = 'scpp/' . $name;
		if ($collections) array_push($files, 'scpp/owner_access.hpp', 'scpp/carriers.hpp', 'scpp/exception.hpp');
		if ($collections && isset($selected['scpp/str/checked_byte_view.hpp'])) array_push($files, 'scpp/str/checked_byte_view.hpp', 'scpp/str/string_byte_slice.hpp');
		if ($collections && isset($selected['scpp/php/string.hpp'])) array_push($files, 'scpp/carriers/result_or_false_int64.hpp', ...Sdk_Text::HEADERS);
		if ($collections && isset($selected['scpp/async/frame.hpp'])) foreach (self::TASK_HEADERS as $name) $files[] = 'scpp/' . $name;
		if (isset($selected[Sdk_Text::CLI_HEADERS[0]])) {
			if ($collections) array_push($files, ...Sdk_Text::CLI_HEADERS);
			else $files[] = Sdk_Text::CLI_HEADERS[0];
		}
		if ($collections && isset($selected['scpp/mt_segment.hpp'])) $files[] = 'scpp/mt_segment.hpp';
		if ($collections && isset($selected['scpp/fixed_array.hpp'])) $files[] = 'scpp/fixed_array.hpp';
		if ($collections && isset($selected['scpp/position_index.hpp'])) array_push($files, 'scpp/position_index.hpp', 'scpp/detail/concrete_index.hpp', 'scpp/detail/trivial_append_cursor.hpp');
		if ($collections && isset($selected['scpp/detail/weak_identity_table.hpp'])) {
			if (!isset($selected['scpp/position_index.hpp'])) $files[] = 'scpp/detail/concrete_index.hpp';
			array_push($files, 'scpp/detail/weak_identity_table.hpp', 'scpp/detail/hash_storage.hpp');
		}
		if ($collections && isset($selected['independent.a'])) $files[] = 'independent.a';
		if (isset($selected['optimization.json'])) $files[] = 'optimization.json';
		array_push($files, ...Sdk_Modules::files($modules));
		if (isset($selected['scpp/encoder.hpp'])) $files[] = 'scpp/encoder.hpp';
		if ($collections && isset($selected['scpp/boxed.hpp'])) array_push($files, ...Sdk_Text::BOXED_HEADERS);
		if ($collections) foreach (Sdk_Text::COLLECTION_ALGORITHMS as $path) {
			if (isset($selected[$path])) $files[] = $path;
		}
		return array_values(array_unique($files));
	}

	/** The caller supplies the pin independently of any mutable publication pointer. */
	public static function resolve(mixed $selection): string
	{
		$pin = $selection['sha256'] ?? null;
		$root = $selection['root'] ?? null;
		if (!is_string($root) || !str_starts_with($root, '/') || !is_string($pin) || !preg_match('/^[a-f0-9]{64}$/D', $pin)) {
			throw new \RuntimeException('Expected absolute SDK root and SHA-256 pin. Restore the trusted SDK selection.');
		}
		try {
			return self::verify("$root/$pin", $pin);
		}
		catch (\RuntimeException $error) {
			throw new \RuntimeException($error->getMessage() . " (SDK $root/$pin). "
				. 'Reinstall the pinned SDK or rebuild it for this compiler and target.', previous: $error);
		}
	}

	/** @param array<string,mixed> $api */
	private static function verify_string_profile(array $api): void
	{
		$contract = self::contract();
		$modules = $api['modules'] ?? [];
		if (!is_array($modules)) throw new \RuntimeException('Incompatible SDK modules');
		if (($api['target'] ?? null) !== library_package::target()) {
			throw new \RuntimeException('Incompatible string SDK target. Expected ' . library_package::target());
		}
		if (!in_array($api['schema'] ?? null, [2, 3], true) || ($api['supplies'] ?? null) !== ['string'=>self::fingerprint()]
			|| ($api['contract'] ?? null) !== $contract || ($api['requires'] ?? null) !== []
			|| ($api['functions'] ?? null) !== [] || ($api['module'] ?? null) !== 'runtime'
			|| !in_array($api['backend'] ?? null, ['cpp','llvm'], true)
			|| !is_array($api['files'] ?? null) || array_keys($api['files']) !== self::files(isset($api['collections']), $modules, $api['files'])) {
			throw new \RuntimeException('Incompatible string SDK');
		}
		if (array_key_exists('independent', $api) || isset($api['files']['independent.a'])) {
			$services = $api['independent'] ?? null;
			if (!isset($api['files']['independent.a']) || !is_array($services)
				|| ($services['scpp_resolve_source_path'] ?? null) !== ['support']) {
				throw new \RuntimeException('Incomplete independent LLVM SDK profile');
			}
			require_once __DIR__ . '/../05_backend/emit_llvm/fixed.php';
			foreach ($services as $symbol => $binding) {
				$typed = str_starts_with((string)$symbol, 'scpp_runtime_');
				if (!preg_match('/^(?:scpp_|g_buffer_)\w+$/D', $symbol) || !is_array($binding)
					|| !array_is_list($binding) || count($binding) !== ($typed ? 2 : 1) || !is_string($binding[0])
					|| ($typed && (!is_array($binding[1]) || !is_string($binding[1][1][0] ?? null)
						|| Fixed_Operations::symbol($binding[1]) !== $symbol))
					|| (!isset($modules[$binding[0]]) && !in_array($binding[0], ['core', 'support'], true))) {
					throw new \RuntimeException('Incompatible independent LLVM SDK service');
				}
			}
		}
	}

	/** Verify the selected interface and its complete payload before admitting the generation. */
	private static function verify(string $path, string $pin): string
	{
		$dir = realpath($path);
		if (!$dir || basename($dir) !== $pin || !is_file("$dir/interface.json")) {
			throw new \RuntimeException('Missing pinned SDK or interface.json');
		}
		$api = self::interface_data($dir);
		$bootstrap = ($api['profile'] ?? null) === 'scalar-bootstrap';
		if ($bootstrap) {
			$text = array_key_exists('string', $api);
			if (!is_array($api['files'] ?? null) || array_keys($api['files']) !== Bootstrap_Sdk::files($text)
				|| !is_array($api['symbols'] ?? null) || $api !== Bootstrap_Sdk::description($api['files'], $text, $api['symbols'])) throw new \RuntimeException('Invalid scalar bootstrap SDK. Republish the SDK.');
			Bootstrap_Sdk::services($api);
		} else {
			self::verify_string_profile($api);
		}
		$modules = $api['modules'] ?? [];
		foreach ($api['files'] as $name => $hash) {
			$file = "$dir/$name";
			$header = null;
			if (realpath($file) !== $file || !is_file($file)) {
				throw new \RuntimeException("Incompatible string SDK artifact $name (missing or unexpected path)");
			}
			if ($name === 'scpp/carriers.hpp' && !isset($api['files']['scpp/boxed.hpp'], $api['files']['scpp/carriers/result_or_false_int64.hpp'])) {
				$header = @file_get_contents($file);
				if ($header === false) {
					throw new \RuntimeException("Incompatible string SDK artifact $name (unreadable)");
				}
			}
			$digest = $header === null ? @hash_file('sha256', $file) : hash('sha256', $header);
			if ($digest === false || $digest !== $hash) {
				throw new \RuntimeException("Incompatible string SDK artifact $name (SHA-256 mismatch)");
			}
			if ($header !== null) {
				self::validate_carrier_preamble($header, $api['files']);
			}
		}
		if (json_decode(file_get_contents("$dir/module.json"), true) !== self::manifest($modules)) throw new \RuntimeException('SDK dependency conflict');
		foreach ($modules as $alias => $profile) {
			foreach ($profile as $key => $_) {
				if (isset($api['collections']['aliases'][$key])) {
					$source = runtime_functions::resolve($key);
					$sink = $source instanceof runtime_function ? Authored_Roles::sink($source) : null;
					if (!$sink || !isset($profile['general:func:io_write'])) throw new \RuntimeException("Missing SDK write sink for $key");
				} elseif (Sdk_Modules::projected($key) && !isset($api['collections']['native'][$key])) {
					throw new \RuntimeException("Missing SDK collection bridge for $key");
				}
			}
			Sdk_Modules::validate_manifest($dir, $alias, $modules);
		}
		$segments = isset($api['files']['scpp/mt_segment.hpp']);
		if (($api['collections']['segment_storage'] ?? false) !== $segments || ($segments && !type_registry::HAS_MT_SEGMENTS)) {
			throw new \RuntimeException('Incompatible SDK segment storage');
		}
		$keys = isset($api['files']['scpp/position_index.hpp']) ? type_registry::POSITION_INDEX_KEYS : [];
		if (($api['collections']['position_index_keys'] ?? []) !== $keys) throw new \RuntimeException('Incompatible SDK position index keys');
		if ($api['schema'] === 3 && !isset($api['collections'])) throw new \RuntimeException('Missing SDK collections');
		if (array_key_exists('collections', $api)) {
			self::validate_collections("$dir/collections", $api['collections']);
			if ($api['schema'] === 3) self::validate_fields("$dir/runtime-fields", $api['collections']);
			elseif (array_key_exists('fields', $api['collections']) || array_key_exists('aliases', $api['collections'])) {
				throw new \RuntimeException('Unexpected SDK field publication');
			}
			if (($api['fixed'] ?? null) !== self::fixed_contract()) throw new \RuntimeException('Incompatible SDK fixed operations');
		}
		return $dir;
	}

	/** @return array<string,mixed> Private operations qualified by the collection publisher. */
	public static function fixed_contract(): array
	{
		require_once __DIR__ . '/../05_backend/lowering/scalar_ir.php';
		require_once __DIR__ . '/../05_backend/lowering/runtime_calls.php';
		require_once __DIR__ . '/../05_backend/emit_llvm/fixed.php';
		return Fixed_Operations::contract();
	}

	/** In reduced SDKs the generated carrier header can still require an omitted group.
	 * Check only its unconditional preamble, stopping at any conditional or declaration.
	 * @param array<string,string> $files
	 */
	private static function validate_carrier_preamble(string $header, array $files): void
	{
		foreach (explode("\n", $header) as $line) {
			$line = trim($line);
			if ($line === '' || $line === '#pragma once' || str_starts_with($line, '//')) continue;
			if (!preg_match('~^#include [<"](scpp/[^>"]+)[>"]$~D', $line, $match)) break;
			if (!isset($files[$match[1]])) throw new \RuntimeException("Missing SDK carrier dependency $match[1]");
		}
	}

	/** Only a manifest member can contribute optional code. The loaded bytes must match the pinned record.
	 * @return array<string,array{body:string,declarations:array<string,string>,digest:string}>
	 */
	public static function optimization(string $dir, string $driver): array
	{
		$api = self::interface_data($dir);
		$hash = $api['files']['optimization.json'] ?? null;
		if ($hash === null) return [];
		$bytes = file_get_contents("$dir/optimization.json");
		$index = json_decode($bytes, true, flags: \JSON_THROW_ON_ERROR);
		if ($hash !== hash('sha256', $bytes) || ($index['schema'] ?? null) !== 1
			|| ($index['target'] ?? null) !== library_package::target() || ($index['provider'] ?? null) !== self::fingerprint()
			|| !is_int($index['llvm'] ?? null) || !is_array($index['bodies'] ?? null) || !$index['bodies']) {
			throw new \RuntimeException('Incompatible SDK optimization index');
		}
		foreach ($index['bodies'] as $name => $entry) {
			if (!in_array($name, ['scpp_string_size', 'scpp_string_at'], true)
				|| !is_string($entry['body'] ?? null) || !is_array($entry['declarations'] ?? null)
				|| !preg_match("/^define available_externally [^\\n]*@$name\\(/m", $entry['body'])
				|| ($entry['digest'] ?? null) !== hash('sha256', json_encode(['body'=>$entry['body'],
					'declarations'=>$entry['declarations']], \JSON_THROW_ON_ERROR))) {
				throw new \RuntimeException('Invalid SDK optimization body');
			}
			foreach ($entry['declarations'] as $symbol => $line) {
				if (!is_string($symbol) || !is_string($line) || !str_starts_with($line, 'declare ') || !str_contains($line, "@$symbol(")) {
					throw new \RuntimeException('Invalid SDK optimization dependency');
				}
			}
		}
		// The driver symlink resolves to clang-N on qualified Linux installations.
		// Unknown wrappers and other IR dialects retain the linked implementation.
		require_once __DIR__ . '/native_build.php';
		$executable = realpath(Native_Build::executable($driver));
		$major = $index['llvm'];
		return $executable && preg_match("~/(?:llvm-$major/bin/clang|clang-$major)$~D", $executable) ? $index['bodies'] : [];
	}

	/** @return array<string,mixed> */
	private static function interface_data(string $dir): array
	{
		$bytes = @file_get_contents("$dir/interface.json");
		if ($bytes === false) {
			throw new \RuntimeException("Cannot read SDK interface $dir/interface.json");
		}
		if (hash('sha256', $bytes) !== basename($dir)) {
			throw new \RuntimeException('SDK pin mismatch for interface.json');
		}
		$api = json_decode($bytes, true);
		if (!is_array($api)) {
			throw new \RuntimeException('Incompatible string SDK interface.json');
		}
		return $api;
	}

	/** @return array<string,mixed> */
	public static function collections(string $dir): array
	{
		$api = self::interface_data($dir);
		if (!isset($api['collections'])) return [];
		// Earlier SDKs omit complete provider groups. Derive their availability only from verified artifacts.
		$optional = ['scpp/detail/weak_identity_table.hpp', ...Sdk_Text::CLI_HEADERS, ...Sdk_Text::BOXED_HEADERS, ...Sdk_Text::HEADERS];
		$profile = $api['collections'];
		if (isset($api['files']['independent.a'])) $profile['independent'] = $api['independent'];
		$profile['fixed'] = $api['fixed']['provider.a'];
		$profile['missing_headers'] = array_diff_key(array_fill_keys($optional, true), $api['files']);
		return $profile;
	}

	/**
	 * Reuse ordinary package verification and admit aliases only for the selected collections generation.
	 * @param array<string,mixed> $profile
	 */
	public static function validate_fields(string $root, array $profile /** array<string,mixed> */): library_package
	{
		$pin = $profile['fields'] ?? null;
		$manifest = "$root/module.json";
		$enabled = $profile['aliases'] ?? null;
		$roles = $profile['role_profile'] ?? 'managed-v1';
		if (!is_string($roles) || !is_array($enabled) || !is_string($pin) || !$enabled || realpath($manifest) !== $manifest
			|| json_decode(file_get_contents($manifest), true) !== ['name'=>'runtime-fields', 'kind'=>'archive', 'publication'=>$pin]) {
			throw new \RuntimeException('Incompatible SDK fields binding');
		}
		if (array_diff_key($enabled, Authored_Roles::catalog($roles))) throw new \RuntimeException('Unknown SDK field alias');
		$package = library_package::load($root, 'runtime-fields', $pin, self::fingerprint());
		if ($package->providers !== ['runtime-fields'=>$pin, 'collections'=>$profile['publication']] || $package->records) {
			throw new \RuntimeException('Unexpected SDK fields closure');
		}
		foreach (["$root/$pin/interface.json", ...$package->artifacts] as $path) {
			if (realpath($path) !== $path) throw new \RuntimeException('Unexpected SDK field artifact path');
		}
		foreach ($package->exports as $key => $function) {
			if (!$function instanceof library_function || !str_starts_with($key, 'func:fields\\')) {
				throw new \RuntimeException('Unexpected SDK field export');
			}
		}
		Authored_Roles::bind($enabled, $package->exports, Collection_IO::profile($profile, legacy: false));
		return $package;
	}

	/** Check the selected closures before the ordinary record and capability binders run. */
	public static function validate_collections(string $root, mixed $profile): library_package
	{
		$pin = $profile['publication'] ?? null;
		$manifest = "$root/module.json";
		if (!is_string($pin) || ($profile['storage'] ?? null) !== 'compact32' || !is_array($profile['bindings'] ?? null)
			|| array_keys($profile['bindings']) !== array_keys(self::FAMILIES)
			|| realpath($manifest) !== $manifest || json_decode(file_get_contents($manifest), true) !==
				['name'=>'collections', 'kind'=>'archive', 'publication'=>$pin]) throw new \RuntimeException('Incompatible SDK collections binding');
		require_once __DIR__ . '/../04_analyze/prepare/collection_io.php';
		if (!is_array($profile['native'] ?? null)) throw new \RuntimeException('Missing collection ABI');
		Collection_IO::profile($profile);
		$package = library_package::load($root, 'collections', $pin, self::fingerprint());
		if ($package->providers !== ['collections'=>$pin] || $package->exports || count($package->records) !== count(self::FAMILIES)) {
			throw new \RuntimeException('Unexpected SDK collections closure');
		}
		foreach (["$root/$pin/interface.json", ...$package->artifacts] as $path) {
			if (realpath($path) !== $path) throw new \RuntimeException('Unexpected SDK collection artifact path');
		}
		foreach (self::FAMILIES as $family => $contract) {
			$name = $profile['bindings'][$family];
			$row = is_string($name) ? ($package->records[$name] ?? []) : [];
			$required = $profile['requirements'][$family] ?? [];
			if (($row['version'] ?? null) !== 2 || ($row['storage'] ?? null) !== $profile['storage']
				|| !is_array($row['binders'] ?? null) || array_values($row['binders']) !== $contract['constraints']
				|| !is_array($row['fields'] ?? null) || !is_array($required['fields'] ?? null)
				|| !is_array($required['operations'] ?? null)) throw new \RuntimeException("Invalid SDK record for $family");
			$map = isset($contract['roles']['Map']);
			if (($required['element_access'] ?? null) !== true || ($required['writable_iteration'] ?? null) !== true) {
				throw new \RuntimeException("Invalid SDK access permissions: $name");
			}
			if (($required['internal'] ?? []) !== ($map ? ['position'=>['int', 1], 'insert_initial'=>['void', 1, 0]] : [])
				|| array_intersect_key($required['operations'], $required['internal'] ?? [])
				|| ($map && ($row['methods']['insert_initial']['projection']['mutates_receiver'] ?? null) !== true)
				|| ($map && ($row['methods']['position']['projection']['mutates_receiver'] ?? true) !== false)) {
				throw new \RuntimeException("Invalid SDK internal operation: $name");
			}
			$binders = array_keys($row['binders']);
			$resolve = static fn(int|string $t): string => is_int($t) ? ($binders[$t] ?? throw new \RuntimeException('Unknown binder')) : $t;
			$projection = $required['projection'] ?? [];
			if (!is_array($projection)) throw new \RuntimeException("Incompatible SDK $family storage projection");
			if (array_key_exists('fresh_append', $projection) && ($map || !is_bool($projection['fresh_append']))) {
				throw new \RuntimeException("Invalid SDK fresh append projection: $name");
			}
			$values = $projection['values'] ?? null;
			$keys = $projection['keys'] ?? null;
			if (!is_string($values) || ($row['fields'][$values] ?? null) !== $binders[0]
				|| ($projection['position'] ?? null) !== ($map ? 'position' : 'index')
				|| ($map && (!is_string($keys) || ($row['fields'][$keys] ?? null) !== $binders[1]
					|| ($projection['next_index'] ?? null) !== 'scpp_next_index'))) {
				throw new \RuntimeException("Incompatible SDK $family storage projection");
			}
			$segments = $profile['segment_storage'] ?? false;
			if ($segments && $required['fields'] !== ($map ? [1, 0, 'int', 'int'] : [0])) {
				throw new \RuntimeException("Incompatible SDK segment projection: $name");
			}
			if (array_values($row['fields']) !== array_map($resolve, $required['fields'])) throw new \RuntimeException("Invalid SDK layout: $name");
			if ($segments && array_slice(array_keys($row['fields']), 0, $map ? 2 : 1) !== ($map ? [$keys, $values] : [$values])) {
				throw new \RuntimeException("Incompatible SDK segment projection: $name");
			}
			if (!is_array($row['roles'] ?? null)) throw new \RuntimeException("Invalid SDK role: $name");
			$role = Collection_Roles::missing_standard_role($family, $binders, $row['roles']);
			if ($role !== null) throw new \RuntimeException("Invalid SDK role: $role");
			// Bind the physical write contract before accepting the source-facing role.
			$write = $row['methods']['replace']['projection'] ?? [];
			if (($write['mutates_receiver'] ?? null) !== true || ($write['vectors'][$values] ?? null) !== 0
				|| ($map && ($row['methods']['position']['projection']['vectors'][$keys] ?? null) !== 1)) {
				throw new \RuntimeException("Invalid SDK replacement operation: $name");
			}
			$slots = $contract['roles']['IndexReplaceable'];
			$replace = array_map(static fn($slot) => is_int($slot) ? $slots[$slot] : $slot,
				type_registry::COLLECTION_ROLES['IndexReplaceable'][1]['replace']);
			foreach (['replace'=>$replace] + $required['operations'] + ($required['internal'] ?? []) as $method => $signature) {
				$api = $row['methods'][$method] ?? [];
				$parameters = $api['parameters'] ?? null;
				$expected = array_map($resolve, $signature);
				if (!is_array($parameters) || ($api['result'] ?? null) !== array_shift($expected)
					|| array_values($parameters) !== array_map(static fn(string $type) => [$type, 'value'], $expected)) {
					throw new \RuntimeException("Invalid SDK operation: $name::$method");
				}
			}
		}
		return $package;
	}

	/** @param array<string,array> $modules @return array<string,mixed> */
	public static function manifest(array $modules = []): array
	{
		$manifest = ['name'=>'runtime', 'type'=>'c++', 'sources'=>[], 'artifacts'=>['provider.a']];
		foreach ($modules as $alias => $_) $manifest['modules'][$alias] = "$alias.module.json";
		return $manifest;
	}

	/** @return array<string,true> */
	public static function activate_modules(string $dir, compilation_session $session): array
	{
		return Sdk_Modules::activate($dir, $session, self::interface_data($dir)['modules'] ?? []);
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

	/** @return string[]|null Bootstrap resource paths keyed by role, or null for other profiles. */
	public static function services(string $dir): ?array
	{
		$api = self::interface_data($dir);
		return ($api['profile'] ?? null) === 'scalar-bootstrap' ? Bootstrap_Sdk::services($api) : null;
	}

	public static function bootstrap(string $dir): bool
	{
		return (self::interface_data($dir)['profile'] ?? null) === 'scalar-bootstrap';
	}

	public static function value_abi(string $dir): string
	{
		$api = self::interface_data($dir);
		return ($api['profile'] ?? null) === 'scalar-bootstrap' && !isset($api['string'])
			? library_package::NO_STRING : self::fingerprint();
	}

	public static function fingerprint(): string
	{
		return hash('sha256', json_encode(self::contract(), JSON_THROW_ON_ERROR));
	}

	public static function check_layout(string $dir, string $facts): void
	{
		library_package::check_target($facts);
		if (json_decode(file_get_contents("$dir/native-layout/facts.json"), true) != json_decode(file_get_contents($facts), true)) {
			throw new \RuntimeException("SDK target mismatch for $dir. Use the matching native layout facts or rebuild the SDK for $facts.");
		}
	}
}
