<?php
declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend};

require_once __DIR__ . '/../../../../boot.php';

/** Probe one missing value descriptor at a time before emitting the explicit native controls. */
function compact_operations(string $dir, string $ops, string $type): string
{
	$explicit = preg_replace('/^function (put|change|get)</m', '#[Specialize] function $1<', $ops);
	foreach (['put', 'change', 'get'] as $name) {
		$probe = str_replace("#[Specialize] function $name<", "function $name<", $explicit);
		file_put_contents("$dir/ops.phs", $probe);
		try {
			(new Program_Frontend())->prepare((new Module_Loader())->load("$dir/module.json"), new entry_target(31));
			throw new RuntimeException("Unexpected shared transport for $name<$type>");
		} catch (diagnostic|diagnostic_group $e) {
			$reason = "Unavailable descriptor for $name<T=$type> because the argument cannot provide the required value transport (plan.provider at ";
			if (!str_contains($e->getMessage(), $reason)) throw $e;
		}
	}
	return $explicit;
}

// Generate disposable applications from independent expected values. Run through native.sh.
$root = $argv[1];
mkdir($root);
$cases = [];
foreach (['int8','byte','int16','uint16','int32','uint32','int'] as $type) {
	$cases[$type] = [$type, '17', '23', '(int)$v !== 23'];
	$cases['maybe_'.$type] = ["nullable<$type>", 'null', '23', '(int)($v ?? ('.$type.')0) !== 23'];
}
$cases += [
	'floating' => ['float', '1.5', '2.75', '$v !== 2.75'],
	'flag' => ['bool', 'false', 'true', '!$v'],
	'text' => ['string', '"first"', '"an independently owned heap string"', '$v !== "an independently owned heap string"'],
	'tag' => ['Tag', 'Tag::First', 'Tag::Next', '$v !== Tag::Next', 'enum Tag:uint16 { case First=17; case Next=23; }'],
	'point' => ['Point', '$first', '$second', '$v->n !== 23', 'struct Point {public int $n;}', '$first Point; $first->n=17; $second Point; $second->n=23;'],
	'label' => ['Label', '$first', '$second', '$v->s !== "a long enough string to be owned"', 'struct Label {public string $s;}', '$first Label; $first->s="one"; $second Label; $second->s="a long enough string to be owned";'],
	'shared' => ['shared<Node>', 'new Node()', '$owner', '$v->n !== 23', 'struct Node {public int $n;}', '$owner shared<Node> = new Node(); $owner->n=23;'],
	'weak' => ['weak<Node>', 'weak($owner)', 'weak($owner)', 'lock($v)->n !== 23', 'struct Node {public int $n;}', '$owner shared<Node> = new Node(); $owner->n=23;'],
	'implicit' => ['Node', 'new Node()', '$owner', '$v->n !== 23', 'class Node {public int $n;}', '$owner = new Node(); $owner->n=23;'],
	'tiny_tag' => ['Tiny', 'Tiny::First', 'Tiny::Next', '$v !== Tiny::Next', 'enum Tiny:int8 { case First=17; case Next=23; }'],
	'optional_text' => ['nullable<string>', 'null', '"a non-inline string with independent ownership"', '($v ?? "absent") !== "a non-inline string with independent ownership"'],
	'entry' => ['Entry','$first','$second','$v->n !== 23 || $v->s !== "a non-inline string with independent ownership"',
		'struct Entry { public string $s; public int $n; }', '$first Entry;$second Entry;$second->n=23;$second->s="a non-inline string with independent ownership";'],
	'optional_flag' => ['nullable<bool>', 'null', 'true', '!($v ?? false)'],
	'optional_float' => ['nullable<float>', 'null', '2.75', '($v ?? 0.0) !== 2.75'],
];
$ops = <<<'PHS'
function identity<T>(T $x):T { return $x; }
function replace<T>(T &$x, T $y):void { $x = $y; }
function relay_two<A,B>(buffer<B> &$b, int $n):void { grow<B>($b, $n); }
function grow<T>(buffer<T> &$b, int $n):void { $b->grow_and_copy_from($n,0,$b,0,$b->initialized_count()); }
function relay<T>(buffer<T> &$b, int $n):void { grow<T>($b, $n); }
function put<T>(buffer<T> &$b,T $v):void { $b->construct_next($v); }
function change<T>(buffer<T> &$b,T $v):void { $b->replace_initialized(0,$v); }
function get<T>(const buffer<T> &$b):T { return $b->read_initialized(0); }
PHS;
$wide = in_array('--wide', $argv, true);
$policy = (in_array('--inline', $argv, true) ? ',2' : ',0') . ($wide ? ',64' : ',32');
$ops = str_replace(['buffer<T>', 'buffer<B>'], ["buffer<T$policy>", "buffer<B$policy>"], $ops);
foreach ($cases as $name => $case) {
	[$type,$a,$b,$wrong,$decl,$setup] = $case + [4 => '', 5 => ''];
	$body = <<<'PHS'
DECL
function verify():int {
	SETUP
	$a TYPE = FIRST;
	$b TYPE = SECOND;
	$x buffer<TYPE>;
	$x->grow_to(1);
	$x->construct_next($a);
	$x->replace_initialized(0,$b);
	$c = identity<buffer<TYPE>>($x);
	replace<buffer<TYPE>>($c,$x);
	$x->clear();
	$v TYPE = $c->read_initialized(0);
	if (WRONG) {return 1;}
	relay<TYPE>($x,2);
	put<TYPE>($x,$a);
	change<TYPE>($x,$b);
	relay_two<string,TYPE>($x,4);
	if ($x->capacity() < 4) {return 3;}
	$x->copy_from(1,$x,0,1);
	$x->copy_from(1,$x,0,2);
	$c->grow_and_copy_from(8,0,$x,2,1);
	$v=$c->read_initialized(0);
	if (WRONG || $x->initialized_count()!==3) {return 4;}
	$v=get<TYPE>($x);
	$x->truncate(0);
	if (WRONG) {return 2;}
	return 0;
}
return verify();
PHS;
	$body = str_replace('buffer<TYPE>', "buffer<TYPE$policy>", $body);
	mkdir("$root/$name");
	copy(__DIR__ . '/compact/module.json', "$root/$name/module.json");
	file_put_contents("$root/$name/main.phs", strtr($body, ['TYPE'=>$type,'FIRST'=>$a,'SECOND'=>$b,'DECL'=>$decl,'SETUP'=>$setup,'WRONG'=>$wrong]));
	// Wide and inline layouts have separate storage admission probes.
	$needs_transport = $policy === ',0,32' && in_array($name, ['entry', 'optional_text'], true);
	$operations = $needs_transport ? compact_operations("$root/$name", $ops, $type) : $ops;
	file_put_contents("$root/$name/ops.phs", $operations);
}
