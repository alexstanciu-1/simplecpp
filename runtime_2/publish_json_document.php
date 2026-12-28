<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

try {
	if ($argc !== 1) throw new \RuntimeException('Expected the staged Runtime 2 JSON document publisher without arguments');
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$contents = @file_get_contents($manifest);
	$runtime = $contents === false ? null : json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || ($runtime['modules']['json'] ?? null) !== 'json'
		|| ($runtime['modules']['json-document'] ?? 'json-document') !== 'json-document') {
		throw new \RuntimeException('Expected the staged Runtime 2 JSON catalog');
	}
	$work = __DIR__ . '/json-document-build';
	$source = "$work/source";
	if (!is_dir($source) && !mkdir($source, recursive: true)) throw new \RuntimeException('Cannot stage the JSON document source');
	$files = ['document_lexical.phs', 'document_utf8.phs', 'document_number.phs', 'document_string.phs',
		'document_structure.phs', 'document_public.phs'];
	foreach ($files as $file) Library_Build::write("$source/$file", file_get_contents(__DIR__ . "/json/$file"));
	$module = 'runtime-json-document';
	Library_Build::write("$source/module.json", json_encode([
		'name'=>$module, 'kind'=>'library', 'sources'=>$files,
	], JSON_THROW_ON_ERROR));
	$facts = "$root/metadata/linux-x86_64.json";
	$output = "$catalog/json-document";
	$prepared = "$work/package";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $prepared) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		return $libraries->publish($libraries->session($source, $work), $work, $prepared);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($prepared, $module, $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_json_document($package);
	$directory = "$output/$generation";
	if ((!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) || realpath($directory) !== $directory) {
		throw new \RuntimeException('Cannot install the checked Runtime 2 JSON document generation');
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$directory/" . basename($file), file_get_contents($file));
	}
	library_package::load($output, $module, $generation, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules']['json-document'] = 'json-document';
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
