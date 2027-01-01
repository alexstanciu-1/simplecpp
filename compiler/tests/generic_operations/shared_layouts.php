<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__, 2);
require_once $compiler . '/boot.php';
require_once $compiler . '/05_backend/lowering/scalars.php';
require_once $compiler . '/05_backend/emit_llvm_2/target.php';

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
struct Tag {public int $id=4; public function __destruct(){echo "D";}}
data struct Cell<T> { public T $value; }
function probe<T>(const Cell<int> &$a,const Cell<string> &$b,const Cell<Tag> &$t,const Cell<T> &$x):int {return $a->value;}
function make<T>(const Cell<T> &$x):Cell<int> {return {value:11};}
function text<T>(const Cell<T> &$x):Cell<string> {return {value:"fixed"};}
function open<T>(const Cell<T> &$x):Cell<T> {return {value:$x->value};}
$c Cell<int>={value:7};
$t Cell<string>={value:"hi"};
$i=make<int>($c);
$m=text<int>($c);
$n=open<int>($c);
$tag Tag;
$q Cell<Tag>={value:$tag};
echo probe<int>($c,$t,$q,$c),":",$i->value,":",$m->value,":",$n->value;
return 8;
PHS;

$file = new source_file('main.phs', $source, flavor::php);
$program = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
$program->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
$unit = (new Lowering_Publication($program))->finish()['main.phs'];
$probe = $unit->operations['probe'];
$word = $unit->operations['make']->layouts;
$text = $unit->operations['text']->layouts;
if (count($unit->operations) !== 4 || $unit->operations['open']->layouts
	|| count($word) !== 1 || current($word)->fields !== ['value'=>'i64'] || current($word)->managed_value
	|| count($text) !== 1 || current($text)->fields !== ['value'=>'string'] || !current($text)->managed_value) {
	throw new \RuntimeException('Expected ordinary closed result layouts and an unresolved open result');
}

// Even an unused closed parameter contributes its embedded layout and destructor to the body.
if (count($probe->layouts) !== 4 || array_intersect_key($probe->layouts, $word + $text) !== $word + $text
	|| !isset($probe->layouts['r_Tag'], $probe->destructors['r_Tag'])
	|| !array_any($probe->layouts, static fn(lowered_layout $layout): bool => ($layout->fields['value'] ?? null) === 'r_Tag')) {
	throw new \RuntimeException('Shared parameters lost a concrete layout or embedded destructor');
}

// The installed convention must recover the same source mapping across gaps and split inputs.
$data = (new record_projection())->interface_data();
$data['places'] = [[1, 'a'], [1, 'b'], [3, null], [4, null]];
$data['fixed_references'] = [2=>'ordinary'];
$mapping = record_projection::installed($data);
if (!$mapping->ordinary_input(3) || !$mapping->borrows_owner(4) || $mapping->borrows_owner(3)
	|| $mapping->ordinary_input(2) || $mapping->borrows_owner(1) || $mapping->interface_data() !== $data)
	throw new \RuntimeException('Installed projection confused a source position with a physical place');

// Even a declared projected address must never be treated as an incoming word.
foreach (['p0', 'p' . count($probe->signature->inputs)] as $incoming) {
	try {
		$probe->store(new scalar_place('p0', 'element'), $incoming);
		throw new \RuntimeException('Expected an invalid projected parameter store to fail before emission');
	} catch (\LogicException $error) {
		if ($error->getMessage() !== 'Invalid projected parameter store') throw $error;
	}
}

if (isset($argv[2])) {
	require_once $compiler . '/05_backend/emit_llvm_2/renderer.php';
	file_put_contents($argv[2], (new Llvm2_Renderer())->render($unit, 'main.phs'));
}
echo "Shared signature layouts passed\n";
