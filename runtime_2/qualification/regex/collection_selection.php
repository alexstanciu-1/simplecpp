<?php

declare(strict_types=1);
namespace scpp\compiler;

require $argv[1] . '/compiler/boot.php';
require_once $argv[1] . '/compiler/05_backend/emit_llvm_2/target.php';

$root = $argv[1] . '/runtime_2/regex';
$manifest = json_decode(file_get_contents("$root/module.json"), true, flags: JSON_THROW_ON_ERROR);
$package = library_package::load($root, 'runtime-regex', $manifest['publication'], Llvm2_Target::abi());
$row = $package->exports['func:regex\\repeated_named'];
if (!$row->needs_collections() || $row->supports_collections(['vector'=>'List']) || $row->supports_collections(['hash'=>'Dict'])
	|| !$row->supports_collections(['vector'=>'List', 'hash'=>'Dict'])) {
	throw new \RuntimeException('Expected the named rows to bind both standard collection families');
}

$matrix = $package->exports['func:regex\\preg_all_numbered'];
if (!$matrix->needs_collections() || $matrix->supports_collections(['hash'=>'Dict'])
	|| !$matrix->supports_collections(['vector'=>'List'])) {
	throw new \RuntimeException('Expected PHP numbered matches to bind the standard vector family');
}

$named = $package->exports['func:regex\\preg_named'];
if (!$named->needs_collections() || $named->supports_collections(['vector'=>'List'])
	|| !$named->supports_collections(['hash'=>'Dict'])) {
	throw new \RuntimeException('Expected PHP named matches to bind the standard hash family');
}

foreach (['preg_all_named_rows', 'preg_all_named_columns'] as $name) {
	$function = $package->exports['func:regex\\' . $name];
	if (!$function->needs_collections() || $function->supports_collections(['hash'=>'Dict'])
		|| $function->supports_collections(['vector'=>'List']) || !$function->supports_collections(['vector'=>'List', 'hash'=>'Dict'])) {
		throw new \RuntimeException('Expected PHP named match-all to bind both standard collection families');
	}
}

$offsets = $package->exports['func:regex\\split_offsets'];
if (!$offsets->needs_collections() || $offsets->supports_collections(['hash'=>'Dict'])
	|| !$offsets->supports_collections(['vector'=>'List'])) {
	throw new \RuntimeException('Expected PHP split offsets to bind the standard vector family');
}

foreach ([
	'callback_nullable_offset_scalar'=>['vector'=>'List'],
	'callback_nullable_offset_named_scalar'=>['hash'=>'Dict'],
] as $name => $collections) {
	$function = $package->exports['func:regex\\' . $name];
	if (!$function->needs_collections() || !$function->supports_collections($collections)
		|| $function->supports_collections(array_diff_key(['vector'=>'List', 'hash'=>'Dict'], $collections))) {
		throw new \RuntimeException("Expected $name to bind only its corresponding capture row family");
	}
}

foreach ([['runtime-foreign', Library_Regex_Offset::NULLABLE_NAME], ['runtime-regex', 'nullable_offset_lookalike']] as [$owner, $name]) {
	try {
		Library_Inline_Record::read($owner, $name, Library_Regex_Offset::NULLABLE_HEADER);
	} catch (\RuntimeException $error) {
		if ($error->getMessage() === "Invalid Runtime 2 inline record interface: $name") continue;
		throw $error;
	}
	throw new \RuntimeException("Nullable field escaped the exact regex record scope: $owner/$name");
}

$numbered_table = $package->exports['func:regex\\callback_table_scalar'];
if (!$numbered_table->needs_collections() || $numbered_table->supports_collections(['hash'=>'Dict'])
	|| $numbered_table->supports_collections(['vector'=>'List']) || !$numbered_table->supports_collections(['hash'=>'Dict', 'vector'=>'List'])) {
	throw new \RuntimeException('Expected a string-keyed callback table and its numbered capture vector to bind both collection families');
}
$named_table = $package->exports['func:regex\\callback_table_nullable_offset_named_scalar'];
if (!$named_table->needs_collections() || $named_table->supports_collections(['vector'=>'List'])
	|| !$named_table->supports_collections(['hash'=>'Dict'])) {
	throw new \RuntimeException('Expected the named callback table and its capture row to bind the hash family');
}
