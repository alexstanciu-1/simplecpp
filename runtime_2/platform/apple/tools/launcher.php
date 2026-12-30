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
$args = array_slice($argv, 1);
$split = array_search('--', $args, true);
$options = array_slice($args, 0, $split === false ? null : $split);
$android = array_values(array_filter($options, static fn(string $arg): bool => str_starts_with($arg, '--target=android-')));
$manager = $argv[0] === 'manage-target';
$installed = null;
if ($manager || $args === ['targets'] || $android) {
	require_once __DIR__ . '/target_install.php';
	require_once __DIR__ . '/android.php';
	try {
		$base = "$root/targets";
		$lock = fopen(__DIR__ . '/manifest.json', 'r');
		if (realpath($base) !== $base || !is_dir($base) || !$lock || !flock($lock, $manager ? LOCK_EX : LOCK_SH)) {
			throw new RuntimeException('Cannot lock the packaged target directory');
		}
		if ($manager) {
			if (($args[0] ?? null) !== 'android') throw new RuntimeException('Expected an Android package');
			manage_target($argv, $manifest, true);
			exit(0);
		}
		$directory = android_base($base);
		$generation = target_selection($directory)['active'];
		if ($generation !== null) $installed = android_record("$directory/$generation", $manifest, $generation);
		if ($android) {
			$target = substr($android[0], 9);
			if (!isset($installed['targets'][$target])) throw new RuntimeException('Expected an installed Android SDK target');
			if (count($args) !== 2 || !in_array('doctor', $args, true)) {
				throw new RuntimeException('Embedded Android targets use manage-target android export and an external NDK');
			}
			android_doctor("$directory/$generation", $installed, $target);
			exit(0);
		}
	} catch (Throwable $error) {
		fwrite(STDERR, $error->getMessage() . "\n");
		exit(1);
	}
}
require_once "$root/compiler/host/developer.php";
$status = Developer_Command::run($args, runtime_2: true, host_tools: __DIR__ . '/bin');
if ($status === 0 && $args === ['targets'] && $installed !== null) {
	foreach (array_keys($installed['targets']) as $target) echo $target, ' ', ANDROID_TRIPLES[$target], "\n";
}
exit($status);
