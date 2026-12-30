<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../04_analyze/prepare/shared_generics.php';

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
	$client = $standard ? '$values vector<int> = [];' : '$values RuntimeVector<int>;';
	$files = [
		'vector'=>$frontend->collect(new source_file('vector.phs', $source, flavor::php), $publication,
			$types->with_buffer_operations(true, $standard ? 'vector' : null)),
		'entry'=>$frontend->collect(new source_file('entry.phs', $client . ' return 0;', flavor::php), $publication, $types),
	];
	$program = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	$type = $program->entry->body()->statements[0]->type_def();
	if (!Collection_Roles::mask($type) || !Physical_Storage::compact_header($type->declaration->fields['items']->type_def(), type_int64::instance())
		|| Physical_Storage::owner_offsets($type) !== ($standard ? ['items'=>0] : null)
		|| Element_Provider::initialize($type) !== $standard) {
		throw new \RuntimeException('Compact owner initialization requires a standard family binding');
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

// Each independent record temporary may need seven bytes of alignment padding.
$count = intdiv(Generic_Capabilities::FRAME_BYTES, 32 + 7);
if (!Physical_Storage::fits_record($large, $count) || Physical_Storage::fits_record($large, $count + 1)
	|| !Element_Provider::staged_replacement($large, $count - 1) || Element_Provider::staged_replacement($large, $count)) {
	throw new \RuntimeException('Staged copies exceeded their frame budget');
}

$plan = new shared_generic_plan('transfer', [0], 0, true, [], snapshots: 2);
$fits = new buffer_type_definition(type_uint8::instance(), false, 1000);
$too_wide = new buffer_type_definition(type_uint8::instance(), false, 1024);
if (!$plan->fits_inline_argument($fits) || $plan->fits_inline_argument($too_wide)) {
	throw new \RuntimeException('Two simultaneous inline owners must fit the shared frame');
}
$plan->allow_staged_scratch();
if (!$plan->fits_inline_argument($too_wide)) throw new \RuntimeException('A staged copy still consumed fixed frame storage');

$optional = $large->nullable_type();
$vector = type_vector_int64::instance();
if (!Element_Provider::range($optional) || Element_Provider::projection($optional)
	|| Element_Provider::range($vector) || !Element_Provider::projection($vector)
	|| Physical_Storage::exact_member(type_int16::instance()) || !Physical_Storage::exact_member(type_uint8::instance())) {
	throw new \RuntimeException('Range, value projection and exact field storage were conflated');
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
putenv('SCPP_SHARED_GENERICS=unified');
check_owner_initialization(true);
check_owner_initialization(false);
echo "Physical qualification passed\n";
