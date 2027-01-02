<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/04_analyze/prepare/collection_io.php';
require_once $compiler . '/04_analyze/prepare/authored_roles.php';

/** A rejected SDK publication must identify the violated contract.
 * @param array<string,mixed> $profile */
function reject_collection_profile(array $profile /** array<string,mixed> */, string $reason, bool $legacy = true): void
{
	try {
		Collection_IO::profile($profile, $legacy);
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== $reason) throw $error;
		return;
	}
	throw new \RuntimeException("Expected SDK rejection for $reason");
}

$arguments = 'general:func:cli_arguments';
$producer = [$arguments=>'scpp_cli_arguments'];
$join = 'overload:2:vector<string>:php:func:implode';
$profile = ['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
	'operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>false,
]], 'role_profile'=>'collections-v3', 'native'=>$producer];

// A source provider can grant address access independently of writable traversal and native exports.
$source = new type_availability();
$source->bind_source_collections($profile, true);
if (!$source->uses_source_collection('vector') || $source->collection_access['vector'] !== Generic_Capabilities::ELEMENT_ACCESS
	|| $source->collection_io || $source->authored_aliases) throw new \RuntimeException('Source publication leaked SDK roles');

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$frontend = new Source_Frontend();
$publication = new Symbol_Publication();
$vector = file_get_contents(dirname($compiler) . '/runtime_2/collections/vector.phs');
$files = [
	'vector'=>$frontend->collect(new source_file('vector.phs', $vector, flavor::php), $publication,
		$source->with_buffer_operations(true, 'vector')),
	'entry'=>$frontend->collect(new source_file('main.phs', '$v vector<string>; $w vector<int>; return 0;', flavor::php),
		$publication, $source),
];
$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
[$text, $word] = $program->entry->body()->statements;
$strings = $text->type_def();
$integers = $word->type_def();
if (!Collection_Roles::standard($strings, Generic_Capabilities::ELEMENT_ACCESS)
	|| Collection_Roles::standard($strings, Generic_Capabilities::WRITABLE_ITERATION)) {
	throw new \RuntimeException('Authored vector changed the selected access grants');
}

// The identical source with ordinary buffer permissions has public replacement, but no private projection.
$plain = new type_availability();
$unbound = [
	'vector'=>$frontend->collect(new source_file('vector.phs', $vector, flavor::php), null, $plain->with_buffer_operations(true)),
	'entry'=>$frontend->collect(new source_file('copy.phs', '$v RuntimeVector<int>; return 0;', flavor::php), null, $plain),
];
$program = Program_Preparation::prepare('entry', $unbound, new entry_target(31));
$ordinary = $program->entry->body()->statements[0]->type_def();
if (!Collection_Roles::contract($ordinary)?->supports(collection_operation::replace)
	|| Collection_Roles::inline_write($ordinary, type_registry::integer(), $source)) {
	throw new \RuntimeException('Public replacement granted access to an unselected owner');
}

// A provider publishes both permissions together. Rebinding cannot accumulate grants from a previous publication.
$copy = clone $integers->application->origin;
$copy->bind_collection('vector', Generic_Capabilities::WRITABLE_ITERATION);
if (($copy->role_mask & Generic_Capabilities::ELEMENT_ACCESS) || !($copy->role_mask & Generic_Capabilities::WRITABLE_ITERATION)
	|| !($copy->role_mask & Generic_Capabilities::REPLACE)) throw new \RuntimeException('Stale or lost collection grants');
$copy->bind_collection(null, Generic_Capabilities::ELEMENT_ACCESS);
if ($copy->role_mask & (Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::WRITABLE_ITERATION))
	throw new \RuntimeException('An unbound owner inherited private grants');

// Retain the selected provider while replacing the consumer profile. The same field and payload still fit.
$entry = 'struct Slot {public int $n;} $v vector<Slot>; $v[0]->n=1; return 0;';
$owner = $files['vector'];
$previous = null;
foreach ([true, false, true] as $grant) {
	$selected = $profile;
	$selected['requirements']['vector']['element_access'] = $grant;
	$selected['requirements']['vector']['writable_iteration'] = !$grant;
	$consumer = new type_availability();
	$consumer->bind_source_collections($selected, true);
	$outcomes = [];
	foreach ([true, false] as $retained) {
		$provider = $retained ? $owner : $frontend->collect(new source_file('vector.phs', $vector, flavor::php),
			null, $source->with_buffer_operations(true, 'vector'));
		$files = ['vector'=>$provider, 'entry'=>$frontend->collect(new source_file('edit.phs', $entry, flavor::php), null, $consumer)];
		$symbols = Symbol_Publication::completed($files, $retained ? $previous : null);
		if ($retained) $previous = $symbols;
		try {
			$prepared = Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols);
		} catch (diagnostic|diagnostic_group $error) {
			if ($grant || !str_contains($error->getMessage(), 'Indexed field write requires scoped element access and replacement')) throw $error;
			$outcomes[] = $error->getMessage();
			continue;
		}
		if (!$grant) throw new \RuntimeException('Writable iteration supplied a withdrawn indexed address');
		$bound = $prepared->entry->body()->statements[0]->type_def();
		if (!Collection_Roles::inline_write($bound, $bound->standard_arguments()->collection_element(), $consumer))
			throw new \RuntimeException('Repaired projection did not recover');
		$outcomes[] = $bound->diagnostic_name();
	}
	if ($outcomes[0] !== $outcomes[1]) throw new \RuntimeException('Stale projection after publication change');
}
$other = new type_availability();
$other->bind_source_collections(['bindings'=>['vector'=>'OtherVector']] + $profile, true);
$different = new type_availability();
$alternate = $profile;
$alternate['requirements']['vector']['projection']['values'] = 'other_items';
$different->bind_source_collections($alternate, true);
if (Collection_Roles::inline_write($integers, type_registry::integer(), $different)
	|| Collection_Roles::inline_write($integers, type_registry::integer(), $other)
	|| Collection_Roles::inline_write($strings, type_registry::integer(), $source)) {
	throw new \RuntimeException('A different owner or element supplied a projection');
}

// An observer must remain read-only after following calls on the same receiver.
$observed = $profile['requirements'];
$observed['vector']['operations'] = ['capacity'=>['int']];
$observed['vector']['projection']['observe'] = ['capacity'];
foreach ([null, '$this->items->clear()', '$this->clear()', null] as $mutation) {
	$types = new type_availability();
	$types->bind_source_collections(['bindings'=>$profile['bindings'], 'requirements'=>$observed], false);
	$text = $mutation === null ? $vector : str_replace('return $this->items->capacity();', $mutation . '; return 0;', $vector);
	$frontend = new Source_Frontend();
	$symbols = new Symbol_Publication();
	$files = [
		'vector'=>$frontend->collect(new source_file('vector.phs', $text, flavor::php), $symbols, $types->with_buffer_operations(true, 'vector')),
		'entry'=>$frontend->collect(new source_file('entry.phs', '$v vector<int>=[];return $v->capacity();', flavor::php), $symbols, $types),
	];
	try {
		Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols->publish($files));
	} catch (diagnostic|diagnostic_group $error) {
		if ($mutation === null || !str_contains($error->getMessage(), 'Expected a read-only collection operation')) throw $error;
		continue;
	}
	if ($mutation !== null) throw new \RuntimeException("Accepted mutating observer $mutation");
}

$cli = runtime_functions::resolve($arguments);
if ($cli instanceof runtime_factory) {
	// A standalone Runtime 2 catalog supplies the argument factory without the SDK overload group.
	reject_collection_profile($profile, 'Invalid collection ABI operation');
	echo "Source collection publication passed\n";
	return;
}
[$binding, $arity] = runtime_overloads::published_variant($join);
$native = $producer + [$join=>'scpp_join'];
$operations = Collection_IO::operations($native);
if ($operations !== [$cli->role_key()=>[0=>'scpp_cli_arguments'], $binding->role_key()=>[2=>'scpp_join']]) {
	throw new \RuntimeException('Explicit publication widened the selected overload');
}
reject_collection_profile(['native'=>$producer], 'Incomplete collection ABI');
reject_collection_profile(['native'=>[$join=>'scpp_join']], 'Incomplete collection ABI');
reject_collection_profile(['native'=>$producer + [$join=>'invalid.symbol']], 'Invalid collection ABI operation');
reject_collection_profile(['native'=>$producer + [$join=>'scpp_cli_arguments']], 'Incompatible collection ABI signature');
reject_collection_profile(['native'=>$native + ['php:func:implode'=>'other_join']], 'Incompatible collection ABI signature');
reject_collection_profile(['native'=>$native], 'Unexpected native SDK field operation', false);
foreach ([$join, 'php:func:implode'] as $key) {
	reject_collection_profile(['native'=>$producer + [$key=>'scpp_join']] + $profile, "Conflicting SDK field provider: $join");
}

// Withdrawing an authored alias must not restore the native namesake, even if its export remains installed.
$names = Authored_Roles::catalog('collections-v3')[$join];
$name = 'fields\\' . $names[0];
$export = library_function::installed('runtime-fields', $name, [
	'parameters'=>[['name'=>'separator', 'mode'=>'readonly_reference', 'type'=>'string'],
		['name'=>'values', 'mode'=>'readonly_reference', 'type'=>'vector<string>']],
	'result'=>'string', 'symbol'=>'fn_' . library_function::identity('runtime-fields', $name), 'abi'=>'managed-v1',
]);
$imports = (new type_availability())->with_library(null, ['func:' . $name=>$export]);
$active = clone $imports;
$active->bind_standard_collections(['aliases'=>[$join=>$names]] + $profile, true);
$withdrawn = clone $imports;
$withdrawn->bind_standard_collections($profile, true);
if (!Collection_IO::published($binding, $active, $arity) || Collection_IO::published($binding, $active, $arity - 1)
	|| Collection_IO::published($binding, $withdrawn) || !Collection_IO::published($cli, $withdrawn, 0)
	|| $active->same_as($withdrawn) || $active->interface_digest === $withdrawn->interface_digest) {
	throw new \RuntimeException('Authored publication lost its role, arity or generation identity');
}
$group = runtime_functions::resolve('php:func:implode');
if (Collection_IO::select($strings, $group, $arity, $active) !== $binding
	|| Collection_IO::select($integers, $group, $arity, $active) !== null
	|| Collection_IO::select($strings, $group, $arity, $withdrawn) !== null
	|| Collection_IO::select($strings, $group, $arity, $source) !== null) {
	throw new \RuntimeException('Published overload escaped its exact application or provider');
}

echo "Collection ABI and authored publication passed\n";
