<?php
declare(strict_types=1);
namespace scpp\compiler;

// One profile and consumer per process. No native compiler, linker or application invocation.
require 'compiler/boot.php';
foreach (['06_native/target','host/sdk','host/library','05_backend/lowering/scalars','05_backend/emit_cpp/unit','05_backend/emit_llvm/unit'] as $file) {
	require_once "compiler/$file.php";
}
[, $app, $out, $backend, $root, $reference] = $argv;
$installed = $root !== '-';
$llvm = $backend === 'llvm';
Generic_Policy::select_compact($installed);
if ($installed) {
	$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
		'sdk'=>['root'=>$root,'sha256'=>trim(file_get_contents("$root/current"))]]);
	$builder = new Library_Build($config, "$config->sdk/native-layout/facts.json", $out, $llvm);
}
$facts = $installed ? $config->sdk : $reference . '/' . trim(file_get_contents("$reference/current"));
$target = Native_Target::load("$facts/native-layout/facts.json");
$stage = 'load';
try {
	$session = $installed ? $builder->session($app, $out) : (new Module_Loader())->load($app);
	$stage = 'prepare';
	$program = (new Program_Frontend())->prepare($session, $target);
	$stage = 'lower';
	$units = (new Lowering_Publication($program, []))->finish();
	$stage = 'emit';
	$calls = [];
	foreach ($units as $unit) {
		$emitter = $llvm ? new Scalar_Llvm(true) : new Scalar_Cpp(true);
		$emitter->unit($unit);
		$emitter->finish();
		if ($llvm) $calls += $emitter->runtime_calls;
	}
	$stage = 'adapters';
	if ($calls) Scalar_Llvm::runtime_adapters($calls);
	echo json_encode(['stage'=>'ok','units'=>count($units)], JSON_THROW_ON_ERROR);
} catch (\Throwable $error) {
	echo json_encode(['stage'=>$stage,'error'=>$error::class,'message'=>str_replace($app . '/', '', $error->getMessage()),
		'origin'=>basename($error->getFile()) . ':' . $error->getLine()], JSON_THROW_ON_ERROR);
}
