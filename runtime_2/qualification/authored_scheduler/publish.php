<?php

declare(strict_types=1);

namespace scpp\compiler;

[$script, $stage, $output] = $argv;
require_once $stage . '/compiler/boot.php';
require_once $stage . '/compiler/host/native_build.php';
require_once $stage . '/compiler/host/library.php';

try {
	$facts = $stage . '/compiler/metadata/linux-x86_64.json';
	$config = native_toolchain_configuration::scalar_target(['cxx' => 'clang', 'flags' => ['-O1']]);
	$work = "$output/work";
	$config->bind_sdk($facts, "$output/dependencies");
	$report = $config->with_storage(static function () use ($config, $facts, $output, $work, $stage): array {
		$libraries = new Library_Build($config, $facts, "$output/dependencies", true);
		$session = $libraries->session($stage . "/cooperative", $work);
		$session->type_availability->bind_runtime_cooperative_scheduler();
		$session->authorize_originless_errors($session->entry->sources['clock_error.phs']);
		return $libraries->publish($session, $work, "$output/archive");
	});
	fwrite(\STDOUT, $report['interface'] . "\n");
} catch (\Throwable $error) {
	fwrite(\STDERR, $error->getMessage() . "\n");
	exit(1);
}
