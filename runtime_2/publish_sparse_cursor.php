<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/library.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

try {
	if ($argc !== 1) throw new \RuntimeException('Expected the staged sparse cursor publisher without arguments');
	$alias = Llvm2_Sparse_Provider::ALIAS;
	$catalog = __DIR__ . '/runtime_2/module.json';
	$runtime = json_decode((string)@file_get_contents($catalog), true, flags: JSON_THROW_ON_ERROR);
	$source = @file_get_contents(__DIR__ . '/sparse-cursor-source.phs');
	if (!$source || ($runtime['name'] ?? null) !== 'runtime' || !is_array($runtime['modules'] ?? null)
		|| ($runtime['modules'][$alias] ?? $alias) !== $alias) {
		throw new \RuntimeException('Expected the staged Runtime 2 sparse cursor source and catalog');
	}
	$interface = json_encode(Llvm2_Sparse_Provider::interface(hash('sha256', $source)), JSON_THROW_ON_ERROR) . "\n";
	$pin = hash('sha256', $interface);
	$provider = dirname($catalog) . '/' . $alias;
	$generation = "$provider/$pin";
	if ((!is_dir($generation) && !@mkdir($generation, 0777, true) && !is_dir($generation))
		|| realpath($generation) !== $generation) {
		throw new \RuntimeException('Cannot stage the Runtime 2 sparse cursor provider');
	}
	Library_Build::write("$generation/table.phs", $source);
	Library_Build::write("$generation/interface.json", $interface);
	Library_Build::write("$provider/module.json",
		json_encode(['name'=>Llvm2_Sparse_Provider::MODULE, 'publication'=>$pin], JSON_THROW_ON_ERROR) . "\n");
	Llvm2_Sparse_Provider::verify($provider);
	$runtime['modules'][$alias] = $alias;
	Library_Build::write($catalog, json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
	echo $pin, "\n";
} catch (\RuntimeException|\JsonException $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	exit(1);
}
