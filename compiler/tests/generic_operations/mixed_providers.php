<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/04_analyze/prepare/shared_generics.php';
require_once $compiler . '/04_analyze/prepare/record_projection.php';
require_once $compiler . '/05_backend/lowering/scalars.php';

/** Build a private call convention independently of source admission.
 * @param array<string,array{int,string}> $providers */
function provider_plan(string $name, array $providers): shared_generic_plan
{
	$data = (new record_projection())->interface_data();
	$data['providers'] = $providers;
	return new shared_generic_plan($name, [], 0, false, [], record: record_projection::installed($data));
}

$outer = provider_plan('outer', ['d1'=>[1, 'element'], 'read1'=>[1, 'delivery'], 'd2'=>[2, 'element'], 'eq1'=>[1, 'equality']]);
$inner = provider_plan('inner', ['d0'=>[0, 'element'], 'read0'=>[0, 'delivery'], 'd1'=>[1, 'element'], 'transfer1'=>[1, 'transfer']]);
$word = new lowered_descriptor(descriptor_role::element, 'i64');
foreach (['word'=>'i64', 'bool'=>'u8'] as $name => $slot) {
	$physical = projection_binding::resolve($inner, new physical_projection(0, generic_projection::storage),
		Physical_Storage::fixed_provider($name), false)->descriptor;
	if ($physical->role !== descriptor_role::element || $physical->slot !== $slot)
		throw new \RuntimeException("Missing fixed storage provider for $name");
}
$caller = new scalar_signature('outer', [], null, true);
$caller->forward_element($outer);
$call = new scalar_signature('inner', [], null, true);
$call->forward_providers($inner, ['d1', 'read1', $word, null]);
$body = new scalar_function($caller);
$body->define(scalar_opcode::call, [], $call);
$unit = new structured_unit();
$unit->collect_shared($body);
if ($call->bindings[2] !== $word || !isset($unit->descriptors['element_i64'], $unit->shared_imports['inner'])
	|| isset($unit->descriptors['d1']) || $call->bindings[3] !== null) {
	throw new \RuntimeException('Mixed call lost a binding or interned a parameter');
}

// Every invalid sequence must fail before recording a generic storage dependency.
foreach ([
	[['d1', 'read1', null, null], 'Missing inner projection 2'],
	[['eq1', 'read1', $word, null], 'Invalid inner provider eq1 at 0'],
	[['d2', 'read1', $word, null], 'Inconsistent inner delivery at 1'],
	[['d1', 'read1', $word, $word], 'Invalid inner provider element_i64 at 3'],
	[['d1', 'read1', $word, 'missing'], 'Unbound inner provider missing at 3'],
] as [$providers, $reason]) {
	$requirements = new Runtime_Requirements();
	$broken = new scalar_signature('inner', [], null, true);
	$broken->forward_providers($inner, $providers);
	try {
		$requirements->shared_call($broken, $outer->projections());
		throw new \RuntimeException("Expected $reason");
	} catch (\LogicException $error) {
		if ($error->getMessage() !== $reason || $requirements->all()) throw $error;
	}
}
echo "Mixed shared providers and invalid bindings passed\n";
