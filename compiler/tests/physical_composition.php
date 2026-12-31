<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

/** Compare each slot against independently expected byte extents and declaration offsets.
 * @param array<string,int>|null $offsets
 */
function check_composition(type_definition $type, physical_representation $representation, int $size /** uint32 */,
	int $alignment /** uint32 */, ?array $offsets /** ?array<string,uint32> */ = null): physical_type_description
{
	$description = Physical_Storage::describe($type, physical_position::value);
	if ($description?->representation !== $representation || $description->geometry->size !== $size
		|| $description->geometry->stride !== $size || $description->geometry->alignment !== $alignment) {
		throw new \RuntimeException("Unexpected geometry for $type->name");
	}
	if ($offsets !== null && ($description->composition?->offsets !== $offsets
		|| array_keys($description->composition->children) !== array_keys($offsets)
		|| Physical_Storage::projection_geometry($type) !== ['size'=>$size, 'alignment'=>$alignment, 'offsets'=>$offsets])) {
		throw new \RuntimeException("Unexpected offsets for $type->name");
	}
	return $description;
}

/** An edit to the nested record changes field padding, the nullable payload and the inline element stride. */
function check_frame(Incremental_Project $project, string $member): void
{
	$statements = $project->session()->entry->entry->ast->main()->body()->statements;
	$frame = $statements[0]->type_def();
	$empty = $statements[1]->type_def();
	$storage = $statements[2]->type_def();
	$optional = $statements[3]->type_def();
	$item = $frame->declaration->fields['item']->type_def();
	$small = $member === 'byte';
	$alignment = $small ? 1 : 8;
	check_composition($empty, physical_representation::product, 1, 1, []);
	check_composition($item, physical_representation::product, $small ? 2 : 16, $alignment, ['flag'=>0, 'code'=>$alignment]);
	$product = check_composition($frame, physical_representation::product, $small ? 4 : 32, $alignment,
		['tag'=>0, 'item'=>$alignment, 'tail'=>$small ? 3 : 24]);
	$tagged = check_composition($optional, physical_representation::tagged, $small ? 16 : 40, 8);
	if ($product->composition->children['item']->composition->offsets !== ['flag'=>0, 'code'=>$alignment]
		|| $tagged->composition->offsets['payload'] !== 8) {
		throw new \RuntimeException('Nested or nullable payload offsets changed');
	}
	check_composition($storage, physical_representation::buffer, $small ? 24 : 104, 8);
	if ($member === 'shared<Inner>') {
		check_composition($item->declaration->fields['code']->type_def(), physical_representation::handle, 8, 8);
	}
}

Generic_Policy::select_compact(true);
foreach ([flavor::php, flavor::cpp, flavor::js] as $flavor) {
	$root = $argv[1] . '/' . $flavor->name;
	if (!is_dir($root)) mkdir($root, 0777, true);
	$extension = $flavor->source_extension();
	file_put_contents($root . '/module.json', json_encode(['sources' => ["main.$extension", "provider.$extension"]], JSON_THROW_ON_ERROR));
	file_put_contents("$root/main.$extension", match ($flavor) {
		flavor::php => 'struct Empty {} struct Frame { public byte $tag; public Inner $item; public byte $tail; } '
			. '$frame Frame; $empty Empty; $storage buffer<Frame,3>; $opt ?Frame = null; return 0;',
		flavor::cpp => 'struct Empty {}; struct Frame { byte tag; Inner item; byte tail; }; '
			. 'Frame frame; Empty empty; buffer<Frame,3> storage; nullable<Frame> opt = null; return 0;',
		flavor::js => 'struct Empty {} struct Frame { tag:byte; item:Inner; tail:byte; } '
			. 'let frame:Frame; let empty:Empty; let storage:buffer<Frame,3>; let opt:nullable<Frame> = null; return 0;',
	});
	$provider = "$root/provider.$extension";
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$stamp = time();
	$caller = null;
	foreach (['byte', 'int', 'shared<Inner>', 'Inner', 'byte'] as $member) {
		file_put_contents($provider, match ($flavor) {
			flavor::php => 'struct Inner { public byte $flag; public ' . $member . ' $code; }',
			flavor::cpp => "struct Inner { byte flag; $member code; };",
			flavor::js => "struct Inner { flag:byte; code:$member; }",
		});
		touch($provider, ++$stamp);
		foreach ([$project, new Incremental_Project($root, $root . '/fresh', new entry_target(31))] as $build) {
			try {
				$build->run();
			}
			catch (diagnostic|diagnostic_group $error) {
				if ($member !== 'Inner' || !str_contains($error->getMessage(), 'Recursive inline layout: Inner -> Inner')) throw $error;
				$file = $build->session()->entry->sources["provider.$extension"]->ast;
				$record = array_find($file->declaration_nodes, static fn($node): bool => $node instanceof ast_record_declaration);
				if (Physical_Storage::describe($record->definition, physical_position::value) !== null) {
					throw new \RuntimeException('Recursive inline record published geometry');
				}
				continue;
			}
			if ($member === 'Inner') throw new \RuntimeException('Recursive inline record accepted');
			check_frame($build, $member);
		}
		if ($member === 'Inner') continue;
		$caller ??= $project->session()->entry->entry->ast;
		if ($project->session()->entry->entry->ast !== $caller || $project->run()['preparation']['prepared'] !== 0) {
			throw new \RuntimeException('Unchanged consumer lost syntax or preparation reuse');
		}
	}
}

check_composition(new buffer_type_definition(type_uint8::instance()), physical_representation::buffer, 16, 8);
check_composition(new buffer_type_definition(type_uint8::instance(), true), physical_representation::buffer, 24, 8);
check_composition(new sparse_buffer_type_definition(type_uint8::instance()), physical_representation::buffer, 24, 8);
check_composition(new buffer_type_definition(type_uint8::instance(), false, 127), physical_representation::buffer, 128, 8);
check_composition(new buffer_type_definition(type_uint8::instance(), true, 128), physical_representation::buffer, 144, 8);
$overflow = new buffer_type_definition(type_int64::instance(), true, PHP_INT_MAX);
if (Physical_Storage::describe($overflow, physical_position::value) !== null) {
	throw new \RuntimeException('Oversized inline buffer published geometry');
}

// The first field needs the layout of a later declaration that has its own constructor.
$source = 'struct Envelope { public buffer<Part,3> $parts; public Part $part; public function __construct() {} } '
	. 'struct Part { public int $value; public function __construct() { $this->value = 1; } } $envelope Envelope; return 0;';
$entry = (new Source_Frontend())->prepare(new source_file('forward', $source, flavor::php), new entry_target(31));
check_composition($entry->body()->statements[0]->type_def(), physical_representation::product, 40, 8, ['parts'=>0, 'part'=>32]);

// Distinct variants reuse word zero. Text slots at different positions remain independent.
$source = 'class DataItem {} enum Event { case None; case ObjectValue(DataItem); case Number(int); case Flag(bool); '
	. 'case Text(string); case Pair(int, string); } $event = Event::None; return 0;';
$entry = (new Source_Frontend())->prepare(new source_file('variants', $source, flavor::php), new entry_target(31));
$text = type_registry::STRING_PROVIDER['size'];
$event = check_composition($entry->body()->statements[0]->type_def(), physical_representation::tagged, 2 * $text + 24, 8);
if ($event->composition->offsets !== ['case_text_0'=>0, 'case_text_1'=>$text, 'case_owner_0'=>2 * $text,
	'case_word_0'=>2 * $text + 8, 'case_tag'=>2 * $text + 16]) {
	throw new \RuntimeException('Payload slots disagree with the lowered field order');
}

Generic_Policy::select_projected_locals(true);
check_composition(new buffer_type_definition(type_nullable_string::instance(), false, 3), physical_representation::buffer, 32, 8);
$source = 'struct Guard { public function __destruct() {} } '
	. 'struct Pair { public Guard $first; public byte $tag; public Guard $second; } $pair Pair; return 0;';
$entry = (new Source_Frontend())->prepare(new source_file('guards', $source, flavor::php), new entry_target(31));
$pair = $entry->body()->statements[0]->type_def();
$guards = check_composition($pair, physical_representation::product, 24, 8, ['first'=>0, 'tag'=>1, 'second'=>2]);
if ($guards->composition->completion !== ['first'=>8, 'second'=>16]) {
	throw new \RuntimeException('Expected separate aligned completion words for destructible fields');
}
echo "Physical composition passed\n";
