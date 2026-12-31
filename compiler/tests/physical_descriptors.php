<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../05_backend/emit_llvm_2/target.php';
require_once __DIR__ . '/../05_backend/emit_llvm_2/renderer.php';

putenv('SCPP_SHARED_GENERICS=unified');
putenv('SCPP_GENERIC_VISIBILITY=shared');
Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = <<<'PHS'
	function transfer<T>(T $x):T where T:Integer { return move($x); }
	function relay<T>(T $x):T where T:Integer { return transfer<T>(move($x)); }
	function combine<A,B>(A $a, B $b):int where A:Integer, B:Integer { return ($a + $a) + 100 * ($b + $b); }
	function reverse<X,Y>(X $x, Y $y):int where X:Integer, Y:Integer { return combine<Y,X>($y,$x); }
	function keep<T>(const T &$value):T { return $value; }
	function duplicate<T>(buffer<T,2> &$b):void { $b->grow_and_copy_from(5, 1, $b, 0, 2); }
	function first<T>(const buffer<T> &$b):T { return $b->read_initialized(0); }
	function via_buffer<T>(const buffer<T> &$b):T { return first<T>($b); }
	function capacity_of<T>(const buffer<T> &$b):int { return $b->capacity(); }
	class Item { public int $n = 9; }
	struct Child { public ?Item $item; }
	struct Row { public Child $child; public int $id; }

	$u byte = 254;
	echo (int)relay<byte>($u), relay<int>(40);
	$t float = 1.5;
	$row Row;
	$item ?Item = new Item();
	echo (int)keep<float>($t);
	$copy = keep<Row>($row);
	$alias = keep<?Item>($item);
	$a buffer<int,2>;
	$a->construct_next(1);
	$a->construct_next(2);
	duplicate<int>($a);
	$b buffer<int>;
	$b->grow_to(1);
	$b->construct_next(3);
	echo first<int>($b), via_buffer<int>($b), capacity_of<int>($b), reverse<byte,int>($u, 3);
	return 0;
	PHS;
$file = new source_file('main.phs', $source, flavor::php);
$program = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs'=>$file], new entry_target(31));
$program->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
$unit = (new Lowering_Publication($program))->finish()['main.phs'];

// Capture physical roles independently of the spelling exposed by the reference emitters.
$actual = [];
foreach ($unit->symbols as $symbol) {
	foreach ($symbol->body->shared_calls ?? [] as $call) {
		$actual[] = [$call->name, ...array_map(static fn(?lowered_descriptor $binding): ?array =>
			$binding ? [$binding->role, $binding->slot] : null, $call->bindings)];
	}
}
$element = descriptor_role::element;
$range = [descriptor_role::buffer, 'i64'];
$word = [$element, 'i64'];
if ($actual !== [
	['relay', [$element, 'u8']], ['relay', $word], ['keep', [$element, 'f64']],
	['keep', [$element, 'r_Row']], ['keep', [$element, 'shared']],
	['duplicate', $range, null], ['first', $range, $word, $word],
	['via_buffer', $range, $word, $word], ['capacity_of'], ['reverse', [$element, 'u8'], $word],
]) throw new \RuntimeException('Wrong concrete descriptor roles or projection order');
$forwarded = $unit->operations['relay']->shared_calls;
if (count($forwarded) !== 1 || $forwarded[0]->name !== 'transfer' || count($forwarded[0]->bindings) !== 1
	|| $forwarded[0]->bindings[0]->name !== 'd0'
	|| $forwarded[0]->bindings[0]->role !== descriptor_role::parameter) {
	throw new \RuntimeException('Relay did not forward its Integer parameter');
}

// Reject incomplete provider sequences before recording dependencies or emitting any imported call.
$requirements = new Runtime_Requirements();
$parameters = $unit->operations['relay']->signature->shared->projections();
foreach ([
	[[], 'Incomplete shared signature transfer'],
	[['d1'], 'Unbound transfer provider d1 at 0'],
] as [$providers, $reason]) {
	$broken = new scalar_signature('transfer', ['view'], null, false);
	$broken->forward_providers($forwarded[0]->shared, $providers);
	try {
		$requirements->shared_call($broken, $parameters);
		throw new \RuntimeException('Missing forwarded descriptor accepted');
	} catch (\LogicException $error) {
		if ($error->getMessage() !== $reason || $requirements->all()) throw $error;
	}
}
$requirements->shared_call($forwarded[0], $parameters);
foreach (['reverse'=>['d1', 'd0'], 'via_buffer'=>['layout0', 'd0', 'stride0']] as $name => $expected) {
	$calls = $unit->operations[$name]->shared_calls;
	if (count($calls) !== 1 || !$calls[0]->forwarded || array_column($calls[0]->bindings, 'name') !== $expected) {
		throw new \RuntimeException("Wrong forwarded providers in $name");
	}
}
if (array_keys($requirements->all()) !== ['generic-storage']) throw new \RuntimeException('Forwarding pulled in concrete storage');

$fields = new lowered_layout('Tree', ['word'=>'i64', 'values'=>'sequence', 'wide'=>'sequence', 'ordered'=>'sequence'],
	sequence_elements: ['values'=>new compact_buffer('i64'), 'wide'=>new compact_buffer('wide_i64'),
		'ordered'=>new compact_buffer('forward_r_Row')]);
$children = array_map(static fn(lowered_descriptor $child): array => [$child->role, $child->slot],
	iterator_to_array($fields->descriptor_fields()));
if ($children !== ['word'=>$word, 'values'=>$range, 'wide'=>[$element, 'compact_wide_i64'],
	'ordered'=>[descriptor_role::forward_buffer, 'r_Row']]) throw new \RuntimeException('Lost a member range policy');

// Emit LLVM before the C++ backend adds its header requirements to this unit.
// Integer arithmetic uses fixed scratch without a forwarded provider.
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
	throw new \ErrorException($message, 0, $severity, $file, $line);
}, E_DEPRECATED);
try {
	$ir = (new Llvm2_Renderer())->render($unit, 'main.phs');
} finally {
	restore_error_handler();
}
foreach ([
	'%physical = type {i64,i64,ptr,ptr,ptr,i1,ptr,i64}',
	'@physical.integer.1.1.0.255 = private constant {%physical, i64, i64}',
	'call i64 @fn_g.transfer(ptr %d0,',
	'call i64 @fn_g.combine(ptr %d1, ptr %d0,',
	'call i64 @fn_g.first(ptr %layout0, ptr %d0, ptr %stride0,',
	'call i64 @fn_g.keep(ptr @physical.trivial.8.8,',
	'@physical.shared = private constant %physical {i64 8, i64 8, ptr @strong.acquire, ptr @strong.retire, ptr @compound.replace,',
	'@physical.r_Row = private constant %physical {i64 16, i64 8, ptr @compound.acquire, ptr @compound.retire, ptr @compound.replace,',
	'@physical.r_Row.fields = private constant [2 x %member]',
	'@physical.r_Child.fields = private constant [1 x %member]',
	'define i64 @fn_g.first(ptr %layout0, ptr %d0, ptr %stride0, ptr %p0, ptr %out)',
	'define i64 @fn_g.capacity_of(ptr %p0, ptr %out)',
] as $part) {
	if (substr_count($ir, $part) !== 1) throw new \RuntimeException("Expected one LLVM descriptor fragment $part");
}
$cpp = new Scalar_Cpp(cross_unit: true, entry_digits: 31);
$cpp->unit($unit);
$text = $cpp->finish_standalone();
foreach ([
	'g_element_u8{g_copy_1, 0, 255,', 'scpp_g_transfer(d0,', 'scpp_g_keep(&g_element_r_Row,',
	'scpp_g_duplicate(&scpp_ir::buffer_owner<int64_t>::layout, nullptr,',
	'scpp_g_combine(d1, d0,', 'scpp_g_first(layout0, d0, stride0,',
	'scpp_g_first(&scpp_ir::buffer_owner<int64_t>::layout, &g_element_i64, &g_element_i64,',
] as $part) {
	if (substr_count($text, $part) !== 1) throw new \RuntimeException("Expected one C++ descriptor fragment $part");
}

/** Runtime 2 admits a bounded local owner without a collection parameter. */
function lower_local_buffers(string $client): structured_unit
{
	$source = <<<'PHS'
		function via_heap<T>(T $x):T {
			$b buffer<T>;
			$b->grow_to(1);
			$b->construct_next($x);
			return $b->read_initialized(0);
		}
		function via_inline<T>(T $x):T {
			$b buffer<T,2>;
			$b->construct_next($x);
			return $b->read_initialized(0);
		}
		#[Specialize]
		function typed_inline<T>(T $x):T {
			$b buffer<T,2>;
			$b->construct_next($x);
			return $b->read_initialized(0);
		}
		#[Specialize]
		function oversized<T>(T $x):T {
			$b buffer<T,100>;
			$b->construct_next($x);
			return $b->read_initialized(0);
		}
		PHS;
	$file = new source_file('locals.phs', $source . "\n" . $client, flavor::php);
	$program = (new Program_Frontend())->prepare_sources('locals.phs', ['locals.phs'=>$file], new entry_target(31));
	$program->session->bind_value_abi(Llvm2_Target::abi(), services: Llvm2_Target::services());
	return (new Lowering_Publication($program))->finish()['locals.phs'];
}

foreach ([
	'struct Large { public int $a; public int $b; public int $c; public int $d; } $v Large; $copy = via_inline<Large>($v); return 0;',
	'$v ?string = null; $copy = via_inline<?string>($v); return 0;',
] as $client) {
	try {
		lower_local_buffers($client);
		throw new \RuntimeException('Missing fixed transport silently specialized');
	}
	catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), 'Unavailable descriptor for via_inline')) throw $error;
	}
}

$unit = lower_local_buffers(<<<'PHS'
	struct Large { public int $a; public int $b; public int $c; public int $d; }
	$n byte = 255;
	echo via_heap<int>(529), (int)via_heap<byte>($n);
	echo via_inline<int>(529), (int)via_inline<byte>($n);
	echo oversized<int>(529);
	$value Large;
	$copy = typed_inline<Large>($value);
	return 0;
	PHS);
$ir = (new Llvm2_Renderer())->render($unit, 'locals.phs');
if (substr_count($ir, 'define i64 @fn_g.via_heap(ptr %layout0, ptr %d0, ptr %stride0, ptr %p0, ptr %out)') !== 1
	|| substr_count($ir, 'define i64 @fn_g.via_inline(ptr %inline_layout0, ptr %inline_codec0, ptr %d0, ptr %stride0, ptr %p0, ptr %out)') !== 1
	|| substr_count($ir, 'call i64 @fn_g.via_heap(') !== 2 || substr_count($ir, 'call i64 @fn_g.via_inline(') !== 2
	|| isset($unit->operations['oversized'])) {
	throw new \RuntimeException('Expected shared local buffers only for fixed slots within the frame budget');
}

// Text publication is optional in the compiler checkout. Check lowering before target validation.
$unit = lower_local_buffers(<<<'PHS'
	$text ?string = null;
	$again = typed_inline<?string>($text);
	echo via_heap<string>("abcdefghijklmnopqrstuvwxyz");
	echo via_inline<string>("abcdefghijklmnopqrstuvwxyz");
	return 0;
	PHS);
$calls = $unit->symbols['func:main']->body->shared_calls;
if (array_map(static fn(scalar_signature $call): string => $call->name, $calls) !== ['via_heap', 'via_inline']
	|| $calls[1]->bindings[1] !== null) {
	throw new \RuntimeException('A compact nullable text range does not grant fixed value transport');
}
$compact = [];
foreach ($unit->symbols as $symbol) {
	foreach ($symbol->body->instructions ?? [] as $step) {
		if ($step instanceof lowered_cleanup_edge) $step = $step->step;
		if ($step instanceof collection_leaf && $step->buffer === 'buffer_shared') $compact[$step->op] = true;
	}
}
if (!isset($compact['append_compact_text'], $compact['read_compact_text'])) {
	throw new \RuntimeException('Specialized nullable text lost its compact cell operations');
}
echo "Physical descriptor bindings and ABI passed\n";
