<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend};

require_once __DIR__.'/cases.php';
require_once __DIR__.'/methods.php';
require_once __DIR__.'/../specialize.php';
$specialize = in_array('--specialize', $argv, true);

[, $root] = $argv;
$compiler = $argv[2] ?? dirname(__DIR__,3);
require_once "$compiler/boot.php";
require_once "$compiler/05_backend/lowering/scalars.php";

// In the main matrix every application has an independent declaration. Here all substitutions
// of one declaration share a source module and one caller. Keep the same runtime assertions.
$groups = [];
foreach ([position_cases(),policy_cases(),bridge_cases(),bridge_cases(true),table_integer_cases()] as $cases) {
	foreach ($cases as $id=>$row) {
		if (isset($row[3])) continue; // Each checked failure needs its own process in the main matrix.
		[$fn,$init,$test]=$row;
		$family=explode('/',$id)[0];
		$group=&$groups[$family];
		$group ??= [$fn,[]];
		if ($group[0] !== $fn || isset($group[1][$id])) throw new RuntimeException("Inconsistent declaration or duplicate case $id");
		$group[1][$id]=[$init,$test];
		unset($group);
	}
}

$total=0;
foreach ($groups as $family=>[$fn,$cases]) {
	$dir="$root/$family";
	mkdir($dir,0777,true);
	file_put_contents("$dir/module.json",'{"entry":"main.phs","sources":["main.phs","types.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
	$source = PREAMBLE."\n".$fn;
	file_put_contents("$dir/types.phs", $specialize ? specialize_fixture($source) : $source);
	$main=$checks='';
	$i=0;
	foreach ($cases as $id=>[$init,$test]) {
		$main.='function verify'.$i.'():bool {'.$init.'return '.$test.';}'."\n";
		$checks.='if(!verify'.$i.'()){echo "'.$id.'";return 1;}'."\n";
		++$i;
	}
	$total+=$i;
	file_put_contents("$dir/main.phs",$main.$checks."return 0;\n");
	$program=(new Program_Frontend())->prepare((new Module_Loader())->load("$dir/module.json"),new entry_target(31));
	$owners=$concrete=0;
	foreach ((new Lowering_Publication($program))->finish() as $unit) $owners+=count($unit->algorithms);
	foreach ($program->files as $file) {
		foreach ($file->generic_methods() as $method) if (!$method->shared_body) ++$concrete;
		foreach ($file->functions() as $generic) if ($generic->is_generic_template()) {
			foreach ($file->generic_implementations($generic) as $implementation) if (!$implementation->shared_body) ++$concrete;
		}
	}
	echo "$family $i $owners $concrete\n";
	if ($argc===2 && ($owners!==substr_count($fn,'function ') || $concrete))
		throw new RuntimeException("Unexpected implementations for $family");
}
if ($total!==536 || count($groups)!==57) throw new RuntimeException("Unexpected application count $total");
