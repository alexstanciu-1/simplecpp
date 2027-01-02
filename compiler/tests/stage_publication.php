<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = $argv[1] ?? dirname(__DIR__);
require_once "$root/boot.php";
require_once "$root/05_backend/lowering/scalars.php";
require_once "$root/05_backend/emit_llvm_2/renderer.php";

/** Require the specific publication boundary to reject the supplied plan. */
function reject_publication(\Closure $check, string $reason): void
{
	try {
		$check();
	} catch (\LogicException $failure) {
		if ($failure->getMessage() === $reason) return;
		throw $failure;
	}
	throw new \RuntimeException("Expected $reason");
}

$unit = new structured_unit();
// A later consumer can supply the inline owner's record layout after an opaque reference.
$owner = 'compact_in2x24_r_Row';
$rows = ['r_Row'=>new lowered_layout('r_Row', ['n'=>'i64'])];
$unit->elements->bind($owner, []);
$unit->elements->bind($owner, $rows);
$unit->elements->bind($owner, []);
if (!$unit->elements->slots[$owner]->private_discard || $unit->elements->slots['r_Row']->record !== $rows['r_Row']) {
	throw new \RuntimeException('Incomplete inline owner publication');
}
$signature = new scalar_signature('probe', [], null, false);
$body = new scalar_function($signature);
reject_publication(fn() => $unit->collect_shared($body), 'Unfinished physical body');
$body->return_kind = scalar_return::integer;
$body->return_value = 7;
reject_publication(fn() => $unit->validate_plan($body, clone $signature), 'Mismatched physical signature');
$unit->validate_plan($body, $signature);

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = 'function next_value<T>(T $n):T where T:Integer {return $n;} return next_value<int>(7);';
$file = new source_file('main.phs', $source, flavor::php);
$prepared = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
$prepared->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
$publication = new Lowering_Publication($prepared);
$unit = $publication->finish()['main.phs'];
$plan = $unit->operations['next_value'];
if (!$plan instanceof Physical_Plan || !$plan->signature->shared) throw new \RuntimeException('Expected shared plan');
$before = $unit->requirements->all();
$renderer = new Llvm2_Renderer();
$text = $renderer->render($unit, 'main.phs');
if ($renderer->requirements === $unit->requirements || $unit->requirements->all() !== $before
	|| array_diff_key($before, $renderer->requirements->all()) || !str_contains($text, 'fn_g.next_value')) {
	throw new \RuntimeException('Module did not preserve the lowered service manifest');
}
reject_publication(fn() => $renderer->render($unit, 'main.phs'), 'Expected a fresh LLVM unit renderer');
$prepared->files['main.phs']->begin_preparation();
reject_publication(fn() => $publication->finish(), 'Source preparation is not complete');

// A backing choice constrains the semantic value range while physical tags can compact independently.
foreach ([['', 0, 255, 'uint8'], ['', 0, 256, 'uint16'], ['', -129, 127, 'int16'],
	[':int', 0, 1, 'uint8'], [':string', '"x"', '"y"', 'uint8']] as [$suffix, $a, $b, $expected]) {
	$source = "enum Kind$suffix { case A=$a; case B=$b; } return 0;";
	$entry = (new Source_Frontend())->prepare(new source_file('range.phs', $source, flavor::php), new entry_target(31));
	$type = $entry->file->declarations['class:Kind']->definition;
	if ($type->storage()->name !== $expected) throw new \RuntimeException("Expected $expected tag for $source");
}
$fn = new scalar_function(new scalar_signature('guarded', [], null, true));
$fn->return_kind = scalar_return::absent;
foreach (['enter', 'a', 'enter', 'b', 'leave', 'c', 'leave', 'enter', 'd', 'leave'] as $name) {
	if ($name === 'enter') $fn->instructions[] = new lowered_region();
	elseif ($name === 'leave') $fn->instructions[] = lowered_scope::leave;
	else {
		$place = $fn->place('element');
		$fn->forwarded_storage[$place->name] = 'd0';
		$fn->instructions[] = lowered_element::transfer(physical_operation::acquire, $place, new scalar_place('src', 'element'));
		$fn->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop('d0'), $place);
		$fn->allow_scratch_reuse($place);
	}
}
(new Cleanup_Planner())->finish($fn);
if ($fn->scratch_backing !== ['s0'=>'s0', 's1'=>'s1', 's2'=>'s1', 's3'=>'s0']) throw new \RuntimeException('Guard lifetime overlap');

echo "Stage publication checks passed\n";
