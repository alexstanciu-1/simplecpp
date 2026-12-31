<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/compiler/host/path.php';

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

/** Prepare and compile the authored provider through the ordinary tagged archive builder. */
function publish_sparse_archive(string $root, string $provider, string $seed): string
{
	require_once "$root/host/native_build.php";
	$work = __DIR__ . '/sparse-archive-build';
	$source = "$work/source";
	if (!is_dir($source) && !mkdir($source, 0777, true)) throw new \RuntimeException('Cannot stage the Runtime 2 sparse archive sources');
	$name = Llvm2_Sparse_Provider::MODULE;
	Library_Build::write("$source/module.json", json_encode(['name'=>$name, 'kind'=>'library', 'sources'=>['table.phs']], JSON_THROW_ON_ERROR));
	$export = str_replace('data struct SparseProbe', 'export data struct SparseProbe', $seed, $count);
	if ($count !== 1) throw new \RuntimeException('Expected one Runtime 2 sparse archive record');
	Library_Build::write("$source/table.phs", $export . "\nfunction sparse_archive_layout():void { \$value SparseProbe<int,int>; }\n");
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']]);
	$facts = Sdk_Target::path();
	$package = "$work/package";
	$config->bind_sdk($facts, $package);
	$report = $config->with_storage(static function () use ($config, $facts, $source, $work, $package) {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session($source, $work);
		$unit = $session->entry->sources['table.phs'];
		$session->authorize_buffer_operations($unit);
		$session->authorize_sparse_cursor($unit);
		return $libraries->publish($session, $work, $package);
	});
	$pin = basename(dirname($report['interface']));
	$archive = Llvm2_Sparse_Provider::archive_input($pin, $package);
	$generation = "$provider/$pin";
	if ((!is_dir($generation) && !mkdir($generation, 0777, true)) || !Host_Path::is_canonical($generation)) {
		throw new \RuntimeException('Cannot stage the Runtime 2 sparse cursor archive');
	}
	Library_Build::write("$generation/" . basename($archive), file_get_contents($archive));
	Library_Build::write("$generation/interface.json", file_get_contents($report['interface']));
	Llvm2_Sparse_Provider::archive_input($pin, $provider);
	Library_Build::write("$provider/module.json", file_get_contents("$package/module.json"));
	return $pin;
}

/** Publish the existing source provider independently of its archive form. */
function publish_sparse_source(string $provider, string $source): string
{
	$interface = json_encode(Llvm2_Sparse_Provider::interface(hash('sha256', $source)), JSON_THROW_ON_ERROR) . "\n";
	$pin = hash('sha256', $interface);
	$generation = "$provider/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation))
		|| !Host_Path::is_canonical($generation)) {
		throw new \RuntimeException('Cannot stage the Runtime 2 sparse cursor provider');
	}
	Library_Build::write("$generation/table.phs", $source);
	Library_Build::write("$generation/interface.json", $interface);
	Library_Build::write("$provider/module.json",
		json_encode(['name'=>Llvm2_Sparse_Provider::MODULE, 'publication'=>$pin], JSON_THROW_ON_ERROR) . "\n");
	Llvm2_Sparse_Provider::verify($provider);
	return $pin;
}

try {
	$archive = $argc === 2 && $argv[1] === '--archive';
	if ($argc !== 1 && !$archive) throw new \RuntimeException('Expected the staged sparse cursor publisher with optional --archive');
	$alias = Llvm2_Sparse_Provider::ALIAS;
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	$source = @file_get_contents(__DIR__ . '/sparse-cursor-source.phs');
	if (!$source || ($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules'][$alias] ?? $alias) !== $alias) {
		throw new \RuntimeException('Expected the staged Runtime 2 sparse cursor source and catalog');
	}
	$provider = dirname($catalog) . '/' . $alias;
	$pin = $archive ? publish_sparse_archive($root, $provider, $source) : publish_sparse_source($provider, $source);
	$runtime['modules'][$alias] = $alias;
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
