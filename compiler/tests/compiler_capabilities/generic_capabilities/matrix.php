<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Module_Loader, Program_Frontend, Generic_Capabilities, Value_Storage as Storage};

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

$check('function f<T>(T $x):int {return $x + 10;}', 'Unsupported binary');
$check('function f<T,U>(T $x,U $y):T where T: Integer, U: Integer {return $x + $y;}', 'Unsupported binary');
$check('function f<T>(T $x):T where T: Integer {return $x += 10;}', 'Expected ;');
$check('function f<T>(T $x):T where T: Integer {return $x + (T)256;} $n byte = 1; f<byte>($n);', 'outside');
$check('function f<T>(T $x):T where T: Integer {return $x + (T)256;} $n int = 1; f<int>($n);');
$types = 'struct S {public int $x;} class C {public int $x;} enum E:int {case X=1;} '
	. 'struct Drop {public int $x;public function __destruct(){}} struct Outer {public Drop $d;} ';
$integers = explode(' ', 'int int8 int16 int32 byte uint16 uint32');
$elements = [...$integers, ...explode(' ', 'uint64 float bool string E S C value<C> shared<S> weak<S> ?int ?float ?bool ?string ?int8 ?int16 ?uint32 ?S '
	. 'vector<int> vector<string> hash<int,string> hash<string,string> text_builder string_parts_builder Exception ?Exception json_document json_pull_reader function<int()>')];
$rejected = explode(' ', 'unique<S> Drop Outer ?Drop mixed dynamic ?E');
$all = [...$elements, ...$rejected];
foreach ($all as $type) {
	$callable = $type === 'function<int()>';
	$input = $callable ? 'T $x' : '';
	$caller = $callable ? 'function test(' . $type . ' $x):int {return accept($x);}' : 'function test():int {return accept<' . $type . '>();}';
	foreach (['' => 'implicit Element', 'Element' => 'Element', 'Integer' => 'Integer'] as $name => $label) {
		$constraint = $name === '' ? '' : ' where T: ' . $name;
		$allowed = in_array($type, $name === 'Integer' ? $integers : $elements, true);
		$check($types . 'function accept<T>(' . $input . '):int' . $constraint . ' {return 1;} ' . $caller,
			$allowed ? null : "must satisfy $label");
	}
}
echo count($elements) . '/' . count($all) . " Element, " . count($integers) . '/' . count($all) . " Integer\n";

foreach (['A', '?A'] as $type) {
	$box = 'data struct Box<T> {public T $value;} struct Holder {public Box<' . $type . '> $v;} ';
	foreach (['' => null, 'public function __destruct(){}' => 'implicit Element'] as $drop => $error) {
		$a = 'struct A {public int $n;' . $drop . '} ';
		$check($a . $box, $error);
		$check($box . $a, $error);
	}
}
$check('function f<A,B>(const A &$a,const B &$b):bool where B: Equatable, A: Copyable {return $b !== $b;}');
$check('function f<T>(T $x):bool {return $x === $x;}', 'Unsupported binary');
$check('function f<T>(T $x):bool where T: Equatable {return $x == $x;}', 'Unsupported binary');
$check('function f<A,B>(A $a,B $b):bool where A: Equatable, B: Equatable {return $a === $b;}', 'Unsupported binary');
$check('function f<T>(T $x):T where T: Element {return move($x);}', 'Movable');
$check('function f<T>():T { $x T; return $x; }', 'DefaultConstructible');
$check('function f<T>(T $v):T where T: Equatable {return $v;}', 'Copyable');
$check('function f<T>(T $x):T where T: Copyable, Element {return $x;}');
$check('function f<T>(const vector<T> &$v):int where T: Copyable {return 1;}');
$check('function f<T>(const T &$x):int {return 0;} function g<U>(const U &$x):int where U: Copyable {return f<U>($x);}', 'implicit Element');
$check('function f<T>(const T &$x):int where T: Integer {return 0;} function g<U>(const U &$x):int {return f<U>($x);}', 'Integer');
$check('data struct Box<T>{public T $x;} function f<U>(U $x):Box<U> where U: Copyable {return {x:$x};}', 'implicit Element');
foreach (['Q: Copyable', 'T: Integer, T: Element', 'T: Element, Element', 'T: Unknown'] as $bad) {
	$check('function f<T>():int where ' . $bad . ' {return 0;}', 'Unknown or duplicate');
}
foreach (['where', 'where T:', 'where T: Copyable,'] as $bad) {
	$check('function f<T>():int ' . $bad . ' {return 0;}', 'Expected identifier');
}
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
