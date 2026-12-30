<?php

declare(strict_types=1);

use scpp\compiler\Developer_Command;

putenv($argv[1] === 'x' ? "MIBS=$argv[2]" : 'MIBS');
$argv = array_slice($argv, 2);
$root = dirname(__DIR__);
$bytes = @file_get_contents(__DIR__ . '/manifest.json');
$manifest = $bytes === false ? null : json_decode($bytes, true);
$checksums = @file("$root/SHA256SUMS", FILE_IGNORE_NEW_LINES);
if (PHP_OS_FAMILY !== 'Darwin' || php_uname('m') !== 'arm64' || PHP_BINARY !== __DIR__ . '/bin/php'
	|| ($manifest['format'] ?? null) !== 'scpp-macos-host-tools-v1'
	|| ($manifest['php']['version'] ?? null) !== PHP_VERSION || !extension_loaded('ctype')
	|| !is_array($manifest['identity'] ?? null) || !$manifest['identity']
	|| $checksums === false || !in_array(hash('sha256', $bytes) . '  host-tools/manifest.json', $checksums, true)) {
	fwrite(STDERR, "Expected matching macOS host tools\n");
	exit(1);
}
foreach ($manifest['identity'] as $name => $digest) {
	$path = "$root/$name";
	if (realpath($path) !== $path || !is_file($path) || hash_file('sha256', $path) !== $digest) {
		fwrite(STDERR, "Mismatched installed macOS SDK input\n");
		exit(1);
	}
}
if (($argv[2] ?? '') === 'doctor') {
	foreach ($manifest['entries'] as $name => $record) {
		$path = __DIR__ . "/$name";
		if (realpath($path) !== $path || !is_file($path) || hash_file('sha256', $path) !== $record['sha256']) {
			fwrite(STDERR, "Mismatched installed macOS tool or dependency $name\n");
			exit(1);
		}
	}
	foreach ($manifest['aliases'] as $name => $destination) {
		if (@readlink(__DIR__ . "/bin/$name") !== $destination) {
			fwrite(STDERR, "Mismatched installed macOS tool alias $name\n");
			exit(1);
		}
	}
}
array_shift($argv);
if ($argv[0] === 'scpp-selector') {
	require "$root/scpp-selector.php";
}
require_once "$root/compiler/host/developer.php";
exit(Developer_Command::run(array_slice($argv, 1), runtime_2: true, host_tools: __DIR__ . '/bin'));
