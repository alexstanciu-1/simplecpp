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
Library_Build::write("$root/primitives/scpp/ownership.hpp", file_get_contents("$root/primitives/ownership.hpp"));
$flags = ['-std=c++23', '-stdlib=libc++', '-O2', '-I' . __DIR__, "-I$root/primitives", "-I$root/compiler/05_backend/emit_llvm/native"];
$config = native_toolchain_configuration::from_fields(['cxx'=>$driver, 'flags'=>$flags]);
$builder = new Library_Build($config, $facts, "$work/cache", false);
$builder->archive($work, ['ownership.o'=>"$root/primitives/ownership.ll", 'core.o'=>__DIR__ . '/core.cpp',
    'buffer.o'=>__DIR__ . '/buffer.cpp', 'handles.o'=>__DIR__ . '/handle_elements.cpp',
    'inline.o'=>"$root/compiler/05_backend/emit_llvm/native/inline_buffer.cpp",
    'destructor.o'=>__DIR__ . '/destructor.cpp', 'main.o'=>__DIR__ . '/main.cpp'], ['main.o']);
if (!is_dir("$work/operations")) mkdir("$work/operations");
$builder->archive("$work/operations", ['operations.o'=>__DIR__ . '/operations.cpp']);
Library_Build::write("$work/module.json", json_encode(Installed_Sdk::manifest(), JSON_THROW_ON_ERROR));
$paths = ['primitives.json'=>"$root/primitives/primitives.json", 'scpp/ownership.hpp'=>"$root/primitives/ownership.hpp",
    'scpp/owner_access.hpp'=>"$root/primitives/scpp/owner_access.hpp",
    'scpp/owner_support.hpp'=>"$root/compiler/05_backend/native/owner_support.hpp",
    'scpp/detail/buffer_boot.hpp'=>"$root/primitives/scpp/detail/buffer_boot.hpp",
    'scpp/detail/element_layout.hpp'=>"$root/primitives/scpp/detail/element_layout.hpp",
    'scpp/detail/physical_storage.hpp'=>"$root/primitives/scpp/detail/physical_storage.hpp",
    'native-layout/facts.json'=>$facts, 'independent.a'=>"$work/operations/provider.a"];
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
