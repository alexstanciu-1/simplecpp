<?php

declare(strict_types=1);

namespace scpp\compiler;

[$script, $stage, $output] = $argv;
require_once $stage . '/compiler/boot.php';
require_once $stage . '/compiler/host/native_build.php';
require_once $stage . '/compiler/host/library.php';
require_once $stage . '/compiler/05_backend/emit_llvm_2/target.php';

try {
	if (!inline_box_type_definition::has_private_json_probe() || !mkdir($output) || !mkdir("$output/source")) {
		throw new \RuntimeException('Expected an isolated boxed JSON SDK and a fresh proof output');
	}
	$files = ['document_number.phs', 'document_string.phs', 'document_utf8.phs', 'document_structure.phs'];
	foreach ($files as $file) {
		Library_Build::write("$output/source/$file", file_get_contents("$stage/json/$file"));
	}
	// Compile the same authored grammar with each family's prepared access and mutation rules.
	$reader = file_get_contents(__DIR__ . '/boxed_reader.phs.in');
	foreach (['mixed' => 'json_boxed_probe', 'dynamic' => 'json_dynamic_probe'] as $family => $namespace) {
		$file = "boxed_reader_$family.phs";
		Library_Build::write("$output/source/$file", strtr($reader, [
			'@NAMESPACE@'=>$namespace, '@BOXED_FAMILY@'=>$family, '@BOXED_SUFFIX@'=>$family === 'mixed' ? '' : '_dynamic',
		]));
		$files[] = $file;
	}
	Library_Build::write("$output/source/module.json", json_encode([
		'name'=>'boxed-json-proof', 'kind'=>'library', 'general_api'=>true, 'sources'=>$files,
	], JSON_THROW_ON_ERROR));
	$clang = Native_Build::executable('clang');
	$target = Llvm2_Target::facts()['triple'];
	$abi = Native_Build::execute([$clang, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/number_abi.c'], $output);
	if ($abi->exit_code !== 0) throw new \RuntimeException('Incompatible JSON decimal ABI' . "\n" . $abi->stderr);

	$facts = "$stage/compiler/metadata/linux-x86_64.json";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$config->bind_sdk($facts, "$output/dependencies");
	$report = $config->with_storage(static function () use ($config, $facts, $output): array {
		$libraries = new Library_Build($config, $facts, "$output/dependencies", true);
		$session = $libraries->session("$output/source", "$output/work");
		$session->type_availability->bind_runtime_boxed_json_probe();
		return $libraries->publish($session, "$output/work", "$output/archive");
	});
	echo $report['interface'], "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
