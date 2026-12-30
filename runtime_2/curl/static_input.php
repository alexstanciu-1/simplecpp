<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select one static libcurl, its complete public header set and its notice together. */
final class Curl_Static_Input
{
	public const string OPTION = '--curl-input=';
	private const array HEADERS = [
		'curl.h', 'curlver.h', 'easy.h', 'header.h', 'mprintf.h', 'multi.h', 'options.h',
		'stdcheaders.h', 'system.h', 'typecheck-gcc.h', 'urlapi.h', 'websockets.h',
	];

	private function __construct(public private(set) string $archive, public private(set) string $include,
		private string $origin, private string $notice)
	{
	}

	public static function stage(string $path, string $work): self
	{
		$source = Host_Path::is_absolute($path) ? realpath($path) : false;
		$contents = $source && is_file($source) ? @file_get_contents($source) : false;
		if ($contents === false) throw new \RuntimeException('Expected an absolute libcurl receipt path');
		$input = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
		$origin = $input['origin'] ?? null;
		$headers = $input['headers'] ?? null;
		if (!is_string($origin) || trim($origin) === '' || !is_array($headers)
			|| count($headers) !== count(self::HEADERS)) throw new \RuntimeException('Expected libcurl origin and public headers');
		$root = dirname($source);
		$archive = self::pinned($root, $input['archive']['path'] ?? null, $input['archive']['sha256'] ?? null);
		$notice = self::pinned($root, $input['notice']['path'] ?? null, $input['notice']['sha256'] ?? null);
		$include = "$work/include-" . hash('sha256', $contents);
		if (!is_dir("$include/curl") && !@mkdir("$include/curl", 0777, true) && !is_dir("$include/curl")) {
			throw new \RuntimeException('Cannot stage the libcurl headers');
		}
		foreach (self::HEADERS as $name) {
			Library_Build::write("$include/curl/$name", self::pinned($root, "curl/$name", $headers[$name] ?? null));
		}
		$file = "$work/" . hash('sha256', $archive) . '.a';
		Library_Build::write($file, $archive);
		return new self($file, $include, $origin, $notice);
	}

	private static function pinned(string $root, mixed $name, mixed $pin): string
	{
		if (!is_string($name) || !preg_match('~^(?:curl/)?[a-zA-Z0-9._-]+$~D', $name)
			|| !is_string($pin) || !preg_match('/^[0-9a-f]{64}$/D', $pin)) throw new \RuntimeException('Expected pinned libcurl file');
		$path = realpath("$root/$name");
		$bytes = $path && Host_Path::contains_file($root, $path) && is_file($path) ? @file_get_contents($path) : false;
		if ($bytes === false || $bytes === '' || hash('sha256', $bytes) !== $pin) {
			throw new \RuntimeException("libcurl $name does not match the input receipt");
		}
		return $bytes;
	}

	public function publish_notice(string $generation): void
	{
		Library_Build::write("$generation/LICENSE.curl.txt", $this->notice);
		$receipt = ['format'=>'runtime-2-curl-notice-v1', 'origin'=>$this->origin,
			'archive_sha256'=>basename($this->archive, '.a'), 'notice_sha256'=>hash('sha256', $this->notice)];
		Library_Build::write("$generation/curl-notice.json", json_encode($receipt, JSON_THROW_ON_ERROR) . "\n");
	}
}
