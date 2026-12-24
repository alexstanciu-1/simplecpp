<?php
declare(strict_types=1);
namespace scpp\compiler;

// Exercise the same SDK session with and without host-only byte permission.
require 'compiler/boot.php';
foreach (['06_native/target','host/sdk','host/library','05_backend/lowering/scalars','05_backend/emit_cpp/unit','05_backend/emit_llvm/unit'] as $file) {
	require_once "compiler/$file.php";
}
[, $root, $app, $out, $mode] = $argv;
$llvm = $mode === 'llvm';
Generic_Policy::select_compact(true);
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
	'sdk'=>['root'=>$root,'sha256'=>trim(file_get_contents("$root/current"))]]);
$builder = new Library_Build($config, "$config->sdk/native-layout/facts.json", $out, $llvm);
$target = Native_Target::load("$config->sdk/native-layout/facts.json");
$prepare = function (bool $trusted) use ($app, $out, $builder, $target): prepared_program {
	$session = $builder->session($app, "$out/cache");
	if ($trusted) $session->authorize_byte_operations($session->entry->entry);
	return (new Program_Frontend())->prepare($session, $target);
};
foreach (json_decode(file_get_contents("$out/rejections.json"), true, flags: JSON_THROW_ON_ERROR) as [$trusted, $source]) {
	file_put_contents("$app/main.phs", $source);
	try {
		$prepare($trusted);
		throw new \RuntimeException("Unexpected admission of $source");
	} catch (diagnostic|diagnostic_group $e) {
		if (!$trusted && !str_contains($e->getMessage(), 'Unknown function')) throw $e;
	}
}
copy("$out/positive.phs", "$app/main.phs");
$program = $prepare(true);
$units = (new Lowering_Publication($program, []))->finish();
foreach (array_values($units) as $i => $unit) {
	$emitter = $llvm ? new Scalar_Llvm(true) : new Scalar_Cpp(true);
	$emitter->unit($unit);
	$text = $emitter->finish();
	if ($llvm && $emitter->runtime_calls) throw new \RuntimeException('Unexpected generated C++ adapter');
	file_put_contents("$out/unit$i." . ($llvm ? 'll' : 'cpp'), $text);
}
