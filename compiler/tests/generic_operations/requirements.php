<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once ($argv[1] ?? dirname(__DIR__, 2)) . '/boot.php';

/** Prepare declarations without requiring a concrete call or lowering a body. */
function prepare_requirements(string $source): scope
{
	$publication = new Symbol_Publication();
	$file = (new Source_Frontend())->collect(new source_file('requirements.phs', $source . ' return 8;', flavor::php),
		$publication, new type_availability(['runtime-numeric'], true));
	$files = ['entry'=>$file];
	$symbols = $publication->publish($files);
	Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols);
	return $symbols;
}

/** Inspect the settled signature available to a caller without selecting concrete providers. */
function required_plan(scope $symbols, string $name): shared_generic_plan
{
	return (new Shared_Generics())->demand($symbols->resolve("func:$name"), $symbols, 'entry', null)
		?? throw new \RuntimeException("Missing shared plan for $name");
}

/** A physical decline must not hide a later diagnostic or move its source location. */
function reject_requirement(string $source, string $site, string $reason): void
{
	try {
		prepare_requirements($source);
	} catch (diagnostic $error) {
		if ($error->offset !== strpos($source, $site) || !str_contains($error->getMessage(), $reason)) throw $error;
		return;
	}
	throw new \RuntimeException("Expected $reason at $site");
}

Generic_Policy::select_projected_locals(true);
$symbols = prepare_requirements(<<<'PHS'
struct Wide {public int $a; public int $b; public int $c; public int $d;}
function pass(Wide $a):Wide {return $a;}
function observe<A>(const A &$a):int where A:Element {return 1;}
function borrow<A,B>(const A &$a,B $b):B where A:Element,B:Element {return $b;}
function copied<A,B>(A $a,B $b):B where A:Element,B:Element {return $b;}
function store<T>(T &$a,T $b):T where T:Element {$a=$b;return $a;}
function saved<T>(T $a,T $b):T where T:Element {$a=$b;$a=$b;return $a;}
function staged<T>(T $a):T where T:Element {$x=$a;$y=$x;return $y;}
function relay<T>(T $a,T $b):T where T:Element {$x=saved<T>($a,$b);return $x;}
PHS);

$observe = required_plan($symbols, 'observe');
$borrow = required_plan($symbols, 'borrow');
$providers = array_values(Generic_Requirements::ordered($borrow));
if ($observe->inputs !== [0] || Generic_Requirements::ordered($observe) || $observe->snapshots
	|| $borrow->inputs !== [0, 1] || $borrow->result !== 1 || $borrow->snapshots
	|| count($providers) !== 1 || !$providers[0]->matches(1, generic_projection::element)) {
	throw new \RuntimeException('A borrowed address acquired a descriptor or displaced the result binder');
}

// A granted Element can be borrowed even when its four fields have no fixed copy descriptor.
$wide = $symbols->resolve('func:pass')->return_type_def();
$family = $symbols->entry('func:observe');
$binding = generic_call_binding::bind($family, $family->declaration(), [$wide]);
$copy = new shared_generic_plan('observe', [0], 0, false, [], fixed_result: true);
if (!Generic_Capabilities::supports_element($wide) || !$binding || !Generic_Requirements::supplies($observe, $binding)
	|| Generic_Requirements::supplies($copy, $binding) || $binding->shared_plan !== null) {
	throw new \RuntimeException('A semantic grant implied a physical copy or qualification published a plan');
}

// Keep the concrete types, provider order and result identical while changing only the first input mode.
$word = type_int64::instance();
foreach (['borrow'=>true, 'copied'=>false] as $name => $expected) {
	$family = $symbols->entry("func:$name");
	$binding = generic_call_binding::bind($family, $family->declaration(), [$wide, $word]);
	$plan = new shared_generic_plan($name, [0, 1], 1, false, [], [1], whole: true);
	if (!$binding || $binding->parameter_type(0) !== $wide || $binding->return_type_def() !== $word
		|| Generic_Requirements::supplies($plan, $binding) !== $expected) {
		throw new \RuntimeException("Wrong independent snapshot demand for $name");
	}
}

$store = required_plan($symbols, 'store');
$providers = array_values(Generic_Requirements::ordered($store));
if ($store->writes || $store->destinations !== [0] || $store->snapshots !== 1 || !isset($store->uses['replace'])
	|| count($providers) !== 2 || !$providers[0]->matches(0, generic_projection::element)
	|| $providers[1]->destination !== 0 || $providers[1]->tuple() !== [0, generic_projection::element]) {
	throw new \RuntimeException('Reference replacement lost its destination or independent snapshot');
}

// Two replacements share one private copy of the value parameter.
$saved = required_plan($symbols, 'saved');
if ($saved->writes !== [true] || $saved->destinations || $saved->snapshots !== 3 || $saved->frame->descriptor_limit() !== 680) {
	throw new \RuntimeException('Repeated by-value writes changed private storage or escaped to the caller');
}

$staged = required_plan($symbols, 'staged');
$relay = required_plan($symbols, 'relay');
if (!$staged->frame->staged || $staged->snapshots !== 2 || $staged->frame->limit !== null
	|| !$relay->frame->staged || $relay->frame->limit !== $saved->frame->limit) {
	throw new \RuntimeException('Staging must release the local limit and preserve the callee limit');
}

Generic_Policy::select_projected_locals(false);
$symbols = prepare_requirements(<<<'PHS'
function wide<T>(T $a):T where T:Integer {$x T=200;return (T)200;}
function forward<U>(U $a):U where U:Integer {return wide<U>($a);}
PHS);
foreach (['wide', 'forward'] as $name) {
	$plan = required_plan($symbols, $name);
	if (array_keys($plan->ranges) !== [0] || array_keys($plan->ranges[0]) !== [200]) {
		throw new \RuntimeException("Missing or repeated checked constant for $name");
	}
	$plan->ranges[0][200]->check(type_registry::resolve('byte'));
	try {
		$plan->ranges[0][200]->check(type_registry::resolve('int8'));
	} catch (diagnostic $error) {
		if (!str_contains($error->getMessage(), 'Conversion is outside int8 range')) throw $error;
		continue;
	}
	throw new \RuntimeException("Unchecked narrow substitution for $name");
}

// An explicitly typed symbolic closure has no shared convention. Check later source diagnostics
// against both ordinary and defaulted fixed entries, including the original location.
foreach (['$f=fn()', '$f=fn(int $ignored=0)', '$f function<T(int)>=fn(int $ignored)'] as $entry) {
	$bad = 'function bad<T>(T $a):int where T:Integer {' . $entry . ':T=>$a;return (int)(byte)$a;}';
	foreach ([$bad, $bad . ' echo bad<int>(2);', "#[Specialize]\n" . $bad] as $source) {
		reject_requirement($source, '$a;}', 'Unsupported explicit conversion from T to uint8');
	}
	reject_requirement('function bad<T>(const T &$a,T $b):T where T:Element {' . $entry . ':T=>$b;$a=$b;return $a;}',
		'$a=$b', 'Cannot write through read-only reference');
}

/** Verify separate semantic and physical publication across invalidation and repeated joins. */
function verify_demand_publication(): void
{
	// A standalone file with no generic calls still settles the body for a future demand.
	$source = new source_file('unused.phs', 'function unused<T>(T $x,int $y):T where T:Integer {return $x+$y;} return 8;', flavor::php);
	$entry = (new Source_Frontend())->prepare($source, new entry_target(31));
	$unused = $entry->file->functions()[0];
	if (!$unused->generic_summary || $unused->shared_plan || $entry->file->generic_implementations($unused)
		|| $unused->prepared_body()->expression_visits !== 3) {
		throw new \RuntimeException('Expected an unused template summary without a published implementation');
	}

	// A mixed calculation keeps both operand identities. Collecting its demands must not revisit the syntax.
	$symbols = prepare_requirements('function add_mixed<T>(T $x,int $y):T where T:Integer {return $x+$y;}');
	$body = $symbols->resolve('func:add_mixed')->body();
	$requests = $body->demands();
	$sum = $body->statements[0]->value;
	$index = array_search(demand_kind::binary, $requests->kinds, true);
	if ($index === false || $requests->sites[$index] !== $sum
		|| [$body->statement_visits, $body->expression_visits, $body->name_lookups] !== [1, 3, 2]) {
		throw new \RuntimeException('Mixed operation lost its occurrence or changed preparation visits');
	}
	try {
		$requests->record(demand_kind::binary, $sum);
		throw new \RuntimeException('Published requirements remained writable');
	} catch (\LogicException $error) {
		if ($error->getMessage() !== 'Cannot extend published body demands') throw $error;
	}

	// A re-prepared body has a fresh sequence and no convention until the generation joins.
	$watch = new Dependency_Watches();
	(new Preparation())->function_body($body, $symbols, null, $watch);
	if ($body->demands() === $requests || $body->parent->generic_summary || count($watch->pending_demands()) !== 1) {
		throw new \RuntimeException('A semantic body retained a stale plan or settled early');
	}
	Shared_Generics::settle($watch);
	$summary = $body->parent->generic_summary;
	Shared_Generics::settle($watch);
	if (!$summary || $summary !== $body->parent->generic_summary || $watch->pending_demands()) {
		throw new \RuntimeException('Physical planning repeated or dropped a pending body');
	}
}

verify_demand_publication();
