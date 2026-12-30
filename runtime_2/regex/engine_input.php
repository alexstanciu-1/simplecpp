<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select exactly the native PCRE2 bytes and the notice that accompanies them. */
final class Regex_Engine_Input
{
	public const string OPTION = '--pcre2-input=';
	public const string NOTICE = 'LICENSE.pcre2.txt';
	public const string RECEIPT = 'pcre2-notice.json';

	private function __construct(public private(set) string $archive, private ?string $notice = null,
		private ?string $origin = null, public private(set) ?string $header = null)
	{
	}

	public static function explicit(string $path): self
	{
		$source = Host_Path::is_absolute($path) ? realpath($path) : false;
		$contents = $source && is_file($source) ? @file_get_contents($source) : false;
		if ($contents === false) throw new \RuntimeException('Expected an absolute PCRE2 input receipt path');
		$input = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
		$origin = $input['origin'] ?? null;
		if (!is_string($origin) || trim($origin) === '') throw new \RuntimeException('Expected PCRE2 input origin');
		$root = dirname($source);
		$archive = self::pinned_file($root, $input['archive'] ?? null, 'archive');
		$notice = self::pinned_file($root, $input['notice'] ?? null, 'notice');
		$header = isset($input['header']) ? self::pinned_file($root, $input['header'], 'header') : null;
		return new self($archive, $notice, $origin, $header);
	}

	private static function pinned_file(string $root, mixed $entry, string $kind): string
	{
		$name = $entry['path'] ?? null;
		$pin = $entry['sha256'] ?? null;
		if (!is_string($name) || $name === '' || Host_Path::is_absolute($name) || str_contains($name, "\0")
			|| !is_string($pin) || !preg_match('/^[0-9a-f]{64}$/D', $pin)) {
			throw new \RuntimeException("Expected pinned PCRE2 $kind path and SHA-256");
		}
		$prefix = rtrim($root, '/') . '/';
		$path = realpath($prefix . $name);
		$contents = $path && Host_Path::contains_file($root, $path) && is_file($path) ? @file_get_contents($path) : false;
		if ($contents === false || $contents === '' || hash('sha256', $contents) !== $pin) {
			throw new \RuntimeException("PCRE2 $kind does not match the input receipt");
		}
		return $contents;
	}

	public static function discover(string $clang, string $target, string $directory): self
	{
		$found = Native_Build::execute([$clang, "--target=$target", '-print-file-name=libpcre2-8.a'], $directory);
		$path = $found->exit_code === 0 ? realpath(trim($found->stdout)) : false;
		if (!$path || !is_file($path)) throw new \RuntimeException('Expected a local PCRE2-8 development archive');
		$archive = @file_get_contents($path);
		if ($archive === false) throw new \RuntimeException('Cannot read the local PCRE2-8 development archive');
		return self::dpkg_notice($path, $archive, $directory) ?? new self($archive);
	}

	/** Record a system-provided notice only when the installed package identifies both inputs. */
	private static function dpkg_notice(string $path, string $archive, string $directory): ?self
	{
		try {
			$dpkg = Native_Build::executable('dpkg-query');
		} catch (\RuntimeException) {
			return null;
		}
		$notice_path = '/usr/share/doc/libpcre2-dev/copyright';
		$owner = self::dpkg_owner($dpkg, $path, $directory);
		if ($owner === null || $owner !== self::dpkg_owner($dpkg, $notice_path, $directory)) return null;
		$notice = @file_get_contents($notice_path);
		if ($notice === false || $notice === '') return null;
		$digests = Native_Build::execute([$dpkg, '--control-show', $owner, 'md5sums'], $directory);
		if ($digests->exit_code !== 0) return null;
		foreach ([$path => $archive, $notice_path => $notice] as $file => $contents) {
			$row = md5($contents) . '  ' . ltrim($file, '/');
			if (!in_array($row, explode("\n", $digests->stdout), true)) return null;
		}
		$version = Native_Build::execute([$dpkg, '-W', '-f=${binary:Package} ${Version}', $owner], $directory);
		$origin = trim($version->stdout);
		return $version->exit_code === 0 && $origin !== '' ? new self($archive, $notice, $origin) : null;
	}

	private static function dpkg_owner(string $dpkg, string $path, string $directory): ?string
	{
		$result = Native_Build::execute([$dpkg, '-S', '--', $path], $directory);
		if ($result->exit_code !== 0) return null;
		$pattern = '/^(libpcre2-dev(?::[a-z0-9-]+)?): ' . preg_quote($path, '/') . '$/D';
		return preg_match($pattern, trim($result->stdout), $match) ? $match[1] : null;
	}

	public function publish_notice(string $directory): void
	{
		if ($this->notice === null) return;
		Library_Build::write($directory . '/' . self::NOTICE, $this->notice);
		$receipt = ['format'=>'runtime-2-pcre2-notice-v1', 'origin'=>$this->origin,
			'archive_sha256'=>hash('sha256', $this->archive), 'notice_sha256'=>hash('sha256', $this->notice)];
		Library_Build::write($directory . '/' . self::RECEIPT, json_encode($receipt, JSON_THROW_ON_ERROR) . "\n");
	}
}
