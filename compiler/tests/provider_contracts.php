<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';
require_once __DIR__ . '/../04_analyze/prepare/collection_io.php';
require_once __DIR__ . '/../04_analyze/prepare/authored_roles.php';

/** Prepare the same source declaration with and without a selected SDK origin. */
function provider_vector(bool $selected, string $element = 'int'): type_definition
{
	$types = new type_availability();
	if ($selected) {
		$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
			'operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>true,
		]]], true);
	}
	$frontend = new Source_Frontend();
	$publication = new Symbol_Publication();
	$source = file_get_contents(__DIR__ . '/../../runtime_2/collections/vector.phs');
	if ($source === false) throw new \RuntimeException('Expected the source vector provider');
	$family = $selected ? 'vector' : 'RuntimeVector';
	$files = [
		'vector'=>$frontend->collect(new source_file('vector.phs', $source, flavor::php), $publication,
			$types->with_buffer_operations(true, $selected ? 'vector' : null)),
		'entry'=>$frontend->collect(new source_file('entry.phs', '$items ' . $family . '<' . $element . '>; return 0;', flavor::php),
			$publication, $types),
	];
	$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	return $program->entry->body()->statements[0]->type_def();
}

/** Change one grant without changing the installed declarations or the indexed access roles. */
function callable_provider(?bool $vector, ?bool $hash, bool $source = true): type_availability
{
	$profile = ['native'=>['general:func:cli_arguments'=>'scpp_cli_arguments'], 'role_profile'=>'builders-v5',
		'bindings'=>['vector'=>'RuntimeVector', 'hash'=>'RuntimeHash']];
	foreach (['vector'=>$vector, 'hash'=>$hash] as $family => $grant) {
		$contract = ['operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>true];
		if ($grant !== null) $contract['owned_callable_element'] = $grant;
		$profile['requirements'][$family] = $contract;
	}
	$types = new type_availability();
	if ($source) $types->bind_source_collections($profile, true);
	else $types->bind_standard_collections($profile, true);
	return $types;
}

$missing = callable_provider(null, null);
$denied = callable_provider(false, false);
$vector = callable_provider(true, false);
$hash = callable_provider(false, true);
$both = callable_provider(true, true);
$installed = callable_provider(true, true, false);
foreach ([$missing, $denied, $vector, $hash, $both, $installed] as $provider) {
	if ($provider->uses_source_collection('vector') !== ($provider !== $installed)
		|| $provider->uses_source_collection('buffer') || $provider->allows_source_owned_callable_element('buffer')
		|| $provider->allows_source_owned_callable_element('vector') !== ($provider === $vector || $provider === $both)
		|| $provider->allows_source_owned_callable_element('hash') !== ($provider === $hash || $provider === $both)) {
		throw new \LogicException('An owned callable grant crossed a collection provider boundary');
	}
}
if (!$missing->same_as($denied) || !$vector->same_as(callable_provider(true, false))
	|| $vector->same_as($hash) || $both->same_as($vector)
	|| count(array_unique([$denied->interface_digest, $vector->interface_digest, $hash->interface_digest, $both->interface_digest])) !== 4) {
	throw new \LogicException('The effective owned callable grants must participate in publication identity');
}

$entry = (new Source_Frontend())->prepare(new source_file('weak.phs',
	'class Row { public int $value; } $map weak_hash<Row,string>; return 0;', flavor::php), new entry_target(31));
$weak = $entry->body()->statements[0]->type_def();
foreach ([$weak, type_hash_int64_string::instance()] as $type) {
	$input = new runtime_function('consume', [$type], type_registry::integer(), 'consume', '');
	$output = new runtime_function('produce', [], $type, 'produce', '');
	if ($input->requires_collection_bridge() !== ($type !== $weak) || $output->requires_collection_bridge() !== ($type !== $weak)) {
		throw new \LogicException('A weak map cannot use the ordinary hash bridge');
	}
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$selected = provider_vector(true);
$ordinary = provider_vector(false);
foreach ([$ordinary, $selected] as $provider) {
	if (Physical_Storage::compact_offsets($provider) !== ['items'=>0]
		|| !Physical_Storage::reset_headers($provider, 'items', null, type_registry::integer(), null)
		|| Physical_Storage::reset_headers($provider, 'items', null, type_string::instance(), null)
		|| Element_Provider::initialize($provider) !== ($provider === $selected)
		|| Element_Provider::callback_free_collection_reset($provider) !== ($provider === $selected)) {
		throw new \LogicException('Compact header layout and source reset permission diverged');
	}
}
$placeholder = library_collection::for_identity('vector<int64>');
if (!$placeholder || library_collection::authored($selected) !== $placeholder || library_collection::authored($ordinary) !== null) {
	throw new \LogicException('Only a selected source origin can satisfy an archive identity');
}

$signature = ['parameters'=>[['name'=>'items', 'mode'=>'readonly_reference', 'type'=>'vector<int64>']],
	'result'=>'int64', 'symbol'=>'fn_' . library_function::identity('lib', 'count_items'), 'abi'=>'ordinary-v2'];
foreach ([false, true] as $source) {
	$binding = library_function::installed('lib', 'count_items', $signature, $source);
	if ($binding->parameters[0] !== ($source ? $placeholder : type_vector_int64::instance())
		|| $binding->requires_collection_bridge() !== !$source || $binding->supports_collections(['hash'=>'Dict'])
		|| !$binding->supports_collections(['vector'=>'List'])) {
		throw new \LogicException('Collection provider or bridge requirement changed');
	}
	$bound = $binding->with_collections(static fn() => $selected);
	if ($bound->parameters !== [$selected] || !$bound->is_const_reference(0) || $bound->is_reference(0)
		|| $bound->return_type_def() !== type_registry::integer() || $bound->symbol !== $binding->symbol) {
		throw new \LogicException('Rebinding changed the pinned signature');
	}
	try {
		$binding->with_collections(static fn() => $ordinary);
		throw new \LogicException('Ordinary generic accepted as a provider');
	} catch (\LogicException $error) {
		if ($error->getMessage() !== 'Mismatched standard collection application') throw $error;
	}
	foreach (['vector<int>', 'vector<int64,int64>', 'hash<string>', 'hash<string,int>', 'nullable<uint8>'] as $name) {
		if (library_value::parameter($name, passing_mode::readonly_reference, $source) !== null) {
			throw new \LogicException("Unpublished archive input $name");
		}
	}
}

// A callback's row is rebound with the same provider and argument checks as an ordinary input.
$role = 'regex\callback_scalar';
$callback = library_function::installed('runtime-regex', $role, [
	'parameters'=>[
		['name'=>'pattern', 'mode'=>'readonly_reference', 'type'=>'string'],
		['name'=>'callback', 'mode'=>'readonly_reference', 'type'=>Library_Regex_Callback::NUMBERED],
		['name'=>'subject', 'mode'=>'readonly_reference', 'type'=>'string'],
		['name'=>'limit', 'mode'=>'value', 'type'=>'int64'],
		['name'=>'count', 'mode'=>'reference', 'type'=>'int64'],
		['name'=>'flags', 'mode'=>'value', 'type'=>'int64'],
	],
	'result'=>library_value::sentinel_text->value, 'symbol'=>'fn_' . library_function::identity('runtime-regex', $role), 'abi'=>'ordinary-v2',
], true);
$texts = provider_vector(true, 'string');
$bound = $callback->with_collections(static fn() => $texts);
if ($bound->parameters[1] !== Library_Regex_Callback::type($texts)) throw new \LogicException('Unbound Regex callback row');
foreach ([$selected, provider_vector(false, 'string')] as $wrong) {
	try {
		$callback->with_collections(static fn() => $wrong);
		throw new \LogicException('Unqualified Regex callback row accepted');
	} catch (\LogicException $error) {
		if ($error->getMessage() !== 'Mismatched standard collection application') throw $error;
	}
}

$first = (new ast_record_declaration('First', null, [], 0, 1, kind: record_kind::class_type))->definition;
$second = (new ast_record_declaration('Second', null, [], 0, 1, kind: record_kind::class_type))->definition;
$union = new class_union_type_definition($first, $second, $first->required);
$intersection = new intersection_type_definition($first->required, $second->required);
foreach ([
	[$first->required, true, true], [$first->shared, true, false], [$union, false, false], [$intersection, false, false],
	[$first->weak, false, false], [$first->unique(), false, false], [type_string::instance(), true, false],
	[type_int64::instance(), true, false], [type_bool::instance(), false, false],
] as [$value, $presence, $lookup]) {
	foreach ([application_hash_type::class, application_appendable_hash_type::class] as $factory) {
		$map = new $factory($value, type_int64::instance());
		if ($map->supports_indexed_presence() !== $presence || ($map->shared_lookup_function() !== null) !== $lookup) {
			throw new \RuntimeException("Wrong hash operation grant for $value->name");
		}
	}
	$observer = type_registry::application_collection('weak_key_map', type_bool::instance(), $value);
	if (($observer !== null) !== $lookup) throw new \RuntimeException("Wrong observer key grant for $value->name");
}

echo "Provider contract checks passed\n";
