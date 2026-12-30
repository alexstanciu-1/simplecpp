<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

/** Read the unchanged consumer's prepared type after each successful publication. */
function check_enum_positions(Incremental_Project $project, int $bytes /** uint8 */, bool $signed): void
{
	$type = $project->session()->entry->entry->ast->main()->body()->statements[0]->type_def();
	if (Physical_Storage::fits_snapshot($type, 7) || !Physical_Storage::fits_snapshot($type, 8)) {
		throw new \RuntimeException('Expected an eight-byte enum snapshot');
	}
	foreach ([physical_position::field, physical_position::dense_element] as $position)
	{
		$description = Physical_Storage::describe($type, $position);
		$width = $position === physical_position::field ? $bytes : 8;
		$expected_signed = $position === physical_position::field ? $signed : true;
		if ($description?->geometry->size !== $width || $description->geometry->alignment !== $width
			|| $description->geometry->stride !== $width
			|| $description->encoding?->bits !== 8 * $width || $description->encoding->signed !== $expected_signed) {
			throw new \RuntimeException("Unexpected $position->name encoding for $width bytes");
		}
	}
}

foreach ([flavor::php, flavor::cpp, flavor::js] as $flavor)
{
	$root = $argv[1] . '/' . $flavor->name;
	if (!is_dir($root)) {
		mkdir($root, 0777, true);
	}
	$extension = $flavor->source_extension();
	file_put_contents($root . '/module.json', json_encode(['sources' => ["main.$extension", "provider.$extension"]], JSON_THROW_ON_ERROR));
	file_put_contents("$root/main.$extension", match ($flavor) {
		flavor::php => '$tag Tag = Tag::High; return 0;',
		flavor::cpp => 'Tag tag = Tag::High; return 0;',
		flavor::js => 'let tag: Tag = Tag.High; return 0;',
	});
	$provider = "$root/provider.$extension";
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$caller = null;
	$stamp = time();
	// String-backed cases store a compact ordinal in fields and a signed word in dense storage.
	$revisions = [[19, 1, false], [-129, 2, true], [1, null, null], [70000, 4, false], ['"blue"', 1, false], [19, 1, false]];
	foreach ($revisions as [$high, $bytes, $signed])
	{
		[$backing, $low] = is_string($high) ? ['string', '"red"'] : ['int', '1'];
		file_put_contents($provider, match ($flavor) {
			flavor::php => "enum Tag: $backing { case Low = $low; case High = $high; }",
			flavor::cpp => "enum Tag: $backing { Low = $low, High = $high };",
			flavor::js => "enum Tag: $backing { Low = $low, High = $high }",
		});
		touch($provider, ++$stamp);
		foreach ([$project, new Incremental_Project($root, $root . '/fresh', new entry_target(31))] as $build)
		{
			try {
				$build->run();
			}
			catch (diagnostic|diagnostic_group $error)
			{
				if ($bytes !== null || !str_contains($error->getMessage(), 'Duplicate enum value')) {
					throw $error;
				}
				$file = $build->session()->entry->sources["provider.$extension"]->ast;
				$enum = array_find($file->declaration_nodes, static fn($node): bool => $node instanceof ast_enum_declaration);
				if ($enum->definition->prepared() || Physical_Storage::fits_snapshot($enum->definition)
					|| Physical_Storage::describe($enum->definition, physical_position::field) !== null
					|| Physical_Storage::describe($enum->definition, physical_position::dense_element) !== null) {
					throw new \RuntimeException('Failed declaration published enum geometry');
				}
				continue;
			}
			if ($bytes === null) {
				throw new \RuntimeException('Duplicate enum value accepted');
			}
			check_enum_positions($build, $bytes, $signed);
		}
		if ($bytes === null) {
			continue;
		}
		$caller ??= $project->session()->entry->entry->ast;
		if ($project->session()->entry->entry->ast !== $caller || $project->run()['preparation']['prepared'] !== 0) {
			throw new \RuntimeException('Unchanged caller lost syntax or preparation reuse');
		}
	}
}

// Both counter widths leave room for their count and tag at the end of the exact-fit owner.
$root = $argv[1] . '/inline-enum';
if (!is_dir($root)) {
	mkdir($root, 0777, true);
}
file_put_contents($root . '/module.json', '{"entry":"main.phs","general_api":true,"sources":["main.phs"]}');
$previous = Generic_Policy::select_compact(true);
try
{
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$stamp = time();
	foreach ([[32, 255], [64, 254]] as [$bits, $limit])
	{
		foreach ([$limit, $limit + 1, $limit] as $slots)
		{
			$path = $root . '/main.phs';
			file_put_contents($path, 'enum Tag: string { case Low = "red"; case High = "blue"; }'
				. '$tags buffer<Tag,' . $slots . ',' . $bits . '>; $tags->construct_next(Tag::High);'
				. 'if ($tags->read_initialized(0) !== Tag::High) { return 1; } return 0;');
			touch($path, ++$stamp);
			try {
				$project->run();
			}
			catch (diagnostic|diagnostic_group $error) {
				if ($slots === $limit || !str_contains($error->getMessage(), 'Inline buffer exceeds local storage budget')) {
					throw $error;
				}
				continue;
			}
			$buffer = $project->session()->entry->entry->ast->main()->body()->statements[0]->type_def();
			if ($slots !== $limit || $buffer->storage_bound() !== Generic_Capabilities::FRAME_BYTES) {
				throw new \RuntimeException("Wrong inline enum budget for $bits-bit counters");
			}
		}
	}
}
finally {
	Generic_Policy::select_compact($previous);
}
