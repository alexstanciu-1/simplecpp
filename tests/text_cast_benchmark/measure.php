<?php

declare(strict_types=1);
require_once __DIR__ . '/../../compiler/boot.php';
require_once __DIR__ . '/../../compiler/05_backend/emit_cpp/program.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Lowering_Publication, Scalar_Cpp};

$text = '';
$family = $argv[1];
foreach (['bool', 'byte', 'int', 'float'] as $type) {
	$body = match ($family) {
		'scpp' => 'return (string)v;',
		'mixed', 'dynamic' => "$family box = v; return (string)box;",
	};
	$text .= "string render_$type($type &v) { $body } ";
}
$source = new source_file('measure.cpp', $text . 'return 0;', flavor::cpp);
$entry = (new Source_Frontend())->prepare($source, new entry_target(31));
$emitter = new Scalar_Cpp(cross_unit: true);
$emitter->unit((new Lowering_Publication($entry))->finish()['']);
echo $emitter->finish(with_main: false);
foreach (['bool' => 'bool', 'byte' => 'std::uint8_t'] as $name => $native) {
	echo "inline scpp::string render_$name($native value) { auto word = static_cast<std::int64_t>(value); return scpp_scalar::fn_render_$name(word); }\n";
}
echo "using scpp_scalar::fn_render_float;\n";
echo "inline scpp::string render_float(double value) { return fn_render_float(value); }\n";
echo "inline scpp::string render_int(std::int64_t value) { return scpp_scalar::fn_render_int(value); }\n";
