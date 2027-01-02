<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';
require_once __DIR__ . '/../04_analyze/prepare/selector.php';

/** Hold the declaration and buffer permissions constant while varying the standard family binding. */
function check_owner_initialization(bool $standard): void
{
	$types = new type_availability();
	if ($standard) {
		$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
			'operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>true,
		]]], true);
	}
	$frontend = new Source_Frontend();
	$publication = new Symbol_Publication();
	$source = file_get_contents(__DIR__ . '/../../runtime_2/collections/vector.phs');
	$client = 'class Subject { public int $n; } ' . ($standard ? '$values vector<int> = []; $owners vector<Subject>;'
		: '$values RuntimeVector<int>; $owners RuntimeVector<Subject>;');
	$files = [
		'vector'=>$frontend->collect(new source_file('vector.phs', $source, flavor::php), $publication,
			$types->with_buffer_operations(true, $standard ? 'vector' : null)),
		'entry'=>$frontend->collect(new source_file('entry.phs', $client . ' return 0;', flavor::php), $publication, $types),
	];
	$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	$type = $program->entry->body()->statements[0]->type_def();
	$owners = $program->entry->body()->statements[1]->type_def();
	foreach (['append', 'replace'] as $name) {
		$method = $type->declaration->generic_origin->method($name)->shared_body;
		if (!Last_Use_Transfer::terminal_buffer_write($method->body())) {
			throw new \RuntimeException("Missing terminal buffer write for $name");
		}
	}
	$projection = Preparation::structural_collection($type, $files['entry']);
	if (($projection !== null) !== $standard || ($projection && $projection->element !== type_registry::integer())) {
		throw new \RuntimeException('A matching header cannot authorize structural observation');
	}
	$reserved = $standard && isset(type_registry::NULLABLE_STORAGE['nullable_vector']);
	if (Element_Provider::nullable_reserved_element($type->nullable_type()) !== $reserved
		|| !Collection_Roles::mask($type) || !Physical_Storage::compact_header($type->declaration->fields['items']->type_def(), type_int64::instance())
		|| Physical_Storage::owner_offsets($type) !== ($standard ? ['items'=>0] : null)
		|| Element_Provider::initialize($type) !== $standard || Element_Provider::callback_free_collection_reset($type) !== $standard
		|| Element_Provider::shared_collection_reset($owners) !== $standard) {
		throw new \RuntimeException('Compact owner initialization requires a standard family binding');
	}
}

/** All these types have compact owners. Only the published reset profiles authorize retirement. */
function check_collection_reset(): void
{
	$types = new type_availability(['runtime-numeric'], true);
	$common = ['operations'=>[], 'element_access'=>true, 'writable_iteration'=>true];
	$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector', 'hash'=>'RuntimeHash'], 'requirements'=>[
		'vector'=>$common + ['projection'=>['values'=>'items']],
		'hash'=>$common + ['projection'=>['values'=>'values', 'keys'=>'keys', 'ordinal'=>'runtime_hash_next_index']],
	]], true);
	$frontend = new Source_Frontend();
	$publication = new Symbol_Publication();
	$files = [];
	foreach (['vector', 'hash'] as $family) {
		$source = file_get_contents(__DIR__ . "/../../runtime_2/collections/$family.phs");
		$files[$family] = $frontend->collect(new source_file("$family.phs", $source, flavor::php), $publication,
			$types->with_buffer_operations(true, $family));
	}
	$client = <<<'PHS'
		class Item { public int $n; }
		data struct Row { public ?string $name; }
		data struct Fields { public vector<int> $list; public hash<int,string> $map; }
		struct Drop { public int $x; public function __destruct() { echo "D"; } }
		PHS;
	$shared = [
		'vector<Item>', 'hash<Item,string>', 'hash<Item,uint32>', 'hash<string,Item>',
		'hash<weak<Item>,uint32>', 'weak_hash<Item,uint32>', 'hash<hash<Item,string>,string>',
		'hash<hash<Item,uint64>,string>', 'hash<hash<Item,string>,uint32>',
	];
	$composed = ['hash<Row,string>', 'vector<vector<int>>', 'vector<vector<string>>', 'vector<?int>'];
	$denied = [
		'hash<Item,int>', 'hash<int,Item>', 'weak_hash<Item,string>', 'hash<hash<Item,uint64>,uint32>',
		'hash<Row,int>', 'vector<vector<uint32>>', 'vector<Drop>',
	];
	$cases = [...$shared, ...$composed, ...$denied];
	foreach ($cases as $index => $shape) $client .= " \$v$index $shape;";
	$files['entry'] = $frontend->collect(new source_file('entry.phs', $client . ' $probe Fields; return 0;', flavor::php), $publication, $types);
	$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	$fields = $program->entry->body()->statements[count($cases)]->type_def()->declaration->fields;
	if (selector_sequence_element($fields['list'], false) !== null
		|| selector_sequence_element($fields['list'], true) !== type_registry::integer()
		|| selector_sequence_element($fields['map'], true) !== null) {
		throw new \RuntimeException('Only a projected positional provider exposes selector elements');
	}
	foreach ($cases as $index => $shape) {
		$type = $program->entry->body()->statements[$index]->type_def();
		if (!Element_Provider::initialize($type) || Element_Provider::shared_collection_reset($type) !== in_array($shape, $shared, true)
			|| Element_Provider::callback_free_collection_reset($type) !== in_array($shape, $composed, true)) {
			throw new \RuntimeException("Unexpected reset eligibility for $shape");
		}
	}
}

/** The source-only sparse layouts cannot cross the installed cursor boundary. */
function check_sparse_profiles(): void
{
	$types = (new type_availability())->with_buffer_operations()->with_sparse_cursor();
	$publication = new Symbol_Publication();
	$source = 'data struct SparseProbe<V,K> where K:HashKey { private V $value; private K $key; }';
	$file = (new Source_Frontend())->collect(new source_file('cursor.phs', $source, flavor::php), $publication, $types);
	$family = $file->declaration_nodes[0];
	$symbol = $publication->publish(['cursor'=>$file])->entry($family->symbol_key());
	$dependencies = new Dependency_Watches();
	$int = type_registry::integer();
	$text = type_string::instance();
	foreach ([false, true] as $installed) {
		if ($installed) $family->install(['at'=>new shared_generic_plan('at', [1], 0, false, [])]);
		foreach ([[[$int, $int], true], [[$text, $int], !$installed], [[$text, $text], !$installed], [[$int, $text], false]] as [$arguments, $allowed]) {
			try {
				$type = $family->specialize($arguments, $symbol, $dependencies);
				if (!$allowed || Collection_Roles::sparse_cursor($type)) throw new \RuntimeException('Unqualified sparse layout');
			}
			catch (diagnostic $error) {
				if ($allowed || !str_contains($error->getMessage(), $installed ? 'Sparse cursor provider' : 'Sparse source provider')) throw $error;
			}
		}
	}
}

/** An unsigned byte is a qualified map key and vector element, but not a reserved map value. */
function check_reserved_profiles(): void
{
	$byte = type_uint8::instance();
	$text = type_string::instance();
	if (!Collection_Transport::matches('nullable_reserved', 'positions', $byte)
		|| Collection_Transport::matches('nullable_reserved', 'positions', type_uint32::instance())
		|| !Collection_Transport::matches('nullable_reserved', 'entries', $text, $byte)
		|| Collection_Transport::matches('nullable_reserved', 'entries', $byte, $text)) {
		throw new \RuntimeException('Unexpected nullable owner transport');
	}
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
	struct Large { public int $a; public int $b; public int $c; public int $d; }
	struct Tiny { public uint8 $a; public uint8 $b; public uint8 $c; public uint8 $d; }
	struct Small { public int $a; public int $b; public int $c; }
	struct NeedsArg { public int $n; public function __construct(int $n) { $this->n = $n; } }
	struct json_document { private shared<Large> $owner; }
	function keep<T>(const T &$value):T where T: Element { return $value; }
	$large Large;
	$copy Large = keep<Large>($large);
	$buffer buffer<Large>;
	$buffer->grow_to(1);
	$buffer->construct_next($large);
	$arg NeedsArg = new NeedsArg(3);
	$again NeedsArg = $arg;
	$last NeedsArg = move($again);
	return 0;
	PHS;
// The native JSON profile reserves the SDK name before record preparation.
$local_name = type_registry::resolve('json_document') === null ? 'json_document' : 'LocalDocument';
$source = str_replace('json_document', $local_name, $source);
$entry = (new Source_Frontend())->prepare(new source_file('qualification.phs', $source, flavor::php), new entry_target(31));
$types = [];
foreach ($entry->file->declaration_nodes as $decl) {
	if ($decl instanceof ast_record_declaration) $types[$decl->short_name] = $decl->definition;
}

$large = $types['Large'];
$small = $types['Small'];
$tiny = $types['Tiny'];
if (!Physical_Storage::fits_snapshot($tiny, 4) || Element_Provider::fixed_slot($tiny)
	|| !Element_Provider::borrow($tiny) || !Element_Provider::projection($tiny)) {
	throw new \RuntimeException('Four compact fields fit the scratch bytes but lack a fixed transport recipe');
}
if (!Generic_Capabilities::supports_element($large) || !Element_Provider::borrow($large)
	|| !Element_Provider::projection($large) || !Element_Provider::range($large)
	|| Element_Provider::fixed_slot($large) || Physical_Storage::fits_snapshot($large)
	|| !Physical_Storage::fits_snapshot($large, 32) || Physical_Storage::fits_snapshot($large, 31)
	|| !Element_Provider::fixed_slot($small) || !Physical_Storage::fits_snapshot($small, 24)) {
	throw new \RuntimeException('A 32-byte borrow and a 24-byte fixed slot have different limits');
}

if (!Element_Provider::writable_leaf(type_int16::instance()) || Physical_Storage::exact_field_address(type_int16::instance())
	|| !Physical_Storage::exact_field_address(type_uint8::instance()) || !Generic_Requirements::copies([$small], null)
	|| Generic_Requirements::copies([$small, $large], null)) {
	throw new \RuntimeException('Replacement does not guarantee a direct address or storage for a staged copy');
}

// Each independent record temporary may need seven bytes of alignment padding.
$count = intdiv(Generic_Capabilities::FRAME_BYTES, 32 + 7);
if (!Physical_Storage::fits_record($large, $count) || Physical_Storage::fits_record($large, $count + 1)
	|| !Generic_Requirements::copies([$large], $count - 2) || Generic_Requirements::copies([$large], $count - 1)) {
	throw new \RuntimeException('Staged copies exceeded their frame budget');
}

$plan = new shared_generic_plan('transfer', [0], 0, true, [], snapshots: 2);
$fits = new buffer_type_definition(type_uint8::instance(), false, 1000);
$too_wide = new buffer_type_definition(type_uint8::instance(), false, 1024);
if (!$plan->frame->fits_inline_argument($fits) || $plan->frame->fits_inline_argument($too_wide)) {
	throw new \RuntimeException('Two simultaneous inline owners must fit the shared frame');
}
$fixed = clone $plan;
$plan->frame->stage();
if (!$plan->frame->fits_inline_argument($too_wide)) throw new \RuntimeException('A staged copy still consumed fixed frame storage');

$relay = new shared_generic_plan('relay', [0], 0, true, [], snapshots: 3);
$relay->frame->stage();
$local_limit = $relay->frame->local_limit;
$plan->inherit_contract($fixed);
$relay->inherit_contract($plan);
if ($relay->frame->local_limit !== $local_limit || $relay->frame->descriptor_limit() !== $fixed->frame->descriptor_limit()
	|| !$relay->frame->fits_inline_argument($fits) || $relay->frame->fits_inline_argument($too_wide) || $relay->inherit_contract($plan)) {
	throw new \RuntimeException('A staged relay lost its transitive frame limit or failed to converge');
}

$optional = $large->nullable_type();
$vector = type_vector_int64::instance();
if (!Element_Provider::range($optional) || Element_Provider::projection($optional)
	|| Element_Provider::range($vector) || !Element_Provider::projection($vector)
	|| Physical_Storage::exact_member(type_int16::instance()) || !Physical_Storage::exact_member(type_uint8::instance())) {
	throw new \RuntimeException('Range, value projection and exact field storage were conflated');
}

// A forwarded descriptor has the same address and slot conventions with either promise.
foreach ([Generic_Capabilities::COPY, Generic_Capabilities::ELEMENT] as $promise) {
	$parameter = new generic_parameter_type('T', $promise);
	$granted = $promise === Generic_Capabilities::ELEMENT;
	if (!Physical_Storage::element_address($parameter) || !Physical_Storage::fixed_element($parameter)
		|| Physical_Storage::lifetime($parameter) !== null || Element_Provider::borrow($parameter) !== $granted
		|| Element_Provider::fixed_slot($parameter) !== $granted || Element_Provider::range($parameter) !== $granted) {
		throw new \RuntimeException('A symbolic slot changed the declared Element promise');
	}
}

$facts = $small->storage_facts();
foreach ([
	[0, true, true],
	[Value_Storage::COPY, false, true],
	[Value_Storage::INACTIVE, true, false],
	[Value_Storage::DESTROY, false, false],
] as [$missing, $replace, $reset]) {
	$life = new physical_lifetime($facts & ~$missing);
	if ($life->can_copy_replace() !== $replace || $life->can_reset() !== $reset) {
		throw new \RuntimeException('Replacement and reset lost their independent lifetime requirements');
	}
}

$unique = $large->unique();
if (!Physical_Storage::fits_snapshot($unique) || Element_Provider::fixed_slot($unique)
	|| Element_Provider::borrow($unique) || Element_Provider::projection($unique) || Element_Provider::range($unique)) {
	throw new \RuntimeException('A pointer-sized slot granted Element operations to a unique owner');
}

$statements = $entry->body()->statements;
$call = $statements[1]->initializer;
$binding = $call->implementation();
$signature = $binding instanceof generic_call_binding ? $binding->generic_family->declaration() : $binding;
$mode = $signature->parameters[0]->mode;
if ($call->arguments[0]->type_def() !== $large || $mode !== passing_mode::readonly_reference
	|| value_delivery::of($call->arguments[0], $mode) !== value_delivery::borrow
	|| value_delivery::of($statements[5]->initializer) !== value_delivery::construct
	|| value_delivery::of($statements[6]->initializer) !== value_delivery::copy
	|| value_delivery::of($statements[7]->initializer) !== value_delivery::consume) {
	throw new \RuntimeException('Prepared delivery lost its source operation');
}
$required = $types['NeedsArg'];
if (!Physical_Storage::lifetime($required)->can_initialize() || default_construction::of($required)->available()) {
	throw new \RuntimeException('Inactive storage granted a zero-argument constructor');
}

$lookalike = $types[$local_name];
if (Library_Opaque_Record::record($lookalike, 'runtime-json-document', true) !== null
	|| Library_Opaque_Record::has_single_owner_layout($lookalike) || Library_Opaque_Record::has_inert_inline_default($lookalike)) {
	throw new \RuntimeException('A matching owner field acquired an SDK opaque binding');
}
// The authored vector provider prepares its observer methods on the unified route.
check_owner_initialization(true);
check_owner_initialization(false);
check_collection_reset();
check_sparse_profiles();
check_reserved_profiles();

// Cooperative frames publish different entry and position lists for incoming and outgoing owners.
$word = type_registry::integer();
$text = type_string::instance();
if (!Collection_Transport::matches('cooperative', 'parameter_positions', type_bool::instance())
	|| Collection_Transport::matches('cooperative', 'parameter_positions', $text)
	|| !Collection_Transport::matches('cooperative', 'positions', $text)
	|| !Collection_Transport::matches('cooperative', 'parameter_entries', $text, $word)
	|| Collection_Transport::matches('cooperative', 'parameter_entries', $word, $text)
	|| !Collection_Transport::matches('cooperative', 'entries', $word, $text)) {
	throw new \RuntimeException('Cooperative collection parameter and result grants were conflated');
}
if (!Collection_Transport::matches('generator', 'pinned_positions', $word)
	|| !Collection_Transport::matches('generator', 'pinned_entries', $word, $word)
	|| Collection_Transport::matches('generator', 'pinned_positions', $text)
	|| Collection_Transport::matches('generator', 'pinned_entries', $word, $text)
	|| !Collection_Transport::matches('generator', 'reads', $text)
	|| Collection_Transport::matches('generator', 'reads', type_uint8::instance())) {
	throw new \RuntimeException('A supported generator frame read cannot grant a field pin');
}
echo "Physical qualification passed\n";
