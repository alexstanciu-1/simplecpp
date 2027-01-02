<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../types/library_record.php';
require_once __DIR__ . '/../05_backend/lowering/requirements.php';
require_once __DIR__ . '/../04_analyze/prepare/collection_io.php';
require_once __DIR__ . '/../04_analyze/prepare/authored_roles.php';

/** Collect a genuine provider with the requested source or archive identity. */
function prepare_provider(string $source, type_availability $types): prepared_program
{
	$frontend = new Source_Frontend();
	$publication = new Symbol_Publication();
	$files = [
		'provider'=>$frontend->collect(new source_file('vector.phs', $source, flavor::php), $publication, $types),
		'entry'=>$frontend->collect(new source_file('main.phs', 'return 0;', flavor::php), $publication, new type_availability()),
	];
	return Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
}

/** The imported name, methods, projections and standard profile remain identical across both modules. */
function check_archive(string $owner, ?string $standard): void
{
	$types = (new type_availability())->with_library($owner, []);
	$source = file_get_contents(__DIR__ . '/../../runtime_2/collections/vector.phs');
	$program = prepare_provider('export ' . $source, $types->with_buffer_operations());
	$row = Library_Record::headers($program)['RuntimeVector'];
	$entry = new module('main', __DIR__);
	$session = new compilation_session(['main'=>$entry], $entry);
	$session->configure_library(null, [], [], ['RuntimeVector'=>[$owner, $row]]);
	// Only the matching archive owner may grant access to this Runtime 2 projection.
	$profile = [
		'bindings'=>['vector'=>'RuntimeVector'],
		'requirements'=>['vector'=>[
			'operations'=>[
				'compact'=>['void', 'int'], 'capacity'=>['int'], 'has'=>['bool', 'int'],
				'reserve'=>['void', 'int'], 'clear'=>['void'], 'resize'=>['void', 'int', 0], 'remove'=>['bool', 'int'],
			],
			'projection'=>['values'=>'items', 'position'=>'index', 'fresh_append'=>true],
			'element_access'=>true, 'writable_iteration'=>true,
		]],
		'role_profile'=>'builders-v5', 'native'=>['general:func:cli_arguments'=>'scpp_cli_arguments'],
	];
	$session->type_availability->bind_standard_collections($profile, false);
	$files = Library_Record::collect($session);
	$family = reset($files)->declaration_nodes[0];
	$access = Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::WRITABLE_ITERATION;
	if ($family->standard_family !== $standard || ($family->role_mask & $access) !== ($standard ? $access : 0)) {
		throw new \RuntimeException("Wrong archive grants for $owner");
	}
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
check_archive('collections', 'vector');
check_archive('other', null);

$types = new type_availability();
$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
	'operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>true,
]]], true);
// Identical buffer permissions can belong to distinct source units.
$vector = $types->with_buffer_operations(true, 'vector');
if (!$vector->same_as($types->with_buffer_operations(true, 'vector'))
	|| $vector->same_as($types->with_buffer_operations(true, 'hash'))
	|| $vector->same_as($types->with_buffer_operations(true))
	|| $vector->same_as($vector->with_sparse_cursor())) {
	throw new \RuntimeException('Incremental availability lost the source family or sparse grant');
}
$archive = new type_availability();
$field = clone $archive;
$field->bind_archive_vector_field($types);
$again = clone $field;
$again->bind_archive_vector_field($types);
if ($field->same_as($archive) || !$field->same_as($again)) {
	throw new \RuntimeException('Archive field binding must be distinct and idempotent');
}

$publisher = (new type_availability())->with_library('runtime-io', []);
$handles = [
	'io_host_stream_open'=>['acquire', ['StreamState'=>['unit'=>'stream.phs', 'field'=>'token', 'method'=>'acquire']]],
	'io_host_stream_close'=>['close', ['StreamState'=>['unit'=>'stream.phs', 'field'=>'token', 'method'=>'close']]],
];
$stream = clone $publisher;
$stream->bind_runtime_io_stream_owner($handles);
$partial = clone $publisher;
$partial->bind_runtime_io_stream_owner(['io_host_stream_open'=>$handles['io_host_stream_open']]);
if ($stream->same_as($partial)) throw new \RuntimeException('Stream handle grants must distinguish library owners');
$unix = clone $stream;
$unix->bind_runtime_unix_endpoints();
$second = clone $publisher;
$second->bind_runtime_io_stream_owner($handles);
$second->bind_runtime_unix_endpoints();
if ($publisher->same_as($stream) || $stream->same_as($unix) || !$unix->same_as($second)) {
	throw new \RuntimeException('Stream and Unix grants must distinguish equivalent library owners');
}

$source = file_get_contents(__DIR__ . '/../../runtime_2/collections/vector.phs');
prepare_provider($source, $types->with_buffer_operations(true, 'vector'));
try {
	prepare_provider(str_replace(', IndexReplaceable<T,int>', '', $source), $types->with_buffer_operations(true, 'vector'));
	throw new \RuntimeException('A replace method alone granted IndexReplaceable');
}
catch (diagnostic $error) {
	if (!str_contains($error->getMessage(), 'Invalid source collection contract: vector')) throw $error;
}

$binders = ['Item', 'Key'];
$roles = ['Map'=>$binders, 'IndexInsertable'=>$binders, 'IndexReplaceable'=>$binders];
if (Collection_Roles::missing_standard_role('hash', $binders, $roles) !== null) throw new \RuntimeException('Lost map roles');
foreach ($roles as $name => $args) {
	if (Collection_Roles::missing_standard_role('hash', $binders, [$name=>array_reverse($args)] + $roles) !== $name) {
		throw new \RuntimeException("Accepted reversed arguments for $name");
	}
}

foreach (library_constraint_profile::cases() as $profile) {
	$allowed = match ($profile) {
		library_constraint_profile::ordinary => ['Integer', 'Element'],
		library_constraint_profile::tagged => ['Integer', 'Element', 'Copyable'],
		library_constraint_profile::record => ['Integer', 'Element', 'HashKey'],
	};
	foreach (Generic_Capabilities::FLAGS as $name => $flag) {
		$admits = in_array($name, $allowed, true);
		if ($profile->flags($name) !== ($admits ? $flag : null) || $profile->constraint($flag) !== ($admits ? $name : null)) {
			throw new \RuntimeException("Wrong archive constraint for $name");
		}
	}
	if ($profile->constraint(Generic_Capabilities::IMPLICIT_ELEMENT) !== 'Element'
		|| $profile->constraint(Generic_Capabilities::closure(Generic_Capabilities::INTEGER)) !== null) {
		throw new \RuntimeException('Archive constraints must encode a single declared promise');
	}
}
echo "Physical roles passed\n";
