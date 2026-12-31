<?php

declare(strict_types=1);

use scpp\compiler\{flavor, generic_parameter_type, source_file, Source_Frontend, type_registry, diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend, Generic_Capabilities, Value_Storage as Storage};

require_once __DIR__ . '/../../../boot.php';

$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric","json"]}}}');
$count = 0;
$check = function (string $body, ?string $reason = null) use ($root, &$count): void {
	file_put_contents("$root/main.phs", $body . ' return 0;');
	++$count;
	try {
		(new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
		if ($reason !== null) throw new RuntimeException("Expected $reason in $body");
	} catch (diagnostic|diagnostic_group $error) {
		if ($reason === null || !str_contains($error->getMessage(), $reason)) throw $error;
	}
};

$check('function f<T>(T $x):void where T: List {}', 'Unknown or duplicate generic capability');
$check('function f<T>(T $x):void where T: Countable {}', 'Unknown or duplicate generic capability');
$implicit = new generic_parameter_type('T', Generic_Capabilities::IMPLICIT_ELEMENT);
if (!$implicit->supports_all(Generic_Capabilities::ELEMENT | Generic_Capabilities::COPY)
	|| $implicit->supports_all(Generic_Capabilities::COUNTABLE)) throw new RuntimeException('Implicit declaration leaked into observations');
$integer = new generic_parameter_type('I', Generic_Capabilities::INTEGER);
$required = Generic_Capabilities::INTEGER | Generic_Capabilities::HASH_KEY | Generic_Capabilities::ELEMENT;
if (!$integer->supports_all($required) || !type_registry::integer()->supports_all($required, flavor::php)) {
	throw new RuntimeException('Integer promises differ from the concrete family');
}
$list = 'data struct Items<T> implements List<T> { public T $value; public function size():int {return 1;} '
	. 'public function at(int $index):T {return $this->value;} } $items Items<int>;';
$alias_list = str_replace(['size():int', 'at(int $index)'], ['size():int64', 'at(int64 $index)'], $list);
$check($alias_list);
$check(str_replace('size():int64', 'size():byte', $alias_list), 'Invalid or missing List method: size');
$check(str_replace('at(int64 $index)', 'at(int64 &$index)', $alias_list), 'Invalid or missing List method: at');
$check(str_replace('at(int64 $index)', 'at(int64 $index = 0)', $alias_list), 'Invalid or missing List method: at');
$check(str_replace('at(int64 $index):T', 'at(int64 $index):int64', $alias_list), 'Invalid or missing List method: at');
$prepared = (new Source_Frontend())->prepare(new source_file('roles', $list . ' return 0;', flavor::php), new entry_target(31));
$items = $prepared->body()->statements[0]->type_def();
if (!$items->supports_all(Generic_Capabilities::POSITIONAL | Generic_Capabilities::KEY_ITERABLE | Generic_Capabilities::COLLECTION
	| Generic_Capabilities::ITERABLE | Generic_Capabilities::COUNTABLE | Generic_Capabilities::ELEMENT)) throw new RuntimeException('Lost List promise');
foreach ([Generic_Capabilities::MAP, Generic_Capabilities::APPEND, Generic_Capabilities::INSERT, Generic_Capabilities::REPLACE,
	Generic_Capabilities::WRITABLE_ITERATION] as $permission) {
	if ($items->supports_all($permission)) throw new RuntimeException('Read-only list gained an unrelated permission');
}

// Checked read and replacement suffice for eager updates on a local list without a storage projection.
$writable = str_replace(['implements List<T>', 'public T $value;'], ['implements List<T>, IndexReplaceable<T,int>',
	'public T $value; public function replace(int $index,T $value):void {$this->value=$value;}'], $list);
$check($writable . ' $items[0]=4; $items[0]+=2; $items[0]++; echo $items[0];');
$check(str_replace(', IndexReplaceable<T,int>', '', $writable) . ' $items[0]+=2;', 'Indexed compounds require a mutable collection');
$check(str_replace('List<T>, ', '', $writable) . ' $items[0]++;', 'Indexed read requires');
$check($writable . ' $items[0]??=2;', 'Indexed compounds require a mutable collection');
$check(str_replace('Items<int>', 'Items<Items<int>>', $writable) . ' $items[0][0]+=2;', 'Indexed compounds require a mutable collection');
$check($writable . ' $f=function() use ($items):void {$items[0]+=2;}; $f();', 'Cannot write to by-value capture');
$check($writable . ' foreach ($items as &$x) {$x++;}', 'Writable foreach requires');

$check('function f<T>(T $x):int {return $x + 10;}', 'Unsupported binary');
$check('function f<T,U>(T $x,U $y):T where T: Integer, U: Integer {return $x + $y;}', 'Unsupported binary');
$check('function f<T>(T $x):T where T: Integer {return $x += 10;} $n int = 1; f<int>($n);');
$check('function f<T>(T $x):T where T: Integer {return $x += (T)10;} $n byte = 1; f<byte>($n);');
$check('function f<T>(T $x):T where T: Integer {return $x + (T)256;} $n byte = 1; f<byte>($n);', 'outside');
$check('function f<T>(T $x):T where T: Integer {return $x + (T)256;} $n int = 1; f<int>($n);');
$types = 'struct S {public int $x;} class C {public int $x;} enum E:int {case X=1;} '
	. 'struct Drop {public int $x;public function __destruct(){}} struct Outer {public Drop $d;} ';
$integers = explode(' ', 'int int8 int16 int32 byte uint16 uint32');
$elements = [...$integers, ...explode(' ', 'uint64 float bool string mixed dynamic E ?E S C value<C> shared<S> weak<S> ?int ?float ?bool ?string ?int8 ?int16 ?uint32 ?S '
	. 'vector<int> vector<string> hash<int,string> hash<string,string> text_builder string_parts_builder Exception ?Exception json_document json_pull_reader function<int()>')];
$rejected = explode(' ', 'unique<S> Drop Outer ?Drop');
$keys = [...$integers, 'uint64', 'string', 'C', 'shared<S>'];
$all = [...$elements, ...$rejected];
foreach ($all as $type) {
	$callable = $type === 'function<int()>';
	$input = $callable ? 'T $x' : '';
	$caller = $callable ? 'function test(' . $type . ' $x):int {return accept($x);}' : 'function test():int {return accept<' . $type . '>();}';
	foreach (['' => 'implicit Element', 'Element' => 'Element', 'Integer' => 'Integer', 'HashKey' => 'HashKey'] as $name => $label) {
		$constraint = $name === '' ? '' : ' where T: ' . $name;
		$allowed = in_array($type, match ($name) {
			'Integer' => $integers,
			'HashKey' => $keys,
			default => $elements,
		}, true);
		$check($types . 'function accept<T>(' . $input . '):int' . $constraint . ' {return 1;} ' . $caller,
			$allowed ? null : "must satisfy $label");
	}
}
echo count($keys) . '/' . count($all) . " HashKey, ";
echo count($elements) . '/' . count($all) . " Element, " . count($integers) . '/' . count($all) . " Integer\n";

foreach (['A', '?A'] as $type) {
	$box = 'data struct Box<T> {public T $value;} struct Holder {public Box<' . $type . '> $v;} ';
	foreach (['' => null, 'public function __destruct(){}' => 'implicit Element'] as $drop => $error) {
		$a = 'struct A {public int $n;' . $drop . '} ';
		$check($a . $box, $error);
		$check($box . $a, $error);
	}
}
// A composed range can transfer an authored record without granting public move.
$previous = scpp\compiler\Generic_Policy::select_compact(true);
try {
	$accept = 'function accept<T>():int where T: Element {return 1;} ';
	$move = 'function transfer<T>():int where T: Movable {return 1;} ';
	foreach (['Drop', 'Outer', '?Drop'] as $name) {
		$check($types . $accept . 'accept<' . $name . '>();');
	}
	foreach (['Drop', 'Outer', '?Drop'] as $name) $check($types . $move . 'transfer<' . $name . '>();', 'must satisfy Movable');
	foreach (['private', 'protected'] as $visibility) {
		$hidden = 'struct Hidden {public int $x;' . $visibility . ' function __destruct(){}} ';
		$check($hidden . $accept . 'accept<Hidden>();', 'must satisfy Element');
	}
	$check($types . $accept . 'accept<unique<Drop>>();', 'must satisfy Element');
	$check($types . $accept . 'accept<shared<Drop>>(); accept<weak<Drop>>();');
	$check('struct EmptyDrop {public function __destruct(){}} ' . $accept . 'accept<EmptyDrop>();', 'must satisfy Element');
} finally {
	scpp\compiler\Generic_Policy::select_compact($previous);
}
$check('function f<A,B>(const A &$a,const B &$b):bool where B: Equatable, A: Copyable {return $b !== $b;}');
$check('function f<T>(T $x):bool {return $x === $x;}', 'Unsupported binary');
$check('function f<T>(T $x):bool where T: Equatable {return $x == $x;}', 'Unsupported binary');
$check('function f<A,B>(A $a,B $b):bool where A: Equatable, B: Equatable {return $a === $b;}', 'Unsupported binary');
$check('function f<T>(T $x):T where T: Element {return move($x);}', 'Movable');
$check('function f<T>():T { $x T; return $x; }', 'DefaultConstructible');
$check('function f<T>(T $v):T where T: Equatable {return $v;}', 'Copyable');
$check('function f<T>(T $x):T where T: Copyable, Element {return $x;}');
$check('function f<T>(const vector<T> &$v):int where T: Copyable {return 1;}', 'must satisfy Element');
$check('function f<T>(const T &$x):int {return 0;} function g<U>(const U &$x):int where U: Copyable {return f<U>($x);}', 'implicit Element');
$check('function f<T>(const T &$x):int where T: Integer {return 0;} function g<U>(const U &$x):int {return f<U>($x);}', 'Integer');
$check('data struct Box<T>{public T $x;} function f<U>(U $x):Box<U> where U: Copyable {return {x:$x};}', 'implicit Element');
foreach (['Q: Copyable', 'T: Integer, T: Element', 'T: Element, Element', 'T: Unknown'] as $bad) {
	$check('function f<T>():int where ' . $bad . ' {return 0;}', 'Unknown or duplicate');
}
foreach (['where', 'where T:', 'where T: Copyable,'] as $bad) {
	$check('function f<T>():int ' . $bad . ' {return 0;}', 'Expected identifier');
}
$check('function f<K>(const hash<int,K> &$h):int {return count($h);}', 'must satisfy HashKey');
$check('function f<K>(const hash<int,K> &$h):int where K: Equatable {return 1;}', 'must satisfy HashKey');
$check('function f<V>(const hash<V,string> &$h):int where V: Copyable {return 1;}', 'must satisfy Element');
$check('function f<V>(const vector<vector<V>> &$v):int where V: DefaultConstructible {return 1;}', 'must satisfy Element');
$check('function f<K>(K $k):bool where K: HashKey {return $k === $k;}', 'Unsupported binary');
$check('function f<K>(K $k):K where K: HashKey {return $k;}');
$check('function f<V>(const hash<V,int8> &$h,int8 $k):V {return $h[$k];}');
$check('function f<V>(const hash<V,float> &$h):int {return 1;}', 'must satisfy HashKey');
$check('function f<T>(const hash<vector<T>,string> &$a):T {return $a["a"][0];}');
$check('function f<T>(const vector<hash<T,int>> &$a):T {return $a[0][0];}');
$check('function f<T>(const hash<int,vector<T>> &$a):int {return 0;}', 'must satisfy HashKey');
$check('function f<T>(const vector<T> &$x):int {return count($x);} function g<Q>(const vector<vector<Q>> &$x):int {return f<vector<Q>>($x);}');
$check('function f<V,K>(const hash<V,K> &$a,K $k):V where K: HashKey {foreach ($a as $key => $v) {return $v;} return $a[$k];}');
$check('function f<K>(const hash<int,K> &$a,K $k):void where K: HashKey {$a[$k]=1;}', 'read-only');
$check('function f<K>(hash<int,K> &$a):void where K: HashKey {$a[]=1;}', 'append');
$check('function f<K>(const hash<int,K> &$a):int where K: HashKey {return $a[1];}', 'key');
$check('function f<K>(const hash<int,K> &$a,K $k):int where K: HashKey {return $a[$k];} function g<Q>(const hash<int,Q> &$a,Q $k):int where Q: Integer {return f<Q>($a,$k);}');
$check('function f<T>(const vector<T> &$a):int {return 1;} function g():void {$a vector<int8> = [];}', 'Unavailable runtime specialization');
$check('function f<K>():void where K: HashKey {$a hash<int,K> = [];} f<int8>();', 'resolved as hash<int64,int8>');
$check('data struct Index<V,K> where K: HashKey {public hash<V,K> $rows;}');
$check('data struct Index<V,K> {public hash<V,K> $rows;}', 'must satisfy HashKey');
$check($types . 'function pass<K>():void where K: HashKey {} pass<?C>();');
$check('function f<T>(hash<T,int> &$a,T $v):void {$a[]=$v;}');
$check('function f<K>(hash<int,K> &$a,K $k):void where K: HashKey {$a[$k] += 1; $a[$k]++;}');
$check('function f<T>(const vector<T> &$a):bool {return $a[0] === $a[0];}', 'Unsupported binary');
$check('function f<T>(const hash<T,string> &$h):int {return count($h);} function g<U>(const hash<vector<U>,string> &$a):int {return f<vector<U>>($a);}');
$check('function f<V,K>(const hash<V,K> &$h,K $k):V where K: HashKey {return $h[$k];} function g<A,B>(const hash<A,B> &$h,B $k):A where B: HashKey {return f<B,A>($h,$k);}', 'must satisfy HashKey');
echo "$count checks passed\n";

/** Vary native evidence independently of the source copy and replacement permissions. */
final class element_probe extends scpp\compiler\type_definition
{
	public function __construct(private int $facts /** uint32 */)
	{
		parent::__construct('ElementProbe');
	}

	public function cpp_type(): string
	{
		return 'ElementProbe';
	}

	public function storage_facts(): int /** uint32 */
	{
		return $this->facts;
	}

	public function supports_value_copy(): bool
	{
		return true;
	}
}

$base = Storage::STORABLE | Storage::COPY | Storage::MOVE_CONSTRUCT | Storage::DESTROY;
$direct = $base | Storage::MOVE_ASSIGN;
$staged = $base | Storage::REPLACEMENT;
foreach ([$direct, $staged] as $complete) {
	if (!Generic_Capabilities::supports_element(new element_probe($complete))) throw new RuntimeException('Lost replacement strategy');
	foreach ([Storage::MOVE_CONSTRUCT, Storage::DESTROY, Storage::COPY, Storage::STORABLE] as $required) {
		if (Generic_Capabilities::supports_element(new element_probe($complete ^ $required))) throw new RuntimeException('Missing evidence admitted');
	}
}
foreach ([$base, $direct | Storage::IN_PLACE_ONLY, $direct | (Storage::MOVE_CONSTRUCT << 4),
	$staged ^ Storage::STAGE, $staged ^ Storage::TRANSFER, $staged ^ Storage::RETIRE] as $partial) {
	if (Generic_Capabilities::supports_element(new element_probe($partial))) throw new RuntimeException('Incomplete replacement or forbidden move admitted');
}
echo "16 storage checks passed\n";
