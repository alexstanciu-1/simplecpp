<?php

declare(strict_types=1);

require_once __DIR__ . '/host.php';
require_once __DIR__ . '/targets.php';
require_once __DIR__ . '/android.php';

try {
    $host = $manifest;
    verify_identity(dirname(__DIR__), $host['native']);
    $android = ($argv[1] ?? null) === 'android';
    if ($host['machine'] !== 'x86_64' || PHP_BINARY !== __DIR__ . '/bin/php'
        || ($host['profile'] !== 'core' && !($android && $host['profile'] === 'wide'))) {
        throw new RuntimeException('Expected a packaged x86-64 host with support for this target');
    }
    $lock = target_lock(LOCK_EX);
    manage_target($argv, $host, $android);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
