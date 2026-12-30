<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the installed SDK's physical facts independently of the current application. */
final class Sdk_Target
{
	private static ?string $sysroot = null;

	/** The trusted SDK launcher may relocate the descriptor's absolute target paths once. */
	public static function select_sysroot(string $root): void
	{
		if (self::$sysroot !== null || self::native() || !self::buildable() || !is_dir($root) || realpath($root) !== $root) {
			throw new \RuntimeException('Expected a fresh installed cross sysroot');
		}
		self::$sysroot = $root;
	}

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
			|| !self::identifier($row['cpu'] ?? null) || !self::identifier($row['library_target'] ?? null)
			|| !self::identifier($row['display'] ?? null) || !self::identifier($row['triple'] ?? null)
			|| !self::identifier($host['family'] ?? null) || !is_array($host['machines'] ?? null)
			|| !array_is_list($host['machines']) || !$host['machines'] || !array_all($host['machines'], self::identifier(...))
			|| !is_int($object['machine'] ?? null) || !match ($object['format'] ?? null) {
				'elf' => $object['machine'] >= 1 && $object['machine'] <= 65535 && self::identifier($object['emulation'] ?? null),
				'macho' => $object['machine'] === 0x0100000c,
				'coff' => $object['machine'] === 0x8664,
				default => false,
			}) {
			throw new \RuntimeException('Invalid SDK target descriptor');
		}
		$imports = $row['import_libraries'] ?? [];
		if (!is_array($imports) || ($imports && $object['format'] !== 'coff')) throw new \RuntimeException('Invalid SDK imports');
		foreach ($imports as $role => $names) {
			if (!self::identifier($role) || !is_array($names) || !array_is_list($names) || !$names
				|| !array_all($names, static fn($name) => is_string($name) && preg_match('/^[a-zA-Z0-9_]+[.]lib$/D', $name))) {
				throw new \RuntimeException('Invalid SDK import library binding');
			}
		}
		$dlls = $row['runtime_dlls'] ?? [];
		if (!is_array($dlls) || ($dlls && $object['format'] !== 'coff')) throw new \RuntimeException('Invalid SDK DLL table');
		foreach ($dlls as $role => $names) {
			if (!self::identifier($role) || !isset($row['static_companions'][$role]) || !is_array($names) || !array_is_list($names) || !$names
				|| !array_all($names, static fn($name) => is_string($name) && preg_match('/^[a-z0-9_][a-z0-9_-]*[.]dll$/D', $name))
				|| count($names) !== count(array_unique($names))) throw new \RuntimeException('Invalid SDK DLL names');
		}
		$static = $row['static_companions'] ?? [];
		if (!is_array($static)) throw new \RuntimeException('Invalid SDK static companion table');
		foreach ($static as $role => $package) {
			if ((!isset($imports[$role]) && !isset($dlls[$role])) || !is_string($package) || !preg_match('/^runtime-[a-z][a-z0-9-]*$/D', $package)) {
				throw new \RuntimeException('Invalid SDK static companion binding');
			}
		}
		$filesystem = $row['services']['filesystem'] ?? [];
		if (isset($filesystem['status']) || isset($filesystem['open'])) {
			$status = $filesystem['status'] ?? null;
			$open = $filesystem['open'] ?? null;
			if (!is_array($open) || !is_string($open[0] ?? null) || !preg_match('/^scpp_[a-z0-9_]+_file_open$/D', $open[0])
				|| $open !== [$open[0], 'ptr', ['ptr', 'ptr']] || !is_array($status)
				|| !is_string($status[0] ?? null) || !preg_match('/^scpp_[a-z0-9_]+_file_status$/D', $status[0])
				|| $status !== [$status[0], 'i32', ['ptr', 'i64', 'i32', 'ptr', 'ptr', 'ptr']]) {
				throw new \RuntimeException('Invalid SDK filesystem status binding');
			}
			$signatures = [
				'filesystem_scan_open'=>['ptr', ['ptr']], 'filesystem_scan_next'=>['ptr', ['ptr']],
				'filesystem_scan_close'=>['i32', ['ptr']], 'filesystem_scan_errno'=>['ptr', []],
				'filesystem_file_code'=>['i64', []], 'filesystem_path_error'=>['i32', []],
				'filesystem_realpath'=>['ptr', ['ptr', 'ptr']], 'filesystem_stage_reserve'=>['i32', ['ptr', 'i32']],
				'filesystem_snapshot_open'=>['i32', ['ptr', 'i32']], 'filesystem_snapshot_lstat'=>['i32', ['ptr', 'ptr']],
				'filesystem_snapshot_fstat'=>['i32', ['i32', 'ptr']], 'filesystem_snapshot_read'=>['i64', ['i32', 'ptr', 'i64']],
				'filesystem_snapshot_errno'=>['ptr', []], 'pin_pread'=>['i64', ['i32', 'ptr', 'i64', 'i64']],
				'lock_open'=>['i32', ['ptr', 'i32', 'i32']], 'lock_flock'=>['i32', ['i32', 'i32']],
				'lock_getpid'=>['i32', []],
				'pin_strerror'=>['ptr', ['i32', 'ptr', 'i64']],
				'filesystem_snapshot_close'=>['i32', ['i32']],
			];
			if (!is_array($filesystem['external'] ?? null) || count($filesystem['external']) !== count($signatures)) {
				throw new \RuntimeException('Incomplete filesystem service bindings');
			}
			foreach ($signatures as $role => $signature) {
				$binding = $filesystem['external'][$role] ?? null;
				if (!self::identifier($binding[0] ?? null) || $binding !== [$binding[0], ...$signature]) {
					throw new \RuntimeException("Invalid SDK filesystem binding for $role");
				}
			}
			$mutations = $filesystem['mutations'] ?? [];
			if (!is_array($mutations)) throw new \RuntimeException('Expected SDK filesystem mutation roles');
			foreach ($mutations as $name => $binding) {
				$inputs = match ($name) {
					'mkdir', 'rmdir', 'remove', 'unlink', 'touch' => ['ptr'],
					'rename', 'copy' => ['ptr', 'ptr'],
					default => throw new \RuntimeException('Unknown SDK filesystem mutation'),
				};
				if (!is_string($binding[0] ?? null) || !preg_match("/^scpp_[a-z0-9_]+_$name$/D", $binding[0])
					|| $binding !== [$binding[0], 'i32', $inputs]) {
					throw new \RuntimeException("Invalid SDK filesystem mutation binding for $name");
				}
			}
		}
		return $descriptor = $row;
	}

	/** Bind the staged profile to its generated catalog without changing legacy checkout receipts. */
	public static function fingerprint(): ?string
	{
		$path = __DIR__ . '/installed-target.json';
		if (!file_exists($path) && !is_link($path)) return null;
		if (is_link($path) || !is_file($path)) throw new \RuntimeException('Expected an installed target descriptor');
		return hash_file('sha256', $path) ?: throw new \RuntimeException('Cannot read installed target descriptor');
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

	/**
	 * Read a versioned service row from the installed SDK.
	 * @param array<string,mixed> $facts
	 * @return array<string,mixed>
	 */
	public static function service(string $name, array $facts /** array<string,mixed> */): array
	{
		$binding = self::descriptor()['services'][$name] ?? null;
		$file = $binding['catalog'] ?? null;
		if (!is_string($file) || !preg_match('~^[a-z0-9_]+/[a-z0-9_]+\.json$~D', $file)
			|| !is_array($binding['supplemental'] ?? null) || !array_is_list($binding['supplemental'])) {
			throw new \RuntimeException("Missing SDK service binding for $name");
		}
		$bytes = @file_get_contents(dirname(__DIR__, 2) . '/runtime_2/platform/' . $file);
		if ($bytes === false || hash('sha256', $bytes) !== ($binding['sha256'] ?? null)) {
			throw new \RuntimeException("Incompatible SDK service catalog for $name");
		}
		$catalog = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
		$row = $catalog['targets'][$facts['triple']] ?? null;
		if (($catalog['revision'] ?? null) !== 1 || !is_array($row) || !$row || $facts['triple'] !== self::descriptor()['triple']) {
			throw new \RuntimeException("Unsupported SDK service target for $name");
		}
		if ($name === 'io') {
			$roles = [
				'io_unix_close'=>['void', ['i64']],
				'io_standard_stream'=>['ptr', ['i32']], 'io_open'=>['ptr', ['ptr', 'ptr']],
				'io_tell'=>['i64', ['ptr']], 'io_seek'=>['i32', ['ptr', 'i64', 'i32']],
				'stdout_format_word'=>['i32', ['ptr', 'i64', 'ptr', 'i64']],
			];
			if (($row['stdio'] ?? null) !== ['stdin'=>0, 'stdout'=>1, 'stderr'=>2]
				|| array_keys($row['external'] ?? []) !== array_keys($roles)) throw new \RuntimeException('Invalid SDK stream roles');
			foreach ($roles as $role => $signature) {
				$binding = $row['external'][$role];
				if (!self::identifier($binding[0] ?? null) || $binding !== [$binding[0], ...$signature]) {
					throw new \RuntimeException("Invalid SDK stream binding for $role");
				}
			}
			return $row;
		}
		if ($name === 'json_locale') $row = ['json_locale'=>$row];
		if ($name === 'core' || $name === 'wide') {
			if (($name === 'core' && ($row['workers'] ?? null) !== self::descriptor()['workers'])
				|| !is_array($row['external'] ?? null)
				|| !is_array($row['services'] ?? null) || array_diff($row['services'], $facts['services'] ?? [])) {
				throw new \RuntimeException('Incompatible SDK service selection');
			}
			if ($name === 'wide') {
				foreach (['datetime_gmtime_r', 'datetime_localtime_r', 'datetime_mktime'] as $role) {
					if (($facts['external'][$role] ?? null) !== ($row['external'][$role] ?? null)) {
						throw new \RuntimeException("Unexpected SDK calendar binding for $role");
					}
				}
			}
			foreach ($row['external'] as $role => $binding) {
				if (($facts['external'][$role] ?? null) !== $binding || !self::identifier($binding[0] ?? null)) {
					throw new \RuntimeException("Incompatible SDK service binding for $role");
				}
			}
			unset($row['services'], $row['workers'], $row['external']);
			if ($name === 'core' && !isset($row['worker_host'], $row['worker_startup_status'], $row['datetime_clock'])) {
				throw new \RuntimeException('Incomplete SDK Core layout');
			}
		}
		foreach ($row as $operation => $fields) {
			if (!array_key_exists($operation, $facts) && in_array($operation, $binding['supplemental'], true)) continue;
			if (($facts[$operation] ?? null) !== $fields) throw new \RuntimeException("Incompatible SDK facts for $operation");
		}
		return $row;
	}

	/** Validate SDK-owned adapter inputs before including their digests in the link plan.
	 * @return list<string>
	 */
	public static function adapters(): array
	{
		$paths = [];
		foreach (Llvm2_Target::facts()['adapter_objects'] ?? [] as $name => $digest) {
			$path = __DIR__ . '/' . $name;
			if (!preg_match('/^[a-z0-9_]+\.(obj|o)$/D', $name) || !is_file($path) || is_link($path)
				|| hash_file('sha256', $path) !== $digest || !Llvm_Store::binary($path, true)) {
				throw new \RuntimeException('Incompatible SDK adapter object');
			}
			$paths[] = $path;
		}
		return $paths;
	}

	/** A cross toolchain may build a product even when this host cannot execute it. */
	public static function buildable(): bool
	{
		if (self::native()) return true;
		$cross = self::descriptor()['cross'] ?? null;
		return ($cross['family'] ?? null) === PHP_OS_FAMILY && is_array($cross['machines'] ?? null)
			&& in_array(php_uname('m'), $cross['machines'], true);
	}

	/** Use the same developer SDK for C headers and system library link stubs. */
	private static function developer_sdk(): string
	{
		$sdk = trim((string)shell_exec('/usr/bin/xcrun --sdk macosx --show-sdk-path'));
		if (!$sdk || !is_file("$sdk/SDKSettings.json")) throw new \RuntimeException('Missing macOS SDK');
		return $sdk;
	}

	/** Select framework arguments and the SDK files whose contents affect the link.
	 * @return array{arguments:list<string>,inputs:list<string>}
	 */
	public static function framework_plan(string ...$services): array
	{
		$plans = self::service('wide', Llvm2_Target::facts())['framework_plans'] ?? [];
		$plan = ['frameworks'=>[], 'libraries'=>[]];
		foreach ($services as $service) {
			$row = $plans[$service] ?? null;
			if (!is_array($row) || array_keys($row) !== array_keys($plan) || !$row['frameworks']) {
				throw new \RuntimeException("Missing SDK framework selection for $service");
			}
			foreach ($row as $kind => $names) {
				if (!is_array($names) || !array_is_list($names)) throw new \RuntimeException("Invalid SDK $kind");
				foreach ($names as $name) {
					if (!is_string($name) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $name)) {
						throw new \RuntimeException("Invalid SDK dependency in $kind");
					}
					$plan[$kind][$name] = $name;
				}
			}
		}
		$root = realpath(self::developer_sdk());
		$arguments = $inputs = [];
		foreach ($plan as $kind => $names) {
			foreach ($names as $name) {
				if ($kind === 'frameworks') {
					$path = "$root/System/Library/Frameworks/$name.framework/$name.tbd";
					array_push($arguments, '-framework', $name);
				} else {
					$path = "$root/usr/lib/lib$name.tbd";
					$arguments[] = "-l$name";
				}
				$file = realpath($path);
				if (!$root || !$file || !str_starts_with($file, "$root/") || !is_file($file) || !filesize($file)
					|| in_array($file, $inputs, true)) throw new \RuntimeException("Invalid SDK link input for $name");
				$inputs[] = $file;
			}
		}
		return ['arguments'=>$arguments, 'inputs'=>$inputs];
	}

	/** Verify the selected application's bundled Mach-O closure, including all indirect inputs.
	 * @return list<string> The direct library comes first. The receipt is the last cache input.
	 */
	public static function packaged_libraries(string $service, string $name): array
	{
		$base = dirname(__DIR__, 2) . '/host-tools';
		if (!file_exists($base) && !is_link($base)) return [];
		$root = "$base/runtime";
		$manifest = "$root/manifest.json";
		if (realpath($manifest) !== $manifest || !is_file($manifest)) throw new \RuntimeException('Missing SDK runtime receipt');
		$row = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
		$closure = $row['services'][$service] ?? null;
		if (($row['revision'] ?? null) !== 1 || !is_array($row['files'] ?? null) || !is_array($closure)
			|| !array_is_list($closure) || ($closure[0] ?? null) !== $name) {
			throw new \RuntimeException("Invalid SDK runtime closure for $service");
		}
		require_once __DIR__ . '/../host/llvm_macho.php';
		$files = [];
		foreach ($closure as $library) {
			if (!is_string($library) || !preg_match('/^lib[A-Za-z0-9_+-]+([.][0-9]+)*[.]dylib$/D', $library)
				|| isset($files[$library]) || !is_string($row['files'][$library] ?? null)) {
				throw new \RuntimeException("Invalid SDK runtime dependency for $service");
			}
			$path = "$root/$library";
			if (!Llvm_Macho::library($path, $library, true) || hash_file('sha256', $path) !== $row['files'][$library]) {
				throw new \RuntimeException("Incompatible SDK runtime dependency $library");
			}
			$files[$library] = $path;
		}
		return [...array_values($files), $manifest];
	}

	/** Resolve the selected link input from the validated service catalog.
	 * @param array<string,mixed> $facts Staged target and service data.
	 */
	public static function system_library(string $service, array $facts /** array<string,mixed> */): string
	{
		$wide = self::service('wide', $facts);
		$library = $wide['dynamic_libraries'][$service] ?? null;
		if ($library !== null) {
			$name = $library['name'] ?? null;
			$directories = $library['directories'] ?? null;
			if (!is_string($name) || !preg_match('/^lib[A-Za-z0-9_]+[.][0-9]+[.]dylib$/D', $name)
				|| !is_array($directories) || !array_is_list($directories) || !$directories) {
				throw new \RuntimeException("Invalid SDK library selection for $service");
			}
			require_once __DIR__ . '/../host/llvm_macho.php';
			$packaged = self::packaged_libraries($service, $name);
			if ($packaged) return $packaged[0];
			foreach ($directories as $directory) {
				if (!is_string($directory) || !preg_match('~^(/[a-zA-Z0-9_-]+)+$~D', $directory)) {
					throw new \RuntimeException("Invalid SDK library directory for $service");
				}
				$path = realpath("$directory/$name");
				if (!$path) continue;
				if (!Llvm_Macho::library($path, $name)) throw new \RuntimeException("Incompatible SDK library for $service");
				return $path;
			}
			throw new \RuntimeException("Missing SDK library for $service");
		}
		$stubs = $wide['system_stubs'] ?? [];
		$name = $stubs[$service] ?? null;
		if (!is_string($name) || !preg_match('/^lib[A-Za-z0-9_]+(?:[.][0-9]+)*[.]tbd$/D', $name)) {
			throw new \RuntimeException("Missing SDK link stub for $service");
		}
		$root = realpath(self::developer_sdk() . '/usr/lib');
		$path = $root ? realpath("$root/$name") : false;
		if (!$path || !str_starts_with($path, "$root/") || !is_file($path) || !filesize($path)) {
			throw new \RuntimeException("Invalid SDK link stub for $service");
		}
		return $path;
	}

	/** @return list<string> Trusted driver inputs shared by native objects, archives and links. */
	public static function driver_flags(bool $headers = false): array
	{
		$target = self::descriptor();
		if ($target['object']['format'] === 'macho') {
			$flags = ['--target=' . $target['triple'], '-mcpu=' . $target['cpu']];
			if ($headers) {
				$sdk = self::developer_sdk();
				array_push($flags, '-isysroot', $sdk, '--sysroot=' . $sdk);
			}
			return $flags;
		}
		$flags = ['-march=' . $target['cpu']];
		// Omit the wall-clock COFF timestamp so restoring the same IR reproduces the library.
		if ($target['object']['format'] === 'coff') $flags[] = '-mno-incremental-linker-compatible';
		if (self::native()) {
			if ($headers && $target['object']['format'] === 'coff') {
				require_once __DIR__ . '/../host/llvm_coff.php';
				array_push($flags, ...Llvm_Coff::header_flags());
			}
			return $flags;
		}
		if (!self::buildable()) throw new \RuntimeException('No installed toolchain for this host and target');
		$cross = $target['cross'];
		foreach (['sysroot', 'gcc_toolchain', 'headers'] as $name) {
			if (!$headers && $name === 'headers') continue;
			$path = $cross[$name] ?? null;
			if (!is_string($path) || !str_starts_with($path, '/')) {
				throw new \RuntimeException("Invalid SDK cross toolchain directory for $name");
			}
			if (self::$sysroot !== null) {
				$path = self::$sysroot . rtrim($path, '/');
				if (realpath($path) !== $path) throw new \RuntimeException("Invalid packaged toolchain directory for $name");
			}
			$cross[$name] = $path;
			if (!is_dir($path)) {
				throw new \RuntimeException("Missing SDK cross toolchain directory for $name");
			}
		}
		array_push($flags, '--target=' . $target['triple'], '--sysroot=' . $cross['sysroot'],
			'--gcc-toolchain=' . $cross['gcc_toolchain']);
		if ($headers) array_push($flags, '-nostdlibinc', '-isystem', $cross['headers']);
		return $flags;
	}

	public static function native(): bool
	{
		$host = self::descriptor()['host'];
		return PHP_OS_FAMILY === $host['family'] && in_array(php_uname('m'), $host['machines'], true);
	}
}
