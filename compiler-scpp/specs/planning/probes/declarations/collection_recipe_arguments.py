"""Run the authored argument maps and component slots against two same-name generations."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

def members(path, cls, fields, methods):
    source = (repo/'compiler-scpp/types'/path).read_text().split('class ' + cls + ' ', 1)[1].split('\n}', 1)[0]
    rows = [re.search(r'^\t(?:public|private) [^\n]*? \$' + f + r'\b[^\n]*;', source, re.M)[0] for f in fields]
    rows += [re.search(r'^\t(?:protected|public) [^\n]*?function ' + m + r'\(.*?^\t}', source, re.M | re.S)[0]
             for m in methods]
    return '\n'.join(rows)

model = '''
interface application_collection_type { public function concrete_types(): hash<type_definition,string>; }
class type_definition {
    public string $name;
    public function __construct(set:$name) {}
    public virtual function keyed_collection_type(string $family,type_definition $value):?type_definition {return null;}
}
class record_type_definition extends type_definition {
''' + members('struct.phs','record_type_definition',['weak'],['weak_type']) + '''
}
class shared_record_type_definition extends type_definition {
    public record_type_definition $payload;
    public function __construct(set:$payload) {parent::__construct($payload->name);}
}
class weak_record_type_definition extends type_definition {
    public record_type_definition $payload;
    public function __construct(set:$payload) {parent::__construct($payload->name);}
}
class vector_type_definition extends type_definition {
''' + members('vector.phs','vector_type_definition',['element_type'],['__construct','concrete_types']) + '''
}
class Vec extends vector_type_definition implements application_collection_type {
    public function __construct(type_definition $element) {parent::__construct("vector",$element);}
}
class hash_type_definition extends type_definition {
''' + members('hash.phs','hash_type_definition',['value_type','key_type'],['__construct','concrete_types']) + '''
}
class Table extends hash_type_definition implements application_collection_type {
    public function __construct(type_definition $value,type_definition $key) {parent::__construct("hash",$value,$key);}
}
class Key extends type_definition {
    private weak<Key> $identity;
    public function __construct(string $name) {parent::__construct($name); $this->identity=weak($this);}
    public override function keyed_collection_type(string $family,type_definition $value):?type_definition {
        $key=lock($this->identity);
        if ($key === null) {throw new Exception("expired key");}
        return new Table($value,$key);
    }
}
class weak_hash_type extends hash_type_definition implements application_collection_type {
''' + members('hash.phs','weak_hash_type',['storage'],['__construct','concrete_types']) + '''
}
class weak_key_map_type extends type_definition implements application_collection_type {
''' + members('hash.phs','weak_key_map_type',['key','observer','value'],['__construct','concrete_types']) + '''
}
'''
main = '''
function detached_arguments():hash<type_definition,string> {
    $record = new record_type_definition("DetachedKey");
    $key = new shared_record_type_definition($record);
    $map = new weak_key_map_type($key,new type_definition("DetachedValue"));
    return $map->concrete_types();
}
function borrow_observer(weak_key_map_type $type):weak<type_definition> {
    $args = $type->concrete_types();
    return weak($args["observer"]);
}
function verify(application_collection_type $type,vector<string> $names,vector<type_definition> $expected):bool {
    $args=$type->concrete_types();
    $i=0;
    foreach ($args as $name => $arg) {
        if ($name !== $names[$i] || $arg !== $expected[$i]) {return false;}
        $i++;
    }
    return $i === count($names);
}
function inspect(record_type_definition $old, shared_record_type_definition $owner, Key $key, Vec $vec, Table $table,
    weak_hash_type $weakTable, weak_key_map_type $map):bool {
    $observer=record_type_definition::weak_type($old);
    return verify($vec,["e"],[$owner]) && verify($table,["k","v"],[$key,$vec])
        && verify($weakTable,["k","v"],[$key,$observer]) && verify($map,["key","observer","value"],[$owner,$observer,$vec]);
}
$key=new Key("string");
$registry hash<record_type_definition,string> =["Item"=>new record_type_definition("Item")];
$old=$registry["Item"];
$a=new shared_record_type_definition($old);
$v=new Vec($a);
$h=new Table($v,$key);
$m=new weak_key_map_type($a,$v);
$borrowed=borrow_observer($m);
if (lock($borrowed) === null) {return 9;}
$w=new weak_hash_type($old,$key);
$registry["Item"]=new record_type_definition("Item");
$current=$registry["Item"];
$b=new shared_record_type_definition($current);
$next=new Vec($b);
if ($a === $b || $old === $current || $a->name !== $b->name) {return 1;}
if (lock($borrowed) !== record_type_definition::weak_type($old)) {return 7;}
if (!inspect($old,$a,$key,$v,$h,$w,$m)) {return 2;}
if (!inspect($current,$b,$key,$next,new Table($next,$key),new weak_hash_type($current,$key),new weak_key_map_type($b,$next))) {return 3;}
$detached = detached_arguments();
$keyArg = $detached["key"];
if (!($keyArg instanceof shared_record_type_definition)) {return 4;}
if ($detached["observer"] !== record_type_definition::weak_type($keyArg->payload)) {return 5;}
if ($detached["value"]->name !== "DetachedValue") {return 6;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')])
