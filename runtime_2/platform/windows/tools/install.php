<?php

declare(strict_types=1);

use scpp\compiler\Host_Path;

require_once __DIR__ . '/compiler/host/path.php';

function load_record(string $path): array
{
	$bytes = @file_get_contents($path);
	if ($bytes === false) throw new RuntimeException("Cannot read $path");
	return json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
}

function copy_stage(string $source, string $dest): void
{
	if (!mkdir($dest)) throw new RuntimeException("Cannot create $dest");
	foreach (new FilesystemIterator($source) as $entry) {
		$to = "$dest/" . $entry->getFilename();
		if ($entry->isLink()) throw new RuntimeException("Unexpected source link $entry");
		if ($entry->isDir()) copy_stage($entry->getPathname(), $to);
		elseif (!$entry->isFile() || !copy($entry->getPathname(), $to)) throw new RuntimeException("Cannot copy $entry");
	}
}

function discard_tree(string $root): void
{
	foreach (new FilesystemIterator($root) as $entry) {
		if ($entry->isDir() && !$entry->isLink()) discard_tree($entry->getPathname());
		else unlink($entry->getPathname());
	}
	rmdir($root);
}

function snapshot_file(string $root, string $to, mixed $name, mixed $pin): void
{
	if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*$/D', $name)
		|| !is_string($pin) || !preg_match('/^[0-9a-f]{64}$/D', $pin)) throw new RuntimeException('Invalid input file pin');
	$path = realpath("$root/$name");
	if (!$path || !Host_Path::contains_file($root, $path) || !is_file($path) || file_exists("$to/$name")
		|| !copy($path, "$to/$name") || hash_file('sha256', "$to/$name") !== $pin) {
		throw new RuntimeException("Windows SDK input mismatch for $name");
	}
}

/** Snapshot only the listed files. Each publisher also checks its own required header and notice set. */
function snapshot_inputs(string $manifest, string $work): array
{
	$path = realpath($manifest);
	if (!$path || !is_file($path) || !copy($path, "$work/wide.json")) throw new RuntimeException('Missing Windows Wide input');
	$record = load_record("$work/wide.json");
	$inputs = $record['inputs'] ?? null;
	$roles = ['pcre2', 'curl', 'mariadb', 'webview2', 'fcgi'];
	if (($record['format'] ?? null) !== 'runtime-2-windows-wide-v1' || ($record['target'] ?? null) !== 'windows-x86_64'
		|| !is_array($inputs) || count($inputs) !== count($roles) || array_diff($roles, array_keys($inputs))) {
		throw new RuntimeException('Expected five Windows Wide companion receipts');
	}
	foreach ($roles as $role) {
		$root = realpath(dirname($path) . "/$role");
		$to = "$work/$role";
		if (!$root || !Host_Path::contains_file(dirname($path), $root) || !mkdir($to)) throw new RuntimeException("Missing $role directory");
		snapshot_file($root, $to, 'input.json', $inputs[$role]);
		$data = load_record("$to/input.json");
		$keys = ['archive', 'notice'];
		if ($role === 'mariadb') $keys[] = 'dll';
		if ($role === 'webview2') $keys[] = 'attribution';
		if ($role === 'pcre2') $keys[] = 'header';
		foreach ($keys as $key) snapshot_file($root, $to, $data[$key]['path'] ?? null, $data[$key]['sha256'] ?? null);
		if ($role === 'pcre2') continue;
		$headers = $data['headers'] ?? null;
		$include = realpath("$root/$role");
		if (!$include || !Host_Path::contains_file($root, $include) || !$headers || !is_array($headers)
			|| !mkdir("$to/$role")) throw new RuntimeException("Missing $role headers");
		foreach ($headers as $name => $pin) snapshot_file($include, "$to/$role", $name, $pin);
	}
	return $inputs;
}

function publish_sdk(string $work, string $dest, ?string $manifest): void
{
	$target = load_record(__DIR__ . '/compiler/metadata/installed-target.json');
	$wide = $manifest !== null;
	if (($target['id'] ?? null) !== 'windows-x86_64' || !array_key_exists('webview_provider', $target)
		|| $target['webview_provider'] !== ($wide ? 'webview2' : null) || is_dir(__DIR__ . '/compiler/generated')) {
		throw new RuntimeException('Expected an unpublished Windows stage matching the WebView provider selection');
	}
	$inputs = $wide ? snapshot_inputs($manifest, $work) : [];
	$sdk = "$work/sdk";
	copy_stage(__DIR__, $sdk);
	$run = static function(string $script, string ...$args) use ($sdk): void {
		$process = proc_open([PHP_BINARY, '-n', "$sdk/$script.php", ...$args], [STDIN, STDOUT, STDERR], $pipes, $sdk);
		if (!$process || proc_close($process) !== 0) throw new RuntimeException("Publication failed in $script");
	};
	$run('compiler/metadata/publish', "$sdk/compiler/generated", '--profile=private-boxed-packed-history-proof-v1', '--cooperative-async');
	$run('publish_text');
	$run('publish_text_archive', "$work/text", '-O2');
	foreach (['sparse_cursor', 'query', 'form', 'json', 'json_structural', 'filesystem', 'fields'] as $name) $run("publish_$name");
	if ($wide) {
		$run('publish_json_document');
		$run('publish_json_document', '--pull-reader');
		foreach (['utc', 'clock', 'date', 'strtotime'] as $part) $run("publish_datetime_$part", '--activate');
		$run('publish_regex', "--pcre2-input=$work/pcre2/input.json");
		$run('publish_io');
		$run('publish_process_peak_rss', '--activate');
		$run('publish_curl', '--activate', "--curl-input=$work/curl/input.json");
		$run('publish_mysqli', '--activate', "--mariadb-input=$work/mariadb/input.json");
		$run('publish_ui', '--activate');
		$run('publish_ui', '--activate-webview', "--webview2-input=$work/webview2/input.json");
		$run('publish_fcgi', '--activate', "--fcgi-input=$work/fcgi/input.json");
		// Retain the reviewed JSON inputs after the disposable archives and headers retire.
		$records = "$sdk/windows-inputs";
		if (!mkdir($records) || !copy("$work/wide.json", "$records/wide.json")) {
			throw new RuntimeException('Cannot retain Windows Wide manifest');
		}
		foreach ($inputs as $role => $pin) {
			if (!copy("$work/$role/input.json", "$records/$role.json") || hash_file('sha256', "$records/$role.json") !== $pin) {
				throw new RuntimeException("Cannot retain Windows $role receipt");
			}
		}
	}
	$run('publish_cooperative', '--activate');
	$run('publish_worker_probe', '--activate');
	if (is_dir("$sdk/worker-probe-build")) discard_tree("$sdk/worker-probe-build");
	$receipt = ['format'=>'runtime-2-windows-install-v1', 'target'=>$target['id'], 'profile'=>$wide ? 'wide' : 'core',
		'webview_provider'=>$target['webview_provider'], 'manifest_sha256'=>$wide ? hash_file('sha256', "$work/wide.json") : null,
		'inputs'=>$inputs];
	$bytes = json_encode($receipt, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
	if (file_put_contents("$sdk/windows-install.json", $bytes) !== strlen($bytes)
		|| file_exists($dest) || !rename($sdk, $dest)) throw new RuntimeException("Cannot publish SDK to $dest");
}

try {
	if (PHP_OS_FAMILY !== 'Windows' || $argc < 2 || $argc > 3 || ($argc === 3 && !str_starts_with($argv[2], '--wide-input='))) {
		throw new RuntimeException('Usage: php -n install_windows.php NEW_DIRECTORY [--wide-input=MANIFEST]');
	}
	$parent = realpath(dirname($argv[1]));
	$name = basename($argv[1]);
	if (!$parent || !is_dir($parent) || $parent === __DIR__ || Host_Path::contains_file(__DIR__, $parent)
		|| $name === '' || preg_match('/[. ]$/D', $name) || file_exists("$parent/$name") || is_link("$parent/$name")) {
		throw new RuntimeException('Expected a new SDK directory outside the source stage');
	}
	$work = "$parent/.scpp-" . bin2hex(random_bytes(5));
	if (!mkdir($work)) throw new RuntimeException('Cannot create SDK scratch directory');
	try {
		publish_sdk($work, "$parent/$name", $argc === 3 ? substr($argv[2], strlen('--wide-input=')) : null);
	} finally {
		discard_tree($work);
	}
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
