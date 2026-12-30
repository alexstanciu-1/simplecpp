<?php

declare(strict_types=1);

// Exercise the actual detached readers with amended host identities in memory.
$directory = $argv[1] . '/host-tools';
require_once "$directory/targets.php";
$host = json_decode(file_get_contents("$directory/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
if ($host['profile'] !== 'wide') throw new RuntimeException('Expected Wide host');
foreach (array_slice($argv, 2) as $target) {
    $id = hash_file('sha256', "$target/target.json");
    target_record($target, $host, $id);
    $missing = $altered = $partial = $other = $host;
    unset($missing['linux_arm64_host']);
    unset($partial['linux_arm64_host']['compiler/metadata/installed-target.json']);
    $altered['linux_arm64_host']['compiler/generated/fundamentals.json'] = str_repeat('0', 64);
    $other['linux_arm64_host']['compiler/host/developer.php'] = str_repeat('0', 64);
    foreach ([$missing, $partial, $altered, $other] as $invalid) {
        try {
            target_record($target, $invalid, $id);
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(), 'ARM64')) throw $error;
            continue;
        }
        throw new RuntimeException('Accepted a missing or altered desktop identity');
    }
    echo "Verified Wide host identity for $target\n";
}
