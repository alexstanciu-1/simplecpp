<?php

declare(strict_types=1);

use scpp\compiler\Developer_Command;
use scpp\compiler\Sdk_Target;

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

array_shift($argv);
$root = dirname(__DIR__);
verify_identity($root, $manifest['native']);
if ($argv[0] === 'scpp-selector') {
    verify_identity($root, ['scpp-selector.php' => $manifest['entry_points']['scpp-selector.php']]);
    require "$root/scpp-selector.php";
}
$args = array_slice($argv, 1);
$split = array_search('--', $args, true);
$option = $manifest['optional']['linux-arm64'] ?? null;
$arm = $option !== null && in_array('--target=linux-arm64', array_slice($args, 0, $split === false ? null : $split), true);
if ($option !== null && ($arm || $args === ['targets'])) {
    $target = "$root/targets/linux-arm64";
    if (($option['triple'] ?? null) !== 'aarch64-unknown-linux-gnu' || realpath($target) !== $target) {
        fwrite(STDERR, "Expected the installed Linux ARM64 target\n");
        exit(1);
    }
    verify_identity($target, $option['identity']);
    if ($arm) $root = $target;
}
require_once "$root/compiler/host/developer.php";
if ($arm) Sdk_Target::select_sysroot(__DIR__ . '/sysroot');
$status = Developer_Command::run($args, runtime_2: true, host_tools: __DIR__ . '/bin');
if ($status === 0 && $args === ['targets'] && $option !== null) echo "linux-arm64 ", $option['triple'], "\n";
exit($status);
