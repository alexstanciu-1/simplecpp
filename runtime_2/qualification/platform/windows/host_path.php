<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../../../compiler/host/path.php';

$windows = DIRECTORY_SEPARATOR === '\\';
foreach ([
	['', false], ['relative/generated', false], ["a\0b", false], ["C:/a\0b", false],
	['/tmp/generated', !$windows], ['/tmp/a\\b/generated', !$windows],
	['C:\\work dir\\generated', $windows], ['d:/out/generated', $windows],
	['C:generated', false], ['1:/generated', false], ['\\generated', false],
	['\\\\host\\share\\generated', $windows], ['//host/share/generated', true],
	['\\\\host', false], ['\\\\host\\', false], ['\\\\.\\device', false], ['\\\\?\\C:\\generated', false],
] as [$path, $expected]) {
	if (Host_Path::is_absolute($path) !== $expected) throw new \RuntimeException("Host path mismatch: $path");
}

require_once __DIR__ . '/../../../../compiler/01_prepare_inputs/program.php';

$cases = $windows ? [
	['C:\\work dir', 'C:\\work dir\\main.phs', 'main.phs'],
	['d:/', 'D:\\child\\main.phs', 'child/main.phs'],
	['\\\\host\\share\\a', '//host/share/b', '../b'],
	['C:/app', 'D:/app', null],
	['//host/share/a', '//host/other/a', null],
	['//host/share/a', '//peer/share/a', null],
] : [
	['/', '/src/main.phs', 'src/main.phs'],
	['/src/a\\b', '/src/a\\b/main.phs', 'main.phs'],
	['/src/a\\b', '/src/a/b', '../a/b'],
];
$cases[] = ['units/pkg', 'units/other/file.hpp', '../other/file.hpp'];
$cases[] = ['units/pkg', 'units/pkg', '.'];
foreach ($cases as [$from, $to, $expected]) {
	try {
		$actual = Program_Loader::displacement($from, $to);
	} catch (\RuntimeException $error) {
		if ($expected !== null) throw $error;
		continue;
	}
	if ($actual !== $expected) throw new \RuntimeException("Incorrect displacement from $from to $to");
}
$root = $windows ? 'C:\\app' : '/app';
if (!Host_Path::contains_file($root, $root . DIRECTORY_SEPARATOR . 'main.phs')
	|| Host_Path::contains_file($root, $root . '2/main.phs')
	|| (!$windows && Host_Path::contains_file($root, '/app\\main.phs'))) {
	throw new \RuntimeException('Incorrect component boundary');
}
echo "Host path checks passed on ", PHP_OS_FAMILY, "\n";

// An optional starter directory exercises the real disk inventory in a staged compiler.
if (isset($argv[1])) {
	require_once __DIR__ . '/../../../../compiler/boot.php';
	$directory = realpath($argv[1]);
	$file = realpath($argv[1] . '/main.phs');
	if ($directory === false || $file === false || Program_Loader::displacement($directory, $file) !== 'main.phs') {
		throw new \RuntimeException('Expected an existing direct child main.phs');
	}
	Program_Loader::inventory($directory, 'main.phs', ['main.phs' => flavor::php]);
	echo "Disk inventory passed\n";
}
