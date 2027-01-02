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
echo "Collection contract checks passed\n";
