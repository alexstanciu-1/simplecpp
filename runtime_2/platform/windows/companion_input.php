<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the companion archive, its public headers, notice and optional DLL as a unit. */
final class Windows_Companion_Input
{
	private const array HEADERS = [
		'curl'=>['curl.h', 'curlver.h', 'easy.h', 'header.h', 'mprintf.h', 'multi.h', 'options.h',
			'stdcheaders.h', 'system.h', 'typecheck-gcc.h', 'urlapi.h', 'websockets.h'],
		'webview2'=>['WebView2.h'],
		'fcgi'=>['fcgiapp.h'],
		'mariadb'=>['errmsg.h', 'ma_list.h', 'ma_pvio.h', 'ma_tls.h', 'mariadb_com.h', 'mariadb_ctype.h',
			'mariadb_dyncol.h', 'mariadb_rpl.h', 'mariadb_stmt.h', 'mariadb_version.h', 'mysql.h', 'mysqld_error.h'],
	];

	private function __construct(public private(set) string $archive, public private(set) string $include,
		private string $kind, private string $origin, private string $notice, private ?string $dll, private ?string $attribution)
	{
	}

	public static function stage(string $kind, string $path, string $work): self
	{
		$source = Host_Path::is_absolute($path) ? realpath($path) : false;
		$contents = $source && is_file($source) ? @file_get_contents($source) : false;
		if ($contents === false) throw new \RuntimeException('Expected an absolute companion receipt path');
		$input = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
		$origin = $input['origin'] ?? null;
		$headers = $input['headers'] ?? null;
		if (!is_string($origin) || trim($origin) === '' || !is_array($headers)
			|| count($headers) !== count(self::HEADERS[$kind])) throw new \RuntimeException('Expected companion origin and public headers');
		$root = dirname($source);
		$archive = self::pinned($root, $input['archive']['path'] ?? null, $input['archive']['sha256'] ?? null);
		$notice = self::pinned($root, $input['notice']['path'] ?? null, $input['notice']['sha256'] ?? null);
		$include = "$work/include-" . hash('sha256', $contents);
		if (!is_dir("$include/$kind") && !@mkdir("$include/$kind", 0777, true) && !is_dir("$include/$kind")) {
			throw new \RuntimeException('Cannot stage the companion headers');
		}
		foreach (self::HEADERS[$kind] as $name) {
			Library_Build::write("$include/$kind/$name", self::pinned($root, "$kind/$name", $headers[$name] ?? null));
		}
		$file = "$work/" . hash('sha256', $archive) . '.a';
		Library_Build::write($file, $archive);
		$dll = null;
		if ($kind === 'mariadb') {
			if (($input['dll']['path'] ?? null) !== 'libmariadb.dll') throw new \RuntimeException('Expected Connector/C DLL');
			$dll = self::pinned($root, 'libmariadb.dll', $input['dll']['sha256'] ?? null);
			Library_Build::write("$work/libmariadb.dll", $dll);
		}
		$attribution = $kind === 'webview2'
			? self::pinned($root, $input['attribution']['path'] ?? null, $input['attribution']['sha256'] ?? null) : null;
		return new self($file, $include, $kind, $origin, $notice, $dll, $attribution);
	}

	private static function pinned(string $root, mixed $name, mixed $pin): string
	{
		if (!is_string($name) || !preg_match('~^(?:(?:curl|fcgi|mariadb|webview2)/)?[a-zA-Z0-9._-]+$~D', $name)
			|| !is_string($pin) || !preg_match('/^[0-9a-f]{64}$/D', $pin)) throw new \RuntimeException('Expected pinned companion file');
		$path = realpath("$root/$name");
		$bytes = $path && Host_Path::contains_file($root, $path) && is_file($path) ? @file_get_contents($path) : false;
		if ($bytes === false || $bytes === '' || hash('sha256', $bytes) !== $pin) {
			throw new \RuntimeException("companion $name does not match the input receipt");
		}
		return $bytes;
	}

	public function publish_notice(string $generation): void
	{
		$kind = $this->kind;
		Library_Build::write("$generation/LICENSE.$kind.txt", $this->notice);
		$receipt = ['format'=>"runtime-2-$kind-notice-v1", 'origin'=>$this->origin,
			'archive_sha256'=>basename($this->archive, '.a'), 'notice_sha256'=>hash('sha256', $this->notice)];
		if ($this->attribution !== null) {
			Library_Build::write("$generation/NOTICE.$kind.txt", $this->attribution);
			$receipt['attribution_sha256'] = hash('sha256', $this->attribution);
		}
		Library_Build::write("$generation/$kind-notice.json", json_encode($receipt, JSON_THROW_ON_ERROR) . "\n");
		if ($this->dll !== null) {
			Library_Build::write("$generation/libmariadb.dll", $this->dll);
			$runtime = ['format'=>'runtime-2-dlls-v1', 'archive_sha256'=>$receipt['archive_sha256'],
				'files'=>[['name'=>'libmariadb.dll', 'sha256'=>hash('sha256', $this->dll)]]];
			Library_Build::write("$generation/runtime-dlls.json", json_encode($runtime, JSON_THROW_ON_ERROR) . "\n");
		}
	}
}
