<?php

declare(strict_types=1);
namespace scpp\compiler;

// Run with a fresh workspace and optionally the installed Runtime 2 SDK.
$work = $argv[1];
$sdk = $argv[2] ?? null;
require ($sdk ?? dirname(__DIR__, 2)) . '/compiler/boot.php';
$config = $facts = null;
$target = new entry_target(31);
if ($sdk) {
	require "$sdk/compiler/host/llvm_build.php";
	require "$sdk/compiler/host/library.php";
	$facts = "$sdk/compiler/metadata/linux-x86_64.json";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O0'],
		'runtime_sources'=>$runtime_sources ?? []], default_collections: !isset($runtime_sources));
	$config->bind_sdk($facts, "$work/native");
	$target = Native_Target::load($facts);
}
$app = "$work/app";
mkdir($app);
$module = ['name'=>'app', 'entry'=>'main.phs', 'general_api'=>true, 'sources'=>['types.phs', 'main.phs']];
if (isset($runtime_modules)) $module['dependencies']['runtime']['modules'] = $runtime_modules;
if (isset($installed_dependencies)) $module['dependencies'] = $installed_dependencies;
file_put_contents("$app/module.json", json_encode($module, JSON_THROW_ON_ERROR));
$compile = static function (Incremental_Project $project, string $out) use ($app, $sdk, $config, $facts): array {
	if (!$sdk) return $project->run();
	$loader = new Library_Build($config, $facts, "$out/dependencies", true, true);
	return $config->with_storage(static fn() => $project->run(candidate: $loader->session($app, $out)));
};
$products = static function (string $out) use ($sdk): array {
	$manifest = $sdk ? 'llvm-manifest.json' : 'manifest.json';
	$data = json_decode(file_get_contents("$out/$manifest"), true, flags: JSON_THROW_ON_ERROR);
	return array_map(static fn(string $file): string => hash_file('sha256', "$out/$file"), $data['sources']);
};
$out = "$work/resident";
$resident = new Incremental_Project($app, $out, $target);
$last = $caller = null;
$stamp = time();
foreach ($changes as $i => [$model, $body, $expected]) {
	if (isset($before_edit)) $before_edit($i);
	foreach (['types'=>$model, 'main'=>$body] as $name => $text) {
		$file = "$app/$name.phs";
		if (is_file($file) && file_get_contents($file) === $text) continue;
		file_put_contents($file, $text);
		touch($file, ++$stamp);
		clearstatcache(true, $file);
	}
	$fresh = "$work/fresh-$i";
	$errors = [];
	foreach ([[$resident, $out], [new Incremental_Project($app, $fresh, $target), $fresh]] as [$project, $directory]) {
		try {
			$result = $compile($project, $directory);
			if ($project === $resident) $retained = $result;
		} catch (diagnostic|diagnostic_group $error) {
			if (!$expected || !str_contains($error->getMessage(), $expected)) throw $error;
			$errors[] = $error->getMessage();
		}
	}
	if ($expected) {
		if (count($errors) !== 2 || $errors[0] !== $errors[1] || $last !== $products($out)) {
			throw new \RuntimeException("Different errors or failed publication at edit $i");
		}
		continue;
	}
	$last = $products($out);
	if ($last !== $products($fresh)) throw new \RuntimeException("Stale output at edit $i");
	$ast = $resident->session()->entry->entry->ast;
	$caller ??= $ast;
	if ($i <= $unchanged_through && $caller !== $ast) throw new \RuntimeException('Unchanged caller reparsed');
	if (isset($inspect_edit)) {
		$inspect_edit($resident, $i, $retained['preparation']['prepared'], $retained['emitted_sources']);
	}
	$noop = $compile($resident, $out);
	if ($noop['preparation']['prepared'] || $noop['emitted_sources']) throw new \RuntimeException("Repeated work at edit $i");
}
