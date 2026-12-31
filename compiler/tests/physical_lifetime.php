<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

/** Check a prepared value with an independent copy and a complete relocation and cleanup path. */
function check_element_lifetime(type_definition $type): void
{
	$life = Physical_Storage::lifetime($type);
	if (!$life?->can_acquire() || !$life->can_replace() || !$life->can_relocate() || !$life->can_retire()
		|| !$life->can_discard() || !$life->supports_element_storage()) {
		throw new \RuntimeException("Missing physical Element operations for $type->name");
	}
	if (!$type->supports_value_copy() || !Generic_Capabilities::supports_element($type)) {
		throw new \RuntimeException("Missing semantic Element permission for $type->name");
	}
	$slot = Physical_Storage::describe($type, physical_position::value);
	if (!$slot?->lifetime?->supports_element_storage() || (($type instanceof record_type_definition) && ($slot->lifetime !== $life))) {
		throw new \RuntimeException("Missing published lifetime on $type->name");
	}
	$inert = (bool)($type->storage_facts() & Value_Storage::INACTIVE);
	if ($life->can_initialize() !== $inert) {
		throw new \RuntimeException("Unexpected inactive backing for $type->name");
	}
}

/** A staged copy can replace a live slot without native move assignment. Each phase needs independent proof. */
function check_staged_replacement(): void
{
	$base = Value_Storage::STORABLE | Value_Storage::COPY | Value_Storage::MOVE_CONSTRUCT | Value_Storage::DESTROY;
	$complete = $base | Value_Storage::REPLACEMENT;
	$life = new physical_lifetime($complete);
	if (!$life->can_replace() || !$life->supports_element_storage()) {
		throw new \RuntimeException('Complete staged replacement required native move assignment');
	}
	foreach ([Value_Storage::STAGE, Value_Storage::TRANSFER, Value_Storage::RETIRE] as $missing) {
		$life = new physical_lifetime($complete & ~$missing);
		if ($life->can_replace() || $life->supports_element_storage() || !$life->can_acquire() || !$life->can_relocate()) {
			throw new \RuntimeException("Incomplete replacement evidence for missing bit $missing");
		}
	}
	$unproven = new physical_lifetime($complete & ~Value_Storage::DESTROY);
	if ($unproven->can_discard() || $unproven->can_retire() || $unproven->supports_element_storage()) {
		throw new \RuntimeException('Staging granted release without destruction evidence');
	}
	$fixed = new physical_lifetime($complete | Value_Storage::IN_PLACE_ONLY);
	if ($fixed->can_relocate() || $fixed->can_replace() || $fixed->supports_element_storage()) {
		throw new \RuntimeException('Address-fixed storage accepted a staged transfer');
	}
}

/** An unprepared query may not publish a denial that persists through declaration settlement. */
function check_lifetime_publication(): void
{
	$source = <<<'PHS'
		struct NeedsArg {
			public int $n;
			public function __construct(int $n) { $this->n = $n; }
		}
		struct Outer { public Drop $child; }
		struct Drop { public int $n; public function __destruct() {} }
		struct Named { public string $text; }
		struct ScalarDrop { public ?int $value; public function __destruct() {} }
		struct Locked { public int $n; private function __destruct() {} }
		struct Link { public shared<Locked> $held; }
		$values buffer<NeedsArg>;
		$optionals buffer<?ScalarDrop>;
		return 0;
		PHS;
	$publication = new Symbol_Publication();
	$file = (new Source_Frontend())->collect(new source_file('lifetime.phs', $source, flavor::php), $publication);
	$records = [];
	foreach ($file->declaration_nodes as $declaration)
	{
		if ($declaration instanceof ast_record_declaration) {
			$records[$declaration->short_name] = $declaration->definition;
			if (Physical_Storage::lifetime($declaration->definition) !== null) {
				throw new \RuntimeException('Unprepared record published a lifetime');
			}
		}
	}
	$files = ['entry' => $file];
	Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
	$required = $records['NeedsArg'];
	check_element_lifetime($required);
	if (default_construction::of($required)->available() || !Physical_Storage::lifetime($required)->can_initialize()) {
		throw new \RuntimeException('A required constructor input was confused with inert backing');
	}
	foreach ([$records['Drop'], $records['Outer']] as $type)
	{
		foreach ([$type, $type->nullable_type()] as $value) {
			check_element_lifetime($value);
			if ($value->supports_value_move()) {
				throw new \RuntimeException("Internal relocation granted a public move for $value->name");
			}
		}
	}
	check_element_lifetime($records['Named']->nullable_type());
	check_element_lifetime($records['ScalarDrop']->nullable_type());
	$unique = $required->unique();
	$life = Physical_Storage::lifetime($unique);
	if (!$life?->can_relocate() || !$life->can_retire() || $life->can_acquire() || $life->supports_element_storage()
		|| $unique->supports_value_copy() || Generic_Capabilities::supports_element($unique)) {
		throw new \RuntimeException('Unique ownership requires relocation without a second owner');
	}
	// A handle terminates composition even when the target restricts direct retirement.
	check_element_lifetime($records['Link']);
	foreach ([$records['Locked'], $records['Locked']->nullable_type()] as $type) {
		$life = Physical_Storage::lifetime($type);
		if (!$life?->can_discard() || $life->can_retire() || $life->supports_element_storage()
			|| Generic_Capabilities::supports_element($type)) {
			throw new \RuntimeException("Expected discard without accessible retirement for $type->name");
		}
	}
}

/** Lexical access is checked before a physical provider can be selected. */
function check_restricted_retirement(): void
{
	$source = 'struct Locked { public int $n; private function __destruct() {} } ';
	foreach (['Locked', '?Locked', 'buffer<Locked>', 'buffer<?Locked>'] as $name)
	{
		try {
			$input = new source_file('locked.phs', $source . '$slot ' . $name . '; return 0;', flavor::php);
			(new Source_Frontend())->prepare($input, new entry_target(31));
		}
		catch (diagnostic|diagnostic_group $error) {
			if (!str_contains($error->getMessage(), 'Inaccessible destructor: Locked')) {
				throw $error;
			}
			continue;
		}
		throw new \RuntimeException("Inaccessible destructor accepted through $name");
	}
}

/** Standalone retirement of a field does not prove that the authored parent can compose it. */
function check_unavailable_composition(): void
{
	$parent = 'struct A { public C $c; public function __destruct() {} } struct B { public A $a; } ';
	$method = 'struct C { public function foo():int { return 1; } } ';
	$union = 'union C { public int $x; public int $y; } ';
	$derived = 'struct L { public int $n; } struct C extends L { public int $x; } ';
	$vector = 'struct A { public vector<int> $items; public function __destruct() {} } ';
	$optional = 'struct L {} struct M { public shared<L> $x; } struct A { public ?M $m; public function __destruct() {} } ';
	$generic = 'function keep<T>(T $x):T { return $x; } ';
	foreach ([
		[$method . $parent, $generic . '$x A; $y = keep($x);', 'Generic argument must satisfy implicit Element: A'],
		[$derived . $parent, $generic . '$x B; $y = keep($x);', 'Generic argument must satisfy implicit Element: B'],
		[$method . $parent, '$x buffer<A>;', 'Buffer element must satisfy Element: A'],
		[$method . $parent, '$x ?B = null; $y ?B = null; $x = $y;', 'Nullable replacement unavailable for B'],
		[$union . $parent, '$x ?B = null;', 'Nullable record requires inert backing and active cleanup: B'],
		[$vector, $generic . '$x A; $y = keep($x);', 'Generic argument must satisfy implicit Element: A'],
		[$optional, '$x buffer<A>;', 'Buffer element must satisfy Element: A'],
	] as [$declarations, $use, $expected])
	{
		$source = new source_file('composition.phs', $declarations . $use . ' return 0;', flavor::php);
		try {
			(new Source_Frontend())->prepare($source, new entry_target(31));
		}
		catch (diagnostic|diagnostic_group $error) {
			if (!str_contains($error->getMessage(), $expected)) throw $error;
			continue;
		}
		throw new \RuntimeException("Missing diagnostic: $expected");
	}
}

$compact = Generic_Policy::select_compact(true);
$projected = Generic_Policy::select_projected_locals(true);
try {
	if (Physical_Storage::lifetime(new generic_parameter_type('T', Generic_Capabilities::ELEMENT)) !== null) {
		throw new \RuntimeException('An Element promise published concrete operations');
	}
	check_staged_replacement();
	check_lifetime_publication();
	check_restricted_retirement();
	check_unavailable_composition();
}
finally {
	Generic_Policy::select_projected_locals($projected);
	Generic_Policy::select_compact($compact);
}
