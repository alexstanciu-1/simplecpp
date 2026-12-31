<?php

declare(strict_types=1);

use scpp\compiler\Host_Path;

// Reading the selection must not load a compiler before the launcher chooses its target.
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

/** Remove a private stage or retired managed generation without following symlinks. */
function discard_generation(string $path): void
{
    if (is_link($path) || !is_dir($path)) {
        if (!unlink($path)) throw new RuntimeException('Cannot retire target file');
        return;
    }
    foreach (new FilesystemIterator($path) as $entry) discard_generation($entry->getPathname());
    if (!rmdir($path)) throw new RuntimeException('Cannot retire target directory');
}

function verify_payload(string $root, array $files, ?string $stage = null): void
{
    require_once dirname(__DIR__) . '/compiler/host/path.php';
    foreach ($files as $name => $digest) {
        $path = "$root/$name";
        if (!is_string($name) || !Host_Path::is_canonical($path) || !is_file($path)) {
            throw new RuntimeException('Invalid target member path');
        }
        if ($stage !== null) {
            $output = "$stage/$name";
            if (!is_dir(dirname($output)) && !mkdir(dirname($output), 0755, true)) throw new RuntimeException('Cannot stage directory');
            if (!copy($path, $output)) throw new RuntimeException('Cannot stage target file');
            $path = $output;
        }
        if (hash_file('sha256', $path) !== $digest) throw new RuntimeException("Target file checksum mismatch: $name");
    }
}

function install_target(string $base, string $source, array $host, callable $reader): string
{
    $source = realpath($source) ?: throw new RuntimeException('Expected an unpacked target directory');
    $id = @hash_file('sha256', "$source/target.json") ?: throw new RuntimeException('Missing target receipt');
    $receipt = $reader($source, $host, $id);
    $stage = "$base/.install-" . bin2hex(random_bytes(12));
    if (!mkdir($stage, 0700)) throw new RuntimeException('Cannot start target installation');
    try {
        verify_payload($source, $receipt['files'], $stage);
        if (!copy("$source/target.json", "$stage/target.json")) throw new RuntimeException('Cannot stage target receipt');
        $reader($stage, $host, $id);
        $final = "$base/$id";
        if (file_exists($final) || is_link($final)) {
            verify_payload($final, $reader($final, $host, $id)['files']);
        } elseif (!chmod($stage, 0755) || !rename($stage, $final)) {
            throw new RuntimeException('Cannot publish target generation');
        }
    } finally {
        if (is_dir($stage)) discard_generation($stage);
    }
    return $id;
}

/** The host owns the lock and admits supported package families before this call. */
function manage_target(array $argv, array $host, bool $android): void
{
    $argc = count($argv);
    $base = dirname(__DIR__) . '/targets';
    $name = 'linux-arm64';
    $reader = 'target_record';
    if ($android) {
        $base = android_base($base);
        $reader = 'android_record';
        $name = 'android';
        array_splice($argv, 1, 1);
        --$argc;
        if ($argc === 3 && $argv[1] === 'add' && !is_dir($base) && !mkdir($base, 0755)) {
            throw new RuntimeException('Cannot initialize Android targets');
        }
        if (!is_dir($base)) throw new RuntimeException('Expected an installed Android SDK target');
    }
    $before = target_selection($base);
    $active = $before['active'];
    $previous = $before['previous'];
    if ($name === 'android' && $argc === 4 && $argv[1] === 'export' && $active !== null) {
        $source = "$base/$active";
        $receipt = $reader($source, $host, $active);
        $target = $argv[2];
        $out = $argv[3];
        if (!isset($receipt['targets'][$target]) || file_exists($out) || is_link($out) || !is_dir(dirname($out))) {
            throw new RuntimeException('Expected an installed Android target and a new export directory');
        }
        $stage = dirname($out) . '/.android-' . bin2hex(random_bytes(12));
        if (!mkdir($stage, 0700)) throw new RuntimeException('Cannot stage Android export');
        try {
            $files = [];
            foreach (['manifest.json', 'embedded_smoke.h', ANDROID_ARCHIVE] as $file) {
                $files[$file] = $receipt['files']["$target/$file"];
            }
            verify_payload("$source/$target", $files, $stage);
            verify_payload($source, ['host.c'=>$receipt['files']['host.c']], $stage);
            if (!rename($stage, $out)) throw new RuntimeException('Cannot publish Android export');
        } finally {
            if (is_dir($stage)) discard_generation($stage);
        }
        return;
    }
    if ($argc === 3 && $argv[1] === 'add') {
        $id = install_target($base, $argv[2], $host, $reader);
        if ($id === $active) return;
        $after = ['active'=>$id, 'previous'=>$active];
    } elseif ($argc === 2 && $argv[1] === 'rollback' && $previous !== null) {
        verify_payload("$base/$previous", $reader("$base/$previous", $host, $previous)['files']);
        $after = ['active'=>$previous, 'previous'=>$active];
    } elseif ($argc === 2 && $argv[1] === 'remove') {
        $after = ['active'=>null, 'previous'=>null];
    } else {
        throw new RuntimeException('Expected add DIRECTORY, remove, or rollback with a previous generation');
    }
    $retired = array_diff(array_filter($before), $after);
    foreach ($retired as $old) $reader("$base/$old", $host, $old);
    $temp = "$base/.selection-" . bin2hex(random_bytes(12));
    $bytes = json_encode($after, JSON_THROW_ON_ERROR) . "\n";
    try {
        if (file_put_contents($temp, $bytes) !== strlen($bytes) || !rename($temp, "$base/selection.json")) {
            throw new RuntimeException('Cannot publish target selection');
        }
    } finally {
        if (is_file($temp)) unlink($temp);
    }
    foreach ($retired as $old) discard_generation("$base/$old");
    echo "$name ", $after['active'] ?? 'removed', "\n";
}
