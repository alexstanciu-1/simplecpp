<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/05_backend/lowering/scalars.php';
require_once $compiler . '/05_backend/emit_llvm_2/target.php';
require_once $compiler . '/05_backend/emit_llvm_2/renderer.php';

putenv('SCPP_GENERIC_VISIBILITY=shared');
Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
	function first<T>(const buffer<T> &$b):T { return $b->read_initialized(0); }
	function capacity_of<T>(const buffer<T> &$b):int { return $b->capacity(); }
	function observe<T>(const T &$value):int where T:Element { return 1; }
	function keep<T>(const T &$value):T where T:Element { return $value; }
	struct Small { public int $a; public int $b; public int $c; }
	struct Large { public int $a; public int $b; public int $c; public int $d; }

	$b buffer<int>;
	$b->grow_to(1);
	$b->construct_next(3);
	echo first<int>($b);
	$bytes buffer<byte>;
	$bytes->grow_to(1);
	$bytes->construct_next((byte)255);
	echo (int)first<byte>($bytes);

	$small Small;
	$rows buffer<Small>;
	$rows->grow_to(1);
	$rows->construct_next($small);
	$saved = first<Small>($rows);

	$large Large;
	$wideRows buffer<Large>;
	$wideRows->grow_to(1);
	$wideRows->construct_next($large);
	echo capacity_of<Large>($wideRows), observe<Large>($large);
	$copy = keep<Large>($large);
	PHS;
$invalid_source = $source . ' $unsupported = first<Large>($wideRows); return 0;';
try {
	$invalid_file = new source_file('main.phs', $invalid_source, flavor::php);
	(new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$invalid_file], new entry_target(31));
	throw new \RuntimeException('A large borrow supplied a fixed element slot');
} catch (diagnostic|diagnostic_group $error) {
	if (!str_contains($error->getMessage(), 'Unavailable descriptor for first<T=Large>')) throw $error;
}
$source .= ' return 0;';
$file = new source_file('main.phs', $source, flavor::php);
$program = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
$program->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
$unit = (new Lowering_Publication($program))->finish()['main.phs'];
$ir = (new Llvm2_Renderer())->render($unit, 'main.phs');
if (!str_contains($ir, 'define i64 @fn_g.first(ptr %layout0, ptr %d0, ptr %stride0, ptr %p0, ptr %out)')) {
	throw new \RuntimeException('Expected separate range, value and stride projections');
}

// Borrowing the record or observing the owner header needs no descriptor. An indirect copy uses the full record.
if (!str_contains($ir, 'define i64 @fn_g.capacity_of(ptr %p0, ptr %out)')
	|| !str_contains($ir, 'define i64 @fn_g.observe(ptr %p0, ptr %out)')
	|| !preg_match('/call i64 @fn_g\.observe\(ptr (%[\w.]+), ptr %/', $ir, $borrow)
	|| !preg_match('/call i64 @fn_g\.keep\(ptr @physical\.r_Large, ptr (%[\w.]+), ptr (%[\w.]+)\)/', $ir, $copy)
	|| $borrow[1] !== $copy[1] || $copy[1] === $copy[2]
	|| !str_contains($ir, '@physical.r_Large = private constant %physical {i64 32, i64 8, ptr @compound.acquire')
	|| !str_contains($ir, $copy[2] . ' = alloca %r_Large, align 8')
	|| !preg_match('/define i64 @fn_g\.keep\([^}]+?\(ptr %d0, ptr %out, ptr %p0, i64 1\)/', $ir)) {
	throw new \RuntimeException('Expected an address borrow and a separate descriptor-backed result');
}

// The same projected read serves one-byte and 24-byte slots, using the bound stride and acquisition callback.
foreach (['@physical.integer.1.1.0.255', '@physical.r_Small'] as $descriptor) {
	if (substr_count($ir, "call i64 @fn_g.first(ptr $descriptor, ptr $descriptor, ptr $descriptor,") !== 1) {
		throw new \RuntimeException("Incorrect range, value or stride for $descriptor");
	}
}
if (!str_contains($ir, '@physical.r_Small = private constant %physical {i64 24, i64 8, ptr @compound.acquire')
	|| !preg_match('/^define i64 @fn_g\.first\(.*?^}/ms', $ir, $read)
	|| !str_contains($read[0], 'load i64, ptr %layout0')
	|| !str_contains($read[0], 'getelementptr %physical, ptr %d0, i32 0, i32 2')) {
	throw new \RuntimeException('Projected element copy lost the layout or acquisition descriptor');
}

// A shared element, range and optional delivery may occupy different ABI slots for the same T.
$first = $unit->operations['first'];
$owner = new scalar_place('p0', 'sequence');
$wide = new scalar_place('wide', 'sequence');
$wide->bind_policy(true, 0);
$inline = new scalar_place('inline', 'sequence');
$inline->bind_policy(false, 2);
foreach ([
	[new collection_leaf('slot', $owner, slot: new scalar_place('item', 'element'), buffer: 'd0'),
		'Expected a physical buffer projection for d0'],
	[new collection_leaf('append', $owner, input: new scalar_place('item', 'element'), buffer: 'layout0', delivery: 'd0'),
		'Inconsistent buffer delivery projection'],
	[new lowered_buffer_range($owner, 0, $wide, 0, 1, 'layout0', null), 'Inconsistent range policies'],
	[new lowered_buffer_range($owner, 0, $inline, 0, 1, 'layout0', null), 'Inconsistent range policies'],
] as [$invalid, $reason]) {
	array_unshift($first->instructions, $invalid);
	try {
		(new Llvm2_Renderer())->render($unit, 'main.phs');
		throw new \RuntimeException('Inconsistent physical buffer input accepted');
	} catch (\LogicException $error) {
		if ($error->getMessage() !== $reason) throw $error;
	} finally {
		array_shift($first->instructions);
	}
}

// Verify the relocation extent independently of the emitted instructions, including synthetic text owners.
foreach ([
	['string', null, false, physical_transfer_action::move, null],
	['text_builder', 'wide_u8', false, physical_transfer_action::move, 24],
	['string_parts_builder', 'wide_string', false, physical_transfer_action::move, 32],
	['sequence', 'string', false, physical_transfer_action::commit, 0],
	['sequence', 'in4x80_i64', false, physical_transfer_action::move, 80],
	['sequence', 'i64', true, physical_transfer_action::sparse_move, 0],
] as [$kind, $key, $sparse, $operation, $bytes]) {
	$source = new scalar_place('src', $kind);
	if ($kind === 'sequence') {
		$source->bind_buffer($key, $sparse);
		$unit->elements->owner($key, $sparse, []);
	}
	$plans = $unit->elements->transfers($source);
	$move = $plans->for_operation(sequence_assignment::move);
	$copy = $plans->for_operation(sequence_assignment::copy);
	if ($move->key !== $key || $copy->key !== $key || $move->action !== $operation || $move->bytes !== $bytes
		|| $copy->action !== ($sparse ? physical_transfer_action::sparse_copy : physical_transfer_action::copy)
		|| $copy->parts !== ($kind === 'string_parts_builder')) throw new \RuntimeException("Incorrect transfer for $key");
}

// A later layout can refine an opaque element without rebinding the original owner.
$late = new scalar_place('late', 'sequence');
$late->bind_buffer('r_Late', false);
$unit->elements->owner('r_Late', false, []);
$opaque = $unit->elements->transfers($late);
$unit->elements->owner('r_Late', false, []);
if ($opaque !== $unit->elements->transfers($late)) throw new \RuntimeException('Duplicate owner plan');
$overlay = new lowered_slot_layout(new physical_geometry(8, 8));
$unit->elements->bind('r_Late', ['r_Late'=>new lowered_layout('r_Late', ['word'=>'i64'], scalar_union_slot: $overlay)]);
if ($unit->elements->transfers($late)->move->action !== physical_transfer_action::move
	|| $opaque->move->action !== physical_transfer_action::commit) throw new \RuntimeException('Stale opaque owner move');

$rows = new lowered_layout('rows', ['value'=>'string']);
$nullable = new lowered_layout('optional_rows', ['payload'=>'rows'], nullable_inline_element: true);
$unit->elements->layouts(['rows'=>$rows, 'optional_rows'=>$nullable]);
foreach ([
	'i64'=>physical_range_acquisition::bytes,
	'string'=>physical_range_acquisition::bound,
	'forward_rows'=>physical_range_acquisition::forwarded,
	'forward_optional_rows'=>physical_range_acquisition::bound,
] as $provider => $expected) {
	$range = $unit->elements->ranges[$provider];
	if ($range->descriptor->range_provider() !== $provider || $range->acquisition !== $expected) {
		throw new \RuntimeException("Incorrect acquisition for $provider");
	}
}
