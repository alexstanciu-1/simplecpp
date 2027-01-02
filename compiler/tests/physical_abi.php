<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../05_backend/emit_llvm_2/renderer.php';

Generic_Policy::select_compact(true);
$source = new source_file('main.phs', 'struct Pair { public byte $tag; public int $value; } '
	. 'struct Wrapper { public Pair $pair; } $item Pair; $outer Wrapper; return 0;', flavor::php);
$entry = (new Source_Frontend())->prepare($source, new entry_target(31));
$type = $entry->body()->statements[0]->type_def();
$layouts = [];
$actual = (new Lowered_Declarations())->collect_layout($type, $layouts);

// Isolate the renderer's ABI check from SDK installation and native compilation.
$measure = function (lowered_layout $record, ?lowered_layout $child = null): lowered_slot_layout {
	$this->requirements = new Runtime_Requirements(['buffer-element:u8'=>'llvm', 'buffer-element:i64'=>'llvm', 'composed-elements'=>'llvm']);
	$this->records = [$record->name=>$record];
	if ($child !== null) $this->records[$child->name] = $child;
	$bindings = new Physical_Elements();
	$bindings->layouts($this->records);
	$this->elements = $bindings->slots;
	return $this->geometry($record->name);
};
$actual->require_range($layouts, type: $type);
$slot = $measure->call(new Llvm2_Renderer(), $actual);
if ($actual->physical?->geometry !== $slot->geometry || $slot->stride !== 16 || $slot->alignment !== 8) {
	throw new \RuntimeException('Expected the verified two-field record layout');
}

// Swapping the fields preserves size and alignment. Widening the tag also preserves both offsets.
foreach ([
	'offset' => ['value'=>'i64', 'tag'=>'u8'],
	'geometry' => ['tag'=>'i64', 'value'=>'i64'],
] as $failure => $fields)
{
	$wrong = new lowered_layout($actual->name, $fields);
	$wrong->require_range([], type: $type);
	try {
		$measure->call(new Llvm2_Renderer(), $wrong);
		throw new \RuntimeException("Accepted incorrect field $failure");
	}
	catch (\LogicException $error) {
		if (!str_starts_with($error->getMessage(), "Physical field $failure mismatch:")) throw $error;
	}
}
// A nested reorder leaves the outer product unchanged. Bind the child through the parent alone.
$outer = $entry->body()->statements[1]->type_def();
$layouts = [];
$wrapper = (new Lowered_Declarations())->collect_layout($outer, $layouts);
$wrong = new lowered_layout($actual->name, ['value'=>'i64', 'tag'=>'u8']);
$layouts[$wrong->name] = $wrong;
$wrapper->require_range($layouts, type: $outer);
try {
	$measure->call(new Llvm2_Renderer(), $wrapper, $wrong);
	throw new \RuntimeException('Accepted swapped nested fields');
}
catch (\LogicException $error) {
	if ($error->getMessage() !== "Physical field offset mismatch: $wrong->name.value") throw $error;
}

// The reference JSON profile uses a guarded native field. The next byte follows the padded guard.
if (isset(type_registry::NATIVE_STORAGE['json_pull_reader']))
{
	$source = new source_file('main.phs',
		'struct Parser { public byte $tag; public json_pull_reader $reader; public byte $tail; } $item Parser; return 0;', flavor::php);
	$publication = new Symbol_Publication();
	$files = ['entry'=>(new Source_Frontend())->collect($source, $publication, new type_availability(['runtime-json'], true))];
	$parser = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
	$type = $parser->body()->statements[0]->type_def();
	$layouts = [];
	$record = (new Lowered_Declarations())->collect_layout($type, $layouts);
	$record->require_range($layouts, type: $type);
	$product = $record->physical?->composition;
	if ($product?->offsets !== ['tag'=>0, 'reader'=>8, 'tail'=>24] || $record->physical->geometry->stride !== 32
		|| $product->children['reader']->guard_offset !== 8
		|| $record->physical_fields()['reader'] !== ['json_pull_reader', lowered_layout::DIRECT_FIELD, 8]) {
		throw new \RuntimeException('Guarded JSON reader field disagrees with the reference ABI');
	}
}
echo "Physical ABI passed\n";
