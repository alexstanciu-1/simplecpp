<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../05_backend/emit_llvm_2/renderer.php';

/** Exercise malformed physical plans without publishing them as source programs. */
final class Destination_Identity_Probe
{
	use Llvm2_Storage {
		reusable_scratch as public scratch;
		require_independent_commit as public commit;
	}
}

/** Require the intended storage invariant to reject each malformed plan. */
function reject_destination(\Closure $check, string $reason): void
{
	try {
		$check();
	}
	catch (\LogicException $failure) {
		if ($failure->getMessage() === $reason) {
			return;
		}
		throw $failure;
	}
	throw new \RuntimeException("Expected $reason");
}

$probe = new Destination_Identity_Probe();
$fn = new scalar_function(new scalar_signature('probe', [], null, true));
$left = $fn->place('element');
$right = $fn->place('element');
$fn->plan_frame();
$probe->scratch($fn, $fn->scratch_frame);
$probe::commit($fn->scratch_frame, $left, $right);

$aliases = [$left->name=>$left->name, $right->name=>$left->name];
$unbound = new scratch_frame([], $aliases, [], 0);
reject_destination(fn() => $probe->scratch($fn, $unbound), 'Unbound reusable scratch slot');
$aliased = 'Aliased descriptor commit storage';
reject_destination(fn() => $probe::commit(null, $left, clone $left), $aliased);
reject_destination(fn() => $probe::commit($unbound, $left, $right), $aliased);
$member = new scalar_place('member', aggregate: $left);
reject_destination(fn() => $probe::commit(null, $member, $left), $aliased);
$probe::commit(null, $member, new scalar_place('sibling', aggregate: $left));

// A borrowed replacement may select the same address for both operands.
Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = 'function store<T>(T $a):T where T:Element {$x=$a;$x=$x;return $x;} return store<int>(7);';
$file = new source_file('main.phs', $source, flavor::php);
$prepared = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
$prepared->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
$unit = (new Lowering_Publication($prepared))->finish()['main.phs'];
$text = (new Llvm2_Renderer())->render($unit, 'main.phs');
if (!preg_match('/call i1 %[^ (]+\(ptr %\w+, ptr (%\w+), ptr \1\)/', $text)) {
	throw new \RuntimeException('Borrowed self-assignment lost its destination');
}

// The same operands cannot form a consuming commit.
$body = $unit->operations['store'];
$slot = $body->places[0];
array_unshift($body->instructions, lowered_element::transfer(physical_operation::commit, $slot, $slot));
reject_destination(fn() => (new Llvm2_Renderer())->render($unit, 'main.phs'), $aliased);
echo "Destination identity checks passed\n";
