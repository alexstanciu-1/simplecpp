<?php

declare(strict_types=1);

$bytes = @file_get_contents(__DIR__ . '/manifest.json');
$checksums = @file(__DIR__ . '/SHA256SUMS', FILE_IGNORE_NEW_LINES);
$manifest = $bytes === false ? null : json_decode($bytes, true);
if (PHP_OS_FAMILY !== 'Linux' || PHP_BINARY !== __DIR__ . '/bin/php'
    || ($manifest['format'] ?? null) !== 'scpp-linux-host-tools-v1'
    || ($manifest['machine'] ?? null) !== php_uname('m')
    || ($manifest['php'][0] ?? null) !== PHP_VERSION
    || $checksums === false || !in_array(hash('sha256', $bytes) . '  manifest.json', $checksums, true)) {
    fwrite(STDERR, "Expected a matching Linux host tools manifest\n");
    exit(1);
}
/** Verify only package-owned relative files under the selected canonical directory. */
function verify_identity(string $root, array $identity): void
{
    foreach ($identity as $name => $digest) {
        $path = "$root/$name";
        if (realpath($path) !== $path || !is_file($path) || hash_file('sha256', $path) !== $digest) {
            fwrite(STDERR, "Mismatched installed Linux SDK input\n");
            exit(1);
        }
    }
}
