<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";

try {
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)) {
		throw new \RuntimeException('Expected the staged Runtime 2 catalog');
	}
	$boxed = inline_box_type_definition::has_private_json_probe();
	$clang = 'clang';
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: $boxed);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/json-build';
	$output = "$catalog/json";
	$config->bind_sdk($facts, $output);
	$source = __DIR__ . '/json';
	if ($boxed) {
		require_once "$source/boxed_source.php";
		$source = "$work/boxed-source";
		Boxed_Json_Source::prepare($source, $clang);
	}
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output, $source, $boxed) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->type_availability->bind_runtime_json_float_format();
		if ($boxed) $session->type_availability->bind_runtime_boxed_json_source();
		return $libraries->publish($session, $work, $output);
	});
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
