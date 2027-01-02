<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../05_backend/lowering/generic_requirements.php';
require_once __DIR__ . '/../../04_analyze/prepare/shared_generics.php';
require_once __DIR__ . '/../../05_backend/lowering/structured.php';

/** Damage exactly one published fact, without exposing test mutators to the compiler. */
function corrupt(object $object, string $field, mixed $value): void
{
	(new \ReflectionProperty($object, $field))->setValue($object, $value);
}

/** Validate an undamaged call or a single independent contract violation. */
function exercise(string $fault): void
{
	$unit = new structured_unit();
	$caller = new scalar_signature('parent', ['view', 'view'], null, false, output: 'element');
	$parent = new shared_generic_plan('parent', [0, 1], 0, false, [], [0, 1], whole: true);
	$first = new typed_adapter_requirement('twice', [0], 1, adapter_transport::integer_word, [], ['value']);
	$second = $first->forward([1]);
	$parent->bind_specializations([$first->key()=>$first, $second->key()=>$second]);
	$caller->forward_element($parent);
	$body = new scalar_function($caller);
	$body->return_kind = scalar_return::absent;
	$entry = new scalar_signature('copy_u8', ['value'], null, false);
	$body->signatures[$entry->name] = $entry;
	$body->signatures['copy_i8'] = new scalar_signature('copy_i8', ['value'], null, false);
	$plan = new shared_generic_plan('relay', [0, 1], 0, false, [], [0, 1], whole: true);
	$copy = new typed_adapter_requirement('copy', [1], 1, adapter_transport::element, [], ['value']);
	$plan->bind_specializations([$first->key()=>$first, $copy->key()=>$copy]);
	$call = new scalar_signature('relay', ['view', 'view'], null, false, output: 'element');
	$call->forward_providers($plan, ['d1', 'd0']);
	$call->add_specialization($first, new scalar_place('adapter1', 'callback'), mapped: $second);
	$call->add_specialization($copy, new scalar_place('copy_u8', 'function'), new lowered_integer_width(8, false));
	$in = [new scalar_place('left', 'element'), new scalar_place('right', 'element')];
	$out = new scalar_place('result', 'element');
	if ($fault === 'missing argument') array_pop($in);
	if ($fault === 'value for address') $in[0] = 7;
	if ($fault === 'missing result') $out = null;
	$body->define(scalar_opcode::call, $fault === 'direct count' ? [] : [7], $entry);
	if ($fault === 'indirect') new scalar_instruction(scalar_opcode::call, '', [], new scalar_signature('text', [], null, false, output: 'string'));
	$body->define(scalar_opcode::call, $in, $call, $out);
	switch ($fault) {
		case 'owner': corrupt($call, 'managed_output', true); break;
		case 'snapshot': corrupt($call, 'inputs', ['snapshot', 'view']); break;
		case 'transfer': corrupt($call->bindings[0], 'delivery', descriptor_delivery::transfer); break;
		case 'slot': corrupt($call->bindings[0], 'name', 'd0'); break;
		case 'result': corrupt($call, 'result_transport', physical_result_transport::value); break;
		case 'direct result': corrupt($entry, 'result_transport', physical_result_transport::indirect); break;
		case 'direct input': corrupt($entry, 'address_inputs', [true]); break;
		case 'address': corrupt($call, 'address_inputs', [false, true]); break;
		case 'mapping': corrupt($call, 'input_sources', [[1, null], [0, null]]); break;
		case 'projection': corrupt($call, 'projections', array_reverse($call->projections, true)); break;
		case 'provider': corrupt($call, 'bindings', array_reverse($call->bindings)); break;
		case 'role': corrupt($call->bindings[0], 'role', descriptor_role::key_hash); break;
		case 'omitted': corrupt($call, 'bindings', []); break;
		case 'order': corrupt($call, 'specializations', array_reverse($call->specializations, true)); break;
		case 'binder': corrupt($call->specializations[$first->key()], 'name', 'adapter0'); break;
		case 'target': corrupt($call->specializations[$copy->key()], 'name', 'copy_i8'); break;
		case 'signed': corrupt($call->adapter_widths[$copy->key()], 'signed', true); break;
		case 'width': corrupt($call->adapter_widths[$copy->key()], 'bits', 16); break;
	}
	$unit->validate_plan($body, $caller);
}

exercise('valid');
$expected = [
	'direct count'=>'Mismatched physical operand count', 'indirect'=>'Missing indirect result operand',
	'owner'=>'Mismatched physical result ownership', 'snapshot'=>'Mismatched physical input ownership',
	'transfer'=>'Premature descriptor delivery', 'slot'=>'Mismatched physical provider identity',
	'missing argument'=>'Mismatched physical operand count', 'value for address'=>'Missing physical input address',
	'missing result'=>'Mismatched hidden result operand', 'result'=>'Mismatched physical result transport',
	'direct result'=>'Mismatched physical result transport', 'direct input'=>'Mismatched physical input address',
	'address'=>'Mismatched physical input address', 'mapping'=>'Mismatched physical source mapping',
	'projection'=>'Mismatched physical projection order', 'provider'=>'Mismatched physical provider identity',
	'role'=>'Invalid relay provider d1 at 0', 'omitted'=>'Incomplete physical descriptor bindings',
	'order'=>'Mismatched specialized target order', 'binder'=>'Mismatched specialized target identity',
	'target'=>'Mismatched specialized target identity', 'signed'=>'Mismatched specialized target width',
	'width'=>'Mismatched specialized target width',
];
foreach ($expected as $fault => $message) {
	try {
		exercise($fault);
	} catch (\LogicException $error) {
		if ($error->getMessage() !== $message) throw $error;
		continue;
	}
	throw new \RuntimeException("Accepted inconsistent physical call: $fault");
}
echo 'Valid physical call and ', count($expected), " independent corruptions passed\n";
