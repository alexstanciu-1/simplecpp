<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
foreach (['05_backend/lowering/scalars', '05_backend/emit_cpp/unit', '05_backend/emit_llvm/unit'] as $path)
	require_once __DIR__ . "/../../$path.php";

// Pass a disposable module directory. The native text helper test executes the same fixture.
$root = $argv[1];
mkdir($root);
file_put_contents("$root/module.json", '{"name":"app","general_api":true,"sources":["main.phs"]}');
file_put_contents("$root/main.phs", file_get_contents(__DIR__ . '/runtime_reader_capture.phs') . "\nreturn 0;");
$session = (new Module_Loader())->load("$root/module.json");
$program = (new Program_Frontend())->prepare($session, new entry_target(31));
$units = (new Lowering_Publication($program, []))->finish();
foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
	$text = '';
	foreach ($units as $unit) {
		$emitter = new $backend(true);
		$emitter->unit($unit);
		$text .= $emitter->finish();
	}
	foreach (['fixed', 'plain', 'arithmetic', 'effect'] as $name) {
		if (!preg_match('/fn_capture_' . $name . '\([^;\n]*\{\n(.*?)\n\}/s', $text, $match)) {
			throw new \RuntimeException("Missing $backend $name");
		}
		$copy = $backend === Scalar_Cpp::class ? '/scpp::string s\d+ = p0;/' : '/call void @scpp_string_copy\(ptr %s\d+, ptr %p0\)/';
		$expected = $name === 'effect' ? 1 : 0;
		if (preg_match_all($copy, $match[1]) !== $expected) throw new \RuntimeException("Unexpected $backend capture for $name");
	}
}
