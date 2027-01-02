<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] ?? dirname(__DIR__);
require_once $compiler . '/boot.php';
Generic_Policy::select_compact(true);

// Observe the prepared operation itself. A proof starting before construction
// of its owner or closure could stop earlier at an unrelated unsupported node.
$source = <<<'PHS'
struct Point {public int $x;}
class Owner {public int $x;}
function resets():void {
    $items vector<int>=[1];
    clean($items);
    $items[]=3;
    $owner shared<Point>=new Point();
    unset($owner);
    $optional ?int=1;
    unset($optional);
    $scalar=1;
    clean($scalar);
    $scalar++;
    $owned vector<Owner>=[new Owner()];
    clean($owned);
}
function &expose(int &$slot):int {return $slot;}
function copySlot(int &$slot):int {return $slot;}
function &forward(int &$slot):int {return expose($slot);}
function origins(int &$first, int &$second, int $copy):void {
    $alias =& $first;
    $ref =& forward($alias);
    $read=function() use (&$ref):int {return $ref;};
}
function plain():int {return 1;}
function indirect():int {$f=fn(int $v):int=>$v; return $f(1);}
function beforeCall():int {$f=fn(int $v):int=>$v; return $f(plain());}
function selector():int {$a vector<int>=[1]; $f=fn():int=>0; return $a[$f()];}
function inertSelector():int {$a vector<int>=[1]; return $a[0];}
function unknownSelector():int {$a vector<int>=[1]; return $a[plain()];}
return 8;
PHS;
$publication = new Symbol_Publication();
$types = new type_availability(['runtime-numeric'], true);
$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
	'operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>true,
]]], true);
$frontend = new Source_Frontend();
$vector = file_get_contents(dirname($compiler) . '/runtime_2/collections/vector.phs');
$files = [
	'vector'=>$frontend->collect(new source_file('vector.phs', $vector, flavor::php), $publication, $types->with_buffer_operations(true, 'vector')),
	'entry'=>$frontend->collect(new source_file('hazards.phs', $source, flavor::php), $publication, $types),
];
$entry = Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
foreach ($entry->file->functions() as $function) {
	$bodies[$function->name()] = $function->body()->statements;
	if ($function->name() === 'origins') [$first, $second, $copy] = $function->parameters;
}

[$alias, $ref, $read] = $bodies['origins'];
$closure = $read->initializer;
$capture = $closure->captures[0];
if (Storage_Origin::frame($alias->initializer) !== $first || Storage_Origin::frame($ref->initializer) !== $first
	|| Storage_Origin::frame($closure->body->statements[0]->value) !== $capture
	|| ast_closure_capture::source_binding($capture) !== $first) {
	throw new \RuntimeException('Expected aliases to preserve the caller slot and a capture to keep its own frame binding');
}
if (Storage_Origin::relation($first, $capture) !== storage_relation::same
	|| Storage_Origin::relation($first, $second) !== storage_relation::may_alias
	|| Storage_Origin::relation($second, $copy) !== storage_relation::disjoint) {
	throw new \RuntimeException('Expected distinct storage relations for captures, reference inputs and value inputs');
}

[$items, $replace, $append, $owner, $release, $optional, $absence, $scalar, $reset, $increment, $owned, $retire] = $bodies['resets'];
// The installed Runtime 2 collection publishes a separate retirement recipe.
$owner_reset = type_registry::AUTHORED_SHARED_COLLECTION_RESET ? reset_intent::restore_collection_before_release : reset_intent::restore_default;
if ($retire->local_def() !== $owned || $retire->intent !== $owner_reset
	|| $replace->local_def() !== $items || $replace->intent !== reset_intent::restore_default
	|| $release->local_def() !== $owner || $release->intent !== reset_intent::release
	|| $absence->intent !== reset_intent::absence || $reset->intent !== reset_intent::restore_default) {
	throw new \RuntimeException('Expected distinct collection, owner and scalar reset contracts');
}

// Every subsequent observation is another real operation. Neither a known
// hazard nor an unsupported operation may overwrite the first conflict.
/** Check the first conflict before observing two further hazards on the same proof. */
function check_storage_conflict(Storage_Stability $proof, ?storage_effect $expected, bool $safe,
	ast_statement $append, ast_statement $unknown, string $label): void
{
	if ($safe !== ($expected === null) || $proof->conflict !== $expected) {
		throw new \RuntimeException($label . ' expected ' . ($expected?->name ?? 'safe') . ', received ' . ($proof->conflict?->name ?? 'safe'));
	}
	if ($expected === null) return;
	foreach ([$append, $unknown] as $later) {
		if ($proof->observe($later) || $proof->conflict !== $expected) throw new \RuntimeException($label . ' lost first conflict');
	}
}

foreach ([
	[$replace, storage_effect::replace],
	[$retire, storage_effect::replace],
	[$release, storage_effect::release],
	[$absence, storage_effect::unknown],
	[$reset, storage_effect::unknown],
	[$append, storage_effect::structural_change],
	[$scalar, null],
	[$increment, null],
	[$bodies['expose'][0], storage_effect::escape],
	[$bodies['copySlot'][0], null],
	// An untracked invocation fails before delivery of the returned reference.
	[$bodies['forward'][0], storage_effect::unknown],
	[$bodies['indirect'][1], storage_effect::reenter],
	// Evaluation of an untracked argument precedes the callback itself.
	[$bodies['beforeCall'][1], storage_effect::unknown],
	[$bodies['plain'][0], null],
] as [$node, $expected]) {
	$proof = new Storage_Stability(storage_interval::invocation);
	check_storage_conflict($proof, $expected, $proof->observe($node), $append, $absence, $node->source_text());
}

// A nested index can call the selector hook directly, outside observe().
foreach (['selector'=>storage_effect::reenter, 'inertSelector'=>null, 'unknownSelector'=>storage_effect::unknown] as $name => $expected) {
	$index = $bodies[$name][array_key_last($bodies[$name])]->value;
	$proof = new Storage_Stability(storage_interval::selection);
	check_storage_conflict($proof, $expected, $index->observe_selector($proof), $append, $absence, $name);
}
echo "Prepared storage hazards and first conflicts verified\n";
