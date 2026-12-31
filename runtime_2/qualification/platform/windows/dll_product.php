<?php

declare(strict_types=1);

use scpp\compiler\Windows_Publication;

require_once dirname(__DIR__, 4) . '/compiler/host/windows_publication.php';

$work = getcwd();
$native = "$work/native";
$generation = 'llvm-generations/' . str_repeat('a', 32);
$dir = "$native/$generation";
mkdir($dir, 0755, true);
mkdir("$work/build");
$path = "$work/build/example";
$exe = "$dir/program.exe";
copy('program.exe', $exe);
copy('sample.dll', "$dir/sample.dll");
$record = ['digest'=>hash_file('sha256', $exe), 'dlls'=>['sample.dll'=>hash_file('sha256', 'sample.dll')]];
file_put_contents("$dir/build.json", json_encode($record));
file_put_contents("$native/llvm-current", $generation);
$publish = static fn() => Windows_Publication::product($work, $path, $exe);
$first = $publish();
$library = dirname($first) . '/sample.dll';
if ($publish() !== $first || hash_file('sha256', $library) !== $record['dlls']['sample.dll']) {
    throw new RuntimeException('Executable and library publication mismatch');
}
file_put_contents("$dir/sample.dll", 'changed', FILE_APPEND);
try {
    $publish();
    throw new LogicException('Accepted a modified generation');
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), 'DLL changed')) throw $error;
}
if (hash_file('sha256', $first) !== $record['digest'] || hash_file('sha256', $library) !== $record['dlls']['sample.dll']) {
    throw new RuntimeException('Prior product changed on failure');
}
file_put_contents($library, 'user edit');
Windows_Publication::clean($work, $path);
if (file_exists($first) || file_get_contents($library) !== 'user edit') {
    throw new RuntimeException('Product cleanup ownership mismatch');
}
echo "Windows DLL publication, reuse, rollback and cleanup passed\n";
