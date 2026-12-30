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

try {
	if ($argc !== 2 || $argv[1] !== '--activate') {
		throw new \RuntimeException('Usage: publish_mysqli.php --activate');
	}
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules']['mysqli'] ?? 'mysqli') !== 'mysqli') {
		throw new \RuntimeException('Expected an available staged Runtime 2 mysqli catalog entry');
	}
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$companion = Llvm2_Target::system_companion('runtime_mysqli_library', $clang, __DIR__);
	$command = [$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror'];
	if (Sdk_Target::descriptor()['object']['format'] === 'macho') {
		$lib = dirname($companion);
		if (basename($lib) === 'mariadb') $lib = dirname($lib);
		$include = dirname($lib) . '/include';
		if (!is_file("$include/mariadb/mysql.h") || !is_file("$include/mariadb/errmsg.h")) {
			throw new \RuntimeException('Missing matching Connector/C headers');
		}
		array_push($command, '-I', $include);
	}
	$host = Native_Build::execute([...$command,
		'-O1', '-fvisibility=hidden', '-S', '-emit-llvm', __DIR__ . '/mysqli/lifecycle.c', '-o', '-'], __DIR__);
	if ($host->exit_code !== 0 || $host->stdout === '') {
		throw new \RuntimeException("Incompatible Runtime 2 mysqli Connector/C ABI\n" . $host->stderr);
	}
	$work = __DIR__ . '/mysqli-build';
	$prepared = "$work/package";
	$output = dirname($catalog) . '/mysqli';
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$module = match (true) {
		inline_box_type_definition::has_private_packed_history() => 'module_boxed_retained.json',
		inline_box_type_definition::has_private_materialized() => 'module_boxed.json',
		default => 'module.json',
	};
	$manifest = __DIR__ . '/mysqli/' . $module;
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $prepared, $host, $manifest) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($manifest, $work);
		$session->type_availability->bind_runtime_mysqli_engine();
		return $libraries->publish($session, $work, $prepared, mysqli_ir: $host->stdout);
	});
	$pin = basename(dirname($report['interface']));
	$package = library_package::load($prepared, 'runtime-mysqli', $pin, Llvm2_Target::abi());
	Authored_Roles::runtime_mysqli($package);
	$probe = Native_Build::execute([...$command,
		__DIR__ . '/mysqli/link_probe.c', $package->artifacts[0], $companion, '-o', "$work/abi"], __DIR__);
	if ($probe->exit_code !== 0 || Native_Build::execute(["$work/abi"], $work)->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 mysqli Connector/C library\n" . $probe->stderr);
	}
	$generation = "$output/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation)) || !Host_Path::is_canonical($generation)) {
		throw new \RuntimeException('Cannot install the checked Runtime 2 mysqli generation');
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$generation/" . basename($file), file_get_contents($file));
	}
	library_package::load($output, 'runtime-mysqli', $pin, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules']['mysqli'] = 'mysqli';
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
