<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/program.php";
require_once "$root/host/native_build.php";

try {
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)) {
		throw new \RuntimeException('Expected the staged Runtime 2 catalog');
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>'clang', 'flags'=>['-O1']]);
	$report = Program_Command::compile(__DIR__ . '/json', "$root/metadata/linux-x86_64.json", __DIR__ . '/json-build',
		"$catalog/json", new program_options(false, []), $config);
	$generation = basename(dirname($report['interface']));
	$package = library_package::load("$catalog/json", 'runtime-json', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_json($package);
	$runtime['modules']['json'] = 'json';
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
