<?php

declare(strict_types=1);
namespace scpp\compiler;

// Exercise the same pinned dependency closure as a fresh build on every retained edit.
require_once 'compiler/boot.php';
require_once 'compiler/host/native_build.php';
require_once 'compiler/host/llvm_build.php';
require_once 'compiler/host/library.php';

[, $app, $out, $toolchain] = $argv;
$project = new Incremental_Project($app, "$out/gen", new entry_target(31), llvm: true);
while (fgets(STDIN) !== false) {
	try {
		$config = Native_Build::configuration($toolchain);
		$facts = "$config->sdk/native-layout/facts.json";
		$config->bind_sdk($facts, "$out/bin");
		$loader = new Library_Build($config, $facts, "$out/gen/dependencies", true);
		$result = $config->with_storage(static fn() => $project->run(candidate: $loader->session($app, "$out/gen")));
		$result['native'] = Llvm_Build::run("$out/gen", "$out/bin", $config, $facts, $project->llvm_identity);
	} catch (\Throwable $failure) {
		$result = ['error'=>$failure->getMessage()];
	}
	echo json_encode($result, \JSON_THROW_ON_ERROR) . "\n";
}
