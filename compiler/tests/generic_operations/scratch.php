<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/04_analyze/prepare/shared_generics.php';
require_once $compiler . '/05_backend/lowering/scalars.php';

// The 2,048-byte frame holds 85 fixed 24-byte slots or 64 aligned 32-byte forwards.
foreach ([[0, 85], [1, 64], [shared_scratch::ALIGNMENT_PADDING, 64]] as [$padding, $limit]) {
	$frame = new shared_scratch();
	$frame->reserve($limit - 1);
	$frame->reserve();
	if ($frame->slots !== $limit || !shared_scratch::fits($frame->slots, $padding)) {
		throw new \RuntimeException("Rejected the last scratch slot at padding $padding");
	}
	$frame->reserve();
	if (shared_scratch::fits($frame->slots, $padding)) {
		throw new \RuntimeException("Accepted excess scratch at padding $padding");
	}
}
// Graph closure runs on a private copy. A staged relay still constrains replacements in a child.
$summary = new shared_generic_plan('relay', [0], 0, false, [], snapshots: 3);
$summary->frame->stage();
$original = $summary->convention();
$relay = clone $summary;
$fixed = new shared_generic_plan('fixed', [0], 0, false, [], snapshots: 5, replacement: true);
if (!$relay->inherit_contract($fixed) || $relay->inherit_contract($fixed)
	|| $relay->frame->local_limit !== 680 || $relay->frame->limit !== 409 || $relay->frame->descriptor_limit() !== 408
	|| $relay->frame->replacement_snapshots !== 5 || $relay->convention() === $original
	|| $summary->convention() !== $original || $summary->frame->limit !== null) {
	throw new \RuntimeException('A forwarded frame changed its local reservation or the reusable summary');
}

// Even a narrow concrete child reserves the full shared stride before binding.
foreach ([false, true] as $wide) {
	foreach ([[0, 1], [1, 2], [84, 85], [85, 86]] as [$inline, $expected]) {
		$buffer = new buffer_type_definition(type_registry::resolve('byte'), $wide, $inline);
		if (shared_scratch::buffer_slots($buffer) !== $expected) {
			throw new \RuntimeException("Incorrect shared reservation for $buffer->name");
		}
	}
}
// A local and a temporary overlap. Invalid restoration cannot retire either reservation.
$frame = new shared_scratch();
$fn = new scalar_function(new scalar_signature('scratch', [], null, true));
if (!$frame->new_backing(null, true) || !$frame->new_backing(null, false)) throw new \RuntimeException('Aliased live copies');
foreach ([fn() => $frame->end_temporaries(-1), fn() => $frame->end_block(2), fn() => $fn->end_rows(-1)] as $invalid) {
	try {
		$invalid();
		throw new \RuntimeException('Accepted an invalid scratch mark');
	} catch (\LogicException $failure) {
		if ($failure->getMessage() !== 'Invalid scratch lifetime mark') throw $failure;
	}
}
if ($frame->block_mark() !== 1 || $frame->temporary_mark() !== 1) throw new \RuntimeException('Retired a live copy');
$frame->end_temporaries(0);
if ($frame->new_backing(null, false) || !$frame->new_backing(null, false)) throw new \RuntimeException('Lost scratch peak');
$frame->end_temporaries(0);
$frame->end_block(0);

// Only the guarded factory may roll back fields. The receiving slot owns the completed payload.
foreach (['valid', 'unrelated', 'unguarded', 'retired', 'self', 'replaced', 'nested', 'rearmed', 'structured',
	'wrong_type', 'escape'] as $case) {
	$fn = new scalar_function(new scalar_signature('factory', [], null, true));
	$layout = $fn->layouts['r_Item'] = new lowered_layout('r_Item', ['n'=>'i64']);
	$fn->type_sets['Item'] = ['Item'];
	$target = $fn->place('unique');
	$factory = $fn->place('unique');
	$fn->instructions = [lowered_owner_write::publish($target, true), new lowered_cleanup_local(builtin_drop::unique, $target),
		new lowered_region(), new lowered_owner_write($factory, owner_opcode::allocate, null, null, true,
			allocated_type: 'Item', default_layout: $layout)];
	if ($case !== 'unguarded') $fn->instructions[] = new lowered_cleanup_local(builtin_drop::unique, $factory);
	if ($case === 'retired') $fn->instructions[] = lowered_scope::leave;
	if ($case === 'replaced') $fn->instructions[] = lowered_owner_write::publish($factory, false);
	if (in_array($case, ['nested', 'unrelated', 'rearmed'], true))
	{
		$fn->instructions[] = new lowered_region();
		if ($case === 'rearmed') {
			$fn->instructions[] = new lowered_owner_write($factory, owner_opcode::allocate, null, null, true,
				allocated_type: 'Item', default_layout: $layout);
			$fn->instructions[] = new lowered_cleanup_local(builtin_drop::unique, $factory);
		}
		else {
			$fn->instructions[] = lowered_owner_write::publish($case === 'unrelated' ? $target : $factory, false);
		}
		$fn->instructions[] = lowered_scope::leave;
	}
	if ($case === 'structured') {
		$fn->instructions[] = new structured_region('body', [lowered_owner_write::publish($factory, false)]);
	}
	$fn->instructions[] = new lowered_owner_constructed($factory, null, $case === 'wrong_type' ? 'Other' : 'Item');
	$fn->instructions[] = lowered_owner_write::publish($case === 'self' ? $factory : $target, false, $factory, consume: true);
	if ($case !== 'retired') $fn->instructions[] = lowered_scope::leave;
	if ($case === 'escape') $fn->return_value = $target;
	Exact_Ownership::settle($fn, private_unique: true);
	if (($case === 'valid') || ($case === 'unrelated')) {
		if (!$factory->exact_owner?->rollback || !$target->exact_owner?->direct || $target->exact_owner->rollback
			|| $factory->exact_owner->drop !== 'destroy_fields_r_Item' || $target->exact_owner->drop !== 'destroy_completed_r_Item') {
			throw new \RuntimeException('Incorrect rollback or completion proof');
		}
	} elseif ($factory->exact_owner || $target->exact_owner) throw new \RuntimeException("Certified invalid factory $case");
}
echo "Shared scratch frame limits and buffer reservations passed\n";
