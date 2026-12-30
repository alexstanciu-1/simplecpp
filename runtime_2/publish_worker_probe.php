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
	$argument = $argv[1] ?? '';
	$activate = $argument === '--activate';
	if ($argc !== 2 || (!$activate && !str_starts_with($argument, '/'))) {
		throw new \RuntimeException('Usage: publish_worker_probe.php --activate | /absolute/archive/directory');
	}
	$manifest = __DIR__ . '/runtime_2/module.json';
	$output = $argument;
	if ($activate) {
		$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
		if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
			|| ($runtime['modules']['worker-probe'] ?? 'worker-probe') !== 'worker-probe') {
			throw new \RuntimeException('Expected an available staged Runtime 2 worker catalog entry');
		}
		$output = dirname($manifest) . '/worker-probe';
	}
	Llvm2_Target::worker_host();
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/worker-probe-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output): array {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/workers/pool.module.json', $work);
		return $libraries->publish($session, $work, $output, worker_host: true);
	});
	if ($activate) {
		$runtime['modules']['worker-probe'] = 'worker-probe';
		$runtime['defaults'] = array_values(array_unique([...($runtime['defaults'] ?? []), 'worker-probe']));
		Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	}
	echo basename(dirname($report['interface'])), "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
