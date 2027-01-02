<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/04_analyze/prepare/shared_generics.php';
require_once $compiler . '/05_backend/lowering/record_projection.php';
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
	$physical = projection_binding::resolve(Generic_Requirements::bind($inner, new physical_projection(0, generic_projection::storage),
		Physical_Storage::fixed_provider($name)))->descriptor;
	if ($physical->role !== descriptor_role::element || $physical->slot !== $slot)
		throw new \RuntimeException("Missing fixed storage provider for $name");
}
// A single comparison domain supplies both hashing and equality at the selected width.
foreach ([[type_int64::instance(), 'word'], [type_uint8::instance(), '8'], [type_int16::instance(), '16']] as [$type, $slot]) {
	foreach ([generic_projection::hashing, generic_projection::equality] as $kind) {
		$demand = Generic_Requirements::bind($outer, new physical_projection(1, $kind), $type);
		if ($demand->comparison !== exact_equality::integer || projection_binding::resolve($demand)->descriptor->slot !== $slot)
			throw new \RuntimeException("Wrong comparison width for $type->name");
	}
}
$caller = new scalar_signature('outer', [], null, true);
$caller->forward_element($outer);
$call = new scalar_signature('inner', [], null, true);
$call->forward_providers($inner, ['d1', 'read1', $word, null]);
$body = new scalar_function($caller);
$body->define(scalar_opcode::call, [], $call);
$body->return_kind = scalar_return::absent;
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

// A free table uses value/key order even in a declaration written as <K,V>.
$key = type_string::instance();
$value = type_int64::instance();
$table = library_collection::for_identity('hash<int64,string>');
$input = new ast_parameter_declaration('rows', null, 0, 0, 1);
$input->settle_type($table);
$header = new ast_function_declaration('relay', null, 0, 1, parameters: [$input]);
$header->set_generic_parameters(['K'=>0, 'V'=>1]);
$header->bind_generic_arguments([$key, $value]);
$relay = new shared_generic_plan('relay', [2], 1, false, [], collection: generic_collection_projection::table,
	key_snapshot: true, entry: true, presence: true);
foreach ($relay->value_projections() as $reference) {
	$expected = match ($reference->kind) {
		generic_projection::table, generic_projection::entry => $table,
		generic_projection::element, generic_projection::presence => $value,
		generic_projection::storage => $key,
	};
	if (Generic_Requirements::source($relay, $header, $reference) !== $expected)
		throw new \RuntimeException("Incorrect free table source for {$reference->kind->name}");
}

$plain = new shared_generic_plan('value', [0], 0, false, []);
$storage = new shared_generic_plan('value', [0], 0, false, [], storage_only: true);
if ($plain->convention() === $storage->convention()) throw new \RuntimeException('Storage policy missing from convention');
foreach ([null, 0, 1] as $position) {
	$ref = new physical_projection(0, generic_projection::element, $position);
	$demand = Generic_Requirements::bind($plain, $ref, Physical_Storage::fixed_provider('word'));
	if ($demand->result !== ($position === null)) throw new \RuntimeException('Destination changed result delivery');
}
echo "Mixed shared providers and invalid bindings passed\n";
