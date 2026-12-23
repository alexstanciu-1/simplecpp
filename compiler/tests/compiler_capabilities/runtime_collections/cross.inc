// Executed after the independent integer trace.
struct Sample { public int $id; public string $text; }
class Identity { public int $id; }
function mark(int $value):int {echo $value;return $value;}
function retain(RuntimeVector<Identity> &$v, RuntimeHash<int,Identity> &$h):weak<Identity> {
    $id=new Identity();
    $v[]=$id;
    $h[$id]=77;
    $id->id=19;
    return weak($id);
}
function releaseKey(RuntimeHash<int,Identity> &$h, Identity $key):bool {
    return $h->remove($key);
}

$v RuntimeVector<string>;
$v->reserve(2);
$v[]="heap text that is longer than inline storage";
$v[]=$v[0];
while (count($v)<$v->capacity()) {$v[]="padding";}
$prior=$v->capacity();
$v[]=$v[0];
if (count($v)!==$prior+1 || $v[$prior]!==$v[0]) {return 2;}
$v->resize(2,"ignored");
$v->resize(9,$v[0]);
$cap=$v->capacity();
$v->reserve(1);
if ($cap!==$v->capacity() || $v->at(8)!==$v[0]) {return 3;}
if ($v->has(-1) || $v->has(9) || !$v->has(8) || $v->remove(-1) || $v->remove(9)) {return 4;}
try {echo $v[-1];return 5;} catch (Exception $e) {}
try {$v[9]="invalid";return 6;} catch (Exception $e) {}
try {$v->reserve(-1);return 7;} catch (Exception $e) {}
try {$v->resize(4294967296,"invalid");return 8;} catch (Exception $e) {}
if (count($v)!==9 || $v->capacity()!==$cap || $v[8]!==$v[1]) {return 9;}
$backup=$v;
$v[0]="changed";
$v->clear();
if (!empty($v) || $v->capacity()!==$cap || $backup[0]!==$backup[8]) {return 10;}
$backup->compact(0);
if ($backup->capacity()!==9 || $backup[0]!==$backup[8]) {return 41;}

$m RuntimeHash<string,string>;
$m->insert_initial("a","plain");
try {$m->insert_initial("a","duplicate");return 45;} catch (Exception $e) {}
if ($m["a"]!=="plain") {return 46;}
$m["a\0b"]="a long managed string owned by the map";
$m["a\0c"]=$m["a\0b"];
$m[""]="";
$m["a\0b"]=$m["a"];
$m->reserve(96);
if ($m->position("a\0c")!==3 || $m->position("missing")!==0) {return 42;}
if ($m->size()!==4 || $m->at("a\0c")!=="a long managed string owned by the map" || !isset($m[""])) {return 11;}
if (!$m->remove("a\0b") || $m->has("a\0b") || $m->key_at(1)!=="a\0c") {return 12;}
$m["a\0b"]="last";
try {echo $m["missing"];return 13;} catch (Exception $e) {}
try {echo $m->key_at(-1);return 14;} catch (Exception $e) {}
try {echo $m->value_at(4);return 15;} catch (Exception $e) {}
try {$m->reserve(2147483648);return 16;} catch (Exception $e) {}
if (count($m)!==4 || $m->value_at(3)!=="last" || $m->key_at(3)!=="a\0b") {return 17;}

$t RuntimeHash<int,byte>;
$k=(byte)255;
$t[$k]=7;
if ($t[$k]!==7 || !$t->has($k)) {return 18;}
$effect RuntimeHash<int,int>;
$effect[mark(1)]=mark(2);
if ($effect[mark(1)]!==2) {return 19;}
echo "\n";

$nullmap RuntimeHash<?int,string>;
$none ?int=null;
$nullmap["present"]=$none;
if (!isset($nullmap["present"]) || isset($nullmap["missing"]) || !$nullmap->has("present")) {return 20;}
if ($nullmap["present"]!==null || $nullmap->at("present")!==null) {return 21;}
$optional RuntimeVector<?string>;
$absent ?string=null;
$optional[]=$absent;
$some ?string="an initialized optional long string value";
$optional[]=$some;
if ($optional[0]!==null || $optional->at(1)===null) {return 22;}
$seen=0;
foreach ($optional as $item) {if ($item!==null) {$seen+=1;}}
if ($seen!==1) {return 23;}

$leaf RuntimeVector<int>;
$leaf[]=73;
$tree RuntimeVector<RuntimeVector<int>>;
$tree[]=$leaf;
$leaf->clear();
if ($tree[0][0]!==73) {return 24;}
try {echo $tree[0][1];return 25;} catch (Exception $e) {}
$words RuntimeHash<string,int>;
$words[1]="an independent copy under two layers";
$rows RuntimeVector<RuntimeHash<string,int>>;
$rows[]=$words;
$words->clear();
if ($rows[0][1]!=="an independent copy under two layers") {return 26;}
$nested RuntimeHash<RuntimeVector<string>,string>;
$nested["v"]=$backup;
$many RuntimeVector<RuntimeHash<RuntimeVector<string>,string>>;
$many[]=$nested;
$nested->clear();
$backup->clear();
if ($many[mark(0)]["v"][1]!=="heap text that is longer than inline storage") {return 27;}
$indices RuntimeHash<int,string>;
$indices["a"]=42;
$multi RuntimeHash<RuntimeHash<int,string>,string>;
$multi["m"]=$indices;
$indices->clear();
if ($multi["m"]["a"]!==42) {return 28;}
$s Sample;
$s->id=19;
$s->text="the original sample text spans several words";
$objects RuntimeVector<Sample>;
$objects[]=$s;
$s->text="changed";
$extracted=$objects[0];
if ($extracted->id!==19 || $extracted->text!=="the original sample text spans several words") {return 29;}

$owners RuntimeVector<Identity>;
$identities RuntimeHash<int,Identity>;
$optionalKeys RuntimeHash<int,?Identity>;
$nullKey ?Identity=null;
$optionalKeys[$nullKey]=17;
if (!$optionalKeys->has($nullKey) || $optionalKeys[$nullKey]!==17) {return 33;}
$observer=retain($owners,$identities);
$unrelated=new Identity();
$unrelated->id=19;
if ($identities->has($unrelated) || $identities[$owners[0]]!==77) {return 30;}
if (!releaseKey($identities,$owners[0]) || lock($observer)===null) {return 31;}
$owners->clear();
if (lock($observer)!==null) {return 32;}
echo "cross-ok\n";
