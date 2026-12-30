<?php

declare(strict_types=1);

namespace scpp\compiler;

[$script, $stage, $output] = $argv;
require_once $stage . '/compiler/boot.php';
require_once $stage . '/compiler/host/native_build.php';
require_once $stage . '/compiler/host/library.php';
require_once $stage . '/compiler/05_backend/emit_llvm_2/target.php';

require_once $stage . '/json/boxed_source.php';

try {
	if (!mkdir($output)) throw new \RuntimeException('Expected a fresh proof output');
	$clang = Native_Build::executable('clang');
	Boxed_Json_Source::prepare("$output/source", $clang, qualification: true);

	$facts = "$stage/compiler/metadata/linux-x86_64.json";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$config->bind_sdk($facts, "$output/dependencies");
	$report = $config->with_storage(static function () use ($config, $facts, $output): array {
		$libraries = new Library_Build($config, $facts, "$output/dependencies", true);
		$session = $libraries->session("$output/source", "$output/work");
		$session->type_availability->bind_runtime_boxed_json_source(qualification: true);
		return $libraries->publish($session, "$output/work", "$output/archive");
	});
	echo $report['interface'], "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
