<?php

declare(strict_types=1);

namespace scpp\compiler;

[$script, $stage, $project, $output] = $argv;
require_once $stage . '/compiler/boot.php';
require_once $stage . '/compiler/host/native_build.php';
require_once $stage . '/compiler/host/library.php';

try {
	$facts = $stage . '/compiler/metadata/linux-x86_64.json';
	$config = native_toolchain_configuration::scalar_target(['cxx' => 'clang', 'flags' => ['-O1']]);
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $project, $output): project_build_report {
		$libraries = new Library_Build($config, $facts, $output . '/dependencies', true);
		$session = $libraries->session($project, $output);
		$session->qualify_cooperative_words();
		return Project_Compiler::llvm_report($project, $facts, $output, false, [], $session);
	});
	fwrite(\STDOUT, $report->manifest . "\n");
} catch (\Throwable $error) {
	fwrite(\STDERR, $error->getMessage() . "\n");
	exit(1);
}
