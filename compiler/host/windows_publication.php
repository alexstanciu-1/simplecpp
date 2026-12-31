<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/llvm_coff.php';
require_once __DIR__ . '/../05_backend/cpp_support/publication.php';

/** Windows uses immutable private generations and a separately owned developer product. */
final class Windows_Publication
{
	/** Ninja starts a Windows process directly. Quote for the C runtime, then escape Ninja dollars.
	 * @param string[] $arguments
	 */
	public static function ninja_command(array $arguments /** list<string> */): string
	{
		$quoted = [];
		foreach ($arguments as $argument) {
			if (strpbrk($argument, "\0\r\n") !== false) throw new \RuntimeException('Invalid Ninja command argument');
			$word = '"';
			$slashes = 0;
			for ($i = 0; $i < strlen($argument); ++$i) {
				$byte = $argument[$i];
				if ($byte === '\\') {
					++$slashes;
					continue;
				}
				$word .= str_repeat('\\', $byte === '"' ? 2 * $slashes + 1 : $slashes) . $byte;
				$slashes = 0;
			}
			$quoted[] = $word . str_repeat('\\', 2 * $slashes) . '"';
		}
		return str_replace('$', '$$', implode(' ', $quoted));
	}

	/** Caller holds the native writer lock. The only mutable pointer is this small text file. */
	public static function current(): ?string
	{
		$path = 'llvm-current';
		if (is_link($path)) throw new \RuntimeException('Invalid native generation pointer');
		if (!file_exists($path)) return null;
		$value = is_file($path) ? @file_get_contents($path) : false;
		if (!is_string($value)) throw new \RuntimeException('Cannot read native generation pointer');
		self::check_generation($value);
		return $value;
	}

	private static function check_generation(string $generation): void
	{
		if (!preg_match('~^llvm-generations/[a-f0-9]{32}$~D', $generation)
			|| is_link('llvm-generations') || is_link($generation) || !is_dir($generation)) {
			throw new \RuntimeException('Invalid native generation');
		}
	}

	/** Commit only after the store has published the complete build record. */
	public static function activate(string $generation): void
	{
		self::check_generation($generation);
		self::verify($generation);
		self::current();
		Cpp_Publication::write('llvm-current', $generation);
	}

	/** Resolve a private executable while still holding the native writer lock. */
	public static function executable(): string
	{
		$generation = self::current() ?? throw new \RuntimeException('No active native generation');
		return getcwd() . '/' . $generation . '/program.exe';
	}

	/** Revalidate the chosen generation before copying outside the native writer lock.
	 * @param array<string,string>|null $dlls
	 */
	private static function verify(string $generation, ?array &$dlls = null): string
	{
		$exe = "$generation/program.exe";
		$record = "$generation/build.json";
		if (is_link($record) || !Llvm_Coff::binary($exe, false)) throw new \RuntimeException('Invalid Windows generation');
		$data = json_decode((string)@file_get_contents($record), true);
		$digest = hash_file('sha256', $exe);
		if (!$digest || ($data['digest'] ?? null) !== $digest) throw new \RuntimeException('Windows executable changed before publication');
		$dlls = $data['dlls'] ?? [];
		if (!is_array($dlls)) throw new \RuntimeException('Invalid Windows DLL generation');
		foreach ($dlls as $name => $hash) {
			if (!is_string($name) || !preg_match('/^[a-z0-9_][a-z0-9_-]*[.]dll$/D', $name)
				|| !Llvm_Coff::binary("$generation/$name", false, true) || hash_file('sha256', "$generation/$name") !== $hash) {
				throw new \RuntimeException('Windows DLL changed before publication');
			}
		}
		return $digest;
	}

	/** A package publishes content-addressed files first and module.json last.
	 * @return array<string,string> Relative product paths and source digests.
	 */
	private static function package(string $native): array /** array<string,string> */
	{
		$manifest = "$native/module.json";
		$bytes = is_link($manifest) ? false : @file_get_contents($manifest);
		$data = json_decode((string)$bytes, true);
		$id = $data['publication'] ?? null;
		if (($data['kind'] ?? null) !== 'archive' || !is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id)
			|| is_link("$native/$id") || is_link("$native/$id/interface.json")) throw new \RuntimeException('Invalid library publication');
		$text = @file_get_contents("$native/$id/interface.json");
		$interface = json_decode((string)$text, true);
		if (!$text || hash('sha256', $text) !== $id || !is_array($interface['archives'] ?? null)) {
			throw new \RuntimeException('Invalid library interface');
		}
		$files = [];
		foreach ($interface['archives'] as $hash) {
			if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) throw new \RuntimeException('Invalid archive name');
			$source = "$native/$id/$hash.a";
			if (is_link($source) || !is_file($source) || hash_file('sha256', $source) !== $hash) {
				throw new \RuntimeException('Damaged Windows library archive');
			}
			$files["$id/$hash.a"] = $hash;
		}
		$notice = "$id/LICENSE.timelib.rst";
		if (is_link("$native/$notice")) throw new \RuntimeException('Invalid library notice');
		if (is_file("$native/$notice")) $files[$notice] = hash_file('sha256', "$native/$notice");
		$files["$id/interface.json"] = $id;
		$files['module.json'] = hash('sha256', $bytes);
		return $files;
	}

	/** Public copies are owned only while their private receipts still match their contents.
	 * @return array<string,string>
	 */
	private static function receipt(string $file): array /** array<string,string> */
	{
		if (is_link($file)) throw new \RuntimeException('Invalid Windows product receipt');
		if (!file_exists($file)) return [];
		$entries = json_decode((string)@file_get_contents($file), true);
		if (!is_array($entries)) throw new \RuntimeException('Invalid Windows product receipt');
		foreach ($entries as $name => $digest) {
			if (!is_string($name) || !preg_match('~^(?:program\.exe|module\.json|[0-9a-f]{64}/(?:program[.]exe|[a-z0-9_][a-z0-9_-]*[.]dll|[0-9a-f]{64}\.a|interface\.json|LICENSE\.timelib\.rst))$~D', $name)
				|| !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D', $digest)) {
				throw new \RuntimeException('Invalid Windows product receipt');
			}
		}
		return $entries;
	}

	private static function marker(string $work, string $path): string
	{
		return $work . '/windows-product-' . hash('sha256', basename($path)) . '.json';
	}

	/** Serialize public copies independently of the shorter native generation switch. */
	public static function product(string $work, string $path, ?string $executable): string
	{
		$file = "$work/windows-product.lock";
		$lock = is_link($file) ? false : @fopen($file, 'c');
		if (!$lock) throw new \RuntimeException('Cannot open Windows publication lock');
		try {
			if (!flock($lock, \LOCK_EX)) throw new \RuntimeException('Cannot lock Windows publication');
			return self::copy_product($work, $path, $executable);
		}
		finally {
			fclose($lock);
		}
	}

	/** Publish a complete executable and DLL set with one directory rename.
	 * @param array<string,string> $files
	 * @param array<string,string> $owned
	 */
	private static function executable_set(string $generation, string $path, string $marker, array $files, array $owned): string
	{
		$id = hash('sha256', json_encode($files, JSON_THROW_ON_ERROR));
		$base = "$path/$id";
		if (is_link($path) || is_link($base) || (!is_dir($path) && !@mkdir($path))) {
			throw new \RuntimeException("Invalid Windows product directory: $path");
		}
		if (is_dir($base)) {
			foreach ($files as $name => $digest) {
				if (($owned["$id/$name"] ?? null) !== $digest || is_link("$base/$name")
					|| @hash_file('sha256', "$base/$name") !== $digest) throw new \RuntimeException("Foreign product: $base/$name");
			}
			return "$base/program.exe";
		}
		$stage = "$path/.scpp-" . bin2hex(random_bytes(12));
		if (!mkdir($stage)) throw new \RuntimeException('Cannot stage Windows executable set');
		$next = $owned;
		try {
			foreach ($files as $name => $digest) {
				if (!copy("$generation/$name", "$stage/$name") || hash_file('sha256', "$stage/$name") !== $digest) {
					throw new \RuntimeException("Cannot stage Windows product: $name");
				}
				$next["$id/$name"] = $digest;
			}
			Cpp_Publication::write($marker, json_encode($next, JSON_THROW_ON_ERROR));
			if (!@rename($stage, $base)) {
				Cpp_Publication::write($marker, json_encode($owned, JSON_THROW_ON_ERROR));
				throw new \RuntimeException("Cannot publish Windows product: $base");
			}
		} finally {
			if (is_dir($stage)) {
				foreach ($files as $name => $_) if (is_file("$stage/$name")) unlink("$stage/$name");
				rmdir($stage);
			}
		}
		return "$base/program.exe";
	}

	/** Copy to a staged sibling so failed replacement leaves the last executable or manifest intact. */
	private static function copy_product(string $work, string $path, ?string $executable): string
	{
		$native = "$work/native";
		if (is_link($native) || is_link(dirname($path)) || is_link(dirname($path, 2))) {
			throw new \RuntimeException('Unsafe Windows product directory');
		}
		$marker = self::marker($work, $path);
		$owned = self::receipt($marker);
		if ($executable !== null) {
			$generation = dirname($executable);
			if (is_link($generation) || is_link("$native/llvm-generations") || !is_dir("$native/llvm-generations")
				|| !preg_match('/^[a-f0-9]{32}$/D', basename($generation))
				|| realpath(dirname($generation)) !== realpath("$native/llvm-generations")
				|| is_link("$native/llvm-current")
				|| @file_get_contents("$native/llvm-current") !== 'llvm-generations/' . basename($generation)
				|| basename($executable) !== 'program.exe') throw new \RuntimeException('Unexpected Windows executable path');
			$files = ['program.exe'=>self::verify($generation, $dlls)];
			if ($dlls) return self::executable_set($generation, $path, $marker, $files + $dlls, $owned);
		} else {
			$files = self::package($native);
			if (is_link($path) || (file_exists($path) && !array_diff_key($owned, ['program.exe'=>true]))) {
				throw new \RuntimeException("Foreign library directory: $path");
			}
		}
		foreach ($files as $name => $digest) {
			$target = $executable === null ? "$path/$name" : "$path.exe";
			$source = $executable ?? "$native/$name";
			$dir = dirname($target);
			if (is_link($source) || is_link($dir) || is_link($target)) throw new \RuntimeException("Unsafe product: $target");
			if (file_exists($target)) {
				if (!is_file($target) || !isset($owned[$name]) || hash_file('sha256', $target) !== $owned[$name]) {
					throw new \RuntimeException("Foreign product: $target");
				}
				if ($digest === $owned[$name]) continue;
			}
			if (!is_dir($dir) && !@mkdir($dir, 0777, true)) throw new \RuntimeException("Cannot create $dir");
			$stage = Cpp_Publication::reserve($target);
			try {
				if (!@copy($source, $stage) || hash_file('sha256', $stage) !== $digest) {
					throw new \RuntimeException("Cannot stage Windows product: $target");
				}
				$next = [$name=>$digest] + $owned;
				Cpp_Publication::write($marker, json_encode($next, \JSON_THROW_ON_ERROR));
				try {
					Cpp_Publication::replace($stage, $target);
				} catch (\Throwable $error) {
					Cpp_Publication::write($marker, json_encode($owned, \JSON_THROW_ON_ERROR));
					throw $error;
				}
				$owned = $next;
			}
			finally {
				if (is_file($stage)) unlink($stage);
			}
		}
		return $executable === null ? $path : "$path.exe";
	}

	/** The developer command verifies its private cache marker before calling this method. */
	public static function clean(string $work, string $path): void
	{
		if (is_link(dirname($path)) || is_link(dirname($path, 2))) return;
		$entries = self::receipt(self::marker($work, $path));
		$dirs = [];
		foreach ($entries as $name => $digest) {
			if ($name !== 'program.exe' && is_link($path)) continue;
			$target = $name === 'program.exe' ? "$path.exe" : "$path/$name";
			if (is_link(dirname($target)) || is_link($target) || !is_file($target)
				|| hash_file('sha256', $target) !== $digest) continue;
			if (!@unlink($target)) throw new \RuntimeException("Cannot remove $target");
			if (str_contains($name, '/')) $dirs[dirname($target)] = true;
		}
		foreach ($dirs as $dir => $_) @rmdir($dir);
		if ($dirs && !is_link($path)) @rmdir($path);
	}
}
