<?php

declare(strict_types=1);

use scpp\compiler\Sdk_Target;

if ($argc !== 3) throw new RuntimeException('Expected a new SDK stage and a desktop target');
$metadata = $argv[1] . '/compiler/metadata';
require_once "$metadata/sdk_target.php";
$profile = match ($argv[2]) {
    'linux-x86_64' => "$metadata/linux-x86_64.sdk.json",
    'windows-x86_64' => __DIR__ . '/windows/x86_64.sdk.json',
    'macos-arm64' => __DIR__ . '/apple/arm64.sdk.json',
    'linux-arm64' => __DIR__ . '/linux/arm64.sdk.json',
    default => throw new RuntimeException('Unknown desktop SDK target'),
};
if (file_exists("$metadata/installed-target.json") || !copy($profile, "$metadata/installed-target.json")) {
    throw new RuntimeException('Expected a fresh SDK target directory');
}
$descriptor = Sdk_Target::descriptor();
if ($descriptor['id'] !== $argv[2]) throw new RuntimeException('Mismatched desktop SDK target');
if ($descriptor['object']['format'] !== 'elf') {
    // Bootstrap the scalar and text catalog without inheriting Linux service layouts.
    $source = json_decode(file_get_contents("$metadata/linux-x86_64.json"), true, flags: JSON_THROW_ON_ERROR);
    $common = ['fixed_integers', 'native_integers', 'double', 'schema', 'char_bits', 'pointer_bytes',
        'owner_control', 'scalar_cursor', 'cli_helpers', 'return_abi', 'diagnostics', 'inline_boxed_scalars',
        'nullable_storage', 'text'];
    $facts = array_intersect_key($source, array_flip($common));
    $facts['triple'] = $descriptor['triple'];
    $facts['layout'] = $descriptor['layout'];
    $facts['services'] = array_values(array_filter($source['services'], static fn(string $name): bool =>
        !preg_match('/^(datetime-|filesystem-|process-|worker-|regex-)/D', $name)));
    $facts['external'] = array_intersect_key($source['external'], array_flip([
        'c_string_length', 'find_byte', 'environment', 'write', 'terminate', 'decimal', 'allocate', 'release', 'compare',
    ]));
    foreach (['core', 'wide'] as $group) {
        $binding = $descriptor['services'][$group] ?? null;
        if ($binding === null) continue;
        $file = $binding['catalog'];
        $directory = $argv[1] . '/runtime_2/platform';
        if (!preg_match('~^[a-z0-9_]+/(core|wide)\.json$~D', $file) || basename($file) !== "$group.json"
            || (!is_dir(dirname("$directory/$file")) && !mkdir(dirname("$directory/$file"), 0755, true))
            || !copy(__DIR__ . "/$file", "$directory/$file")
            || hash_file('sha256', "$directory/$file") !== $binding['sha256']) {
            throw new RuntimeException('Cannot stage the SDK service catalog');
        }
        $catalog = json_decode(file_get_contents("$directory/$file"), true, flags: JSON_THROW_ON_ERROR);
        $core = $catalog['targets'][$descriptor['triple']] ?? throw new RuntimeException('Missing SDK service profile');
        $facts['external'] = array_replace($facts['external'], $core['external']);
        $facts['services'] = array_values(array_unique(array_merge($facts['services'], $core['services'])));
        $facts += array_intersect_key($core, array_flip(['worker_host', 'worker_startup_status', 'datetime_clock', 'datetime_utc', 'regex_pcre2', 'system_stubs', 'startup_libraries', 'dynamic_libraries', 'framework_plans',
            'process_peak_rss', 'process_current_rss', 'process_shell']));
        Sdk_Target::service($group, $facts);
    }
    if ($descriptor['object']['format'] === 'macho') {
        $file = 'apple/filesystem.json';
        if (!copy(__DIR__ . "/$file", "$directory/$file")) throw new RuntimeException('Cannot stage Apple filesystem ABI');
        $catalog = json_decode(file_get_contents("$directory/$file"), true, flags: JSON_THROW_ON_ERROR);
        $facts += $catalog['targets'][$descriptor['triple']];
        $facts['filesystem_mutation'] = ['mkdir_mode'=>0777];
        foreach ($source['services'] as $name) {
            if (str_starts_with($name, 'filesystem-')) $facts['services'][] = $name;
        }
        foreach ($source['external'] as $role => $binding) {
            if (str_starts_with($role, 'filesystem_')) $facts['external'][$role] = $binding;
        }
        $resolve = $descriptor['services']['filesystem']['realpath'] ?? null;
        if ($resolve !== 'realpath$DARWIN_EXTSN') throw new RuntimeException('Unexpected Darwin realpath binding');
        $facts['external']['filesystem_realpath'][0] = $resolve;
        foreach (['filesystem_scan_errno', 'filesystem_snapshot_errno'] as $role) {
            $facts['external'][$role][0] = $descriptor['services']['filesystem']['errno'];
        }
        foreach (['filesystem_mkdir', 'filesystem_copy_chmod'] as $role) {
            $facts['external'][$role][2][1] = 'i16 zeroext';
        }
        Sdk_Target::service('filesystem', $facts);
        $flags = ['clang', ...Sdk_Target::driver_flags(true),
            '-std=c17', '-Wall', '-Wextra', '-Werror'];
        foreach ([['-fsyntax-only', __DIR__ . '/apple/pthread_abi.c'],
                  ['-O2', '-c', __DIR__ . '/apple/clock.c', '-o', "$metadata/clock.o"]] as $job) {
            $process = proc_open([...$flags, ...$job], [['null'], STDOUT, STDERR], $pipes);
            if (!$process || proc_close($process) !== 0) throw new RuntimeException('Cannot qualify the Apple Core ABI');
        }
        $facts['adapter_objects'] = ['clock.o' => hash_file('sha256', "$metadata/clock.o")];
    }
    if ($descriptor['object']['format'] === 'coff') {
        $file = 'windows/io.json';
        if (!copy(__DIR__ . "/$file", "$directory/$file")) throw new RuntimeException('Cannot stage stream ABI');
        $io = Sdk_Target::service('io', $facts);
        $facts['external'] += $io['external'];
        $file = 'windows/json_locale.json';
        if (!copy(__DIR__ . "/$file", "$directory/$file")) throw new RuntimeException('Cannot stage decimal ABI');
        $catalog = json_decode(file_get_contents("$directory/$file"), true, flags: JSON_THROW_ON_ERROR);
        $facts['json_locale'] = $catalog['targets'][$descriptor['triple']];
        Sdk_Target::service('json_locale', $facts);
        $facts['native_integers']['long'] = $facts['native_integers']['int'];
        $facts['fixed_integers']['int64']['native_name'] = 'long long';
        $facts['fixed_integers']['uint64']['native_name'] = 'unsigned long long';
        $facts['odr_comdat'] = true;
        $facts['external']['write'][0] = 'scpp_windows_write';
        $facts['external']['decimal'] = ['scpp_windows_decimal', 'i32', ['i32', 'ptr', 'i64']];
        array_push($facts['services'], 'filesystem-mutation', 'filesystem-status', 'filesystem-measure', 'filesystem-read', 'filesystem-write');
        array_push($facts['services'], 'filesystem-scan-bridge', 'filesystem-stage', 'filesystem-realpath', 'filesystem-snapshot');
        $facts['external'] += $descriptor['services']['filesystem']['external'];
        foreach (['filesystem_read', 'filesystem_read_error', 'filesystem_write', 'filesystem_close'] as $binding) {
            $facts['external'][$binding] = $source['external'][$binding];
        }
        foreach ($descriptor['services']['filesystem']['mutations'] as $name => $binding) {
            $facts['external']["filesystem_$name"] = $binding;
        }
        $facts['external']['filesystem_open'] = $descriptor['services']['filesystem']['open'];
        $facts['external']['filesystem_status'] = $descriptor['services']['filesystem']['status'];
        $file = 'windows/filesystem.json';
        if (!copy(__DIR__ . "/$file", "$directory/$file")) throw new RuntimeException('Cannot stage filesystem ABI');
        $catalog = json_decode(file_get_contents("$directory/$file"), true, flags: JSON_THROW_ON_ERROR);
        $facts += $catalog['targets'][$descriptor['triple']];
        Sdk_Target::service('filesystem', $facts);
        foreach (['output', 'stamp', 'file', 'mutation', 'clock', 'workers', 'scan', 'stage', 'realpath', 'snapshot', 'rss', 'stdio', 'calendar'] as $name) {
            $adapter = "$metadata/$name.obj";
            $process = proc_open(['clang', '--target=' . $descriptor['triple'], '-march=' . $descriptor['cpu'],
                '-ffreestanding', '-std=c17', '-Wall', '-Wextra', '-Werror', '-O2', '-c',
                __DIR__ . "/windows/$name.c", '-o', $adapter], [['null'], STDOUT, STDERR], $pipes);
            if (!$process || proc_close($process) !== 0) throw new RuntimeException("Cannot publish the Windows $name adapter");
            $facts['adapter_objects']["$name.obj"] = hash_file('sha256', $adapter);
        }
    }
    $bytes = json_encode($facts, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
    if (file_put_contents(Sdk_Target::path(), $bytes) !== strlen($bytes)) throw new RuntimeException('Cannot stage native facts');
    Sdk_Target::bytes();
    exit(0);
}
$platform = $argv[1] . '/runtime_2/platform/linux';
if (!mkdir($platform, 0755, true) || !copy(__DIR__ . '/linux/filesystem.json', "$platform/filesystem.json")) {
    throw new RuntimeException('Cannot stage the Linux filesystem catalog');
}
$catalog = json_decode(file_get_contents("$platform/filesystem.json"), true, flags: JSON_THROW_ON_ERROR);
$row = $catalog['targets'][$descriptor['triple']] ?? null;
if (($catalog['revision'] ?? null) !== 1 || !is_array($row)
    || array_keys($row) !== ['filesystem_status', 'filesystem_snapshot', 'filesystem_copy', 'filesystem_lock']) {
    throw new RuntimeException('Missing Linux filesystem facts');
}
$base = json_decode(file_get_contents("$metadata/linux-x86_64.json"), true, flags: JSON_THROW_ON_ERROR);
if ($descriptor['id'] === 'linux-arm64') {
    // The target packages share Linux service names. Check each selected DSO at link time.
    foreach (glob("$metadata/*.json") as $file) {
        $service = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (($service['target'] ?? null) !== $base['triple']) continue;
        if (isset($service['elf']) && $service['elf'] === [2, 1, 3, 62] && isset($service['soname'])) {
            $service['elf'][3] = $descriptor['object']['machine'];
        } elseif (basename($file) !== 'process_shell.json') {
            throw new RuntimeException('Unexpected Linux service layout ' . basename($file));
        }
        $service['target'] = $descriptor['triple'];
        $serialized = json_encode($service, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
        if (file_put_contents($file, $serialized) !== strlen($serialized)) throw new RuntimeException('Cannot stage Linux service');
    }
    $base['worker_host']['mutex_bytes'] = $descriptor['workers']['mutex_bytes'];
    $base['triple'] = $descriptor['triple'];
    $base['layout'] = 'e-m:e-i8:8:32-i16:16:32-i64:64-i128:128-n32:64-S128';
    $bytes = json_encode(array_replace($base, $row), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
    if (file_put_contents(Sdk_Target::path(), $bytes) !== strlen($bytes)) throw new RuntimeException('Cannot stage target facts');
} else {
    unset($row['filesystem_lock']);
    if (array_replace($base, $row) !== $base) throw new RuntimeException('Linux x86-64 filesystem catalog drift');
}
Sdk_Target::bytes();
