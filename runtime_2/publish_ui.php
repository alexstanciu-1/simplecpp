<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

try {
	if ($argc !== 2 || $argv[1] !== '--activate') throw new \RuntimeException('Usage: publish_ui.php --activate');
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules']['ui'] ?? 'ui') !== 'ui') throw new \RuntimeException('Expected an available staged GTK UI catalog entry');
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$companions = [];
	foreach (['runtime_ui_gtk', 'runtime_ui_gobject', 'runtime_ui_glib'] as $marker) {
		$companions[] = Llvm2_Target::system_companion($marker, $clang, __DIR__);
	}
	$work = __DIR__ . '/ui-build';
	$prepared = "$work/package";
	$output = dirname($catalog) . '/ui';
	if (!is_dir($work) && !mkdir($work)) throw new \RuntimeException('Cannot stage the Runtime 2 GTK UI provider');
	$command = [$clang, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror', '-O1', '-fvisibility=hidden'];
	$includes = getenv('SCPP_UI_INCLUDE_DIRS');
	if (is_string($includes) && $includes !== '') {
		foreach (explode(PATH_SEPARATOR, $includes) as $path) {
			if (!is_dir($path)) throw new \RuntimeException('Expected valid GTK UI include directories');
			array_push($command, '-I', $path);
		}
	} else {
		$pkg = Native_Build::executable('pkg-config');
		$flags = Native_Build::execute([$pkg, '--cflags-only-I', 'gtk+-3.0'], $work);
		if ($flags->exit_code !== 0) throw new \RuntimeException("Missing GTK 3 development headers\n" . $flags->stderr);
		array_push($command, ...preg_split('/\s+/', trim($flags->stdout), flags: PREG_SPLIT_NO_EMPTY));
	}
	$host = __DIR__ . '/ui/host.c';
	$probe = Native_Build::execute([...$command, '-fPIC', '-shared', '-Wl,-z,defs', $host, ...$companions, '-o', "$work/host.so"], $work);
	if ($probe->exit_code !== 0) throw new \RuntimeException("Incompatible Runtime 2 GTK UI dependency\n" . $probe->stderr);
	$ir = Native_Build::execute([...$command, '-S', '-emit-llvm', $host, '-o', '-'], $work);
	if ($ir->exit_code !== 0 || $ir->stdout === '') throw new \RuntimeException("Incompatible Runtime 2 GTK UI host ABI\n" . $ir->stderr);
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = "$root/metadata/linux-x86_64.json";
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $prepared, $ir) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/ui/module.json', $work);
		$session->type_availability->bind_runtime_ui_host();
		return $libraries->publish($session, $work, $prepared, ui_ir: $ir->stdout);
	});
	$pin = basename(dirname($report['interface']));
	$package = library_package::load($prepared, 'runtime-ui', $pin, Llvm2_Target::abi());
	Authored_Roles::runtime_ui($package);
	$generation = "$output/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation)) || realpath($generation) !== $generation) {
		throw new \RuntimeException('Cannot install the checked Runtime 2 GTK UI generation');
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$generation/" . basename($file), file_get_contents($file));
	}
	library_package::load($output, 'runtime-ui', $pin, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules']['ui'] = 'ui';
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
