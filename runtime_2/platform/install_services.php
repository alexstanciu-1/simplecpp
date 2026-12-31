<?php

declare(strict_types=1);

// Publish the selected source and its private object together, before the SDK is fingerprinted.
$root = $argv[1];
$descriptor = "$root/compiler/metadata/installed-target.json";
$target = json_decode(file_get_contents($descriptor), true, flags: JSON_THROW_ON_ERROR);
$catalog = "$root/runtime_2/module.json";
$modules = json_decode(file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
$directory = "$root/runtime_2/platform";
if (!copy(__DIR__ . '/system_error.phs', "$directory/system_error.phs")) throw new RuntimeException('Cannot stage system errors');
$target['system_error_source'] = hash_file('sha256', "$directory/system_error.phs");
if ($target['id'] === 'windows-x86_64') {
    $target['webview_provider'] = $argv[2] === 'true' ? 'webview2' : null;
}
$files = [];
foreach (['observation.json', 'observation.h', 'observation.phs'] as $name) {
    $data = file_get_contents(__DIR__ . "/$name");
    if ($name === 'observation.json') {
        $services = json_decode($data, true, flags: JSON_THROW_ON_ERROR);
        $services['revision'] = 2;
        $services['calls']['observed_version'] = ['scpp_platform_version', 'i64', ['WritableBytes']];
        $services['calls']['observed_webview'] = ['scpp_platform_webview', 'i64', []];
        $data = json_encode($services, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
    } else {
        $data .= "\n" . file_get_contents(__DIR__ . '/desktop.' . pathinfo($name, PATHINFO_EXTENSION));
    }
    if ($name === 'observation.h') $data .= "\n" . file_get_contents(__DIR__ . '/version.h');
    if (file_put_contents("$directory/$name", $data) !== strlen($data)) throw new RuntimeException('Cannot stage platform services');
    $files[$name] = hash_file('sha256', "$directory/$name");
}
// Verify every physical signature against the definitions in this exact target compilation.
$checks = '';
foreach ($services['calls'] as $binding) {
    $symbol = $binding[0] ?? null;
    if (!is_string($symbol) || !preg_match('/^scpp_[a-z0-9_]+$/D', $symbol)
        || $binding !== [$symbol, 'i64', $binding[2] ?? null]) throw new RuntimeException('Invalid observation service');
    $parameters = match ($binding[2]) {
        [] => 'void',
        ['WritableBytes'] => 'unsigned char *, int64_t',
        default => throw new RuntimeException('Invalid observation arguments'),
    };
    $checks .= "_Static_assert(_Generic(&$symbol, int64_t (*)($parameters): 1, default: 0), \"$symbol ABI\");\n";
}
$cpu = $target['object']['format'] === 'macho' ? '-mcpu=' : '-march=';
$object = "$directory/observation.o";
$job = proc_open(['clang', '--target=' . $target['triple'], $cpu . $target['cpu'], '-ffreestanding',
    '-x', 'c', '-std=c17', '-Wall', '-Wextra', '-Werror', '-O2', '-c', '-o', $object, '-'],
    [['pipe', 'r'], STDOUT, STDERR], $pipes, $directory);
if (!$job) throw new RuntimeException('Missing platform service compiler');
if ($argv[2] === 'true') fwrite($pipes[0], "#define SCPP_WITH_WEBVIEW 1\n");
fwrite($pipes[0], "#include \"observation.h\"\n");
fwrite($pipes[0], $checks);
fclose($pipes[0]);
if (proc_close($job) !== 0) throw new RuntimeException('Cannot build platform services');
$archive = "$directory/observation.a";
$ar = trim((string)shell_exec('clang -print-prog-name=llvm-ar'));
$job = proc_open([$ar, 'rcsD', $archive, $object], [['null'], STDOUT, STDERR], $pipes);
if (!$job || proc_close($job) !== 0 || !unlink($object)) throw new RuntimeException('Cannot archive platform services');
$files['observation.a'] = hash_file('sha256', $archive);
$target['source_services']['runtime-platform'] = ['directory'=>'platform', 'stem'=>'observation', 'files'=>$files];
$modules['modules']['platform'] = 'platform.module.json';
foreach ([$descriptor=>$target, $catalog=>$modules, "$root/runtime_2/platform.module.json"=>['name'=>'runtime-platform']] as $file=>$row) {
    $data = json_encode($row, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    if (file_put_contents($file, $data) !== strlen($data)) throw new RuntimeException('Cannot publish platform service receipt');
}
