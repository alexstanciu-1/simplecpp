<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../types/library_generic.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';

/** The client may supply descriptors but may never synthesize an unavailable imported body. */
function symbolic_client(string $source, ?library_generic $import, string $path = 'client.phs'): prepared_entry
{
	$publication = new Symbol_Publication();
	$availability = (new type_availability())->with_library(null, $import ? ['func:keep'=>$import] : []);
	$file = (new Source_Frontend())->collect(new source_file($path, $source, flavor::php), $publication, $availability);
	$files = ['entry'=>$file];
	return Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
}

putenv('SCPP_GENERIC_VISIBILITY=shared');
Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$a = new generic_parameter_type('T', Generic_Capabilities::ELEMENT);
$b = new generic_parameter_type('U', Generic_Capabilities::INTEGER);
$foreign = new generic_parameter_type('T', Generic_Capabilities::ELEMENT);
$binders = [$a, $b];
$first = Physical_Storage::symbolic($a, $binders);
$second = Physical_Storage::symbolic($b, $binders);
if (!$first?->element() || $first->integer() || !$second?->integer() || $first->slot !== 0 || $second->slot !== 1
	|| Physical_Storage::symbolic($foreign, $binders) || Physical_Storage::symbolic(type_int64::instance(), $binders)
	|| Physical_Storage::describe($a, physical_position::value) || Physical_Storage::describe($b, physical_position::field)
	|| !$second->projection(generic_projection::element)->matches(1, generic_projection::element)) {
	throw new \RuntimeException('Binder identity or open representation was lost');
}

// Both element types use byte storage. Only the boolean locals are normalized to full words.
$two = symbolic_client(<<<'PHS'
	function two<T>(T &$a, T &$b):void { $a = $b; $b = $a; }
	$a byte = 0; $b byte = 1; two<byte>($a, $b);
	$x bool = true; $y bool = false; two<bool>($x, $y);
	return 0;
	PHS, null);
$unit = (new Lowering_Publication($two))->finish()[''];
$calls = [];
foreach ($unit->symbols as $symbol) array_push($calls, ...($symbol->body->shared_calls ?? []));
$names = static fn(scalar_signature $call): array => array_map(static fn(?lowered_descriptor $binding): ?string => $binding?->name, $call->bindings);
if (count($calls) !== 2 || $names($calls[1]) !== ['element_u8', 'element_i64', 'element_i64']) {
	throw new \RuntimeException('Expected separate value and writable providers for normalized booleans');
}
$signature = $calls[0];
$plan = $signature->shared;
$demands = $plan->projections();
if (array_keys($demands) !== ['d0', 'slot0', 'slot1'] || $demands['slot0']->destination !== 0
	|| $demands['slot1']->destination !== 1 || $demands['slot0']->matches(0, generic_projection::element)
	|| $plan->convention() !== $plan->convention()) {
	throw new \RuntimeException('Equal binders merged parameter overrides or destabilized the convention');
}

$field = new scalar_place('compact', 'u8');
$local = new scalar_place('normalized', 'i64');
$left = $signature->for_destinations([$local, $field]);
$right = $signature->for_destinations([$field, $local]);
if ($names($left) !== ['element_u8', 'element_i64', 'element_u8']
	|| $names($right) !== ['element_u8', 'element_u8', 'element_i64']
	|| $names($signature) !== ['element_u8', 'element_u8', 'element_u8']
	|| $left->projected_binding(0) !== $signature->bindings[0] || $left->projected_binding(0)->name !== 'element_u8' || $signature->for_destinations([$field, $field]) !== $signature) {
	throw new \RuntimeException('A normalized writable destination changed a sibling or canonical descriptor');
}

$row = [
	'generic'=>['binders'=>[['name'=>'T', 'constraint'=>'Element']],
		'parameters'=>[['name'=>'x', 'mode'=>'value', 'binder'=>0]], 'result'=>0, 'worker_values'=>true],
	'abi'=>['version'=>1, 'symbol'=>'scpp_g_' . Link_Identity::symbol(library_function::identity('support', 'keep')),
		'whole'=>false, 'storage_only'=>false, 'needs'=>[0], 'projections'=>[[0, 'element']]],
];
$import = new library_generic('support', 'keep', $row, false);
if (library_generic::header($import) !== $row) throw new \RuntimeException('Imported projection order changed');
$malformed = $row;
$malformed['abi']['projections'] = [];
try {
	new library_generic('support', 'keep', $malformed, false);
	throw new \LogicException('An imported call lost its required projection');
}
catch (\RuntimeException $error) {
	if (!str_contains($error->getMessage(), 'Invalid generic interface')) throw $error;
}
$valid = symbolic_client('$x = keep<int>(3); return $x;', $import);
if (!$valid->body()->statements[0]->initializer->implementation() instanceof generic_call_binding) {
	throw new \RuntimeException('Missing imported call binding');
}
$wide = 'struct Large { public int $a; public int $b; public int $c; public int $d; } $v Large; $copy = keep<Large>($v); return 0;';
try {
	symbolic_client($wide, $import);
	throw new \RuntimeException('Unavailable import acquired a local specialization');
}
catch (diagnostic|diagnostic_group $error) {
	if (!str_contains($error->getMessage(), 'Unavailable descriptor for imported generic keep')) throw $error;
}
$guarded = 'function keep<T>(T $x):T { try {return $x;} finally {echo "F";} } ' . $wide;
try {
	symbolic_client($guarded, null, 'provider.phs');
	throw new \RuntimeException('An unavailable shared body silently specialized');
}
catch (diagnostic|diagnostic_group $error) {
	if (!str_contains($error->getMessage(), 'Unavailable shared implementation for keep<T=Large>')
		|| !str_contains($error->getMessage(), 'element.pending_result')) throw $error;
}
$local = symbolic_client('#[Specialize] ' . $guarded, null);
$family = array_find($local->file->functions(), static fn(ast_function_declaration $fn): bool => $fn->name() === 'keep');
$instances = $local->file->generic_implementations($family);
if (count($instances) !== 1 || current($instances)->shared_body !== null) {
	throw new \RuntimeException('Expected one local specialization for a body outside the shared convention');
}
if ($local->body()->statements[1]->initializer->type_def()->name !== 'Large') {
	throw new \RuntimeException('Local declaration lost its concrete return type');
}
foreach (['capacity', 'initialized_count'] as $operation) {
	$source = 'function observe<T>(const buffer<T> &$items):int { return $items->' . $operation
		. '(); } $items buffer<int>; return observe<int>($items);';
	$entry = symbolic_client($source, null);
	$units = (new Lowering_Publication($entry))->finish();
	$body = null;
	foreach ($units as $unit) $body ??= $unit->operations['observe'] ?? null;
	if (!$body || $body->signature->shared->projections() !== []
		|| !array_any($body->instructions, static fn($step): bool => $step instanceof collection_leaf
			&& $step->header_only && $step->uses_buffer() && $step->buffer === null)) {
		throw new \RuntimeException("Header-only $operation acquired an element layout");
	}
}
// A change of physical projection must survive an archive round trip and invalidate the caller.
foreach (['header'=>[], 'vector'=>['d0', 'stride0'], 'hash'=>['d0', 'd1', 'table', 'entry_table']] as $wire => $names) {
	$projection = generic_collection_projection::from($wire);
	$plan = new shared_generic_plan('transfer', [0], 0, false, [], collection: $projection,
		key_snapshot: true, stride: true, entry: true);
	if (array_keys($plan->projections()) !== $names || $plan->convention()[7] !== $wire) {
		throw new \RuntimeException("Incorrect shared operand convention for $wire");
	}
}

// A published field ordinal has one matching descriptor even when a sibling uses the same binder.
$header = (new record_projection())->interface_data();
$header['members'] = ['arg0_0'=>['left'=>[0, 0, false], 'right'=>[1, 0, true]]];
$header['providers'] = [
	'field_arg0_0_0'=>['arg0_0', 'member', 0],
	'field_arg0_0_1'=>['arg0_0', 'member', 1],
];
$loaded = record_projection::installed($header);
if ($loaded->interface_data() !== $header || $loaded->member_provider('arg0_0', 'right') !== 'field_arg0_0_1')
	throw new \RuntimeException('Installed sibling projection lost its ordinal');
foreach ([null, 0, 2] as $wrong) {
	$broken = $header;
	if ($wrong === null) unset($broken['providers']['field_arg0_0_1']);
	else $broken['providers']['field_arg0_0_1'][2] = $wrong;
	try {
		record_projection::installed($broken);
	} catch (\RuntimeException $error) {
		if (!in_array($error->getMessage(), ['Invalid member ordinal', 'Missing member projection'], true)) throw $error;
		continue;
	}
	throw new \RuntimeException('Invalid member projection accepted');
}
echo "Symbolic descriptions passed\n";
