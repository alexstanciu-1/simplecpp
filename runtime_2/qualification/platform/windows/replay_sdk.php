<?php

declare(strict_types=1);

if (PHP_OS_FAMILY !== 'Windows' || ($argc !== 2 && ($argc !== 3 || $argv[2] !== '--lexical')) || !is_file($argv[1])) {
    throw new RuntimeException('Run replay_sdk.sh from WSL with the staged SDK directory');
}

/** Keep all streams binary. A text pipeline would hide CRLF translation and NUL loss. */
function invoke(array $command, int $status = 0): string
{
    $out = tmpfile();
    $err = tmpfile();
    try {
        $child = proc_open($command, [['null'], $out, $err], $pipes);
        if (!$child) throw new RuntimeException("Cannot launch $command[0]");
        $result = proc_close($child);
        rewind($out);
        rewind($err);
        $stdout = stream_get_contents($out);
        $stderr = stream_get_contents($err);
        if ($result !== $status || ($status === 0 && $stderr !== '')) {
            throw new RuntimeException(implode(' ', $command) . " exited $result\n$stdout\n$stderr");
        }
        if ($status !== 0 && ($stdout !== '' || !(json_decode($stderr, true)['diagnostics'] ?? []))) {
            throw new RuntimeException("Missing compiler diagnostic: $stderr");
        }
        return $stdout;
    } finally {
        fclose($out);
        fclose($err);
    }
}

function check(bool $valid, string $message): void
{
    if (!$valid) throw new RuntimeException($message);
}

function inspect(string $path, string $bytes): void
{
    check(is_file($path) && !is_link($path) && is_executable($path), "Missing independent product: $path");
    $pe = invoke(['llvm-readobj', '--file-headers', '--coff-imports', $path]);
    preg_match_all('/^\s*Name: (\S+)\s*$/m', $pe, $imports);
    $dlls = array_map('strtolower', $imports[1]);
    check(str_contains($pe, 'Machine: IMAGE_FILE_MACHINE_AMD64') && str_contains($pe, 'Magic: 0x20B')
        && $dlls === ['kernel32.dll'], 'Unexpected PE machine, format or imports: ' . implode(', ', $dlls));
    $old = getenv('PATH');
    try {
        putenv('PATH=' . getenv('SystemRoot') . '\\System32');
        check(invoke([$path]) === $bytes, 'Direct application bytes changed');
    } finally {
        putenv("PATH=$old");
    }
}

function remove_scratch(string $path): void
{
    if (is_link($path) || !is_dir($path)) {
        unlink($path);
        return;
    }
    foreach (new FilesystemIterator($path) as $entry) remove_scratch($entry->getPathname());
    rmdir($path);
}

$old = getcwd();
$root = sys_get_temp_dir() . '/scpp ' . bin2hex(random_bytes(5));
$sdk = "$root/staged sdk";
$app = "$root/hello app";
$php = [PHP_BINARY, '-n'];
$scpp = [...$php, "$sdk/scpp"];
$target = 'windows-x86_64';
$triple = 'x86_64-pc-windows-msvc19.33.0';
check(mkdir($root) && mkdir($sdk) && chdir($root), 'Cannot create native SDK scratch directory');
try {
    putenv('XDEBUG_MODE=off');
    check(copy($argv[1], 'sdk.tar'), 'Cannot copy staged SDK');
    invoke(['tar.exe', '-xf', 'sdk.tar', '-C', $sdk]);
    $receipt = json_decode(file_get_contents("$sdk/compiler/metadata/installed-target.json"), true, flags: JSON_THROW_ON_ERROR);
    check($receipt['id'] === $target && $receipt['cpu'] === 'x86-64-v2' && $receipt['triple'] === $triple,
        'Expected a Windows x86-64-v2 stage');
    invoke([...$php, "$sdk/compiler/metadata/publish.php", "$sdk/compiler/generated"]);
    invoke([...$php, "$sdk/publish_text.php"]);
    invoke([...$php, "$sdk/publish_text_archive.php", "$root/text archive", '-O2']);
    if ($argc === 3) {
        require __DIR__ . '/lexical.php';
        check_lexical($sdk, $root);
        return;
    }
    $targets = trim(invoke([...$scpp, 'targets']));
    $doctor = invoke([...$scpp, 'doctor', "--target=$target"]);
    check($targets === "$target $triple" && str_starts_with($doctor, $targets)
        && str_contains($doctor, 'Target catalog verified'), 'Unexpected SDK target or doctor output');
    echo $doctor;
    invoke([...$scpp, 'new', $app]);
    $source = "$app/main.phs";
    $first = 'echo "A\0λ\n", -4294967297, "\n";' . "\nreturn 0;\n";
    $expected = "A\0λ\n-4294967297\n";
    foreach (['debug'=>[], 'release'=>['--release']] as $profile => $flags) {
        $product = "$app/build/$profile/hello app.exe";
        $test = "$app/tests/build/$profile/tests.exe";
        file_put_contents($source, $first);
        invoke([...$scpp, 'check', $app, "--target=$target"]);
        $build = [...$scpp, 'build', $app, "--target=$target", ...$flags];
        $path = trim(invoke($build));
        check(realpath($path) === realpath($product), "Unexpected $profile build path: $path");
        inspect($product, $expected);
        check(invoke([...$scpp, 'run', $app, ...$flags]) === $expected, "Incorrect $profile scpp run bytes");
        check(invoke([...$scpp, 'test', $app, ...$flags]) === '', "Unexpected $profile test output");
        inspect($test, '');
        $digest = hash_file('sha256', $product);
        file_put_contents($source, "return ; )\n");
        invoke([...$build, '--diagnostics=json'], 1);
        check(hash_file('sha256', $product) === $digest && invoke([$product]) === $expected,
            "Failed compilation damaged $profile executable");
        file_put_contents($source, str_replace('4294967297', '4294967298', $first));
        invoke($build);
        inspect($product, str_replace('4294967297', '4294967298', $expected));
        file_put_contents("$app/build/$profile/keep", 'foreign');
        echo "$profile passed build, run, test, PE imports, failed build and retry\n";
    }
    invoke([...$scpp, 'clean', $app]);
    foreach (['debug', 'release'] as $profile) {
        check(!file_exists("$app/build/$profile/hello app.exe") && !file_exists("$app/tests/build/$profile/tests.exe")
            && !file_exists("$app/.scpp/$profile/compiler") && !file_exists("$app/tests/.scpp/$profile/compiler")
            && file_get_contents("$app/build/$profile/keep") === 'foreign', "Incorrect $profile cleanup");
    }
    echo "Windows SDK replay passed\n";
} finally {
    chdir($old);
    remove_scratch($root);
}
