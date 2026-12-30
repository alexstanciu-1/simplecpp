<?php

declare(strict_types=1);

/** Readers hold the directory lock for the lifetime of a foreign compile. */
function target_lock(int $mode)
{
    $base = dirname(__DIR__) . '/targets';
    $handle = realpath($base) === $base ? @fopen($base, 'r') : false;
    if (!$handle || !flock($handle, $mode)) throw new RuntimeException('Cannot lock the packaged target directory');
    return $handle;
}

function target_selection(string $base): array
{
    $path = "$base/selection.json";
    if (!file_exists($path) && !is_link($path)) return ['active'=>null, 'previous'=>null];
    if (!is_file($path) || is_link($path)) throw new RuntimeException('Invalid target selection file');
    $row = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($row) || array_keys($row) !== ['active', 'previous']) throw new RuntimeException('Invalid target selection');
    foreach ($row as $id) {
        if ($id !== null && (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id))) {
            throw new RuntimeException('Invalid installed target identity');
        }
    }
    return $row;
}

/** Check that a separate package belongs to this host, catalog and exact compiler. */
function target_record(string $directory, array $host, string $id): array
{
    $path = "$directory/target.json";
    if (realpath($path) !== $path || !is_file($path)) throw new RuntimeException('Missing ARM64 target manifest');
    $bytes = file_get_contents($path);
    if (hash('sha256', $bytes) !== $id) throw new RuntimeException('Unexpected ARM64 manifest checksum');
    $row = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    if (is_array($row['host'] ?? null)) ksort($row['host']);
    ksort($host['native']);
    if (!in_array($row['format'] ?? null, ['scpp-linux-arm64-core-v1', 'scpp-linux-arm64-wide-v1'], true)
        || ($row['triple'] ?? null) !== 'aarch64-unknown-linux-gnu'
        || ($row['compiler_sha256'] ?? null) !== $host['compiler_sha256']
        || ($row['host'] ?? null) !== $host['native'] || !is_array($row['files'] ?? null)
        || !isset($row['files']['sysroot/usr/aarch64-linux-gnu/lib/libc.so.6'])) {
        throw new RuntimeException('Incompatible ARM64 target and host SDK');
    }
    foreach (['compiler/metadata/installed-target.json', 'compiler/metadata/linux-arm64.json',
        'compiler/generated/fundamentals.json', 'compiler/host/developer.php', 'compiler/metadata/sdk_target.php'] as $name) {
        $hash = $row['identity'][$name] ?? null;
        if (!$hash || ($row['files'][$name] ?? null) !== $hash
            || (str_ends_with($name, '.php') && $host['native'][$name] !== $hash)
            || realpath("$directory/$name") !== "$directory/$name" || hash_file('sha256', "$directory/$name") !== $hash) {
            throw new RuntimeException('Incompatible ARM64 compiler or catalog');
        }
    }
    $wide = $row['format'] === 'scpp-linux-arm64-wide-v1';
    $catalog = json_decode(file_get_contents("$directory/runtime_2/module.json"), true, flags: JSON_THROW_ON_ERROR);
    $modules = array_keys($catalog['modules']);
    $required = ['numeric', 'datetime', 'json', 'regex', 'filesystem', 'io', 'process', 'curl',
        'mysqli', 'ui', 'webview', 'fcgi'];
    if (($wide && (array_diff($required, $modules) || empty($row['application_libraries'])))
        || (!$wide && (array_intersect(['regex', 'curl', 'webview'], $modules) || isset($row['application_libraries'])))) {
        throw new RuntimeException('Incompatible ARM64 module profile');
    }
    if ($wide) {
        $inputs = [];
        foreach ($row['files'] as $name => $hash) {
            if (!preg_match('~^compiler/metadata/[a-z0-9_]+_library\.json$~D', $name)) continue;
            $facts = json_decode(file_get_contents("$directory/$name"), true, flags: JSON_THROW_ON_ERROR);
            if (($facts['target'] ?? null) !== $row['triple'] || !isset($facts['soname'])) {
                throw new RuntimeException('Unexpected ARM64 companion metadata');
            }
            $inputs[$facts['soname']] = true;
        }
        if (array_diff_key($inputs, $row['application_libraries']) || array_diff_key($row['application_libraries'], $inputs)) {
            throw new RuntimeException('Unexpected ARM64 companion library set');
        }
    }
    foreach ($row['application_libraries'] ?? [] as $soname => $library) {
        if (!isset($library['sha256']) || ($row['files']["sysroot/usr/aarch64-linux-gnu/lib/$soname"] ?? null) !== $library['sha256']) {
            throw new RuntimeException('Incorrect ARM64 companion library checksum');
        }
    }
    $descriptor = json_decode(file_get_contents("$directory/compiler/metadata/installed-target.json"), true, flags: JSON_THROW_ON_ERROR);
    if (($descriptor['id'] ?? null) !== 'linux-arm64' || ($descriptor['triple'] ?? null) !== $row['triple']) {
        throw new RuntimeException('Incompatible ARM64 target descriptor');
    }
    return $row;
}
