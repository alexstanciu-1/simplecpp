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

const WEBVIEW_INPUT_OPTION = '--webview2-input=';

try {
	$windows = Sdk_Target::descriptor()['object']['format'] === 'coff';
	$needs_loader = $windows && ($argv[1] ?? '') === '--activate-webview';
	if (($needs_loader ? $argc !== 3 || !str_starts_with($argv[2], WEBVIEW_INPUT_OPTION) : $argc !== 2) || !in_array($argv[1], ['--activate', '--activate-webview'], true)) {
		throw new \RuntimeException('Usage: publish_ui.php --activate|--activate-webview [--webview2-input=RECEIPT]');
	}
	$webview = $argv[1] === '--activate-webview';
	$alias = $webview ? 'webview' : 'ui';
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules'][$alias] ?? $alias) !== $alias) throw new \RuntimeException("Expected an available staged $alias catalog entry");
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	$apple = Sdk_Target::descriptor()['object']['format'] === 'macho';
	$input = null;
	if ($windows) {
		require_once "$root/host/llvm_coff.php";
		$roles = [Runtime_Requirements::UI_GTK];
		if ($webview) $roles[] = Runtime_Requirements::WEBVIEW_HOST;
		$companions = [...Llvm_Coff::imports($roles), ...Llvm_Coff::link_flags()];
	} elseif ($apple) {
		$role = $webview ? Runtime_Requirements::WEBVIEW_HOST : Runtime_Requirements::UI_GTK;
		$companions = Sdk_Target::framework_plan($role)['arguments'];
	} else {
		$markers = ['runtime_ui_gtk', 'runtime_ui_gobject', 'runtime_ui_glib'];
		if ($webview) array_push($markers, 'runtime_webview_webkit', 'runtime_webview_jsc', 'runtime_webview_json', 'runtime_webview_gio');
		$companions = [];
		foreach ($markers as $marker) {
			$companions[] = Llvm2_Target::system_companion($marker, $clang, __DIR__);
		}
	}
	$work = __DIR__ . "/$alias-build";
	$prepared = "$work/package";
	$output = dirname($catalog) . "/$alias";
	if (!is_dir($work) && !mkdir($work)) throw new \RuntimeException("Cannot stage the Runtime 2 $alias provider");
	$command = [$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror', '-O1', '-fvisibility=hidden'];
	if ($windows) {
		$hosts = ['ui'=>__DIR__ . '/ui/ui.c'];
		if ($webview) {
			if ((Sdk_Target::descriptor()['webview_provider'] ?? null) !== 'webview2') {
				throw new \RuntimeException('Expected a Windows stage with --with-webview-provider');
			}
			require_once __DIR__ . '/runtime_2/platform/windows/companion_input.php';
			$input = Windows_Companion_Input::stage('webview2', substr($argv[2], strlen(WEBVIEW_INPUT_OPTION)), $work);
			array_push($command, '-isystem', $input->include . '/webview2');
			$hosts['webview'] = __DIR__ . '/webview/webview.c';
			$companions[] = $input->archive;
		}
		$link = [__DIR__ . '/ui/ui_probe.c'];
	} elseif ($apple) {
		array_push($command, '-fobjc-arc', '-fblocks');
		$hosts = ['ui'=>__DIR__ . '/ui/host.m'];
		if ($webview) $hosts['webview'] = __DIR__ . '/webview/host.m';
		$link = ['-fPIC', '-dynamiclib', '-Wl,-undefined,error'];
	} else {
		$includes = getenv($webview ? 'SCPP_WEBVIEW_INCLUDE_DIRS' : 'SCPP_UI_INCLUDE_DIRS');
		if (is_string($includes) && $includes !== '') {
			foreach (explode(PATH_SEPARATOR, $includes) as $path) {
				if (!is_dir($path)) throw new \RuntimeException("Expected valid $alias include directories");
				array_push($command, '-I', $path);
			}
		} else {
			$pkg = Native_Build::executable('pkg-config');
			$headers = $webview ? ['gtk+-3.0', 'webkit2gtk-4.1', 'json-glib-1.0', 'gio-unix-2.0'] : ['gtk+-3.0'];
			$flags = Native_Build::execute([$pkg, '--cflags-only-I', ...$headers], $work);
			if ($flags->exit_code !== 0) throw new \RuntimeException("Missing $alias development headers\n" . $flags->stderr);
			array_push($command, ...preg_split('/\s+/', trim($flags->stdout), flags: PREG_SPLIT_NO_EMPTY));
		}
		$hosts = ['ui'=>__DIR__ . '/ui/host.c'];
		if ($webview) $hosts['webview'] = __DIR__ . '/webview/host.c';
		$link = ['-fPIC', '-shared', '-Wl,-z,defs'];
	}
	$binary = $windows ? "$work/host.exe" : "$work/host.so";
	$probe = Native_Build::execute([...$command, ...$link, ...array_values($hosts), ...$companions, '-o', $binary], $work);
	if ($probe->exit_code !== 0 || ($windows && Native_Build::execute([$binary], $work)->exit_code !== 0)) throw new \RuntimeException("Incompatible Runtime 2 $alias dependency\n" . $probe->stderr);
	$ir = [];
	foreach ($hosts as $name => $host) {
		$unit = Native_Build::execute([...$command, '-S', '-emit-llvm', $host, '-o', '-'], $work);
		if ($unit->exit_code !== 0 || $unit->stdout === '') throw new \RuntimeException("Incompatible Runtime 2 $name host ABI\n" . $unit->stderr);
		$ir[$name] = $unit->stdout;
	}
	$source = __DIR__ . '/ui/module.json';
	if ($webview) {
		$desktop = "$work/source";
		if (!is_dir($desktop) && !mkdir($desktop)) throw new \RuntimeException('Cannot stage the desktop sources');
		$sources = ['ui.phs'=>'ui/session.phs', 'webview.phs'=>'webview/session.phs', 'public.phs'=>'webview/public.phs'];
		foreach ($sources as $name => $path) {
			if (!copy(__DIR__ . "/$path", "$desktop/$name")) throw new \RuntimeException("Cannot stage $path");
		}
		$source = "$desktop/module.json";
		Library_Build::write($source, json_encode(['name'=>'runtime-ui', 'kind'=>'library', 'sources'=>array_keys($sources)], JSON_THROW_ON_ERROR));
	}
	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$config->bind_sdk($facts, $prepared);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $prepared, $ir, $source, $webview, $input) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->type_availability->bind_runtime_ui_host();
		if ($webview) $session->type_availability->bind_runtime_webview_host();
		if ($input !== null) {
			$session->entry->dependencies['runtime-webview2-loader'] = new module('runtime-webview2-loader', $work, artifacts: [$input->archive]);
		}
		return $libraries->publish($session, $work, $prepared, ui_ir: $ir['ui'], webview_ir: $ir['webview'] ?? null);
	});
	$pin = basename(dirname($report['interface']));
	$package = library_package::load($prepared, 'runtime-ui', $pin, Llvm2_Target::abi());
	Authored_Roles::runtime_ui($package, $webview);
	$generation = "$output/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation)) || !Host_Path::is_canonical($generation)) {
		throw new \RuntimeException("Cannot install the checked Runtime 2 $alias generation");
	}
	foreach ([$report['interface'], ...$package->artifacts] as $file) {
		Library_Build::write("$generation/" . basename($file), file_get_contents($file));
	}
	$input?->publish_notice($generation);
	library_package::load($output, 'runtime-ui', $pin, Llvm2_Target::abi());
	Library_Build::write("$output/module.json", file_get_contents("$prepared/module.json"));
	$runtime['modules'][$alias] = $alias;
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
