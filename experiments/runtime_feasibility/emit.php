<?php
declare(strict_types=1);
namespace scpp\compiler;

require 'compiler/boot.php';
foreach (['host/sdk','host/library','05_backend/lowering/scalars','05_backend/emit_cpp/unit','05_backend/emit_llvm/unit'] as $file) {
    require_once "compiler/$file.php";
}
[, $root, $out, $target] = $argv;
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>[],
    'sdk'=>['root'=>realpath($root),'sha256'=>trim(file_get_contents("$root/current"))]]);
$builder = new Library_Build($config,"$config->sdk/native-layout/facts.json",$out,$target === 'll');
file_put_contents("$out/module.json",'{"name":"app","general_api":true,"sources":["main.phs"]}');
file_put_contents("$out/main.phs",file_get_contents(__DIR__.'/algorithms.phs').' return 0;');
Generic_Policy::select_compact(true);
$session = $builder->session($out,"$out/tmp");
$program = (new Program_Frontend())->prepare($session,new entry_target(63));
$i = 0;
foreach ((new Lowering_Publication($program,[]))->finish() as $unit) {
    $emitter = $target === 'll' ? new Scalar_Llvm(true) : new Scalar_Cpp(true);
    $emitter->unit($unit);
    file_put_contents("$out/unit".($i++).".$target",$target === 'll' ? $emitter->finish($session->optimization) : $emitter->finish());
}
