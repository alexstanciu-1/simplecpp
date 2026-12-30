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
	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$contents = @file_get_contents($manifest);
	$runtime = $contents === false ? null : json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)) {
		throw new \RuntimeException('Expected the staged Runtime 2 catalog');
	}
	Llvm2_Target::io_stream_diagnostics();
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/io/abi.c'], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 file stream ABI\n" . $probe->stderr);
	}
	// The qualification harness can isolate streams before a target has local sockets.
	$streams_only = $argc === 2 && $argv[1] === '--qualify-streams';
	if ($argc !== 1 && !$streams_only) throw new \RuntimeException('Unexpected I/O publisher argument');
	$unix = null;
	if (!$streams_only) {
		$unix = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-O1', '-fvisibility=hidden', '-S', '-emit-llvm', '-o', '-', __DIR__ . '/io/unix_endpoint.c'], __DIR__);
		if ($unix->exit_code !== 0 || $unix->stdout === '') {
			throw new \RuntimeException("Incompatible Runtime 2 Unix endpoint ABI\n" . $unix->stderr);
		}
	}
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/io-build';
	$source = "$work/source";
	$output = "$catalog/io";
	if (!is_dir($source) && !mkdir($source, 0777, true)) throw new \RuntimeException('Cannot stage the Runtime 2 I/O sources');
	foreach (['module.json'=>__DIR__ . '/io/module.json', 'stream.phs'=>__DIR__ . '/io/stream.phs',
		'unix_endpoint.phs'=>__DIR__ . '/io/unix_endpoint.phs', 'csv.phs'=>__DIR__ . '/io/csv.phs', 'standard.phs'=>__DIR__ . '/io/standard.phs', 'csv_format.phs'=>__DIR__ . '/fields/csv_format.phs'] as $name => $input) {
		if ($streams_only && $name === 'unix_endpoint.phs') continue;
		$contents = @file_get_contents($input);
		if ($streams_only && $name === 'module.json') {
			$module = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
			$module['sources'] = array_values(array_diff($module['sources'], ['unix_endpoint.phs']));
			$contents = json_encode($module, JSON_THROW_ON_ERROR);
		}
		if ($contents === false) throw new \RuntimeException("Missing Runtime 2 I/O source $name");
		Library_Build::write("$source/$name", $contents);
	}
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $output, $unix) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->bind_io_stream(standard: true, unix: $unix !== null);
		$session->authorize_field_failures($session->entry->sources['csv_format.phs']);
		$session->type_availability->bind_runtime_io_stream_owner();
		if ($unix !== null) $session->type_availability->bind_runtime_unix_endpoints();
		return $libraries->publish($session, $work, $output, unix_ir: $unix?->stdout);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-io', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_io($package);
	$runtime['modules']['io'] = 'io';
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
