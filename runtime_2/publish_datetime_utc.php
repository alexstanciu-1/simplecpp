<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/path.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

require_once __DIR__ . '/datetime/sample.php';

try {
	$argument = $argv[1] ?? '';
	$activate = $argument === '--activate';
	if ($argc !== 2 || (!$activate && !Host_Path::is_absolute($argument))) {
		throw new \RuntimeException('Usage: publish_datetime_utc.php --activate | /absolute/archive/directory');
	}
	$manifest = __DIR__ . '/runtime_2/module.json';
	$output = $argument;
	if ($activate) {
		$runtime = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
		if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
			|| ($runtime['modules']['numeric'] ?? null) !== 'numeric.module.json') {
			throw new \RuntimeException('Expected the staged Runtime 2 catalog with numeric support');
		}
		$output = __DIR__ . '/runtime_2/datetime';
	}
	Llvm2_Target::datetime_local();
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$sample = datetime_sample_service($clang);
	$probe_source = 'utc_abi.c';
	$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/datetime/' . $probe_source], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 datetime host ABI ($probe_source)\n" . $probe->stderr);
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>$clang, 'flags'=>['-O1']]);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/datetime-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $sample, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/datetime/formatter.module.json', $work);
		$session->authorize_originless_errors($session->entry->sources['clock_error.phs']);
		$session->type_availability->bind_runtime_datetime_utc_calendar();
		$session->type_availability->bind_runtime_datetime_local_calendar();
		$session->type_availability->bind_runtime_datetime_mktime();
		$session->type_availability->bind_runtime_datetime_utc_error();
		$session->authorize_native_operations($sample);
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-datetime-utc', $generation, Llvm2_Target::abi());
	if (count(Authored_Roles::runtime_datetime($package)) !== 5) {
		throw new \RuntimeException('Expected the staged Runtime 2 datetime exports');
	}
	if ($activate) {
		$runtime['modules']['datetime'] = 'datetime';
		Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	}
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
