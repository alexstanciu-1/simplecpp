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
	$clang = Native_Build::executable('clang');
	$selection = Sdk_Target::descriptor()['services']['filesystem']['exports'] ?? null;
	$source = __DIR__ . '/filesystem';
	if ($selection !== null) {
		$sources = ['lexical.phs', 'platform.phs', 'read.phs', 'write.phs', 'predicates.phs', 'metadata.phs', 'mutation.phs',
			'stamp.phs', 'scan.phs', 'scan_names.phs', 'realpath.phs', 'stage.phs'];
		$source = __DIR__ . '/filesystem-selected';
		if (!is_dir($source) && !mkdir($source)) throw new \RuntimeException('Cannot stage filesystem sources');
		Library_Build::write("$source/module.json", json_encode([
			'name'=>'runtime-filesystem', 'kind'=>'library', 'sources'=>$sources,
		], JSON_THROW_ON_ERROR));
		foreach ($sources as $file) {
			if (!copy(__DIR__ . "/filesystem/$file", "$source/$file")) throw new \RuntimeException("Cannot stage $file");
		}
	} elseif ((Sdk_Target::descriptor()['services']['filesystem']['probe'] ?? null) === 'filesystem_abi.c') {
		Llvm2_Target::filesystem_directory();
		Llvm2_Target::filesystem_touch();
		Llvm2_Target::filesystem_lock();
		Llvm2_Target::filesystem_stage_flags();
		$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), '-std=c17', '-Wall', '-Wextra',
			'-Werror', '-fsyntax-only', "$source/filesystem_abi.c"], __DIR__);
		if ($probe->exit_code !== 0) throw new \RuntimeException("Incompatible filesystem ABI\n" . $probe->stderr);
	} else {
		Llvm2_Target::filesystem_directory();
		$target = Llvm2_Target::facts()['triple'];
		$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-fsyntax-only', __DIR__ . '/filesystem/scan_abi.c'], __DIR__);
		if ($probe->exit_code !== 0) {
			throw new \RuntimeException("Incompatible Runtime 2 directory iteration ABI\n" . $probe->stderr);
		}
		$snapshot = Llvm2_Target::filesystem_snapshot();
		Llvm2_Target::filesystem_touch();
		Llvm2_Target::filesystem_copy();
		$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-DSCPP_STAT_BYTES=' . $snapshot['stat_bytes'], '-DSCPP_MODE_OFFSET=' . $snapshot['mode_offset'],
			'-DSCPP_OPEN_NOFOLLOW=' . $snapshot['open_no_follow'],
			'-fsyntax-only', __DIR__ . '/filesystem/snapshot_abi.c', __DIR__ . '/filesystem/pin_abi.c', __DIR__ . '/filesystem/lock_abi.c'], __DIR__);
		if ($probe->exit_code !== 0) {
			throw new \RuntimeException("Incompatible Runtime 2 filesystem snapshot ABI\n" . $probe->stderr);
		}

		Llvm2_Target::filesystem_stage_flags();
		$probe = Native_Build::execute([$clang, ...Sdk_Target::driver_flags(true), "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
			'-fsyntax-only', __DIR__ . '/filesystem/stage_abi.c'], __DIR__);
		if ($probe->exit_code !== 0) {
			throw new \RuntimeException("Incompatible Runtime 2 filesystem reservation ABI\n" . $probe->stderr);
		}
	}

	$config = native_toolchain_configuration::scalar_target(['cxx'=>$clang, 'flags'=>['-O1']], default_collections: true);
	$facts = Sdk_Target::path();
	$work = __DIR__ . '/filesystem-build';
	$output = "$catalog/filesystem";
	$config->bind_sdk($facts, $output);
	$report = $config->with_storage(static function () use ($config, $facts, $work, $output, $source) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$session->type_availability->bind_runtime_filesystem_access();
		return $libraries->publish($session, $work, $output);
	});
	$generation = basename(dirname($report['interface']));
	$package = library_package::load("$catalog/filesystem", 'runtime-filesystem', $generation, Llvm2_Target::abi());
	if (count(Authored_Roles::runtime_filesystem($package)) !== ($selection === null ? 38 : count($selection))) {
		throw new \RuntimeException('Expected the Runtime 2 staged filesystem exports');
	}
	$runtime['modules']['filesystem'] = 'filesystem';
	Library_Build::write($manifest, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $generation, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
