<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';

/** Prepare the same source declaration with and without a selected SDK origin. */
function provider_vector(bool $selected): type_definition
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
		'entry'=>$frontend->collect(new source_file('entry.phs', '$items ' . $family . '<int>; return 0;', flavor::php),
			$publication, $types),
	];
	$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	return $program->entry->body()->statements[0]->type_def();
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
