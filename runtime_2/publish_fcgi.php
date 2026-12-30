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

const FCGI_INPUT_OPTION = '--fcgi-input=';

try {
	$static = (Sdk_Target::descriptor()['static_companions']['fcgi-host-v1'] ?? null) === 'runtime-fcgi';
	if (($argv[1] ?? null) !== '--activate' || ($static
		? $argc !== 3 || !str_starts_with($argv[2], FCGI_INPUT_OPTION) : $argc !== 2)) {
		throw new \RuntimeException('Usage: publish_fcgi.php --activate [--fcgi-input=RECEIPT]');
	}
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules']['fcgi'] ?? 'fcgi') !== 'fcgi') throw new \RuntimeException('Expected an available staged FastCGI catalog entry');
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$work = __DIR__ . '/fcgi-build';
	$prepared = "$work/package";
	$output = dirname($catalog) . '/fcgi';
	if (!is_dir($work) && !mkdir($work)) throw new \RuntimeException('Cannot stage the Runtime 2 FastCGI provider');
	$host = __DIR__ . '/fcgi/host.c';
	$command = [$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror', '-O1', '-fvisibility=hidden'];
	$input = null;
	if ($static) {
		require_once "$root/host/llvm_coff.php";
		require_once __DIR__ . '/runtime_2/platform/windows/companion_input.php';
		$input = Windows_Companion_Input::stage('fcgi', substr($argv[2], strlen(FCGI_INPUT_OPTION)), $work);
		array_push($command, '-I', $input->include . '/fcgi', '-DDLLAPI=');
		$probe = Native_Build::execute([...$command, $host, __DIR__ . '/fcgi/fcgi_probe.c', $input->archive,
			...Llvm_Coff::imports(['fcgi-host-v1']), ...Llvm_Coff::link_flags(), '-o', "$work/abi.exe"], $work);
		if ($probe->exit_code !== 0 || Native_Build::execute(["$work/abi.exe"], $work)->exit_code !== 0) {
			throw new \RuntimeException("Incompatible Windows FastCGI dependency\n" . $probe->stderr);
		}
	} else {
		$companion = Llvm2_Target::system_companion('runtime_fcgi_library', $clang, __DIR__);
		$darwin = Sdk_Target::descriptor()['object']['format'] === 'macho';
		$include = $darwin ? dirname($companion, 2) . '/include' : getenv('SCPP_FCGI_INCLUDE');
		if ($darwin && !is_file("$include/fcgiapp.h")) throw new \RuntimeException('Missing matching FastCGI header');
		if (is_string($include) && $include !== '') array_push($command, '-I', $include);
		$link = $darwin ? ['-dynamiclib', '-Wl,-undefined,error'] : ['-shared', '-Wl,-z,defs'];
		$probe = Native_Build::execute([...$command, '-fPIC', ...$link, $host, $companion, '-o', "$work/host.so"], $work);
		if ($probe->exit_code !== 0) throw new \RuntimeException("Incompatible Runtime 2 FastCGI dependency\n" . $probe->stderr);
	}
	$ir = Native_Build::execute([...$command, '-S', '-emit-llvm', $host, '-o', '-'], $work);
	if ($ir->exit_code !== 0 || $ir->stdout === '') throw new \RuntimeException("Incompatible Runtime 2 FastCGI host ABI\n" . $ir->stderr);
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $prepared, $ir, $input) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/fcgi/module.json', $work);
		$session->type_availability->bind_runtime_fcgi_host();
		if ($input !== null) {
			$session->entry->dependencies['runtime-fcgi-static'] = new module('runtime-fcgi-static', $work, artifacts: [$input->archive]);
		}
		return $libraries->publish($session, $work, $prepared, fcgi_ir: $ir->stdout);
	});
	$pin = basename(dirname($report['interface']));
	$package = library_package::load($prepared, 'runtime-fcgi', $pin, Llvm2_Target::abi());
	Authored_Roles::runtime_fcgi($package);
	$generation = "$output/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation)) || !Host_Path::is_canonical($generation)) {
		throw new \RuntimeException('Cannot install the checked Runtime 2 FastCGI generation');
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$generation/" . basename($file), file_get_contents($file));
	}
	$input?->publish_notice($generation);
	library_package::load($output, 'runtime-fcgi', $pin, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules']['fcgi'] = 'fcgi';
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
