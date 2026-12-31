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
	$defaults = $runtime['defaults'] ?? [];
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| !is_array($defaults) || !array_is_list($defaults)
		|| array_any($defaults, static fn($alias) => !is_string($alias) || $alias === '')) {
		throw new \RuntimeException('Expected the staged Runtime 2 catalog');
	}
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$output = "$catalog/query";
	$work = __DIR__ . '/query-build';
	$source = "$work/source";
	if (!is_dir($source) && !mkdir($source, 0777, true)) throw new \RuntimeException('Cannot stage the Runtime 2 query sources');
	$source_manifest = json_decode(file_get_contents(__DIR__ . '/query/module.json'), true, flags: JSON_THROW_ON_ERROR);
	if (inline_box_type_definition::has_private_packed_history()) $source_manifest['sources'][] = 'boxed.phs';
	foreach ($source_manifest['sources'] as $name) {
		Library_Build::write("$source/$name", file_get_contents(__DIR__ . "/query/$name"));
	}
	Library_Build::write("$source/module.json", json_encode($source_manifest, JSON_THROW_ON_ERROR));
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->type_availability->bind_runtime_query_source();
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, Library_Query::MODULE, $generation, Llvm2_Target::abi());
	Library_Query::bind($package);
	$runtime['modules']['query'] = 'query';
	$runtime['defaults'] = array_values(array_unique([...$defaults, 'query']));
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (RuntimeException|JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
