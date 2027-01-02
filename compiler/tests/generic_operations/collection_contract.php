<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once ($argv[1] ?? dirname(__DIR__, 2)) . '/boot.php';

/** Declaration order differs from adoption order. No hidden standard storage is published. */
function authored_contract(string $source): type_definition
{
	$prepared = (new Source_Frontend())->prepare(new source_file('contract.phs', $source . ' return 0;', flavor::php), new entry_target(31));
	return $prepared->body()->statements[0]->type_def();
}

$source = <<<'PHS'
data struct Directory<K,V> where K:HashKey implements Map<V,K> {
    public K $key;
    public V $item;
    public function size():int {return 1;}
    public function key_at(int $i):K {return $this->key;}
    public function value_at(int $i):V {return $this->item;}
    public function at(K $k):V {return $this->item;}
    public function has(K $k):bool {return true;}
}
$items Directory<string,int>;
PHS;
$type = authored_contract($source);
$contract = Collection_Roles::contract($type);
if ($contract?->element !== type_int64::instance() || $contract->key !== type_string::instance()
	|| !$contract->supports(collection_operation::keyed) || $contract->supports(collection_operation::replace)
	|| $contract->supports(collection_operation::insert) || Collection_Roles::standard($type, Generic_Capabilities::MAP)) {
	throw new \RuntimeException('Expected adopted map key and value without private or writable storage');
}
$pages = authored_contract(<<<'PHS'
data struct Pages<X> implements List<X>,IndexReplaceable<X,int> {
    public X $first;
    public function size():int {return 1;}
    public function at(int $key):X {return $this->first;}
    public function replace(int $key,X $item):void {$this->first=$item;}
}
$items Pages<string>;
PHS);
$list = Collection_Roles::contract($pages);
if ($list?->key !== type_int64::instance() || $list->element !== type_string::instance()
	|| !$list->supports(collection_operation::replace) || !$list->supports(collection_operation::positional)
	|| $list->supports(collection_operation::append) || $list->supports(collection_operation::keyed)) {
	throw new \RuntimeException('Expected independent list capabilities');
}

$profile = ['bindings'=>['vector'=>'Pages'], 'requirements'=>['vector'=>[
	'element_access'=>false, 'writable_iteration'=>false, 'projection'=>['values'=>'items'],
	'operations'=>['replace'=>['void', 'int', 0]],
]]];
$availability = new type_availability();
$bad = $profile;
$bad['requirements']['vector']['operations']['replace'] = ['void', 0, 'int'];
foreach (['bind_source_collections', 'bind_standard_collections'] as $bind) {
	try {
		$availability->$bind($bad, false);
		throw new \LogicException('Conflicting role signature accepted');
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== 'Conflicting collection operation: Pages::replace') throw $error;
	}
}
$availability->bind_source_collections($profile, false);
if ($availability->collection_access['vector'] !== 0) throw new \RuntimeException('Method supplied private access');

// The Runtime 2 source-only catalog has no native table or retained vector adapters.
if (type_registry::specialize('vector', type_registry::integer())) {
	$native = authored_contract('struct Slot {public int $n;} $v vector<Slot>; $v[0]->n=1;');
	if (!Collection_Roles::inline_write($native, $native->collection_element(), new type_availability())
		|| Collection_Roles::inline_write($native, type_registry::integer(), new type_availability())) {
		throw new \RuntimeException('Native nested storage lost its exact element');
	}
	$declarations = <<<'PHS'
	function matrix<A,B>(int $n,const vector<vector<B>> &$rows):B where A:Element,B:Element {return $rows[0][0];}
	function mapped<A,B>(int $n,const vector<B> &$values):vector<A> where A:Element,B:Element {$out vector<A>=[];return $out;}
	function lookup<A,B>(int $n,const hash<B,A> &$table,A $k):B where A:HashKey,B:Element {return $table[$k];}
	return 0;
	PHS;
	$publication = new Symbol_Publication();
	$files = ['entry'=>(new Source_Frontend())->collect(new source_file('contract.phs', $declarations, flavor::php),
		$publication, new type_availability(['runtime-numeric'], true))];
	$symbols = $publication->publish($files);
	Program_Preparation::prepare('entry', $files, new entry_target(31), $symbols);
	$word = type_registry::integer();
	$text = type_registry::string();
	$flag = type_registry::resolve('bool');
	// Supply physical plans directly so a receiver after a scalar control tests binding independently of convention selection.
	foreach ([
		['matrix', generic_collection_projection::rows, $word, $text, true],
		['matrix', generic_collection_projection::rows, $word, $flag, false],
		['mapped', generic_collection_projection::header, $word, $text, true],
		['mapped', generic_collection_projection::header, $flag, $word, true],
		['mapped', generic_collection_projection::header, $text, $word, false],
		['lookup', generic_collection_projection::table, $word, $text, true],
		['lookup', generic_collection_projection::table, $text, $word, true],
	] as [$name, $kind, $a, $b, $expected]) {
		$entry = $symbols->entry("func:$name");
		$binding = generic_call_binding::bind($entry, $entry->declaration(), [$a, $b]);
		$output = $name === 'mapped';
		$plan = new shared_generic_plan($name, $name === 'lookup' ? [-1, 2, 0] : [-1, 2], $output ? 2 : 1,
			false, [], collection: $kind, vector_output: $output);
		if (!$binding || Generic_Requirements::supplies($plan, $binding) !== $expected) {
			throw new \RuntimeException("Incorrect collection transport for $name<$a->name,$b->name>");
		}
	}
}

echo "Collection contract checks passed\n";
