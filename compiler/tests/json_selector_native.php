<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../05_backend/lowering/selectors.php';
require_once __DIR__ . '/../05_backend/native/selector_header.php';

[, $model, $facts, $output] = $argv;
$frontend = new Source_Frontend();
$file = $frontend->collect(File_Loader::load($model, flavor::php), availability: new type_availability(['runtime-json']));
$files = ['model.phs' => $file];
$symbols = Symbol_Publication::completed($files);
$program = Program_Preparation::prepare('model.phs', $files, Native_Target::load($facts), $symbols);
$root = array_find($file->declaration_nodes, static fn($node) => $node instanceof ast_record_declaration && $node->short_name === 'Customer');
$schemas = [];
Preparation::check_decode_schema($root->definition, $root, $symbols, $program->dependencies, $file->main()->body(), $schemas, json: true);
$units = (new Lowering_Publication($program))->finish();
$selectors = [];
foreach (array_slice($argv, 4) as $path) {
	$selector = new Lowered_Selector($path, $program, $units);
	$selectors[] = $selector;
	file_put_contents("$output/{$selector->catalog}.hpp", Selector_Handle_Header::emit($selector));
}
file_put_contents("$output/model.cpp", Lowered_Cpp_Program::native_structural_decoder($program->entry, $schemas, $selectors, json: true));
