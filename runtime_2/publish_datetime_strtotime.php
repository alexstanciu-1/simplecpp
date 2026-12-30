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
		throw new \RuntimeException('Usage: publish_datetime_strtotime.php --activate | /absolute/archive/directory');
	}
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$output = $argument;
	if ($activate) {
		$runtime = is_file($manifest) ? json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR) : null;
		if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
			|| ($runtime['modules']['datetime'] ?? null) !== 'datetime') {
			throw new \RuntimeException('Activate the staged Runtime 2 UTC datetime archive before installing PHP strtotime');
		}
		$utc = "$catalog/datetime";
		$selected = is_file("$utc/module.json")
			? json_decode(file_get_contents("$utc/module.json"), true, flags: JSON_THROW_ON_ERROR) : null;
		$utc_generation = $selected['publication'] ?? null;
		if (($selected['name'] ?? null) !== 'runtime-datetime-utc' || ($selected['kind'] ?? null) !== 'archive'
			|| !is_string($utc_generation)) throw new \RuntimeException('Expected an installed Runtime 2 UTC datetime archive');
		Authored_Roles::runtime_datetime(library_package::load($utc, 'runtime-datetime-utc', $utc_generation, Llvm2_Target::abi()));
		$output = "$catalog/datetime-strtotime";
	}
	Llvm2_Target::datetime_clock();
	$target = Llvm2_Target::facts()['triple'];
	$notice = @file_get_contents(__DIR__ . '/datetime/timelib/LICENSE.rst');
	if ($notice === false || $notice === '') throw new \RuntimeException('Missing bundled timelib license notice');
	$clang = Native_Build::executable('clang');
	Llvm2_Target::strtotime_math_library($clang, __DIR__);
	$strtotime_ir = [];
	$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/datetime/clock_abi.c'], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 strtotime clock ABI\n" . $probe->stderr);
	}
	$sources = [
		'utc'=>'timelib/utc.cpp', 'dow'=>'timelib/dow.cpp',
		'parse_date'=>'timelib/parse_date.c', 'parse_posix'=>'timelib/parse_posix.c', 'parse_tz'=>'timelib/parse_tz.c',
		'timelib'=>'timelib/timelib.c', 'tm2unixtime'=>'timelib/tm2unixtime.c', 'unixtime2tm'=>'timelib/unixtime2tm.c',
		'bridge'=>'strtotime_bridge.c',
	];
	foreach ($sources as $name => $source) {
		$flags = $name === 'bridge' ? ['-std=c17', '-Wall', '-Wextra', '-Werror'] : ['-std=gnu17', '-DHAVE_STRTOLL=1'];
		$build = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-x', 'c', ...$flags, '-O1', '-fvisibility=hidden',
			'-S', '-emit-llvm', $source, '-o', '-'], __DIR__ . '/datetime');
		if ($build->exit_code !== 0 || $build->stdout === '') {
			throw new \RuntimeException("Cannot compile private Runtime 2 strtotime support ($source)\n" . $build->stderr);
		}
		$strtotime_ir[$name] = $build->stdout;
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>$clang, 'flags'=>['-O1']]);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/datetime-strtotime-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output, $strtotime_ir) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/datetime/strtotime.module.json', $work);
		$session->type_availability->bind_runtime_datetime_strtotime_provider();
		return $libraries->publish($session, $work, $output, strtotime_ir: $strtotime_ir);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-datetime-strtotime', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_datetime_strtotime($package);
	Library_Build::write("$output/$generation/LICENSE.timelib.rst", $notice);
	if ($activate) {
		$runtime['modules']['datetime-strtotime'] = 'datetime-strtotime';
		Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	}
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
