<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

try {
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !isset($runtime['modules']['json'])
		|| !inline_box_type_definition::has_private_json_probe()) {
		throw new \RuntimeException('Expected an installed opt-in Runtime 2 JSON SDK');
	}
	$work = __DIR__ . '/json-structural-build';
	$source = "$work/source";
	if (!is_dir($source) && !mkdir($source, recursive: true)) throw new \RuntimeException('Cannot stage the structural reader source');
	$files = ['document_lexical.phs', 'document_utf8.phs', 'document_number.phs', 'document_string.phs', 'nominal_sequence_stage.phs', 'nominal_text.phs'];
	foreach ($files as $file) Library_Build::write("$source/$file", file_get_contents(__DIR__ . "/json/$file"));
	Library_Build::write("$source/module.json", json_encode([
		'name'=>'runtime-json-structural', 'kind'=>'library', 'sources'=>$files,
	], JSON_THROW_ON_ERROR));
	$facts = Sdk_Target::path();
	$output = "$catalog/json-structural";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->type_availability->bind_runtime_json_structural_source();
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-json-structural', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_json_structural($package);
	$runtime['modules']['json-structural'] = 'json-structural';
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
