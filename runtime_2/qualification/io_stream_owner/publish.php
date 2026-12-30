<?php

declare(strict_types=1);
namespace scpp\compiler;

[$script, $site, $work, $output] = $argv;
$root = "$site/compiler";
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

try {
	$target = Llvm2_Target::facts()['triple'];
	if (!isset(Llvm2_Target::services()["io-stream-owner-proof"])) {
		throw new \RuntimeException("Select the private file stream proof target");
	}
	$clang = Native_Build::executable('clang');
	$probe = Native_Build::execute([$clang, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', "$site/io/abi.c"], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 stdout file-stream ABI\n" . $probe->stderr);
	}
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = "$root/metadata/linux-x86_64.json";
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$source = "$work/provider-source";
		if ((!is_dir($source) && !mkdir($source, 0777, true))
			|| !copy(__DIR__ . '/provider/module.json', "$source/module.json")
			|| !copy(__DIR__ . '/provider/witness.phs', "$source/witness.phs")
			|| !copy(__DIR__ . '/../../io/stream.phs', "$source/stream.phs")) {
			throw new \RuntimeException('Cannot stage the private file stream witness');
		}
		$session = $libraries->session($source, $work);
		$session->type_availability->bind_runtime_io_stream_owner();
		return $libraries->publish($session, $work, $output);
	});
	echo $report['interface'], "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
