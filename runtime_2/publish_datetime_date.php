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
		throw new \RuntimeException('Usage: publish_datetime_date.php --activate | /absolute/archive/directory');
	}
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$output = $argument;
	if ($activate) {
		$runtime = is_file($manifest) ? json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR) : null;
		if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
			|| ($runtime['modules']['datetime'] ?? null) !== 'datetime') {
			throw new \RuntimeException('Activate the staged Runtime 2 UTC datetime archive before installing PHP date');
		}
		$utc = "$catalog/datetime";
		$selected = is_file("$utc/module.json")
			? json_decode(file_get_contents("$utc/module.json"), true, flags: JSON_THROW_ON_ERROR) : null;
		$utc_generation = $selected['publication'] ?? null;
		if (($selected['name'] ?? null) !== 'runtime-datetime-utc' || ($selected['kind'] ?? null) !== 'archive'
			|| !is_string($utc_generation)) throw new \RuntimeException('Expected an installed Runtime 2 UTC datetime archive');
		Authored_Roles::runtime_datetime(library_package::load($utc, 'runtime-datetime-utc', $utc_generation, Llvm2_Target::abi()));
		$output = "$catalog/datetime-date";
	}
	$notice = @file_get_contents(__DIR__ . '/datetime/timelib/LICENSE.rst');
	if ($notice === false || $notice === '') throw new \RuntimeException('Missing bundled timelib license notice');
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$sample = datetime_sample_service($clang);
	$date_ir = [];
	foreach (['utc' => 'timelib/utc.cpp', 'dow' => 'timelib/dow.cpp', 'projection' => 'date_calendar.c'] as $name => $source) {
		$build = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-x', 'c', '-std=c17', '-O1', '-fvisibility=hidden',
			'-Wall', '-Wextra', '-Werror', '-S', '-emit-llvm', $source, '-o', '-'], __DIR__ . '/datetime');
		if ($build->exit_code !== 0 || $build->stdout === '') {
			throw new \RuntimeException("Cannot compile private Runtime 2 date support\n" . $build->stderr);
		}
		$date_ir[$name] = $build->stdout;
	}
	$config = Native_Build::consumer(['runtime_provider'=>'runtime_2', 'cxx'=>$clang, 'flags'=>['-O1']]);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/datetime-date-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $sample, $output, $date_ir) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/datetime/date.module.json', $work);
		$session->authorize_originless_errors($session->entry->sources['clock_error.phs']);
		$session->type_availability->bind_runtime_datetime_date_provider();
		$session->authorize_native_operations($sample);
		return $libraries->publish($session, $work, $output, date_ir: $date_ir);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-datetime-date', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_datetime_date($package);
	Library_Build::write("$output/$generation/LICENSE.timelib.rst", $notice);
	if ($activate) {
		$runtime['modules']['datetime-date'] = 'datetime-date';
		Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	}
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
