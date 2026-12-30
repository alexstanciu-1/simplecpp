<?php

declare(strict_types=1);

use scpp\compiler\Developer_Command;

$root = dirname(__DIR__);
$bytes = @file_get_contents(__DIR__ . '/manifest.json');
$manifest = $bytes === false ? null : json_decode($bytes, true);
if (PHP_OS_FAMILY !== 'Darwin' || php_uname('m') !== 'arm64' || PHP_BINARY !== __DIR__ . '/bin/php'
	|| ($manifest['format'] ?? null) !== 'scpp-macos-host-tools-v1'
	|| ($manifest['php']['version'] ?? null) !== PHP_VERSION || !extension_loaded('ctype')
	|| !is_array($manifest['identity'] ?? null) || !$manifest['identity']) {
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
array_shift($argv);
if ($argv[0] === 'scpp-selector') {
	require "$root/scpp-selector.php";
}
require_once "$root/compiler/host/developer.php";
exit(Developer_Command::run(array_slice($argv, 1), runtime_2: true, host_tools: __DIR__ . '/bin'));
