<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

try {
	$output = $argv[1] ?? '';
	if ($argc !== 2 || !str_starts_with($output, '/')) {
		throw new \RuntimeException('Usage: publish_worker_probe.php /absolute/archive/directory');
	}
	Llvm2_Target::worker_host();
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$facts = "$root/metadata/linux-x86_64.json";
	$work = __DIR__ . '/worker-probe-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output): array {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/workers/pool.module.json', $work);
		return $libraries->publish($session, $work, $output, worker_host: true);
	});
	echo basename(dirname($report['interface'])), "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
