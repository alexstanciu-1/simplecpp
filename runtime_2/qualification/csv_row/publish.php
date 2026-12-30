<?php

declare(strict_types=1);
namespace scpp\compiler;

[$script, $site, $source, $work, $output] = $argv;
$root = "$site/compiler";
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";

try {
	$facts = "$root/metadata/linux-x86_64.json";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->authorize_field_failures($session->entry->sources['csv_format.phs']);
		return $libraries->publish($session, $work, $output);
	});
	echo $report['interface'], "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
