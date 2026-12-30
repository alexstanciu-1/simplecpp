<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../metadata/sdk_target.php';

/** Project-local objects and atomic runnable generations, always under the native writer lock. */
final class Llvm_Store
{
	/** PROPERTIES */
	private ?string $current;
	private bool $independent;
	/** @var array<string,mixed> */
	private array $record;
	/** @var array<string,string> Verified object paths and byte identities for this attempt. */
	public private(set) array $objects = [];

	/** CONSTRUCTOR */
	/** Open the dedicated LLVM build directory under the coordinator lock. Never replace a foreign executable or follow store symlinks. */
	public function __construct(bool $independent = false)
	{
		$this->independent = $independent;
		clearstatcache(true);
		foreach (['llvm-objects', 'llvm-generations', 'llvm-cpp'] as $dir) {
			if (is_link($dir) || (!is_dir($dir) && !mkdir($dir))) throw new \RuntimeException('Unsafe native store: ' . $dir);
		}
		if (is_link('program') ? readlink('program') !== 'llvm-current/program' : file_exists('program')) {
			throw new \RuntimeException('Use a dedicated native directory for LLVM builds');
		}
		if (DIRECTORY_SEPARATOR === '\\') {
			require_once __DIR__ . '/windows_publication.php';
			$this->current = Windows_Publication::current();
		} else {
			$this->current = is_link('llvm-current') ? readlink('llvm-current') : null;
		}
		if ($this->current === null && file_exists('llvm-current')) throw new \RuntimeException('Invalid native generation pointer');
		$this->record = self::generation($this->current);
		// Validate both roots before allowing a new publication to supersede either one.
		self::generation($this->record['previous'] ?? null);
	}

	/** METHODS */
	/** A compilation key alone cannot detect an incomplete or damaged object. */
	public function reuse(string $path): bool
	{
		if (isset($this->objects[$path])) return true;
		if (is_link($path) || is_link($path . '.sha256') || !is_file($path) || !is_file($path . '.sha256')) return false;
		$digest = file_get_contents($path . '.sha256');
		if (llvm_toolchain::digest($path) !== $digest) return false;
		// Reject a replacement object even if its own sidecar was copied with it.
		if ($this->independent && isset($this->record['objects'][$path])
			&& ($this->record['objects'][$path] !== $digest)) {
			return false;
		}
		$this->objects[$path] = $digest;
		return true;
	}

	/** Complete objects survive subsequent failures, including failed links. */
	public function accept(string $temporary, string $path): void
	{
		if (!self::binary($temporary, true)) {
			throw new \RuntimeException('Invalid LLVM object: ' . $temporary);
		}
		$digest = llvm_toolchain::digest($temporary);
		Cpp_Publication::replace($temporary, $path);
		Cpp_Publication::write($path . '.sha256', $digest);
		$this->objects[$path] = $digest;
	}

	/** Native C++ dependencies stay under Ninja. Snapshot its completed object for immutable link inputs. */
	public function snapshot(string $source): string
	{
		$digest = llvm_toolchain::digest($source);
		$path = 'llvm-objects/' . $digest . '.o';
		if (!$this->reuse($path)) {
			$temp = Cpp_Publication::reserve($path);
			try {
				if (!copy($source, $temp)) throw new \RuntimeException('Cannot stage native object');
				$this->accept($temp, $path);
			}
			finally {
				if (is_file($temp)) unlink($temp);
			}
		}
		return $path;
	}

	/** The executable identity is checked independently of missing or repaired input objects. */
	public function runnable(string $key): bool
	{
		if ($this->independent && (($this->record['objects'] ?? []) != $this->objects)) {
			return false;
		}
		if ($this->current === null) return false;
		$exe = $this->current . '/' . self::product_name();
		return ($this->record['link'] ?? null) === $key && is_file($exe) && is_executable($exe) && !is_link($exe)
			&& llvm_toolchain::digest($exe) === $this->record['digest'];
	}

	/** The only switch visible to readers is the final same-directory rename of the current pointer.
	 * @param array<string,mixed> $inputs
	 * @param array<string,string> $dlls
	 */
	public function publish(string $generation, string $key, array $inputs, array $dlls = []): void
	{
		$exe = $generation . '/' . self::product_name();
		if (!self::binary($exe, false) || !is_executable($exe)) throw new \RuntimeException('Linker produced no executable');
		$record = ['previous' => $this->current, 'link' => $key, 'plan' => $inputs,
			'objects' => $this->objects, 'digest' => llvm_toolchain::digest($exe)];
		if ($dlls) $record['dlls'] = $dlls;
		Cpp_Publication::write($generation . '/build.json', json_encode($record, \JSON_THROW_ON_ERROR));
		if (DIRECTORY_SEPARATOR === '\\') {
			Windows_Publication::activate($generation);
		} else {
			$this->expose();
			$next = 'llvm-next-' . bin2hex(random_bytes(12));
			if (!symlink($generation, $next)) throw new \RuntimeException('Cannot stage native generation');
			try {
				Cpp_Publication::replace($next, 'llvm-current');
			}
			finally {
				if (is_link($next)) unlink($next);
			}
		}
		$this->current = $generation;
		$this->record = $record;
	}

	/** Restore a removed public alias without touching the binary. */
	public function expose(): void
	{
		if (DIRECTORY_SEPARATOR === '\\') return;
		if (!is_link('program') && !symlink('llvm-current/program', 'program')) throw new \RuntimeException('Cannot expose executable');
	}

	/** Only current, previous and the most recent failed attempt own object roots. */
	public function retire(bool $success): void
	{
		$failed = 'llvm-failed.json';
		if ($success) {
			if (is_file($failed) || is_link($failed)) unlink($failed);
		} else {
			Cpp_Publication::write($failed, json_encode($this->objects, \JSON_THROW_ON_ERROR));
		}
		$previous = $this->record['previous'] ?? null;
		$prior = self::generation($previous);
		$live = $this->objects + ($this->record['objects'] ?? []) + ($prior['objects'] ?? []);
		foreach (glob('llvm-next-*') as $path) {
			if (is_link($path) && preg_match('/^llvm-next-[0-9a-f]{24}$/D', $path)) unlink($path);
		}
		foreach (glob('llvm-objects/.scpp-entry-*') as $path) {
			if (is_file($path) && preg_match('/\.scpp-entry-[a-zA-Z0-9]{6}$/D', $path)) unlink($path);
		}
		foreach (glob('llvm-objects/*') as $path) {
			if (preg_match('~^(llvm-objects/[a-f0-9]{64}\.o)(?:\.sha256)?$~D', $path, $match) && !isset($live[$match[1]])) {
				unlink($path);
			}
		}
		foreach (glob('llvm-generations/*') as $path) {
			if ($path === $this->current || $path === $previous || is_link($path) || !self::owned($path)) continue;
			if (DIRECTORY_SEPARATOR === '\\') {
				$old = is_link("$path/build.json") ? null : json_decode((string)@file_get_contents("$path/build.json"), true);
				foreach ($old['dlls'] ?? [] as $name => $hash) {
					if (is_string($name) && preg_match('/^[a-z0-9_][a-z0-9_-]*[.]dll$/D', $name)
						&& !is_link("$path/$name") && @hash_file('sha256', "$path/$name") === $hash) @unlink("$path/$name");
				}
			}
			foreach (['program', 'program.exe', 'program.pdb', 'build.json'] as $file) {
				if (is_file("$path/$file") || is_link("$path/$file")) unlink("$path/$file");
			}
			@rmdir($path);
		}
	}

	/** STATIC METHODS */
	public static function product_name(): string
	{
		return DIRECTORY_SEPARATOR === '\\' ? 'program.exe' : 'program';
	}

	/** The coordinator closes this handle even if an exception trace retains the store. */
	public static function acquire(): mixed /** file_lock_handle */
	{
		$lock = '.scpp-native.lock';
		if (is_link($lock) || (file_exists($lock) && !is_file($lock))) throw new \RuntimeException('Unsafe native lock');
		$handle = fopen($lock, 'c');
		if (!$handle || !flock($handle, \LOCK_EX)) throw new \RuntimeException('Cannot lock native directory');
		return $handle;
	}

	/** Verify the target machine and artifact kind at every publication boundary. */
	public static function binary(string $path, bool $object): bool
	{
		$format = Sdk_Target::descriptor()['object']['format'];
		if ($format === 'macho') {
			require_once __DIR__ . '/llvm_macho.php';
			return Llvm_Macho::binary($path, $object);
		}
		if ($format === 'coff') {
			require_once __DIR__ . '/llvm_coff.php';
			return Llvm_Coff::binary($path, $object);
		}
		return self::elf($path, $object);
	}

	/** Require a matching ELF relocatable object, or an executable including PIE. */
	public static function elf(string $path, bool $object): bool
	{
		if (!is_file($path) || is_link($path)) return false;
		$header = file_get_contents($path, false, null, 0, 64);
		return strlen($header) === 64 && str_starts_with($header, "\x7fELF\x02\x01\x01")
			&& substr($header, 18, 2) === pack('v', Sdk_Target::descriptor()['object']['machine'])
			&& in_array(substr($header, 16, 2), $object ? ["\x01\x00"] : ["\x02\x00", "\x03\x00"], true);
	}

	private static function owned(string $path): bool
	{
		return preg_match('~^llvm-generations/[a-f0-9]{32}$~D', $path) === 1;
	}

	/** @return array<string,mixed> */
	private static function generation(?string $path): array
	{
		if ($path === null) return [];
		if (!self::owned($path) || is_link($path) || is_link($path . '/build.json')) throw new \RuntimeException('Invalid native generation');
		$data = json_decode((string)@file_get_contents($path . '/build.json'), true);
		if (!is_array($data['plan'] ?? null) || llvm_toolchain::key($data['plan']) !== ($data['link'] ?? null)
			|| !is_array($data['objects'] ?? null) || !is_string($data['link'] ?? null) || !is_string($data['digest'] ?? null)
			|| (isset($data['previous']) && (!is_string($data['previous']) || !self::owned($data['previous'])))) throw new \RuntimeException('Invalid native build record');
		return $data;
	}
}
