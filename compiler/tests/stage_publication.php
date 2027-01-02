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
// The same row can be nested directly, forwarded in a map or carried by a sparse owner.
$unit->elements->bind('compact_r_Row', $rows);
$tagged = new lowered_layout('r_Tagged', ['case_tag'=>'i64', 'label'=>'string'], managed_value: true,
	composed_range: true, active_cases: ['label'=>[1, 2]]);
$rows['r_Tagged'] = $tagged;
$rows['r_Map'] = new lowered_layout('r_Map', ['values'=>'sequence', 'slots'=>'sequence'],
	sequence_elements: ['values'=>new compact_buffer('forward_r_Row'), 'slots'=>new compact_buffer('r_Row', true)]);
$unit->elements->layouts($rows);
$members = $unit->elements->slots['r_Map']->members;
$cases = $unit->elements->slots['r_Tagged']->members;
if (($unit->elements->slots['compact_r_Row']->child->name !== 'element_r_Row')
	|| ($members['values']->role !== descriptor_role::forward_buffer)
	|| ($members['slots']->name !== $unit->elements->ranges['r_Row']->descriptor->name)
	|| ($cases['case_tag']->name !== 'element_i64') || ($cases['label']->name !== 'element_string')) {
	throw new \RuntimeException('Missing lowered child or range descriptor');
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

// Text entry and its defining unit share the helper even at the last inline byte.
$unit = new structured_unit();
$short = new lowered_global('short', str_repeat('x', lowered_slot_layout::TEXT_CAPACITY), 'string');
$long = new lowered_global('long', $short->initial . 'y', 'nullable_string');
$unit->symbols = ['short'=>$short, 'long'=>$long];
$unit->entry_globals = ['short'=>true, 'long'=>true];
$unit->plan_global_lifetimes();
if ($unit->retired_globals || $unit->text_startups['short']->instructions
	|| !$unit->text_startups['long']->instructions || $unit->text_startups['long']->signature !== $long->text_startup) {
	throw new \RuntimeException('Incorrect text startup ownership or capacity');
}
$archive = new structured_unit();
$archive->symbols = $unit->symbols;
$archive->plan_global_lifetimes();
if ($archive->text_startups || $archive->retired_globals !== [$long, $short]) {
	throw new \RuntimeException('Incorrect unit retirement order');
}

// A backing choice constrains the semantic value range while physical tags can compact independently.
foreach ([['', 0, 255, 'uint8'], ['', 0, 256, 'uint16'], ['', -129, 127, 'int16'],
	[':int', 0, 1, 'uint8'], [':string', '"x"', '"y"', 'uint8']] as [$suffix, $a, $b, $expected]) {
	$source = "enum Kind$suffix { case A=$a; case B=$b; } return 0;";
	$entry = (new Source_Frontend())->prepare(new source_file('range.phs', $source, flavor::php), new entry_target(31));
	$type = $entry->file->declarations['class:Kind']->definition;
	if ($type->storage()->name !== $expected) throw new \RuntimeException("Expected $expected tag for $source");
}

// A receiver control and address occupy physical slots after the written formals.
$signature = new scalar_signature('method', ['value', 'view', 'place'], null, true);
$signature->map_formals(1);
if (!$signature->receiver_control_input() || $signature->input_sources !== [[0, null], ['control', null], ['this', null]]) {
	throw new \RuntimeException('Hidden receiver inputs overlap source positions');
}

// The original capture is fixed at creation. A reference descriptor belongs to this invocation.
$contract = new scalar_signature('callback', ['place'], null, true);
$entry = new scalar_signature('lambda', ['place', 'view', 'view'], null, true);
$input = new scalar_place('argument');
$capture = new scalar_place('capture');
$destination = new scalar_place('width');
$closure = new lowered_closure($entry, $contract, [$capture], [0]);
reject_publication(fn() => $closure->operands([$input]), 'Unbound closure operands');
if ($closure->operands([$input], [$destination]) !== [$input, $capture, $destination]
	|| $entry->input_sources !== [[0, null], ['capture', '0'], ['destination', '0']]) {
	throw new \RuntimeException('Closure lost its capture or reference descriptor');
}

// Simultaneous guards require separate backing. Each sibling can reuse a retired slot.
$fn = new scalar_function(new scalar_signature('guarded', [], null, true));
$fn->return_kind = scalar_return::absent;
foreach (['enter', 'a', 'enter', 'b', 'leave', 'c', 'leave', 'enter', 'd', 'leave'] as $name) {
	if ($name === 'enter') $fn->instructions[] = new lowered_region();
	elseif ($name === 'leave') $fn->instructions[] = lowered_scope::leave;
	else {
		$place = $fn->place('element');
		$fn->forwarded_storage[$place->name] = 'd0';
		$fn->instructions[] = lowered_element::transfer($fn, physical_operation::acquire, $place, new scalar_place('src', 'element'));
		$fn->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop('d0'), $place);
		$fn->allow_scratch_reuse($place);
	}
}
(new Cleanup_Planner())->finish($fn);
if ($fn->scratch_backing !== ['s0'=>'s0', 's1'=>'s1', 's2'=>'s1', 's3'=>'s0']) throw new \RuntimeException('Guard lifetime overlap');

// A suspended child follows the live local and reuses the timer’s exact cleanup guard.
$fn = new scalar_function(new scalar_signature('guarded', [], null, true, async: true));
$fn->return_kind = scalar_return::absent;
$slot = $fn->place('shared');
$guard = new lowered_cleanup_local(builtin_drop::shared, $slot);
$timer = new scalar_instruction(scalar_opcode::timer, '', [1], null);
$child = new scalar_instruction(scalar_opcode::await_child, '', [], new scalar_signature('child', [], null, true, async: true));
$fn->instructions = [new lowered_region(), $guard, new structured_region('body', [$timer, $child]), lowered_scope::leave];
(new Cleanup_Planner())->finish($fn);
$fn->publish_task_frame();
$plan = $fn->task_frame;
if (array_column($plan->suspensions, 'resume') !== [1,2] || $plan->suspensions[spl_object_id($child)]['child'] !== 9
	|| $plan->suspensions[spl_object_id($timer)]['cleanup'] !== [$guard]) throw new \RuntimeException('Suspension layout mismatch');

// The instruction owns indirect target selection and qualification before rendering.
$direct = new scalar_signature('plain', [], null, false);
$callback = new scalar_signature('target', [], null, false, synchronous_named_callback: true);
$method = new scalar_place('method', 'method');
$pointer = new scalar_place('cb', 'callback');
foreach ([[$direct, $method, true], [$callback, $pointer, false], [$direct, null, false]] as [$callee, $target, $load]) {
	$step = new scalar_instruction(scalar_opcode::call, 'v', [], $callee, $target);
	if ($step->load_target !== $load || $step->staged_result) throw new \RuntimeException('Unsettled call target');
}
reject_publication(fn() => new scalar_instruction(scalar_opcode::call, 'v', [], null), 'Missing physical call signature');
reject_publication(fn() => new scalar_instruction(scalar_opcode::call, 'v', [], $direct, staged_result: true),
	'Unqualified shared scratch call result');
reject_publication(fn() => (new scalar_function($direct))->reserve_staged_storage($method), 'Invalid staged scratch reservation');

// Width is instruction evidence. Only the captured value and shift count are evaluated operands.
$width = new lowered_integer_width(16, false);
$binder = new lowered_descriptor(descriptor_role::parameter, 'd1');
$dynamic = new lowered_integer_width($binder, true);
$shift = new scalar_instruction(scalar_opcode::shift_right, 'shift', ['word', 'count'], null, width: $dynamic);
$cast = new scalar_instruction(scalar_opcode::checked_integer, 'cast', ['word'], null, width: $width);
if ($shift->width->descriptor !== $binder || $shift->width->bits !== null || $shift->arguments !== ['word', 'count']
	|| $cast->width->signed || $cast->width->bits !== 16 || $cast->width->descriptor !== null) {
	throw new \RuntimeException('Width evidence lost at publication');
}
$inspection = new scalar_function($direct);
$inspection->instructions = [$cast, $shift];
$inspection->return_kind = scalar_return::integer;
$dump = $inspection->dump();
if (!str_contains($dump, 'checked.integer<u16>(word)') || !str_contains($dump, 'shift.right<d1>(word, count)')) {
	throw new \RuntimeException('Instruction dump lost the fixed or projected width');
}
foreach ([
	[scalar_opcode::checked_integer, ['word', 16, 0], null],
	[scalar_opcode::truncate_integer, ['word'], $dynamic],
	[scalar_opcode::shift_left, ['word'], $width],
	[scalar_opcode::add, ['word', 1], $width],
] as [$op, $args, $layout]) {
	reject_publication(fn() => new scalar_instruction($op, 'invalid', $args, null, width: $layout),
		$layout === null || $op === scalar_opcode::add ? 'Mismatched integer width' : 'Invalid integer width instruction');
}
reject_publication(fn() => new lowered_integer_width(0, true), 'Invalid fixed integer width');
reject_publication(fn() => new lowered_integer_width($binder, false), 'Invalid projected shift width');

// Explicit and residual exits must publish identical transport, including task staging.
foreach ([
	['result_int64', false, return_delivery::split_word],
	['result_int64', true, return_delivery::staged_word],
	['result_string', false, return_delivery::indirect_status],
	['result_string', true, return_delivery::indirect_move],
	['nullable_string', false, return_delivery::nullable],
	['text_builder', false, return_delivery::builder],
	['string_parts_builder', false, return_delivery::builder],
	['i64', true, return_delivery::staged_scalar],
] as [$output, $task, $expected]) {
	$scalar = $expected === return_delivery::staged_scalar;
	$signature = new scalar_signature('exit', [], null, false, output: $output, async: $task,
		task_slot: $task, staged_task_scalar: $scalar);
	$body = new scalar_function($signature);
	$body->return_kind = $scalar ? scalar_return::integer : scalar_return::result;
	$body->return_value = $scalar ? 17 : new scalar_place('slot', $output);
	$edge = new lowered_exit($signature, $body->return_kind, $body->return_value);
	$body->bind_fallthrough();
	$published = $body->fallthrough;
	$body->bind_fallthrough();
	if ($edge->delivery !== $expected || $published->delivery !== $expected || $body->fallthrough !== $published
		|| $edge->value !== $published->value) throw new \RuntimeException("Return delivery mismatch for $output");
}
reject_publication(fn() => new lowered_exit($direct, scalar_return::result, 17), 'Expected an addressable result');

echo "Stage publication checks passed\n";
