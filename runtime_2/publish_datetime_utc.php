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
		throw new \RuntimeException('Usage: publish_datetime_utc.php /absolute/archive/directory');
	}
	Llvm2_Target::datetime_utc();
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$probe = Native_Build::execute([$clang, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/datetime/utc_abi.c'], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 UTC host ABI\n" . $probe->stderr);
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>$clang, 'flags'=>['-O1']]);
	$facts = "$root/metadata/linux-x86_64.json";
	$work = __DIR__ . '/datetime-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/datetime/formatter.module.json', $work);
		$session->type_availability->bind_runtime_datetime_utc_calendar();
		$session->type_availability->bind_runtime_datetime_utc_error();
		return $libraries->publish($session, $work, $output);
	});
	echo basename(dirname($report['interface'])), "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
