<?php

declare(strict_types=1);

use scpp\compiler\Developer_Command;

$root = dirname(__DIR__);
$bin = __DIR__ . '/bin';
$bytes = @file_get_contents(__DIR__ . '/manifest.json');
$manifest = $bytes === false ? null : json_decode($bytes, true);
if (PHP_OS_FAMILY !== 'Windows' || realpath(PHP_BINARY) !== realpath("$bin/php.exe")
	|| ($manifest['format'] ?? null) !== 'scpp-windows-host-tools-v1'
	|| ($manifest['target'] ?? null) !== 'windows-x86_64' || PHP_INT_SIZE !== 8
	|| !is_array($manifest['files'] ?? null)
	|| @file_get_contents(__DIR__ . '/manifest.sha256') !== hash('sha256', $bytes) . "\n") {
	fwrite(STDERR, "Expected matching Windows host tools and manifest\n");
	exit(1);
}
foreach ($manifest['files'] as $name => $digest) {
	$file = "$root/$name";
	if (!is_file($file) || is_link($file) || hash_file('sha256', $file) !== $digest) {
		fwrite(STDERR, "Missing or changed Windows SDK input: $name\n");
		exit(1);
	}
}
array_shift($argv);
if (strcasecmp($argv[0], 'scpp-selector') === 0) require "$root/scpp-selector";
require_once "$root/compiler/host/developer.php";
exit(Developer_Command::run(array_slice($argv, 1), runtime_2: true, host_tools: realpath($bin)));
