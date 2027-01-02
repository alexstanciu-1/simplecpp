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
	$b buffer<int>;
	$b->grow_to(1);
	$b->construct_next(3);
	echo first<int>($b);
	return 0;
	PHS;
$file = new source_file('main.phs', $source, flavor::php);
$program = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
$program->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
$unit = (new Lowering_Publication($program))->finish()['main.phs'];
$ir = (new Llvm2_Renderer())->render($unit, 'main.phs');
if (!str_contains($ir, 'define i64 @fn_g.first(ptr %layout0, ptr %d0, ptr %stride0, ptr %p0, ptr %out)')) {
	throw new \RuntimeException('Expected separate range, value and stride projections');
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
