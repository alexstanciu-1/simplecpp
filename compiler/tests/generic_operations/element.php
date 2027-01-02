<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/lowering/scalars.php';

/** Prepare the same generic and concrete reads with each vector origin. */
function vector_provider(string $origin, int $grants = 0): type_definition
{
	$types = new type_availability();
	$name = $origin === 'source' ? 'RuntimeVector' : 'vector';
	if ($origin === 'hybrid') {
		$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
			'operations'=>[], 'projection'=>['values'=>'items'],
			'element_access'=>(bool)($grants & Generic_Capabilities::ELEMENT_ACCESS),
			'writable_iteration'=>(bool)($grants & Generic_Capabilities::WRITABLE_ITERATION),
		]]], true);
	}
	$frontend = new Source_Frontend();
	$publication = new Symbol_Publication();
	$files = [];
	if ($origin !== 'metadata') {
		$source = file_get_contents(__DIR__ . '/../../../runtime_2/collections/vector.phs');
		$files['vector'] = $frontend->collect(new source_file('vector.phs', $source, flavor::php), $publication,
			$types->with_buffer_operations(true, $origin === 'hybrid' ? 'vector' : null));
	}
	$body = 'function accept<T>(const T &$x):int where T:Element {return 1;} $v ' . $name . '<int>; '
		. 'return accept<' . $name . '<int>>($v) + count($v);';
	$files['entry'] = $frontend->collect(new source_file('entry.phs', $body, flavor::php), $publication, $types);
	$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	return $program->entry->body()->statements[0]->type_def();
}

/** Withdraw each lifetime obligation from the actual provider's proof, preserving the original declaration. */
function check_element(string $origin, type_definition $type): void
{
	$contract = Collection_Roles::contract($type);
	$route = $origin === 'metadata' ? collection_dispatch::intrinsic : collection_dispatch::method;
	if ($contract?->dispatch !== $route || $contract->key !== type_registry::integer()
		|| $contract->element !== type_registry::integer() || !$contract->supports(collection_operation::positional)
		|| !$contract->supports(collection_operation::replace) || !$contract->supports(collection_operation::append)
		|| $contract->supports(collection_operation::keyed) || $contract->supports(collection_operation::insert)) {
		throw new \RuntimeException("Different public list contract for $origin");
	}
	$life = Physical_Storage::lifetime($type);
	if (!$type->supports_all(Generic_Capabilities::ELEMENT) || !$life || !Generic_Capabilities::element_storage($type, $life)
		|| !Element_Provider::borrow($type) || Element_Provider::fixed_slot($type) !== ($origin === 'metadata')
		|| Element_Provider::range($type) !== ($origin !== 'metadata')) {
		throw new \RuntimeException("Unexpected Element admission or transport for $origin");
	}
	$facts = $type->storage_facts();
	foreach ([
		'storage'=>Value_Storage::STORABLE,
		'acquisition'=>Value_Storage::COPY,
		'relocation'=>Value_Storage::MOVE_CONSTRUCT,
		'destruction'=>Value_Storage::DESTROY,
		'replacement'=>Value_Storage::MOVE_ASSIGN | Value_Storage::REPLACEMENT,
	] as $operation => $mask) {
		if (Generic_Capabilities::element_storage($type, new physical_lifetime($facts & ~$mask))) {
			throw new \RuntimeException("$origin retained Element without $operation");
		}
	}
	if (Generic_Capabilities::element_storage($type, new physical_lifetime($facts, retirement: false))
		|| Generic_Capabilities::element_storage($type, new physical_lifetime($facts, transferable: false))
		|| !Generic_Capabilities::element_storage($type, $life)) {
		throw new \RuntimeException("Incorrect retirement or transfer evidence for $origin");
	}
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
check_element('metadata', vector_provider('metadata'));
check_element('source', vector_provider('source'));
$access = Generic_Capabilities::ELEMENT_ACCESS;
$iteration = Generic_Capabilities::WRITABLE_ITERATION;
$both = $access | $iteration;
foreach ([$both, $access, $iteration, $both] as $grants) {
	$type = vector_provider('hybrid', $grants);
	check_element('hybrid', $type);
	$contract = Collection_Roles::contract($type);
	if ((Generic_Capabilities::observations($type) & $both) !== $grants
		|| $contract->allows_element_access() !== (bool)($grants & $access)
		|| $contract->allows_writable_iteration() !== (bool)($grants & $iteration)) {
		throw new \RuntimeException("Independent hybrid grants changed for mask $grants");
	}
}

// A copy-only descriptor cannot supply an Element slot, including through a retained collection.
$copy = new generic_parameter_type('T', Generic_Capabilities::COPY);
foreach ([$copy, type_registry::application_collection('vector', $copy, null)] as $type) {
	if (!$type->supports_value_copy() || Generic_Capabilities::supports_element($type) || Element_Provider::borrow($type)
		|| Element_Provider::fixed_slot($type) || Element_Provider::projection($type) || Element_Provider::range($type)) {
		throw new \RuntimeException("Copyable supplied an Element provider for $type->name");
	}
}

$source = <<<'PHS'
function relay<T>(T $x):T where T:Copyable {return $x;}
function outer<U>(U $x):U where U:Copyable {return relay<U>($x);}
echo outer<int>(7),outer<string>("ok");
return 8;
PHS;
$entry = (new Source_Frontend())->prepare(new source_file('copy.phs', $source, flavor::php), new entry_target(31));
$unit = (new Lowering_Publication($entry))->finish()[''];
$names = array_keys($unit->algorithms);
sort($names);
if ($names !== ['outer', 'relay']) throw new \RuntimeException('Expected both shared Copyable algorithms');
