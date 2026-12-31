<?php

declare(strict_types=1);

$option = $argv[2] ?? '';
$pack = $argc === 4 && str_starts_with($argv[3], '--host-notices=')
    && ($option === '--install-core' || str_starts_with($option, '--wide-input='));
$known = in_array($option, ['--install-core', '--lexical', '--datetime', '--process', '--platform', '--ui'], true)
    || str_starts_with($option, '--wide-input=') || str_starts_with($option, '--pcre2-input=') || str_starts_with($option, '--curl-input=')
    || str_starts_with($option, '--mariadb-input=') || str_starts_with($option, '--fcgi-input=')
    || str_starts_with($option, '--webview2-input=');
if (PHP_OS_FAMILY !== 'Windows' || (!$pack && $argc !== 2 && ($argc !== 3 || !$known)) || !is_file($argv[1])) {
    throw new RuntimeException('Run replay_sdk.sh from WSL with the staged SDK directory');
}

/** Keep all streams binary. A text pipeline would hide CRLF translation and NUL loss. */
function invoke(array $command, int $status = 0, ?string $diagnostic = null): string
{
    // Native Python duplicates inherited stdin when launching each compiler subprocess.
    $in = tmpfile();
    $out = tmpfile();
    $err = tmpfile();
    try {
        $child = proc_open($command, [$in, $out, $err], $pipes);
        if (!$child) throw new RuntimeException("Cannot launch $command[0]");
        $result = proc_close($child);
        rewind($out);
        rewind($err);
        $stdout = stream_get_contents($out);
        $stderr = stream_get_contents($err);
        if ($result !== $status || ($status === 0 && $stderr !== '')) {
            throw new RuntimeException(implode(' ', $command) . " exited $result\n$stdout\n$stderr");
        }
        if ($diagnostic !== null) {
            check($stderr === $diagnostic, "Unexpected runtime diagnostic: $stderr");
        } elseif ($status !== 0 && ($stdout !== '' || !(json_decode($stderr, true)['diagnostics'] ?? []))) {
            throw new RuntimeException("Missing compiler diagnostic: $stderr");
        }
        return $stdout;
    } finally {
        fclose($in);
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
    if ($option === '--install-core' || str_starts_with($option, '--wide-input=')) {
        $params = $option === '--install-core' ? [] : [$option];
        invoke([...$php, "$sdk/install_windows.php", "$root/installed", ...$params]);
        echo "Native Windows SDK installed\n";
        if ($pack) {
            echo invoke(['python.exe', '-B', __DIR__ . '/host_pack.py', "$root/installed", substr($argv[3], strlen('--host-notices='))]);
        } else {
            echo invoke(['python.exe', '-B', __DIR__ . '/installed.py', $sdk, "$root/installed", ...$params]);
        }
        return;
    }
    invoke([...$php, "$sdk/compiler/metadata/publish.php", "$sdk/compiler/generated", "--profile=private-boxed-packed-history-proof-v1", "--cooperative-async"]);
    invoke([...$php, "$sdk/publish_text.php"]);
    invoke([...$php, "$sdk/publish_text_archive.php", "$root/text archive", '-O2']);
    if (str_starts_with($option, '--webview2-input=')) {
        echo invoke(['python.exe', '-B', __DIR__ . '/webview_client.py', $sdk, substr($option, strlen('--webview2-input='))]);
        return;
    }
    if ($option === '--ui') {
        echo invoke(['python.exe', '-B', __DIR__ . '/ui_client.py', $sdk]);
        return;
    }
    if (($argv[2] ?? '') === '--platform') {
        invoke([...$php, "$sdk/publish_filesystem.php"]);
        echo invoke(['python.exe', '-B', __DIR__ . '/../check_system_error.py', $sdk]);
        echo invoke(['python.exe', '-B', __DIR__ . '/file_errors.py', $sdk]);
        echo invoke(['python.exe', '-B', __DIR__ . '/../../filesystem_scan/native_errors.py', $sdk]);
        echo invoke(['python.exe', '-B', __DIR__ . '/../check_observation.py', $sdk]);
        echo invoke(['python.exe', '-B', __DIR__ . '/../check_webview.py', $sdk]);
        return;
    }
    if (str_starts_with($option, '--fcgi-input=')) {
        echo invoke(['python.exe', '-B', __DIR__ . '/fcgi_client.py', $sdk, substr($option, strlen('--fcgi-input='))]);
        return;
    }
    if (str_starts_with($option, '--mariadb-input=')) {
        echo invoke(['python.exe', '-B', __DIR__ . '/mariadb_client.py', $sdk, substr($option, strlen('--mariadb-input='))]);
        return;
    }
    if (str_starts_with($option, '--curl-input=')) {
        echo invoke(['python.exe', '-B', __DIR__ . '/curl_client.py', $sdk, substr($option, strlen('--curl-input='))]);
        return;
    }
    if (str_starts_with($option, '--pcre2-input=')) {
        echo invoke(['python.exe', '-B', __DIR__ . '/regex_json.py', $sdk, substr($argv[2], strlen('--pcre2-input='))]);
        return;
    }
    if (($argv[2] ?? '') === '--process') {
        echo invoke(['python.exe', '-B', __DIR__ . '/child_errors.py', $sdk]);
        echo invoke(['python.exe', '-B', __DIR__ . '/process.py', $sdk]);
        return;
    }
    if (($argv[2] ?? '') === '--datetime') {
        echo invoke(['python.exe', '-B', __DIR__ . '/datetime_numeric.py', $sdk]);
        return;
    }
    if ($argc === 3) {
        require __DIR__ . '/lexical.php';
        check_lexical($sdk, $root);
        return;
    }
    foreach (['sparse_cursor', 'query', 'form', 'json', 'json_structural', 'fields'] as $module) {
        invoke([...$php, "$sdk/publish_$module.php"]);
        echo "$module published\n";
    }
    check(copy(__DIR__ . '/publish_usage.php', "$sdk/publish_usage.php"), 'Cannot stage RSS qualification');
    invoke([...$php, "$sdk/publish_usage.php"]);
    invoke([...$php, "$sdk/publish_io.php"]);
    mkdir('endpoint');
    foreach (['main.phs', 'listener.phs', 'module.json'] as $file) {
        check(copy(__DIR__ . "/../../io_unix_endpoint/$file", "endpoint/$file"), 'Cannot stage endpoint case');
    }
    mkdir('streams');
    file_put_contents('streams/module.json', '{"name":"streams","general_api":true,"entry":"main.phs","sources":["main.phs"],"dependencies":{"runtime":{"modules":["io"]}}}');
    file_put_contents('streams/main.phs', <<<'PHS'
$stream file_stream = io_open("λ-data", "w+");
$alias = $stream;
$payload = "A\0B\n\r\n" . chr(26);
$written int = io_write($alias, $payload);
$position int = io_tell($stream);
if ($written !== 7 || $position !== 7 || !io_rewind($stream)) { return 1; }
$copy string = io_read($alias, 7);
if ($copy !== $payload || !io_close($alias)) { return 2; }
$out = io_stdout();
if (io_write($out, $payload) !== 7) { return 3; }
echo ":", 42, true, ":";
if (!io_close($out)) { return 4; }
return 0;
PHS);
    mkdir('usage');
    file_put_contents('usage/module.json', '{"name":"usage","entry":"main.phs","sources":["main.phs"],"dependencies":{"runtime":{"modules":["process"]}}}');
    file_put_contents('usage/main.phs', <<<'PHS'
$before = memory_get_usage();
$peak = memory_get_peak_usage(false);
$payload = str_repeat("x", 16777216);
$current = memory_get_usage(true);
$after = memory_get_peak_usage();
if ($before <= 0 || $peak < $before || $current <= $before || $after < $current || $after <= $peak) { return 1; }
echo strlen($payload);
PHS);
    mkdir('decimal');
    file_put_contents('decimal/module.json', '{"name":"decimal","entry":"main.phs","sources":["main.phs"],"dependencies":{"runtime":{"modules":["json"]}}}');
    file_put_contents('decimal/main.phs', <<<'PHS'
$value dynamic = null;
take($value,$error,$ok) = json_decode("[1.25,-2.5e1]");
if (!$ok) return 1;
echo json_encode($value);
return 0;
PHS);
    invoke([...$php, "$sdk/publish_cooperative.php", '--activate']);
    invoke([...$php, "$sdk/publish_worker_probe.php", '--activate']);
    mkdir('timers');
    foreach (['main.phs', 'module.json'] as $file) {
        check(copy(__DIR__ . "/../../authored_scheduler/timers/$file", "timers/$file"), 'Cannot stage timer case');
    }
    mkdir('workers');
    check(copy(__DIR__ . '/../../../../compiler/tests/compiler_capabilities/release/workers.phs', 'workers/main.phs'),
        'Cannot stage worker case');
    file_put_contents('workers/module.json', '{"name":"consumer","entry":"main.phs","sources":["main.phs"]}');
    foreach (['debug'=>[], 'release'=>['--release']] as $profile => $flags) {
        $endpoint = trim(invoke([...$scpp, 'build', 'endpoint', ...$flags]));
        check(invoke([$endpoint, 'local.sock']) === 'verified' && !file_exists('local.sock'), "Wrong $profile endpoint result");
        echo "$profile passed local socket and cleanup\n";
        $stream = trim(invoke([...$scpp, 'build', 'streams', ...$flags]));
        check(invoke([$stream]) === "A\0B\n\r\n\x1a:42true:" && file_get_contents('λ-data') === "A\0B\n\r\n\x1a",
            "Wrong $profile stream bytes");
        echo "$profile passed binary file and standard streams\n";
        check(invoke([...$scpp, 'run', 'usage', ...$flags]) === '16777216', "Wrong $profile working set");
        echo "$profile passed process memory observations\n";
        check(invoke([...$scpp, 'run', 'decimal', ...$flags]) === '[1.25,-25]', 'Decimal round trip failed');
        $timer = trim(invoke([...$scpp, 'build', 'timers', ...$flags]));
        check(invoke([$timer, 'short']) === 'OIJMP2', "Wrong $profile timer order");
        $worker = trim(invoke([...$scpp, 'build', 'workers', ...$flags]));
        $previous = getenv('SCPP_MT_WAIT');
        try {
            foreach (['active', 'sleep'] as $wait) {
                putenv("SCPP_MT_WAIT=$wait");
                check(invoke([$worker]) === '48|95|59|3', "Wrong $profile $wait worker output");
            }
        } finally {
            putenv($previous === false ? 'SCPP_MT_WAIT' : "SCPP_MT_WAIT=$previous");
        }
        echo "$profile passed nested timers and active/sleep workers\n";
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
    invoke([...$php, "$sdk/publish_filesystem.php"]);
    mkdir('paths');
    $lexical = file_get_contents(__DIR__ . '/lexical_check.phs');
    $lexical = str_replace('return 0;', <<<'PHS'
if (!fs_exists("before") || !fs_is_file("before") || fs_is_dir("before") || fs_is_link("before")) { return 32; }
if (!fs_exists("paths") || !fs_is_dir("paths") || fs_is_file("paths") || fs_is_link("paths")) { return 33; }
if (fs_exists("missing") || fs_exists("") || fs_exists("before\0suffix")) { return 34; }
if (!fs_mkdir("移動") || fs_mkdir("移動") || unlink("移動")) { return 35; }
if (!fs_touch("移動/first") || fs_size("移動/first") !== 0 || fs_rmdir("移動")) { return 36; }
if (!fs_copy("before", "移動/first") || !fs_touch("移動/first") || fs_get("移動/first") !== "old") { return 37; }
if (fs_copy("before", "before") || fs_rename("before", "after\0trailing")) { return 38; }
if (!fs_rename("移動/first", "移動/second") || !unlink("移動/second") || !fs_rmdir("移動")) { return 39; }
if (!fs_mkdir("empty") || !fs_remove("empty") || fs_exists("empty")) { return 40; }
if (!fs_mkdir("sorted") || !fs_touch("sorted/λ") || !fs_touch("sorted/A")) { return 41; }
$entries vector<string> = fs_scan("sorted");
if (count($entries) !== 2 || $entries[0] !== "A" || $entries[1] !== "λ") { return 42; }
take($entries, $error, $ok) = fs_scan("missing");
if ($ok || count($entries) !== 2 || $entries[1] !== "λ") { return 43; }
$canonical string = fs_realpath("sorted\\λ");
if (fs_basename($canonical) !== "λ" || !fs_is_file($canonical)) { return 44; }
$staged string = fs_stage("sorted\\");
if (!str_starts_with($staged,"sorted/.scpp-stage-") || !fs_is_file($staged) || !fs_remove($staged)) { return 45; }
$bytes string = "A\0B" . str_repeat("x", 40000);
$written int = fs_put("sorted/λ", $bytes);
$when int = fs_mtime("sorted/λ");
$snapshot string = fs_read_snapshot("sorted/λ", $when, $written);
if ($snapshot !== $bytes || is_success(fs_read_snapshot("sorted/λ", $when, $written + 1))) { return 47; }
$pin file_pin_handle = fs_pin_open("sorted/λ");
$alias = $pin;
if (!fs_rename("sorted/λ", "sorted/moved") || !fs_touch("sorted/λ")) { return 48; }
if (!fs_pin_matches($pin, "sorted/moved") || fs_pin_matches($pin, "sorted/λ")) { return 49; }
take($pin, $error, $ok) = fs_pin_open("sorted");
if ($ok || !fs_pin_present($pin) || !fs_remove("sorted/moved")) { return 50; }
$held string = fs_pin_read($alias);
if ($held !== $bytes || fs_pin_read($pin) !== $bytes) { return 51; }
$absent file_pin_handle = fs_pin_open("missing");
if (fs_pin_present($absent) || !fs_pin_matches($absent, "missing")) { return 52; }
// Windows completes pending deletion after the last open handle closes.
$pin = $absent;
$alias = $absent;
$owner = fs_lock_empty();
$other = fs_lock_empty();
$locked bool = fs_lock_try($owner, "sorted/lock");
$busy bool = fs_lock_try($other, "sorted/lock", true);
if (!$locked || $busy) { return 53; }
$heldAlias = $owner;
$transferred file_lock_handle = fs_lock_transfer($heldAlias);
if (!(bool)fs_lock_release($owner) || (bool)fs_lock_try($other, "sorted/lock")) { return 54; }
if (!(bool)fs_lock_release($transferred) || !(bool)fs_lock_wait($other, "sorted/lock", true)) { return 55; }
if (!(bool)fs_lock_try($owner, "sorted/lock", true) || !(bool)fs_lock_release($owner)) { return 56; }
if (!(bool)fs_lock_release($other) || !fs_remove("sorted/lock")) { return 57; }
if (!fs_remove("sorted/λ") || !fs_remove("sorted/A") || !fs_rmdir("sorted")) { return 46; }
return 0;
PHS, $lexical);
    file_put_contents('paths/main.phs', str_replace('filesystem\\', 'fs_', $lexical));
    file_put_contents('paths/module.json', json_encode(['name'=>'paths', 'general_api'=>true, 'sources'=>['main.phs'],
        'dependencies'=>['runtime'=>['modules'=>['filesystem']]]], JSON_THROW_ON_ERROR));
    foreach (['measure'=>['filesystem_read/metadata_checked.phs'], 'sentinel'=>['filesystem_read/metadata_alias.phs'],
              'stamp'=>['filesystem_stamp_cast/main.phs', 'filesystem_stamp_cast/paths.phs'],
              'reader'=>['filesystem_read/main.phs'], 'writer'=>['filesystem_read/put.phs']] as $name => $sources) {
        mkdir($name);
        $files = array_map('basename', $sources);
        $files[0] = 'main.phs';
        foreach ($sources as $i => $file) check(copy(__DIR__ . "/../../$file", "$name/$files[$i]"), 'Cannot copy fixture');
        file_put_contents("$name/module.json", json_encode(['name'=>$name, 'general_api'=>true,
            'sources'=>$files, 'dependencies'=>['runtime'=>['modules'=>['filesystem']]]], JSON_THROW_ON_ERROR));
    }
    file_put_contents('before', 'old');
    file_put_contents('after', '123456789');
    invoke(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
        '[IO.File]::SetLastWriteTimeUtc("$PWD\before",[DateTimeOffset]::FromUnixTimeSeconds(-4).UtcDateTime);'
        . '[IO.File]::SetLastWriteTimeUtc("$PWD\after",[DateTimeOffset]::FromUnixTimeSeconds(9).UtcDateTime)']);
    foreach (['debug'=>[], 'release'=>['--release']] as $profile => $flags) {
        check(invoke([...$scpp, 'run', 'paths', ...$flags]) === '', 'Incorrect lexical paths');
        foreach (['stamp', 'reader', 'writer', 'measure', 'sentinel'] as $name) {
            $products[$name] = trim(invoke([...$scpp, 'build', $name, ...$flags]));
        }
        check(invoke([$products['stamp'], 'before', 'after']) === '1:9:9', 'Wrong selected stamp');
        check(invoke([$products['stamp'], 'before', 'missing'], 1, "carrier_no_value\n") === '1:-4:3', 'Lost prior stamp');
        foreach (['measure', 'sentinel'] as $name) {
            check(invoke([$products[$name], 'before', 'time']) === 'ok:-4|done|-4', 'Wrong pre-epoch time');
            check(invoke([$products[$name], 'after', 'size']) === 'ok:9|done|9', 'Wrong size');
            foreach ([['paths', 'size'], ['missing', 'size'], ['after', 'size', 'nul']] as $args) {
                $failure = $name === 'measure' ? 'fs_size: cannot determine file size[]:0' : 'false';
                check(invoke([$products[$name], ...$args]) === "$failure|done|-37", 'Size failure changed prior output');
            }
        }
        $binary = str_repeat("A\0B\xff", 4000);
        check(invoke([$products['writer'], 'payload', 'full']) === 'ok:16000|done|16000'
            && file_get_contents('payload') === $binary, 'Wrong binary write');
        check(invoke([$products['reader'], 'payload']) === "ok:16000:$binary|done|delivered", 'Wrong binary read');
        check(invoke([$products['writer'], 'payload', 'nul']) === 'fs_put: path contains a NUL byte|done|-37'
            && file_get_contents('payload') === $binary, 'NUL write damaged file');
        check(invoke([$products['reader'], 'missing']) === 'error:keep:fs_get: cannot open file|done|keep', 'Lost prior text');
        check(invoke([$products['writer'], 'payload', 'empty']) === 'ok:0|done|0'
            && invoke([$products['reader'], 'payload']) === 'ok:0:|done|delivered', 'Empty truncate failed');
        echo "$profile passed stamp, binary read/write, rollback and empty truncate\n";
    }
    echo "Windows SDK replay passed\n";
} finally {
    chdir($old);
    remove_scratch($root);
}
