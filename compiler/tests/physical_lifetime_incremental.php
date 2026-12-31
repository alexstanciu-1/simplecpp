<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

/** Compare the published translation units before and after each declaring edit.
 * @return array<string,string>
 */
function lifetime_units(string $directory): array
{
	$manifest = json_decode(file_get_contents("$directory/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$units = [];
	foreach ($manifest['translation_units'] as $name) $units[$name] = file_get_contents("$directory/$name");
	ksort($units);
	return $units;
}

/** Query the same chain in both directions. Source copy remains legal when a native recipe becomes unknown.
 * @return array<string,list<bool|int>>
 */
function lifetime_snapshot(Incremental_Project $project, string $revision, bool $reverse): array
{
	$a = $project->session()->entry->entry->ast->main()->body()->statements[0]->type_def();
	$b = $a->declaration->fields['b']->type_def();
	$c = $b->declaration->fields['c']->type_def();
	$drop = $revision === 'drop';
	$native = $revision !== 'fixed_array<byte,3>';
	$expected = Generic_Capabilities::COPY | ($native ? Generic_Capabilities::ELEMENT : 0);
	$result = [];
	foreach ($reverse ? [$c, $b, $a] : [$a, $b, $c] as $type) {
		$facts = $type->storage_facts();
		$lifetime = Physical_Storage::lifetime($type);
		$expected_drop = !$drop ? 0 : ($type === $c ? Value_Storage::AUTHORED_DROP : Value_Storage::NESTED_DROP);
		if (($facts & (Value_Storage::AUTHORED_DROP | Value_Storage::NESTED_DROP)) !== $expected_drop
			|| !$type->supports_value_copy() || $type->supports_value_move() !== ($native && !$drop)
			|| $type->concrete_storage_support('copy_constructible') !== ($native ? true : null)
			|| $type->layout_capabilities() !== $expected || Generic_Capabilities::supports_element($type) !== $native
			|| $lifetime?->can_acquire() !== $native || $lifetime->can_retire() !== $native
			|| $lifetime->can_initialize() !== ($native && !($drop && $type === $a))
			|| $lifetime->supports_element_storage() !== $native) {
			throw new \RuntimeException("Unexpected $revision lifetime for $type->name");
		}
		$fixed = $type === $c && $revision === 'int';
		if (Element_Provider::fixed_slot($type) !== $fixed || Element_Provider::borrow($type) !== $native
			|| Element_Provider::projection($type) !== $native || Element_Provider::range($type) !== $native
			|| ($native && Physical_Storage::fits_snapshot($type) !== ($revision !== 'large'))) {
			throw new \RuntimeException("Unexpected $revision transport for $type->name");
		}
		$result[$type->name] = [$facts, $type->layout_capabilities(), $lifetime->can_acquire(),
			$lifetime->can_initialize(), $lifetime->can_replace(),
			$lifetime->can_relocate(), $lifetime->can_retire(), $lifetime->can_discard(), $lifetime->supports_element_storage()];
	}
	ksort($result);
	return $result;
}

/** Both enclosing declarations must withdraw their evidence even when their syntax is unchanged. */
function check_withdrawal(Incremental_Project $project, string $revision): void
{
	foreach ($project->session()->entry->sources as $source) {
		foreach ($source->ast->declaration_nodes as $record) {
			if (!$record instanceof ast_record_declaration || $record->name() === 'Node') continue;
			if ($revision === 'locked' && $record->name() === 'C') {
				if ($record->definition->layout_capabilities() !== Generic_Capabilities::COPY
					|| Physical_Storage::lifetime($record->definition)?->can_retire() !== false) {
					throw new \RuntimeException('Private destructor unexpectedly available to the enclosing type');
				}
				continue;
			}
			if ($record->definition->layout_ready() || $record->definition->layout_capabilities() !== 0
				|| Physical_Storage::lifetime($record->definition) !== null) {
				throw new \RuntimeException('Failed declaration retained lifetime evidence for ' . $record->name());
			}
		}
	}
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
foreach ([flavor::php, flavor::cpp, flavor::js] as $flavor) {
	[$main, $middle, $leaf, $destructor] = match ($flavor) {
		flavor::php => ['struct A { public B $b; } $a A; $copy A = $a; return 0;', 'struct B { public C $c; }',
			'struct Node {} struct C { public TYPE $x; DROP }', 'public function __destruct() {}'],
		flavor::cpp => ['struct A { B b; }; A a; A copy = a; return 0;', 'struct B { C c; };',
			'struct Node {}; struct C { TYPE x; DROP };', 'public: ~C() {}'],
		flavor::js => ['struct A { b:B; } let a:A; let copy:A = a; return 0;', 'struct B { c:C; }',
			'struct Node {} struct C { x:TYPE; DROP }', 'public destructor() {}'],
	};
	$extension = $flavor->source_extension();
	$root = $argv[1] . '/' . $flavor->name;
	if (!is_dir($root)) mkdir($root, 0777, true);
	$sources = ["main.$extension", "middle.$extension", "leaf.$extension"];
	$manifest = ['entry'=>$sources[0], 'sources'=>$flavor === flavor::cpp ? array_reverse($sources) : $sources];
	file_put_contents("$root/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
	file_put_contents("$root/$sources[0]", $main);
	file_put_contents("$root/$sources[1]", $middle);
	$provider = "$root/$sources[2]";
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$stamp = time();
	$caller = $middle_ast = null;
	$previous = [];
	foreach (['int', 'large', 'drop', 'locked', 'drop', 'unique<Node>', 'fixed_array<byte,3>', 'missing', 'drop', 'int'] as $index => $revision) {
		$replacement = match ($revision) {
			'large' => ['int', match ($flavor) {
				flavor::php => 'public int $y; public int $z; public int $w;',
				flavor::cpp => 'int y; int z; int w;',
				flavor::js => 'y:int; z:int; w:int;',
			}],
			'drop' => ['int', $destructor],
			'locked' => ['int', str_replace('public', 'private', $destructor)],
			default => [$revision, ''],
		};
		$source = str_replace(['TYPE', 'DROP'], $replacement, $leaf);
		file_put_contents($provider, $revision === 'missing' ? '' : $source);
		touch($provider, ++$stamp);
		$failure = match ($revision) {
			'unique<Node>' => 'Instance fields with unique owners require move-only aggregate support',
			'missing' => 'Unsupported instance field type: C',
			'locked' => 'Inaccessible destructor: C',
			default => null,
		};
		$fresh = "$root/fresh-$index";
		$observations = [];
		foreach ([$project, new Incremental_Project($root, $fresh, new entry_target(31))] as $build) {
			try {
				$build->run();
			}
			catch (diagnostic|diagnostic_group $error) {
				if ($failure === null || !str_contains($error->getMessage(), $failure)) throw $error;
				check_withdrawal($build, $revision);
				$observations[] = $error->getMessage();
				continue;
			}
			if ($failure !== null) throw new \RuntimeException("Unexpected admission of $revision");
			$observations[] = lifetime_snapshot($build, $revision, $build !== $project);
		}
		if ($observations[0] !== $observations[1]) throw new \RuntimeException("Fresh and retained evidence differ at $revision");
		$published = lifetime_units("$root/resident");
		if ($failure !== null) {
			if ($published !== $previous) throw new \RuntimeException('Failed edit replaced published output');
			continue;
		}
		if ($published !== lifetime_units($fresh)) throw new \RuntimeException("Stale generated units at $revision");
		$previous = $published;
		$caller ??= $project->session()->entry->entry->ast;
		$middle_ast ??= $project->session()->entry->sources[$sources[1]]->ast;
		if ($caller !== $project->session()->entry->entry->ast || $middle_ast !== $project->session()->entry->sources[$sources[1]]->ast
			|| $project->run()['preparation']['prepared'] !== 0 || lifetime_snapshot($project, $revision, true) !== $observations[0]) {
			throw new \RuntimeException("No-op lost syntax or lifetime reuse at $revision");
		}
	}
}
echo "Incremental physical lifetime passed\n";
