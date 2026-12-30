<?php

declare(strict_types=1);
namespace scpp\compiler;

// Build a disposable ordinary archive with a single typed inspection endpoint.
[$command, $stage, $scratch] = $argv;
$root = "$stage/compiler";
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

$source = "$scratch/source";
mkdir($source, 0777, true);
$manifest = json_decode(file_get_contents("$stage/mysqli/module.json"), true, flags: JSON_THROW_ON_ERROR);
foreach ($manifest['sources'] as $name) copy("$stage/mysqli/$name", "$source/$name");
copy(__DIR__ . '/inspect_prepared.phs', "$source/inspect_prepared.phs");
$manifest['sources'][] = 'inspect_prepared.phs';
Library_Build::write("$source/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
$clang = Native_Build::executable('clang');
$target = Llvm2_Target::facts()['triple'];
$host = Native_Build::execute([$clang, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
	'-O1', '-fvisibility=hidden', '-S', '-emit-llvm', "$stage/mysqli/lifecycle.c", '-o', '-'], $stage);
if ($host->exit_code !== 0 || $host->stdout === '') throw new \RuntimeException($host->stderr);
$output = "$scratch/package";
$facts = "$root/metadata/linux-x86_64.json";
$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
$config->bind_sdk($facts, $output);
$report = $config->with_storage(static function () use ($config, $facts, $scratch, $source, $output, $host) {
	$libraries = new Library_Build($config, $facts, "$scratch/dependencies", true);
	$session = $libraries->session("$source/module.json", "$scratch/build");
	$session->type_availability->bind_runtime_mysqli_engine();
	return $libraries->publish($session, "$scratch/build", $output, mysqli_ir: $host->stdout);
});
echo basename(dirname($report['interface'])), "\n";
