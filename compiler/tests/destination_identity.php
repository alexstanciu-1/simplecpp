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

/** Prepare the same PHS unit used by the physical-plan and emitted instruction checks. */
function destination_unit(string $source): structured_unit
{
	$file = new source_file('main.phs', $source, flavor::php);
	$prepared = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
	$prepared->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
	return (new Lowering_Publication($prepared))->finish()['main.phs'];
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
$stages = [$left->name=>['d0', 24, true, true], $right->name=>['d1', 24, true, true]];
$members = [$left->name=>'d0', $right->name=>'d1'];
$dynamic = new scratch_frame([], [], $stages, 0, ['joint'=>$members]);
reject_destination(fn() => $probe::commit($dynamic, $left, $right), $aliased);
reject_destination(fn() => new scratch_frame([], [], $stages, 0, ['a'=>$members, 'b'=>$members]), 'Invalid staged descriptor ' . $left->name);
$separate = new scratch_frame([], [], $stages, 0, ['a'=>[$left->name=>'d0'], 'b'=>[$right->name=>'d1']]);
$probe::commit($separate, $left, $right);
$member = new scalar_place('member', aggregate: $left);
reject_destination(fn() => $probe::commit(null, $member, $left), $aliased);
$probe::commit(null, $member, new scalar_place('sibling', aggregate: $left));

// A borrowed replacement may select the same address for both operands.
Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
function ident<T>(T $a):T where T:Element {return $a;}
function store<T>(T $a):T where T:Element {$x=$a;$x=$x;$x=ident<T>($a);return $x;}
return store<int>(7);
PHS;
$unit = destination_unit($source);
$body = $unit->operations['store'];

// Exercise both physical commit forms with narrow stages and normalized word destinations.
$word = $body->place();
$unit->elements->bind('i8', []);
$unit->elements->bind('u16', []);
$signed = $body->place('i8');
$unsigned = $body->place('u16');
$field = new lowered_field_commit($word, $signed, new lowered_descriptor(descriptor_role::element, 'i8'));
$element = lowered_element::transfer($body, physical_operation::commit, $word, $unsigned,
	new lowered_descriptor(descriptor_role::element, 'u16'));
if (($field->commit_word?->bits !== 8) || !$field->commit_word->signed
	|| ($element->commit_word?->bits !== 16) || $element->commit_word->signed) {
	throw new \RuntimeException('Expected signed and unsigned commit widths before emission');
}
array_unshift($body->instructions, new scalar_store($signed, -1), $field, new scalar_store($unsigned, 65535), $element);
$text = (new Llvm2_Renderer())->render($unit, 'main.phs');
if (!preg_match('/call i1 %[^ (]+\(ptr %\w+, ptr (%\w+), ptr \1\)/', $text)) {
	throw new \RuntimeException('Borrowed self-assignment lost its destination');
}

// The generic replacement consumes an independent stage and retires the displaced value through its descriptor.
$exchange = '/call void @element\.exchange\(ptr %\w+, ptr (%\w+), i64 %[\w.]+\)\s+'
	. '(%[\w.]+) = getelementptr %physical, ptr (%\w+), i32 0, i32 3\s+'
	. '(%[\w.]+) = load ptr, ptr \2\s+call void \4\(ptr \3, ptr \1, i64 1\)/';
if (!preg_match('/(%[\w.]+) = sext i8 %[\w.]+ to i64\s+store i64 \1, ptr %' . $word->name . '\b/', $text)
	|| !preg_match('/(%[\w.]+) = zext i16 %[\w.]+ to i64\s+store i64 \1, ptr %' . $word->name . '\b/', $text)
	|| (substr_count($text, 'call void @element.exchange(') !== 1) || !preg_match($exchange, $text)) {
	throw new \RuntimeException('Expected two normalized stores and one exchange followed by retirement');
}

// The same operands cannot form a consuming commit.
$slot = $body->places[0];
array_unshift($body->instructions, lowered_element::transfer($body, physical_operation::commit, $slot, $slot));
reject_destination(fn() => (new Llvm2_Renderer())->render($unit, 'main.phs'), $aliased);

// Distinct writable parameters can designate the same live control slot at runtime.
$source = <<<'PHS'
class Box {public int $n=7;}
function change(Box &$a, Box &$b):Box {
	$x=$a;
	$y=$b;
	$a=$b;
	return $x;
}
$a=new Box();
$result=change($a,$a);
return $result->n;
PHS;
$owners = (new Llvm2_Renderer())->render(destination_unit($source), 'main.phs');
if (!preg_match('/call i64 @fn_change\(ptr %\w+, ptr (%\w+), ptr \1\)/', $owners)
	|| !preg_match('/^define [^\n]* @fn_change\([^\n]*\n(.*?)^}/ms', $owners, $matches)) {
	throw new \RuntimeException('Expected aliased owner arguments and a shared owner body');
}
$body = $matches[1];
$publish = '/(%[\w.]+) = load ptr, ptr %p1\s+call void @retain\(ptr \1\)\s+'
	. '(%[\w.]+) = load ptr, ptr %p0\s+store ptr \1, ptr %p0\s+call void @release\(ptr \2\)/';
if (!preg_match($publish, $body)) {
	throw new \RuntimeException('Expected retain, publication and displaced owner release in order');
}

// Preserve the returned control across every cleanup, then deliver that same control.
$return = '/(%[\w.]+) = load ptr, ptr (%\w+)\s+call void @retain\(ptr \1\)\s+'
	. '((?:(%[\w.]+) = load ptr, ptr %\w+\s+call void @release\(ptr \4\)\s+)+)store ptr \1, ptr %out/';
if (!preg_match($return, $body, $result)) {
	throw new \RuntimeException('Expected the result to stay live across cleanup');
}
preg_match_all('/call void @retain\(ptr (%[\w.]+)\)\s+store ptr \1, ptr (%\w+)/', $body, $saved);
preg_match_all('/load ptr, ptr (%\w+)/', $result[3], $dropped);
if ((count($saved[2]) < 2) || ($dropped[1] !== array_reverse($saved[2])) || ($dropped[1][0] !== $result[2])) {
	throw new \RuntimeException('Expected reverse owner cleanup including the saved return slot');
}

// Named arguments reverse the written order. The forwarded address must still reach the second physical input.
$source = <<<'PHS'
function write_ref(int $value, int &$n):void {$n=$value;}
function forward(int &$n):void {write_ref(n:$n, value:23);}
$n=7;
forward($n);
return $n;
PHS;
$unit = destination_unit($source);
$references = (new Llvm2_Renderer())->render($unit, 'main.phs');
if (!preg_match('/store i64 7, ptr (%\w+).*?call i64 @fn_forward\(ptr \1\).*?load i64, ptr \1/s', $references)
	|| !str_contains($references, 'call i64 @fn_write_ref(i64 23, ptr %p0)')
	|| !str_contains($references, 'store i64 %p0, ptr %p1')) {
	throw new \RuntimeException('Expected direct reference forwarding into the original slot');
}

// Both malformed calls have the expected arity. Neither supplies the required second address.
$forward = $unit->symbols['func:forward']->body;
$call = $forward->instructions[0];
foreach ([
	[[23, 2=>$call->arguments[1]], 'Mismatched physical operand count', 'Inconsistent physical operands write_ref'],
	[[23, 0], 'Missing physical input address', 'Invalid physical operand 1 for write_ref'],
] as [$arguments, $early, $reason]) {
	reject_destination(fn() => new scalar_instruction(scalar_opcode::call, $call->result, $arguments, $call->callee), $early);
	// Inject the same damage after lowering to exercise the final encoder check independently.
	$forward->instructions[0] = clone $call;
	(new \ReflectionProperty($call, 'arguments'))->setValue($forward->instructions[0], $arguments);
	reject_destination(fn() => (new Llvm2_Renderer())->render($unit, 'main.phs'), $reason);
}

// Each lazy arm writes one address. Only their join may call the mutator.
$source = <<<'PHS'
function bump(int &$n):void {$n++;}
function choose(int $flag, int &$a, int &$b):void {bump($flag>0 ? $a : $b);}
$a=1;
$b=2;
choose(1,$a,$b);
choose(0,$a,$b);
choose(1,$a,$b);
return 10*$a+$b;
PHS;
$lazy = (new Llvm2_Renderer())->render(destination_unit($source), 'main.phs');
$arms = '/br i1 %[\w.]+, label %([\w.]+), label %([\w.]+)\s+'
	. '\1:\s+store ptr %p1, ptr (%\w+)\s+br label %([\w.]+)\s+'
	. '\2:\s+store ptr %p2, ptr \3\s+br label %\4\s+'
	. '\4:\s+(%\w+) = load ptr, ptr \3\s+%[\w.]+ = call i64 @fn_bump\(ptr \5\)/';
if (!preg_match($arms, $lazy) || (substr_count($lazy, 'call i64 @fn_bump(') !== 1)) {
	throw new \RuntimeException('Expected one mutation through the selected arm address');
}

// Leaving one lexical region drops its guard. A sibling arm staying inside must keep it live.
$guard = lowered_cleanup_local::owned_storage(new scalar_place('held', 'shared'));
$outer = new lowered_label('outside', 0);
$inner = new lowered_label('inside', 1);
$sibling = new lowered_label('sibling', 0);
$exit = new lowered_branch('ne', 'condition', 0, $outer, $inner);
$both = new lowered_branch('ne', 'condition', 0, $outer, $sibling);
$edges = (new Cleanup_Planner())->body([new lowered_region(), $guard, $exit, $both, lowered_scope::leave]);
if (($edges[2]->actions() !== [$guard]) || ($edges[2]->actions(true) !== [])
	|| ($edges[3]->actions() !== [$guard]) || ($edges[3]->actions(true) !== [$guard])) {
	throw new \RuntimeException('Branch cleanup crossed the selected lexical boundary');
}
$live = new lowered_live_guard($guard, null);
reject_destination(fn() => new lowered_cleanup_edge($both, $live, null, $live, null),
	'Inconsistent branch cleanup at equal depth');

// A concrete rollback binds the exact range. A forwarded operand reads the caller's companion at runtime.
$row = new lowered_descriptor(descriptor_role::element, 'r_Row');
$concrete = new lowered_descriptor_drop($row, 'forward_r_Row');
$forwarded = new lowered_descriptor_drop('d0', 'layout0');
if (($concrete->companion?->role !== descriptor_role::forward_buffer) || ($concrete->companion->slot !== $row->slot)
	|| ($forwarded->companion?->role !== descriptor_role::parameter) || ($forwarded->private_range !== 'layout0')) {
	throw new \RuntimeException('Descriptor retirement lost its private companion');
}
reject_destination(fn() => new lowered_descriptor_drop($row, 'r_Other'), 'Mismatched private discard range');

// Two generic snapshots share the frame budget. Force this 1048-byte record beyond one stack reservation.
$fields = '';
for ($i = 0; $i < 130; ++$i) {
	$fields .= 'public int $v' . $i . '=0;';
}
$source = 'struct Big {public int $n=7;' . $fields . '}' . <<<'PHS'
function staged<T>(T $a):T where T:Element {$x=$a;$y=$x;return $y;}
$a Big;
$b=staged<Big>($a);
return $b->n;
PHS;
$unit = destination_unit($source);
$staging = (new Llvm2_Renderer())->render($unit, 'main.phs');
$frame = $unit->operations['staged']->scratch_frame;
if (!preg_match('/%(\w+) = call ptr @element\.scratch\(ptr %frame.owner, i64 %frame.bytes, i64 %\1\.offset\)/', $staging, $match)
	|| !$frame->staged($match[1]) || count($frame->stages) !== 1) {
	throw new \RuntimeException('Expected one independently acquired slot in one dynamic scratch frame');
}
$slot = '%' . $match[1];
$retire = '/call void %[\w.]+\(ptr %\w+, ptr ' . $slot . ', i64 1\)/';
if (preg_match_all($retire, $staging) !== 2 || substr_count($staging, 'call void @free(ptr %frame.final)') !== 1
	|| !preg_match('/deliver:\s+%status = phi i64 [^\n]+\s+%frame.final = load ptr, ptr %frame.owner/', $staging)) {
	throw new \RuntimeException('Expected rollback and retirement before one common backing release');
}
echo "Destination identity checks passed\n";
