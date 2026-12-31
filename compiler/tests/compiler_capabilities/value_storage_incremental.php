<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../05_backend/emit_cpp/program.php';

use scpp\compiler\{carrier_storage, diagnostic, diagnostic_group, entry_target, flavor, Generic_Capabilities, Incremental_Project, Lowered_Declarations, source_file,
	Cpp_Native_Models, lowered_nullable_string_write, nullable_string_write, scalar_place, Program_Frontend, Source_Frontend, thread_access, type_definition, type_registry, Value_Storage};

function check_storage(bool $ok, string $message): void
{
	if (!$ok) throw new RuntimeException($message);
}

$target = new scalar_place('destination', 'nullable_string');
foreach (nullable_string_write::cases() as $op) {
	$source = match ($op) {
		nullable_string_write::clear => null,
		nullable_string_write::wrap => new scalar_place('value', 'string'),
		nullable_string_write::assign => $target,
	};
	$write = new lowered_nullable_string_write($target, $source);
	check_storage($write->op === $op && $write->may_throw() === ($source !== null), 'Nullable write and unwind edge');
}

/** Prepare each probe without a backend, including the negative cases. */
function storage_type(string $source): type_definition
{
	$body = (new Source_Frontend())->prepare(new source_file('storage', $source . ' return 0;', flavor::php), new entry_target(31));
	return $body->body()->statements[0]->type_def();
}

/** A provider exposing native move construction without any assignment recipe. */
final class construction_only_type extends type_definition
{
	public function __construct()
	{
		parent::__construct('ConstructOnly');
	}

	public function cpp_type(): string
	{
		return 'ConstructOnly';
	}

	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::MOVE_CONSTRUCT;
	}
}

$construct_only = new construction_only_type();
check_storage($construct_only->supports_value_move() && !$construct_only->supports_move_assignment(), 'Move construction leaked assignment');
$scalar = type_registry::resolve('float');
// A symbolic promise does not publish target hooks. An in-place native value may forbid all transfers.
$symbolic = new scpp\compiler\generic_parameter_type('T', scpp\compiler\Generic_Capabilities::COPY);
$movable = new scpp\compiler\generic_parameter_type('T', Generic_Capabilities::MOVE);
check_storage($movable->supports_value_move() && !$movable->supports_value_copy() && !$symbolic->supports_value_move(), 'Independent transfer promises');
check_storage($symbolic->supports_storage() && $symbolic->supports_value_copy()
	&& $symbolic->concrete_storage_support('copy_constructible') === null, 'Symbolic storage leaked native operations');
foreach ([0, Generic_Capabilities::COPY, Generic_Capabilities::ELEMENT] as $flags) {
	$element = new scpp\compiler\generic_parameter_type('T', $flags);
	$vector = $element->collection_type('vector', null);
	if ($flags !== Generic_Capabilities::ELEMENT) {
		check_storage($vector === null, 'Vector requires Element');
		continue;
	}
	check_storage($vector->supports_value_copy()
		&& $vector->concrete_storage_support('copy_constructible') === null, 'Symbolic vector copy evidence');
}
foreach ([Value_Storage::STAGE, Value_Storage::TRANSFER, Value_Storage::RETIRE] as $missing) {
	$partial = Value_Storage::REPLACEMENT ^ $missing;
	$composed = Value_Storage::compose($scalar->storage_facts(), $partial);
	check_storage($composed === $partial && !Value_Storage::can_replace($composed), 'Missing evidence inherited from sibling');
}
$fixed = Value_Storage::STORABLE | Value_Storage::IMMOVABLE;
$aggregate = Value_Storage::compose(Value_Storage::STORABLE | Value_Storage::NATIVE, $fixed);
check_storage(($aggregate & Value_Storage::IN_PLACE_ONLY) && $aggregate === $fixed && Value_Storage::evidence($aggregate, 'nothrow_move_constructible') === false,
	'Immovable subobject must preserve storage and prohibit transfer');
check_storage(!(Value_Storage::compose($fixed, 0) & Value_Storage::STORABLE), 'Unproven member granted storage');
foreach (['int', 'float', 'bool', 'string', 'byte', 'int8', 'int16', 'int32', 'uint16', 'uint32', 'uint64'] as $name) {
	$type = type_registry::resolve($name);
	check_storage($type !== null, $name . ' missing scalar definition');
	check_storage($type->supports_storage() && ($type->storage_facts() & Value_Storage::NATIVE) === Value_Storage::NATIVE,
		$name . ' scalar lifecycle');
	if (in_array($name, ['float', 'int8', 'int16'], true)) {
		check_storage(!$type->supports_collection_copy(), $name . ' acquired a collection recipe');
	}
}
foreach ([...array_keys(type_registry::BUILDER_HEADERS), ...array_keys(type_registry::MODULE_VALUE_HEADERS)] as $name) {
	$type = type_registry::resolve($name);
	check_storage($type !== null, $name . ' missing provider definition');
	$affinity = in_array($name, ['ui_app', 'ui_event', 'ui_window', 'webview'], true) ? thread_access::ui : thread_access::confined;
	check_storage(thread_access::of($type) === $affinity && !thread_access::transferable($type), $name . ' provider affinity');
	check_storage($type->supports_value_copy(), $name . ' provider promise');
	check_storage($type->supports_storage(), $name . ' missing storage');
	$required = Value_Storage::NATIVE | Value_Storage::MANAGED;
	check_storage(($type->storage_facts() & $required) === $required && isset(type_registry::NATIVE_STORAGE[$name])
		&& type_registry::native_destructor($name)?->llvm_binding === "scpp_{$name}_drop"
		&& ($type->storage_facts() & Value_Storage::CARRIER) === Value_Storage::CARRIER,
		$name . ' incomplete field profile');
}
check_storage(thread_access::of($scalar) === thread_access::scalar, 'Worker scalar');
$isolated = storage_type('struct S { public int $n; } struct Pair { public S $s; public bool $ok; } $p Pair;');
check_storage(thread_access::of($isolated) === thread_access::isolated && !thread_access::transferable($isolated), 'Borrow only through a segment');
foreach (['?int', 'shared<S>', 'weak<S>', 'unique<S>'] as $name) {
	$type = storage_type('struct S { public int $n; } $v ' . $name . ';');
	check_storage(thread_access::of($type) === thread_access::confined, $name . ' inherited scalar access');
}
if (type_registry::resolve('ui_app') !== null) {
	$dir = $argv[1] . '/ui-affinity';
	mkdir($dir);
	file_put_contents($dir . '/module.json', '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["ui"]}}}');
	file_put_contents($dir . '/main.phs', 'class Node {public ?Node $next; public ui_app $app; public function __construct(ui_app $a){$this->app=$a;}}
		$r=ui_app_create(); $a ui_app=$r; $n=new Node($a); $f=function () use ($n):int {return 1;}; class WindowSlot { public ui_app $app; } $v value<WindowSlot> = new WindowSlot(); return 0;');
	$program = (new Program_Frontend())->prepare((new scpp\compiler\Module_Loader())->load($dir . '/module.json'), new entry_target(31));
	$statements = $program->entry->body()->statements;
	foreach ([0, 1, 2, 4] as $i) check_storage(thread_access::of($statements[$i]->type_def()) === thread_access::ui, 'Lost provider through result or owner');
	check_storage(thread_access::environment($statements[3]->initializer) === thread_access::ui, 'Captured owner lost affinity');
	foreach ([
		'struct Box {public ui_window $window;} function jobtest(segment<Box> $s):int {return 1;}' => 'isolated inline elements',
		'$app ui_app=ui_app_create(); $v vector<int> = [2]; $r=parallel {job (read: $s=segment($v,0,1), value: $x=$app) {return $s[0];}};' => 'numeric or boolean scalar',
		'function helper():int {ui_app_create();return 1;} function jobtest(segment<int> $s):int {return helper();}
			$v vector<int> = [2]; $r=mt_join(jobtest(segment($v,0,1)));' => 'MT safety:',
	] as $source => $reason) {
		file_put_contents($dir . '/main.phs', $source . ' return 0;');
		try {
			(new Program_Frontend())->prepare((new scpp\compiler\Module_Loader())->load($dir . '/module.json'), new entry_target(31));
			throw new RuntimeException('Unexpected desktop transfer');
		} catch (diagnostic|diagnostic_group $error) {
			check_storage(str_contains($error->getMessage(), $reason), $error->getMessage());
		}
	}
}
$null = storage_type('$v null = null;');
check_storage($null->supports_storage() && !$null->supports_inferred_local() && $null->permits_program_storage(static: false),
	'Null storage is independent of inference');
check_storage(!scpp\compiler\type_void::instance()->supports_storage()
	&& !scpp\compiler\type_never::instance()->supports_storage(), 'Non-value storage');
check_storage(storage_type('struct R { public int $n; public function __construct(int $n) { $this->n = $n; } } $r R = new R(1);')->supports_storage(),
	'Storage should allow construction with arguments');
$optional_field = storage_type('struct R { public ?string $s; } $r R;');
check_storage($optional_field->supports_storage() && Value_Storage::can_replace($optional_field->storage_facts()),
	'Nullable text must support staged replacement');
check_storage(Value_Storage::evidence(Value_Storage::NATIVE, 'unpublished') === null, 'Unknown native requirement');
check_storage(Value_Storage::evidence(Value_Storage::compose(0, Value_Storage::MOVE_ONLY), 'copy_constructible') === false, 'Prohibition lost to unknown evidence');
$nested = storage_type('struct D { public float $n; public function __destruct() {} } struct R { public D $d; } $r R;');
check_storage(Generic_Capabilities::supports_copy($nested) && $nested->concrete_storage_support('copy_constructible') === true
	&& !Value_Storage::can_replace($nested->storage_facts()), 'Source copy, native proof and staging must remain independent');
$guarded = storage_type('struct D {public int $n;public function __destruct(){}} struct A {public D $v;} $a ?A=null;');
check_storage($guarded->supports_storage() && $guarded->supports_value_copy() && !$guarded->supports_copy_assignment(),
	'Formation and copy initialization must be independent of replacement');
$defs = 'struct S { public int $n; } class C { public string $text; } ';
$plans = new Lowered_Declarations();
$other = new Lowered_Declarations();
check_storage($plans->carrier($scalar) === null, 'Plain scalar allocated a carrier plan');
$native_inputs = ['?int' => 'nullable_int64', '?float' => 'nullable_float64', '?bool' => 'nullable_bool_t',
	'?string' => 'nullable_string'];
// Only the representation is shared. Each occurrence still needs its own proof and transfer.
foreach (['?int' => 'ir_nullable_int64', '?float' => 'ir_nullable_float64', '?bool' => 'ir_nullable_bool_t',
	'?byte' => 'ir_nullable_u8', '?string' => 'nullable_string', '?S' => null, '?value<C>' => null, '?C' => null] as $name => $layout) {
	$optional = storage_type($defs . '$v ' . $name . ' = null;');
	check_storage($optional->supports_storage() && carrier_storage::direct_name($optional) === $layout, $name . ' direct layout');
	$expected = match ($name) {
		'?S', '?value<C>' => carrier_storage::aggregate,
		'?C' => carrier_storage::owner,
		'?string' => carrier_storage::nullable_text,
		default => carrier_storage::split,
	};
	check_storage(carrier_storage::of($optional) === $expected, $name . ' representation');
	$plan = $plans->carrier($optional);
	if ($expected === carrier_storage::owner) {
		check_storage($plan === null, 'Owner ancestry cached as a nullable payload');
		continue;
	}
	check_storage($plan !== null && $plan === $plans->carrier($optional) && $plan !== $other->carrier($optional), $name . ' plan ownership');
	check_storage($plan->storage === $expected && $plan->direct === $layout, $name . ' internal storage');
	check_storage($plan->native_input === ($native_inputs[$name] ?? null), $name . ' adapter');
	if ($expected === carrier_storage::aggregate) {
		check_storage($plan->aggregate === Lowered_Declarations::optional_record_name($optional), $name . ' aggregate');
	}
	if ($expected === carrier_storage::split) {
		check_storage($plans->split_layout($plan->split()) === $plans->split_layout($layout), $name . ' layout reuse');
	}
}
$optional = storage_type($defs . '$v ?S = null;');
$previous = WeakReference::create($optional);
$old_plan = WeakReference::create($plans->carrier($optional));
check_storage(carrier_storage::of($optional) === carrier_storage::aggregate, 'Optional layout');
unset($optional);
gc_collect_cycles();
check_storage($old_plan->get() === null, 'Retired physical descriptor survived its type');
check_storage($previous->get() === null, 'Lowering retained an old optional definition');
// The exported host model has its own projection for the same split integer field.
$file = new source_file('main.phs', 'struct Exported { public ?int $number; public ?string $text; } return 0;', flavor::php);
$program = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs' => $file], new entry_target(31));
$model = new Cpp_Native_Models($program, ['Exported']);
$number = $plans->carrier(storage_type('$n ?int = null;'));
check_storage($model->names[$number->direct] === '::scpp_ir::model_nullable_int64'
	&& str_contains($model->header, '::scpp_ir::model_nullable_int64 number{};')
	&& str_contains($model->header, '::scpp::nullable_string text{};'), 'Native model projection changed');
$row = storage_type('struct Link { public shared<Link> $next; public ?int $v; } $r Link;');
$first = $second = [];
$plans->collect_layout($row, $first);
$plans->collect_layout($row, $second);
check_storage(isset($first['ir_nullable_int64'], $second['ir_nullable_int64']) && $first === $second,
	'Cached record lost its split dependency in a second unit');
foreach (['shared<S>', 'weak<S>', 'unique<S>', 'C', '?C', 'value<C>', '?value<C>'] as $name) {
	$init = match ($name) {
		'C', 'value<C>' => ' = new C()',
		'?C', '?value<C>' => ' = null',
		default => '',
	};
	$type = storage_type($defs . '$v ' . $name . $init . ';');
	check_storage($type->supports_storage() && $type->supports_value_copy() === ($name !== 'unique<S>'), $name . ' copy');
	check_storage(Generic_Capabilities::supports_copy($type) === $type->supports_value_copy(), $name . ' generic copy');
	foreach (['nothrow_move_constructible', 'nothrow_move_assignable', 'nothrow_destructible'] as $requirement) {
		check_storage($type->concrete_storage_support($requirement) === true, $name . ' ' . $requirement);
	}
}
foreach (['int', 'float', 'string', '?int', 'shared<S>', 'weak<S>', 'vector<int>'] as $field) {
	$type = storage_type($defs . 'struct R { public ' . $field . ' $v; } $r ?R = null;');
	check_storage($type->supports_value_copy() && Value_Storage::can_replace($type->payload_type->storage_facts()), $field . ' staged copy');
	check_storage($type->concrete_storage_support('copy_constructible') === true, $field . ' native evidence');
}
foreach (['result', 'result_or_bool', 'result_or_false'] as $family) {
	$type = type_registry::specialize($family, type_registry::resolve('int'));
	check_storage($type->supports_storage() && !$type->supports_instance_field() && !$type->permits_program_storage(static: true)
		&& !$type->supports_value_copy() && !Value_Storage::can_replace($type->storage_facts()), $family . ' protocol inherited payload');
}
foreach ([
	'enum E:int { case A=1; } $item = E::A;' => false,
	'enum E { case A; case B(string $text); } $item = E::A;' => true,
	'struct Link { public shared<Link> $next; } $item Link;' => true,
	'struct Base { public int $x; } struct Child extends Base { public int $y; } $item Child;' => false,
	'struct Inner { public string $text; } struct Outer { public Inner $i; } $item Outer;' => true,
	'struct Map { public hash<Point,string> $items; } struct Point { public int $x; } $item Map;' => true,
] as $source => $managed) {
	$type = storage_type($source);
	check_storage($type->supports_storage() && (bool)($type->storage_facts() & Value_Storage::MANAGED) === $managed, $source);
}
$required = 'struct Needs { public int $n; public function __construct(int $n) { $this->n = $n; } } ';
$factory = 'function factory<T>():T where T: DefaultConstructible { $x T; return $x; } ';
foreach ([
	'function bad(segment<int> $x, segment<int> $y):int {$x=$y;return 0;}' => 'Cannot rebind a segment',
	'function bad(segment<int> $x):int {$x=$x;return 0;}' => 'Cannot rebind a segment',
	'function bad<T>(T &$x, T $y):void where T: Movable {$x=$y;}' => 'requires Copyable',
	'function bad<T>(T &$x, T $y):void where T: Copyable {$x=move($y);}' => 'requires Movable',
	'$v result<int> = 1; $v=2;' => 'only be initialized once',
	'$v result_or_bool<int> = 1; $v=true_sentinel;' => 'only be initialized once',
	'$v result_or_false<int> = 1; $v=false_sentinel;' => 'only be initialized once',
	'data struct Box<T> where T: Movable {public T $item;} function wrong<T>(Box<T> $x):Box<T> where T: Movable {return $x;}' => 'requires Copyable: Box<T>',
	'function f<T>(T $x):T where T: Movable {return move($x);} function bad<T>(T $x):T where T: Copyable {return f<T>($x);}' => 'must satisfy Movable: T',
	'function f<T>(T $x):T where T: Movable {return move($x);} struct D {public function __destruct(){}} $x D; $y=f<D>($x);' => 'must satisfy Movable: D',
	'function bad(string $x):void {$f=function() use (&$x):string {return $x;};$v=move($x);}' => 'unborrowed owned local',
	'function bad():void {$x=3; $f=function() use ($x):int {return move($x);};}' => 'unborrowed owned local',
	'function bad<T>():T where T: DefaultConstructible {$x T; return $x;}' => 'requires Copyable',
	'function bad<T>(T $x):T where T: Movable {return $x;}' => 'requires Copyable',
	'function bad<T>(T $x):T where T: Copyable {return move($x);}' => 'requires Movable',
	'function bad(int &$x):int {return move($x);}' => 'unborrowed owned local',
	'function read_ref(const int &$x, int $v):void {} $x=3; read_ref($x,move($x));' => 'already be moved',
	'function write_ref(int &$x):void {} $x=3; write_ref(move($x));' => 'stable variable storage',
	'$x=3; $y=move($x); $x++;' => 'already be moved',
	'$x=3; $y=move($x); $f=function() use ($x):int{return $x;};' => 'already be moved',
	'$x=3; $y=true && move($x)>1; echo $x;' => 'already be moved',
	'function bad(int $x):int {try {return move($x);} finally {echo $x;}}' => 'already be moved',
	'$x=3; $y=move($x); $z=move($x);' => 'already be moved',
	'$x=3; if (true) {$y=move($x);} echo $x;' => 'already be moved',
	'$x=3; while (true) {$y=move($x);}' => 'repeatedly consume',
	'$x=3; try {$y=move($x);} catch(Exception $e) {echo $x;}' => 'already be moved',
	'data struct Box<T> where T: DefaultConstructible {public T $item;} function bad<T>():int where T: DefaultConstructible {$x Box<T>; $y Box<T>=$x; return 0;}' => 'requires Copyable: Box<T>',
	'function bad<T>():void where T: DefaultConstructible {$v vector<T> =[]; $y=$v;}' => 'must satisfy Element',
	'function bad<T>():void where T: DefaultConstructible {$v vector<T> =[]; $y T=$v[0];}' => 'must satisfy Element',
	'function bad<T>():void where T: DefaultConstructible {$v vector<T> =[]; foreach($v as $x) {}}' => 'must satisfy Element',
	'function bad<T>():void where T: DefaultConstructible {$v T; $f = function () use ($v):int {return 1;};}' => 'requires Copyable: T',
	'function sink<T>(T $x):void where T: DefaultConstructible {} function bad<T>():void where T: DefaultConstructible {$x T; sink<T>($x);}' => 'requires Copyable: T',
	'function bad<T>(T $x):T where T: DefaultConstructible {return $x;}' => 'requires Copyable: T',
	'$v result<int> = 1; $copy = $v;' => 'Cannot copy a whole result',
	'$v result_or_false<int> = false_sentinel; $copy = $v;' => 'Cannot copy a whole result',
	'$v result_or_bool<int> = true_sentinel; $copy = $v;' => 'Cannot copy a whole result',
	'$v result<int> = 1; $copy = true ? $v : $v;' => 'Cannot copy a whole result',
	$required . '$v Needs; echo $v->n;' => 'Record local may be uninitialized',
	$required . 'function use_ref(Needs &$v):void {} $v Needs; use_ref($v);' => 'Record local may be uninitialized',
	$required . '$v Needs; $f = function () use ($v):int {return $v->n;};' => 'Record local may be uninitialized',
	$required . 'function bad(bool $c):int {$v Needs; if ($c) {$v = new Needs(1);} return $v->n;}' => 'Record local may be uninitialized',
	$required . '$v Needs; try {$v = new Needs(2);} catch (Exception $e) {} echo $v->n;' => 'Record local may be uninitialized',
	$required . 'struct Row {public Needs $v; public function __construct() {echo $this->v->n; $this->v=new Needs(1);}}' => 'Required property is not initialized',
	$required . 'struct Row {public Needs $v; public function __construct(bool $c) {if ($c) {$this->v=new Needs(1);}}}' => 'Required property is not initialized',
	$required . $factory . '$x=factory<Needs>();' => 'must satisfy DefaultConstructible',
	'struct Hidden {private function __construct() {}} ' . $factory . '$x=factory<Hidden>();' => 'must satisfy DefaultConstructible',
	$factory . 'function bad<T>():T where T: Copyable {return factory<T>();}' => 'must satisfy DefaultConstructible',
	'function bad<T>():T where T: Copyable {$x T;return $x;}' => 'requires an initializer or DefaultConstructible',
	'data struct Bad<T> where T: DefaultConstructible {public T $item; public function read():T {return $this->item;}}' => 'requires Copyable',
	'function bad<T>(T $x):T where T: DefaultConstructible {$y T=$x; return $y;}' => 'requires Copyable',
	'data struct Cell<T> where T: Copyable {public T $v;} function bad<T>():Cell<T> where T: Copyable {$c Cell<T> = {}; return $c;}' => 'Missing required argument',
	'struct D { public int $n; public function __destruct() {} } struct A {public D $v;} $a ?A = null; $v A; $a=$v;' => 'Nullable replacement unavailable',
	'struct D {public int $n;public function __destruct(){}} struct A {public D $v;} function read():result<?A>{return null;} $x ?A=null; take($x)=read();' => 'Nullable replacement unavailable',
	'struct A { public vector<float> $v; } $a ?A = null;' => 'requires inert backing',
	'struct A { public vector<?int> $v; } $a ?A = null;' => 'requires inert backing',
	'struct A { public hash<int,string> $v; } $a ?A = null;' => 'requires inert backing',
	'struct A { public ?string $v; } $a vector<?A> = [];' => 'Unavailable runtime specialization',
	'struct A { public shared<S> $v; } $a vector<?A> = [];' => 'Unavailable runtime specialization',
	'struct A { public unique<S> $v; } $a A;' => 'move-only aggregate',
	'function f(?S &$x):void {}' => 'synchronous by-value parameter',
	'$holder weak<S>; echo $holder->n;' => 'Member reads are not supported',
	'$a unique<S>; $b unique<S>; echo $a === $b;' => 'Unique owner supports equality against null',
	'$a shared<S>; $b unique<S>; echo $a == $b;' => 'Unique owner supports equality against null',
	'$a shared<S>; echo $a + 1;' => 'Shared owners require equality against null',
	'$v ?bool = true; ++$v;' => 'Unsupported update type',
	'$holder weak<S>; echo isset($holder);' => 'requires a carrier',
	'$v unique<S>; $u = $v ?: $v;' => 'requires move',
	'$v shared<shared<S>>;' => 'requires one struct payload',
	'$v unique<C>;' => 'Unique owner requires a concrete struct payload',
	'$v ?int = 0; $other = $v ?: 1;' => 'result types must be identical',
	'function f(?shared<S> $x):void {}' => 'cannot be nullable',
	'function f():?weak<S> { return null; }' => 'cannot be nullable',
	'$x ?unique<S> = null;' => 'cannot be nullable',
	'function bad(Exception $x):Exception {return move($x);}' => 'Move requires Movable',
	'function bad(?Exception $x):?Exception {return move($x);}' => 'Move requires Movable',
	'function f():result<Exception> {return new Exception("x");}' => 'Unavailable runtime specialization',
	'function f(?text_builder $x):void {}' => 'Unavailable runtime specialization',
	'function f():result<string_parts_builder> {return new Exception("x");}' => 'Unavailable runtime specialization',
	'function f():result<result<string>> { return null; }' => 'Unavailable runtime specialization',
] as $source => $reason) {
	try {
		storage_type($defs . $source);
	} catch (diagnostic|diagnostic_group $error) {
		check_storage(str_contains($error->getMessage(), $reason), $error->getMessage());
		continue;
	}
	throw new RuntimeException('Unexpected admission ' . $source);
}

/** Compare source units independently of the output directory.
 * @return array<string,string> */
function storage_units(string $path): array
{
	$units = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $file) {
		if (in_array($file->getExtension(), ['cpp', 'hpp'], true)) $units[substr($file->getPathname(), strlen($path))] = file_get_contents($file->getPathname());
	}
	ksort($units);
	return $units;
}

foreach ([
	'phs' => ['struct Leaf { public TYPE $x; }', 'struct Row { public Leaf $leaf; } $r ?Row = null; if ($r !== null) { return 1; } return 0;'],
	'cpp' => ['struct Leaf { TYPE x; };', 'struct Row { Leaf leaf; }; ?Row r = null; return 0;'],
	'py' => ["class Leaf:\n    x: TYPE\n", "r: nullable<value<Leaf>> = None\nreturn 0\n"],
	'js' => ['struct Leaf { x:TYPE; }', 'struct Row { leaf:Leaf; } let r:?Row = null; return 0;'],
] as $suffix => [$provider, $reader]) {
	$root = $argv[1] . '/revision-' . $suffix;
	mkdir($root);
	$manifest = ['entry' => 'main.' . $suffix, 'sources' => ['main.' . $suffix, 'leaf.' . $suffix]];
	file_put_contents($root . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
	file_put_contents($root . '/main.' . $suffix, $reader);
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$stamp = time();
	$last = [];
	foreach (['int', 'string', 'hash<int,string>', 'int', 'missing', 'string'] as $index => $field) {
		$path = $root . '/leaf.' . $suffix;
		file_put_contents($path, $field === 'missing' ? '' : str_replace('TYPE', $field, $provider));
		touch($path, ++$stamp);
		$fresh = new Incremental_Project($root, $root . '/fresh' . $index, new entry_target(31));
		foreach ([$project, $fresh] as $build) {
			try {
				$build->run();
				check_storage($index !== 2 && $index !== 4, 'Accepted unavailable replacement in ' . $suffix);
			} catch (diagnostic|diagnostic_group $error) {
				check_storage(($index === 2 && str_contains($error->getMessage(), 'requires inert backing'))
					|| ($index === 4 && str_contains($error->getMessage(), $suffix === 'py' ? 'value requires one concrete class' : 'Leaf')), $error->getMessage());
			}
		}
		$units = storage_units($root . '/resident');
		if ($index === 2 || $index === 4) {
			check_storage($units === $last, 'Failed revision replaced output');
			continue;
		}
		check_storage($units && $units === storage_units($root . '/fresh' . $index) && $units !== $last, 'Changed layout differs from fresh ' . $suffix);
		check_storage($project->run()['preparation']['prepared'] === 0, 'No-op revisited unchanged storage');
		$last = $units;
	}
}

if (type_registry::resolve('file_stamp') !== null) {
	foreach ([
		'phs' => ['struct Leaf { public TYPE $x; }', '$v Leaf; $w = $v; return 0;'],
		'cpp' => ['struct Leaf { TYPE x; };', 'Leaf v; Leaf w = v; return 0;'],
		'js' => ['struct Leaf { x:TYPE; }', 'let v:Leaf; let w:Leaf = v; return 0;'],
		'py' => ["class Leaf:\n    x: TYPE\n", "v: Leaf = Leaf()\nw: Leaf = v\nreturn 0\n"],
	] as $suffix => [$provider, $reader]) {
		$root = $argv[1] . '/field-storage-' . $suffix;
		mkdir($root);
		$manifest = ['entry' => 'main.' . $suffix, 'sources' => ['main.' . $suffix, 'leaf.' . $suffix],
			'dependencies' => ['runtime' => ['modules' => ['filesystem']]]];
		file_put_contents($root . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
		file_put_contents($root . '/main.' . $suffix, $reader);
		$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
		$last = [];
		$stamp = time();
		foreach (['int', 'file_stamp', '', 'file_pin_handle', 'text_builder', 'string_parts_builder', '', 'Exception', 'int'] as $index => $field) {
			$path = $root . '/leaf.' . $suffix;
			file_put_contents($path, $field === '' ? '' : str_replace('TYPE', $field, $provider));
			touch($path, ++$stamp);
			foreach ([$project, new Incremental_Project($root, $root . '/fresh' . $index, new entry_target(31))] as $build) {
				try {
					$build->run();
					check_storage($field !== '', 'Missing field declaration accepted');
				} catch (diagnostic|diagnostic_group $error) {
					check_storage($field === '' && str_contains($error->getMessage(), 'Leaf'), $error->getMessage());
				}
			}
			$units = storage_units($root . '/resident');
			if ($field === '') check_storage($units === $last, 'Missing declaration changed output');
			else {
				check_storage($units && $units !== $last && $units === storage_units($root . '/fresh' . $index), 'Stale provider field ' . $suffix);
				check_storage($project->run()['preparation']['prepared'] === 0, 'No-op revisited provider storage');
			}
			$last = $units;
		}
	}
}

// A changed result transfer contract invalidates its callers even when the record is unchanged.
$root = $argv[1] . '/revision-results';
mkdir($root);
file_put_contents($root . '/module.json', '{"entry":"main.phs","sources":["main.phs","provider.phs"]}');
file_put_contents($root . '/main.phs', '$r = make(); take($a) = $r; take($b) = $r; return 0;');
$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
$stamp = time();
foreach (['shared', 'unique', 'shared'] as $index => $mode) {
	$path = $root . '/provider.phs';
	file_put_contents($path, 'struct S { public int $n; } function make():result<' . $mode . '<S>> { return new S(); }');
	touch($path, ++$stamp);
	foreach ([$project, new Incremental_Project($root, $root . '/fresh' . $index, new entry_target(31))] as $build) {
		try {
			$build->run();
			check_storage($mode === 'shared', 'Repeated unique extraction survived a signature change');
		} catch (diagnostic|diagnostic_group $error) {
			check_storage($mode === 'unique' && str_contains($error->getMessage(), 'may already be consumed'), $error->getMessage());
		}
	}
	$units = storage_units($root . '/resident');
	if ($index === 0) $published = $units;
	check_storage($units && $units === $published, 'Failed revision changed the published result');
	if ($mode === 'shared') {
		check_storage($units === storage_units($root . '/fresh' . $index), 'Recovered result differs from fresh');
		check_storage($project->run()['preparation']['prepared'] === 0, 'Unchanged result revisited callers');
	}
}

// Reprepare an unchanged field operation after changing or deleting its declaration.
$root = $argv[1] . '/revision-field-write';
mkdir($root);
file_put_contents($root . '/module.json', '{"entry":"main.phs","sources":["main.phs","field.phs"]}');
file_put_contents($root . '/main.phs', '$v Cell; $v->n += 2; $old = $v->n++; return 0;');
$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
$stamp = time();
$last = [];
foreach (['?int', '?byte', '?bool', '', '?int'] as $index => $type) {
	$path = $root . '/field.phs';
	file_put_contents($path, $type === '' ? '' : "struct Cell { public $type \$n; }");
	touch($path, ++$stamp);
	$invalid = $type === '?bool' || $type === '';
	foreach ([$project, new Incremental_Project($root, $root . '/fresh' . $index, new entry_target(31))] as $build) {
		try {
			$build->run();
			check_storage(!$invalid, 'Invalid field update survived a declaration change');
		} catch (diagnostic|diagnostic_group $error) {
			check_storage($invalid && str_contains($error->getMessage(), $type === '' ? 'Cell' : 'compound'), $error->getMessage());
		}
	}
	$units = storage_units($root . '/resident');
	if ($invalid) check_storage($units === $last, 'Invalid field edit replaced published output');
	else check_storage($units && $units !== $last && $units === storage_units($root . '/fresh' . $index), 'Stale field write');
	$last = $units;
}

// A literal edit or failed republication must not leave stale program-lifetime storage.
foreach ([
	'phs' => ['global $seed ?byte = N; class Config { public static ?string $label; }', 'echo (int)$seed, Config::$label ?? "empty";'],
	'cpp' => ['global ?byte seed = N; struct Config { static ?string label; };', 'echo (int)seed, Config::label ?? "empty";'],
	'js' => ['global let seed: ?byte = N; class Config { static label: ?string; }', 'echo (int)seed, Config.label ?? "empty";'],
] as $suffix => [$declarations, $reader]) {
	$root = $argv[1] . '/revision-program-' . $suffix;
	mkdir($root);
	file_put_contents($root . '/module.json', json_encode(['entry' => 'main.' . $suffix,
		'sources' => ['main.' . $suffix, 'settings.' . $suffix]], JSON_THROW_ON_ERROR));
	file_put_contents($root . '/main.' . $suffix, $reader . ' return 0;');
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$stamp = time();
	$last = [];
	foreach (['null', '5', '256', '', '0'] as $index => $literal) {
		$path = $root . '/settings.' . $suffix;
		file_put_contents($path, $literal === '' ? '' : str_replace('N', $literal, $declarations));
		touch($path, ++$stamp);
		$errors = [];
		foreach ([$project, new Incremental_Project($root, $root . '/fresh' . $index, new entry_target(31))] as $build) {
			try {
				$build->run();
			} catch (diagnostic|diagnostic_group $error) {
				$errors[] = $error->getMessage();
			}
		}
		$units = storage_units($root . '/resident');
		if ($literal === '' || $literal === '256') {
			check_storage(count($errors) === 2 && $errors[0] === $errors[1] && $last === $units, 'Storage failure mismatch ' . $suffix);
		} else {
			check_storage(!$errors && $units && $units !== $last && $units === storage_units($root . '/fresh' . $index),
				'Stale static or global ' . $suffix . implode(' ', $errors));
		}
		$last = $units;
	}
}

// A changed signature or symbolic copy promise must invalidate the body even for a concrete int caller.
foreach ([
	'reset' => [
		'$v ?Item = null; unset($v); return 0;',
		'struct Item {public %s $member;}',
		['?string', 'hash<int,string>', '?string'], 'Nullable record requires inert backing',
	],
	'replace' => [
		'$v=1; probe<int>($v,3); return $v;',
		'#[Specialize] function probe<T>(T &$x,T $y):void where T: Copyable%s {$x=move($y);}',
		[', Movable', '', ', Movable'], 'requires Movable',
	],
	'move' => [
		'return probe<int>(3);',
		'#[Specialize] function probe<T>(T $x):T where T: Copyable%s {return move($x);}',
		[', Movable', '', ', Movable'], 'requires Movable',
	],
	'isolation' => [
		'function inspect(segment<Pair> $s):int {return 1;} return 0;',
		'struct Leaf {public %s $member;} struct Pair {public Leaf $leaf;}',
		['int', 'string', 'int'], 'Segment requires isolated inline elements',
	],
	'construction' => [
		'$v int; $r Item; return $r->n + $v;',
		'struct Item {public int $n; public function __construct(int $n%s) {$this->n=$n;}}',
		[' = 5', '', ' = 7'], 'Record local may be uninitialized',
	],
	'copy' => [
		'return probe<int>();',
		'#[Specialize] function probe<T>():int where T: DefaultConstructible%s {$x T; $y T=$x; return 1;}',
		[', Copyable', '', ', Copyable'], 'requires Copyable',
	],
] as $revision => [$main, $provider, $edits, $expected]) {
	$root = $argv[1] . '/revision-' . $revision;
	mkdir($root);
	file_put_contents($root . '/module.json', '{"entry":"main.phs","sources":["main.phs","provider.phs"]}');
	file_put_contents($root . '/main.phs', $main);
	$project = new Incremental_Project($root, $root . '/resident', new entry_target(31));
	$stamp = time();
	$previous = [];
	foreach ($edits as $index => $edit) {
		$path = $root . '/provider.phs';
		$invalid = $edit === match ($revision) {
			'isolation' => 'string',
			'reset' => 'hash<int,string>',
			default => '',
		};
		file_put_contents($path, sprintf($provider, $edit));
		touch($path, ++$stamp);
		foreach ([$project, new Incremental_Project($root, $root . '/fresh' . $index, new entry_target(31))] as $build) {
			try {
				$build->run();
				check_storage(!$invalid, 'Invalid revision accepted ' . $revision);
			} catch (diagnostic|diagnostic_group $error) {
				check_storage($invalid && str_contains($error->getMessage(), $expected), $error->getMessage());
			}
		}
		$units = storage_units($root . '/resident');
		if ($invalid) check_storage($units === $previous, 'Invalid revision replaced valid units ' . $revision);
		else {
			check_storage(($revision !== 'construction' ? (!$previous || $units === $previous) : $units !== $previous) && $units === storage_units($root . '/fresh' . $index), 'Stale revision ' . $revision);
			check_storage($project->run()['preparation']['prepared'] === 0, 'No-op revisited ' . $revision);
			$previous = $units;
		}
	}
}
