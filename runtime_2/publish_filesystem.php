<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";

try {
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)) {
		throw new \RuntimeException('Expected the staged Runtime 2 catalog');
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>'clang', 'flags'=>['-O1']]);
	$facts = "$root/metadata/linux-x86_64.json";
	$work = __DIR__ . '/filesystem-build';
	$output = "$catalog/filesystem";
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/filesystem', $work);
		$session->type_availability->bind_runtime_filesystem_access();
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load("$catalog/filesystem", 'runtime-filesystem', $generation, Llvm2_Target::abi());
	if (count(Authored_Roles::runtime_filesystem($package)) !== 14) {
		throw new \RuntimeException('Expected the Runtime 2 filesystem byte access, predicate and metadata exports');
	}
	$runtime['modules']['filesystem'] = 'filesystem';
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
