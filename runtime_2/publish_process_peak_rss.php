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
		throw new \RuntimeException('Usage: publish_process_peak_rss.php --activate | /absolute/archive/directory');
	}

	$catalog = __DIR__ . '/runtime_2';
	$manifest = "$catalog/module.json";
	$output = $argument;
	if ($activate) {
		$runtime = is_file($manifest) ? json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR) : null;
		if (($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
			|| (array_key_exists('process', $runtime['modules']) && $runtime['modules']['process'] !== 'process')) {
			throw new \RuntimeException('Expected an available staged Runtime 2 process catalog entry');
		}
		$output = "$catalog/process";
	}

	Llvm2_Target::process_peak_rss();
	$current = Llvm2_Target::process_current_rss();
	Llvm2_Target::process_shell();
	$target = Llvm2_Target::facts()['triple'];
	$clang = Native_Build::executable('clang');
	if (!isset($current['sample'])) {
		$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-fsyntax-only', __DIR__ . '/process/peak_abi.c'], __DIR__);
		if ($probe->exit_code !== 0) {
			throw new \RuntimeException("Incompatible Runtime 2 peak RSS ABI\n" . $probe->stderr);
		}

		$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-S', '-emit-llvm', '-o', '-', __DIR__ . '/process/current_abi.c'], __DIR__);
		if ($probe->exit_code !== 0 || !preg_match('/^declare i32 @__isoc99_fscanf\(ptr(?: [^,]*)?, ptr(?: [^,]*)?, \.\.\.\)/m', $probe->stdout)) {
			throw new \RuntimeException("Incompatible Runtime 2 current RSS scanner ABI\n" . $probe->stderr);
		}
	}

	$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/process/shell_abi.c'], __DIR__);
	if ($probe->exit_code !== 0) {
		throw new \RuntimeException("Incompatible Runtime 2 shell pipe ABI\n" . $probe->stderr);
	}

	$child = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-O1', '-fvisibility=hidden', '-S', '-emit-llvm', '-o', '-', __DIR__ . '/process/child.c'], __DIR__);
	if ($child->exit_code !== 0 || $child->stdout === '') {
		throw new \RuntimeException("Incompatible Runtime 2 managed child ABI\n" . $child->stderr);
	}

	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/process-rss-build';
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output, $child) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/process/module.json', $work);
		$session->authorize_originless_errors($session->entry->sources['managed_child.phs']);
		$pipe = ['unit'=>'shell.phs', 'field'=>'token'];
		$session->type_availability->bind_runtime_process_engine(handles: [
			'process_pipe_open'=>['acquire', ['process\\ShellOutputPipe'=>$pipe + ['method'=>'open']]],
			'process_pipe_read'=>['borrow', ['process\\ShellOutputPipe'=>$pipe + ['method'=>'read']]],
			'process_pipe_failed'=>['borrow', ['process\\ShellOutputPipe'=>$pipe + ['method'=>'failed']]],
			'process_pipe_close'=>['close', ['process\\ShellOutputPipe'=>$pipe + ['method'=>'close']]],
		]);
		return $libraries->publish($session, $work, $output, process_ir: $child->stdout);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load($output, 'runtime-process', $generation, Llvm2_Target::abi());
	Authored_Roles::runtime_process_usage($package);
	if ($activate) {
		$runtime['modules']['process'] = 'process';
		Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	}
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
