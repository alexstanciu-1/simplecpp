<?php

declare(strict_types=1);

use scpp\compiler\Host_Path;

require_once dirname(__DIR__) . '/compiler/host/path.php';

/** Private embedded ABI. Android applications and their lifecycle remain platform-owned. */
const ANDROID_TRIPLES = [
    'android-arm64-api33'=>'aarch64-unknown-linux-android33',
    'android-x86_64-api33'=>'x86_64-unknown-linux-android33',
    'android-x86_64-api35'=>'x86_64-unknown-linux-android35',
];
const ANDROID_ARCHIVE = 'libscpp_embedded_smoke_v1.a';

function android_base(string $base): string
{
    $path = "$base/android";
    if (is_link($path) || (file_exists($path) && (!is_dir($path) || !Host_Path::is_canonical($path)))) {
        throw new RuntimeException('Invalid Android target directory');
    }
    return $path;
}

function android_record(string $directory, array $host, string $id): array
{
    $path = "$directory/target.json";
    if (!Host_Path::is_canonical($path) || !is_file($path)) throw new RuntimeException('Missing Android target receipt');
    $bytes = file_get_contents($path);
    if (hash('sha256', $bytes) !== $id) throw new RuntimeException('Unexpected Android target receipt checksum');
    $row = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    $targets = array_keys($row['targets'] ?? []);
    $allowed = array_keys(ANDROID_TRIPLES);
    if (($row['format'] ?? null) !== 'scpp-android-embedded-v1' || ($row['ndk'] ?? null) !== '27.2.12479018'
        || ($row['compiler_sha256'] ?? null) !== $host['compiler_sha256']
        || ($targets !== $allowed && $targets !== array_slice($allowed, 0, 2))) {
        throw new RuntimeException('Incompatible Android target set or SDK compiler');
    }
    $expected = ['host.c'];
    foreach ($targets as $target) {
        foreach (['manifest.json', 'embedded_smoke.h', ANDROID_ARCHIVE] as $file) $expected[] = "$target/$file";
    }
    sort($expected);
    $files = array_keys($row['files'] ?? []);
    sort($files);
    if ($expected !== $files) throw new RuntimeException('Unexpected Android package members');
    foreach ($row['files'] as $name => $digest) {
        $path = "$directory/$name";
        if (!Host_Path::is_canonical($path) || !is_file($path) || hash_file('sha256', $path) !== $digest) {
            throw new RuntimeException("Android target file checksum mismatch: $name");
        }
    }
    foreach ($row['targets'] as $target => $abi) {
        $data = json_decode(file_get_contents("$directory/$target/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        if (($data['target'] ?? null) !== $target || ($data['triple'] ?? null) !== ANDROID_TRIPLES[$target]
            || ($data['object_format'] ?? null) !== 'elf' || ($data['archive'] ?? null) !== ANDROID_ARCHIVE
            || ($data['abi'] ?? null) !== $abi || !preg_match('/^runtime_2-[0-9a-f]{64}$/D', $abi)
            || ($data['sha256'] ?? null) !== $row['files']["$target/" . ANDROID_ARCHIVE]) {
            throw new RuntimeException("Incompatible Android publication: $target");
        }
    }
    return $row;
}

function android_doctor(string $directory, array $row, string $target): void
{
    if (!isset($row['targets'][$target])) throw new RuntimeException('Expected an installed Android SDK target');
    $ndk = getenv('ANDROID_NDK_HOME');
    $root = $ndk ? realpath($ndk) : false;
    $version = $root ? @file_get_contents("$root/source.properties") : false;
    if (!$version || !preg_match('/^Pkg\.Revision\s*=\s*' . preg_quote($row['ndk'], '/') . '\s*$/m', $version)) {
        throw new RuntimeException("Set ANDROID_NDK_HOME to Android NDK " . $row['ndk']);
    }
    $tag = match (PHP_OS_FAMILY) {
        'Linux'=>'linux', 'Darwin'=>'darwin', 'Windows'=>'windows',
        default=>throw new RuntimeException('Unknown NDK host'),
    };
    $tools = "$root/toolchains/llvm/prebuilt/$tag-x86_64";
    $extension = $tag === 'windows' ? '.exe' : '';
    foreach (['clang', 'llvm-ar', 'llvm-readelf', 'ld.lld'] as $name) {
        if (!is_executable("$tools/bin/$name$extension")) throw new RuntimeException("Missing Android NDK tool: $name");
    }
    $triple = ANDROID_TRIPLES[$target];
    $arch = str_starts_with($target, 'android-arm64-') ? 'aarch64' : 'x86_64';
    $api = substr($target, -2);
    foreach (['include/jni.h', "lib/$arch-linux-android/$api/libc.so"] as $file) {
        if (!is_file("$tools/sysroot/usr/$file")) throw new RuntimeException("Missing Android NDK input: $file");
    }
    $archive = "$directory/$target/" . ANDROID_ARCHIVE;
    $process = proc_open(["$tools/bin/llvm-readelf$extension", '--file-header', $archive],
        [['null'], ['pipe', 'w'], STDERR], $pipes);
    if (!$process) throw new RuntimeException('Cannot inspect Android archive');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $machine = $arch === 'aarch64' ? 'AArch64' : 'X86-64';
    if (proc_close($process) !== 0 || !preg_match_all('/^\s*Machine:\s*(.+)$/m', $output, $headers)
        || array_filter($headers[1], static fn(string $line): bool => !str_contains($line, $machine))) {
        throw new RuntimeException('Incompatible Android archive architecture');
    }
    echo "$target $triple\nAndroid NDK ", $row['ndk'], "\nEmbedded ABI ", $row['targets'][$target], "\n";
}
