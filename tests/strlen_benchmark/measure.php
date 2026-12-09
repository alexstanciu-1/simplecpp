<?php

declare(strict_types=1);
require_once __DIR__ . '/../../compiler/boot.php';
require_once __DIR__ . '/../../compiler/05_backend/emit_cpp/program.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Lowering_Publication, Scalar_Cpp};

$source = new source_file('measure.cpp', 'int measure(string &s) { return strlen(s); } return 0;', flavor::cpp);
$entry = (new Source_Frontend())->prepare($source, new entry_target(31));
$emitter = new Scalar_Cpp(cross_unit: true);
$emitter->unit((new Lowering_Publication($entry))->finish()['']);
echo $emitter->finish(with_main: false);
echo "inline scpp::int64 measure_source(scpp::string& value) { return scpp_scalar::fn_measure(value); }\n";
