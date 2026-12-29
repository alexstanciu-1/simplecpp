<?php

declare(strict_types=1);
namespace scpp\compiler;

[, $stage, $project] = $argv;
require_once "$stage/compiler/boot.php";
require_once "$stage/compiler/05_backend/lowering/scalars.php";
require_once "$stage/compiler/05_backend/emit_llvm_2/target.php";

$session = (new Module_Loader(null, null, null, [], false))->load("$project/module.json");
$session->select_scalar_target();
$prepared = (new Program_Frontend())->prepare($session, new entry_target(31));
$units = (new Lowering_Publication($prepared))->finish();
$cases = [
	'walk_mixed' => ['mixed', 'next.mixed(local.0, local.1) body 2 exhausted 4'],
	'dynamic_text_keys' => ['dynamic', 'next.dynamic.keyed(local.0, local.1) body 2 exhausted 4'],
];
foreach ($cases as $name => [$kind, $advance]) {
	$producer = $units[$session->entry->sources['producer.phs']->key]->symbols['func:' . $name];
	$dump = $producer->dump();
	if (!str_contains($dump, "store local.1 = capture.$kind.limit\n") || !str_contains($dump, "$advance\n")) {
		throw new \RuntimeException("Missing boxed traversal bounds or continuation destinations for $name");
	}
}

$source = <<<'PHS'
function keep<T>(T $input):T { return $input; }
function copy_through<T>(T $input):T {
    $backing T = $input;
    return keep<T>($backing);
}
echo copy_through<string>("payload");
PHS;
$files = ['main.phs' => new source_file('main.phs', $source, flavor::php)];
$prepared = (new Program_Frontend())->prepare_sources('main.phs', $files, new entry_target(31));
$unit = (new Lowering_Publication($prepared))->finish()['main.phs'];
$body = $unit->operations['copy_through'];
$guards = array_filter($body->instructions, static fn($step) =>
	$step instanceof lowered_cleanup_local && $step->destructor instanceof lowered_descriptor_drop);
if (lowered_cleanup_edge::names($guards) !== '[s0:descriptor.d0, s1:descriptor.d0]') {
	throw new \RuntimeException('Expected descriptor names on the generic cleanup guards');
}

$dump = $body->dump();
if (!str_contains($dump, "  element.copy<d0> s0, p0\n")
	|| !str_contains($dump, "  element.copy<d0> s1, s0 ; unwind to caller [s0:descriptor.d0]\n")) {
	throw new \RuntimeException('Expected element copies and the live descriptor guard on the second copy');
}
