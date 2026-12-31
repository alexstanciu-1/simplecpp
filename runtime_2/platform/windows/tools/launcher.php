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
require_once __DIR__ . '/targets.php';
$args = array_slice($argv, 1);
try {
	if (strcasecmp($argv[0], 'manage-target') === 0) {
		if (($args[0] ?? null) !== 'android') throw new RuntimeException('Expected an Android target command');
		$lock = target_lock(LOCK_EX);
		manage_target($argv, $manifest, true);
		exit(0);
	}
	$android = installed_android($args, $manifest);
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
require_once "$root/compiler/host/developer.php";
$status = Developer_Command::run($args, runtime_2: true, host_tools: realpath($bin));
if ($status === 0 && $android !== null) {
	foreach ($android['targets'] as $name => $abi) echo $name, ' ', ANDROID_TRIPLES[$name], "\n";
}
exit($status);
