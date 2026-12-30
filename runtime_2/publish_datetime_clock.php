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

try {
	$argument = $argv[1] ?? '';
	$activate = $argument === '--activate';
	if ($argc !== 2 || (!$activate && !Host_Path::is_absolute($argument))) {
		throw new \RuntimeException('Usage: publish_datetime_clock.php --activate | /absolute/archive/directory');
	}
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$output = $argument;
	if ($activate) {
		$runtime = is_file($manifest) ? json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR) : null;
		if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
			|| ($runtime['modules']['datetime'] ?? null) !== 'datetime'
			|| ($runtime['modules']['numeric'] ?? null) !== 'numeric.module.json') {
			throw new \RuntimeException('Activate the staged Runtime 2 UTC datetime archive before installing clocks');
		}
		$utc = "$catalog/datetime";
		$selected = is_file("$utc/module.json")
			? json_decode(file_get_contents("$utc/module.json"), true, flags: JSON_THROW_ON_ERROR) : null;
		$utc_generation = $selected['publication'] ?? null;
		if (($selected['name'] ?? null) !== 'runtime-datetime-utc' || ($selected['kind'] ?? null) !== 'archive'
			|| !is_string($utc_generation)) {
			throw new \RuntimeException('Expected an installed Runtime 2 UTC datetime archive');
		}
		Authored_Roles::runtime_datetime(library_package::load($utc, 'runtime-datetime-utc', $utc_generation, Llvm2_Target::abi()));
		$output = "$catalog/datetime-clock";
	}
	Llvm2_Target::datetime_clock();
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/datetime/clock_abi.c'], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 host clock ABI\n" . $probe->stderr);
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>$clang, 'flags'=>['-O1']]);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/datetime-clock-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/datetime/clock.module.json', $work);
		$session->type_availability->bind_runtime_datetime_clock();
		$clock = Llvm2_Target::datetime_clock();
		$session->authorize_native_operations(native_abi_package::record_service('clock.phs', __DIR__ . '/datetime/clock_abi.c',
			['scpp\\native\\time\\read_realtime'=>$clock['realtime'], 'scpp\\native\\time\\read_monotonic'=>$clock['monotonic']],
			Llvm2_Target::facts()['external']['datetime_clock_gettime'],
			'datetime\\ClockSample', $clock['timespec_bytes'], $clock['timespec_alignment'],
			['seconds'=>$clock['seconds_offset'], 'nanos'=>$clock['nanos_offset']]));
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-datetime-clock', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_datetime_clock($package);
	if ($activate) {
		$runtime['modules']['datetime-clock'] = 'datetime-clock';
		Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	}
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
