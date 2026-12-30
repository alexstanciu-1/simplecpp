<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/compiler/host/path.php';

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

const CURL_INPUT_OPTION = '--curl-input=';

try {
	$static = (Sdk_Target::descriptor()['static_companions']['curl-lifecycle-companion'] ?? null) === 'runtime-curl';
	if (($argv[1] ?? null) !== '--activate' || ($static
		? $argc !== 3 || !str_starts_with($argv[2], CURL_INPUT_OPTION) : $argc !== 2)) {
		throw new \RuntimeException('Usage: publish_curl.php --activate [--curl-input=RECEIPT]');
	}
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules']['curl'] ?? 'curl') !== 'curl') throw new \RuntimeException('Expected an available staged curl catalog entry');
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$work = __DIR__ . '/curl-build';
	$input = null;
	$options = [];
	$probe_path = "$work/abi";
	if ($static) {
		require_once "$root/host/llvm_coff.php";
		require_once __DIR__ . '/runtime_2/platform/windows/companion_input.php';
		$input = Windows_Companion_Input::stage('curl', substr($argv[2], strlen(CURL_INPUT_OPTION)), $work);
		$options = ['-DCURL_STATICLIB', '-I', $input->include];
		$link = [$input->archive, ...Llvm_Coff::imports(['curl-lifecycle-companion']), ...Llvm_Coff::link_flags()];
		$probe_path .= '.exe';
	} else {
		$link = [Llvm2_Target::system_companion('runtime_curl_library', $clang, __DIR__)];
	}
	$host_ir = [];
	foreach (['lifecycle', 'capture'] as $source) {
		$compiled = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), ...$options, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-O1', '-fvisibility=hidden', '-S', '-emit-llvm', __DIR__ . "/curl/$source.c", '-o', '-'], __DIR__);
		if ($compiled->exit_code !== 0 || $compiled->stdout === '') {
			throw new \RuntimeException("Incompatible Runtime 2 curl $source ABI\n" . $compiled->stderr);
		}
		$host_ir[$source] = $compiled->stdout;
	}
	$prepared = "$work/package";
	$output = dirname($catalog) . '/curl';
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$manifest = __DIR__ . '/curl/' . match (true) {
		inline_box_type_definition::has_private_packed_history() => 'module_packed_history.json',
		inline_box_type_definition::has_private_materialized() => 'module_v5.json',
		default => 'module.json',
	};
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $prepared, $host_ir, $manifest, $input) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($manifest, $work);
		$session->type_availability->bind_runtime_curl_engine();
		if ($input !== null) {
			$session->entry->dependencies['runtime-curl-static'] = new module('runtime-curl-static', $work, artifacts: [$input->archive]);
		}
		return $libraries->publish($session, $work, $prepared, curl_ir: $host_ir);
	});
	$pin = basename(dirname($report['interface']));
	$package = library_package::load($prepared, 'runtime-curl', $pin, Llvm2_Target::abi());
	Authored_Roles::runtime_curl($package);
	$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), ...$options, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		__DIR__ . '/curl/link_probe.c', $package->artifacts[0], ...$link, '-o', $probe_path], __DIR__);
	if ($probe->exit_code !== 0 || Native_Build::execute([$probe_path], $work)->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 curl lifecycle library\n" . $probe->stderr);
	}
	$generation = "$output/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation)) || !Host_Path::is_canonical($generation)) {
		throw new \RuntimeException('Cannot install the checked Runtime 2 curl lifecycle generation');
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$generation/" . basename($file), file_get_contents($file));
	}
	$input?->publish_notice($generation);
	library_package::load($output, 'runtime-curl', $pin, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules']['curl'] = 'curl';
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
