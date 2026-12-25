<?php
declare(strict_types=1);
namespace scpp\compiler;

$root = $argv[4];
require_once "$root/compiler/boot.php";
require_once "$root/compiler/host/sdk.php";
require_once "$root/compiler/host/native_build.php";
require_once "$root/compiler/host/library.php";

[, $output, $facts, $driver] = $argv;
library_package::check_target($facts);
$work = "$output/work";
if (!is_dir($work) && !mkdir($work, 0777, true)) throw new \RuntimeException('Cannot stage bootstrap SDK');
$lock = fopen("$work/build.lock", 'c');
if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock bootstrap SDK');
$flags = ['-std=c++23', '-stdlib=libc++', '-O2', '-I' . __DIR__, "-I$root/compiler/05_backend/emit_llvm/native"];
$config = native_toolchain_configuration::from_fields(['cxx'=>$driver, 'flags'=>$flags]);
$builder = new Library_Build($config, $facts, "$work/cache", false);
$builder->archive($work, ['core.o'=>__DIR__ . '/core.cpp', 'main.o'=>__DIR__ . '/main.cpp'], ['main.o']);
if (!is_dir("$work/operations")) mkdir("$work/operations");
$builder->archive("$work/operations", ['operations.o'=>__DIR__ . '/operations.cpp']);
Library_Build::write("$work/module.json", json_encode(Installed_Sdk::manifest(), JSON_THROW_ON_ERROR));
$paths = ['native-layout/facts.json'=>$facts, 'independent.a'=>"$work/operations/provider.a"];
$files = [];
foreach (Bootstrap_Sdk::FILES as $name) {
	$paths[$name] ??= str_starts_with($name, 'scpp/') ? __DIR__ . "/$name" : "$work/$name";
	$files[$name] = hash_file('sha256', $paths[$name]);
}
$bytes = json_encode(Bootstrap_Sdk::description($files), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
$pin = hash('sha256', $bytes);
$dir = "$output/$pin";
foreach ($paths as $name => $path) {
	$parent = dirname("$dir/$name");
	if (!is_dir($parent)) mkdir($parent, 0777, true);
	Library_Build::write("$dir/$name", file_get_contents($path));
}
Library_Build::write("$dir/interface.json", $bytes);
$selection = ['root'=>realpath($output), 'sha256'=>$pin];
Installed_Sdk::resolve($selection);
foreach (['llvm', 'cpp'] as $backend) {
	$tools = Native_Build::consumer(['cxx'=>$driver, 'flags'=>['-std=c++23', '-stdlib=libc++', '-O1'],
		'sdk'=>$selection, 'cache'=>"$work/cache"], $backend === 'llvm');
	$tools->bind_sdk($facts, $work);
	$library = new Library_Build($tools, $facts, "$work/cache", $backend === 'llvm');
	$session = $library->session(__DIR__ . '/src', "$work/$backend");
	$library->publish($session, "$work/$backend", "$root/libraries/$backend");
}
Library_Build::write("$output/selection.json", json_encode(['sha256'=>$pin], JSON_THROW_ON_ERROR));
echo "$pin\n";
