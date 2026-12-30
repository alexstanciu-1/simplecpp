<?php

declare(strict_types=1);

use scpp\compiler\Developer_Command;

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
array_shift($argv);
if ($argv[0] === 'scpp-selector') {
    require dirname(__DIR__) . '/scpp-selector.php';
}
require_once dirname(__DIR__) . '/compiler/host/developer.php';
exit(Developer_Command::run(array_slice($argv, 1), runtime_2: true, host_tools: __DIR__ . '/bin'));
