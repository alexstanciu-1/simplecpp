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
echo "Stage publication checks passed\n";
