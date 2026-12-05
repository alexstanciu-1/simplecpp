"""Compare lazy selections and loop transfers across both backends and a resident edit."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, group = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
source = r'''
enum TextCode:string { case Busy="busy"; case Free="free"; }
function select_code(bool $busy): TextCode { return $busy ? TextCode::Busy : TextCode::Free; }
function rounded(float $value, bool $up): float { return $up ? $value + 1.0 : $value; }
function replace_count(int &$target, int $next): void { $target = $next; }
function enough(float $value): bool { return $value > 1.0; }
function finish(): void { echo "!"; }
$count = 0;
for ($i int = 0; $i < 6; $i++) {
    $text = str_repeat("abc", 14);
    if ($i === 1) { continue; }
    if ($i === 4) { break; }
    $count = $count + $i;
}
do {
    $count++;
    if ($count < 8) { continue; }
    echo $count;
} while ($count < 8);
echo (false ? "wrong" : ($count === 8 ? "A\0B" : "wrong"));
echo "x" ?: str_repeat("z", 10);
$value = -17;
echo $value / 5, $value % 5;
$value += 20;
$value <<= 2;
echo $value | 1, $value ** 2;
$amount = 4.0;
$amount /= 2.0;
echo $amount + 0.5 > 2.0 ? "Y" : "N";
echo match($value){10,12=>"i",default=>"?"};
echo match("A\0B"){default=>"?", "X","A\0B"=>"s"};
echo match(true){$count < 2=>"?", $count === 8=>"c", default=>"?"};
if (($count = ~0) < 0) { echo -(-$amount) === +$amount ? "+" : "?"; }
replace_count($count, 9);
echo enough(rounded(1.0, true)) ? $count : 0;
finish();
$maybe nullable<int> = null;
echo $maybe ?? 9;
$maybe = 0;
echo $maybe ?? (5 / 0);
$maybe ??= (5 / 0);
$maybe = null;
$maybe ??= 4;
echo $maybe ?? 2;
$before = $count++;
$after = ++$count;
echo $before, $after;
$small byte = 250;
$ten byte = 10;
echo (int)($small + $ten);
echo (true xor false) ? "X" : "?";
$code = select_code(true);
echo match($code) { TextCode::Free => "?", default => "E" };
switch ($code) { case TextCode::Busy: echo "B"; break; default: echo "?"; }
switch ("A\0B") { case "A": echo "?"; break; case "A\0B": echo "Z"; break; }
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    project = work / "project"
    project.mkdir()
    (project / "module.json").write_text(json.dumps({"general_api": True, "dependencies": {"runtime": {"modules": ["numeric"]}}}))
    main = project / "main.phs"
    ir, cpp = work / "entry.ll", work / "entry.cpp"
    with subprocess.Popen([php, compiler / "tests/llvm_entry_resident.php", project, facts, ir, cpp],
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as server:
        try:
            control_cases = [
                (source, 6, 0, b"8A\0Bx-3-213144Yisc+9!9049114XEBZ", b""),
                (source.replace(r"A\0B", r"CC\0B"), 6, 0, b"8CC\0Bx-3-213144Yisc+9!9049114XEBZ", b""),
                ('function pick(?int $n):?int {echo "S";return $n;}'
                 'echo match(pick(null)){0=>"?",default=>"N"};'
                 'switch(pick(0)){case 0:echo "Z";default:echo "F";}'
                 '$t ?string="A\\0B";echo match($t){"A\\0B"=>"B",default=>"?"};'
                 'switch(pick(null)){case 0:echo "?";break;}return 0;', 2, 0, b"SNSZFBS", b""),
                ('const byte TOP=255;const int16 NEG=-321;'
                 'function maybe(bool $ok):result<int> {if($ok){return 0;}return new Exception("absent");}'
                 '$b byte=255;echo match($b){TOP=>"U",default=>"?"};'
                 '$s int16=-321;switch($s){case NEG:echo "I";break;default:echo "?";}'
                 'echo match(maybe(false)){0=>"?",default=>"F"};'
                 'switch(maybe(true)){case 0:echo "Z";break;default:echo "?";}return 0;', 2, 0, b"UIFZ", b""),
                ('function observed(?string $v):?string {echo "S";return $v;}'
                 'switch(observed(null)){}switch(observed("x")){default:echo "D";break;}'
                 'echo match(observed(null)){default=>"M"};return 0;', 2, 0, b"SSDSM", b""),
                ('echo "implicit";', 1, 0, b"implicit", b""),
                ('if (true) { return 7; } else { return 8; }', 1, 7, b"", b""),
                ('echo "before"; $zero = 0; echo 17 % $zero; return 0;', 1, 1, b"before", b"modulo_by_zero\n"),
                ('echo "float"; $zero = 0.0; $x = 17.0 / $zero; return 0;', 1, 1, b"float", b"division_by_zero\n"),
                ('$a nullable<int> = null; $b nullable<int> = null; echo $a ?? $b; return 0;',
                 1, 1, b"", b"coalesce_selected_branch_has_no_usable_value_domain\n"),
            ]
            operation_cases = [
                ('function &select(int &$slot): int { echo "S"; $alias =& $slot; { $alias += 1; return $alias; } }'
                 'function &forward(int &$slot): int {return select($slot);}'
                 'function &text(string &$slot): string {return $slot;}'
                 '$n=7; $a =& forward($n); $a += 2; echo $n;'
                 '$s="A\\0B"; $b =& text($s); $b .= "x"; echo $s; return 0;',
                 4, 0, b"S10A\0Bx", b""),
                ('$h hash<int,string>=["zero"=>0]; $n=7; $alias =& $n; clean($alias);'
                 'echo $n, $h["zero"] ?? (5 / 0), $h["absent"] ?? 9; $copy=$h; clean($h);'
                 'echo count($h), count($copy); $v nullable<int> = 4; unset($v); echo $v ?? 3; return 0;',
                 1, 0, b"009013", b""),
                ('function failure(string $m): Exception {return new Exception($m);}'
                 '$e = failure("E"); echo $e->get_message(), $e->get_line();'
                 '$n nullable<int> = 0; echo $n ?? throw $e; echo match(1){1=>"Y",default=>throw $e};'
                 'throw Exception::make("bad");', 2, 1, b"E10Y", b"bad\n"),
                ('$v byte=250; $step byte=2; $v+=$step; echo (int)$v, (int)~$v;'
                 '$lo int16=7; $lo++; --$lo; echo (int)$lo,(int)(-$lo);'
                 '$n nullable<int>=4; $n+=3; $saved=$n++; echo $saved ?? 1,$n ?? 1; return 0;', 1, 0, b"25237-778", b""),
                ('function rewrite(hash<int,string> &$h):int {echo "W"; $h=["new"=>8];return 3;}'
                 '$h hash<int,string>=["zero"=>0]; $h["zero"] ??= rewrite($h); $h["missing"] ??= rewrite($h);'
                 'echo $h["new"], $h["missing"], count($h); $v vector<int>=[0]; $v[0] ??= (5/0); echo $v[0]; return 0;',
                 2, 0, b"W8320", b""),
                ('$a mixed=["row"=>["v"=>2]]; $b=$a; $a["row"]["v"]=5; echo (int)$b["row"]["v"],(int)$a["row"]["v"];'
                 '$a["row"][]=7; echo (int)$a["row"][0]; $a["1"]=9; echo (int)$a[1]; return 0;', 1, 0, b"2579", b""),
                ('$x mixed=3; $y mixed=2; $x+=$y; echo (int)$x,(int)(2*$x),(int)($x-1);'
                 '$y++; echo (int)$y; $z dynamic=null; echo $z===null ? "N":"?"; return 0;', 1, 0, b"51043N", b""),
                ('function reset_box(mixed &$v): int {$v=["row"=>["from"=>4]];echo "R";return 6;}'
                 '$v mixed=["row"=>["from"=>1]]; $v["row"]["value"]=reset_box($v);'
                 'echo (int)$v["row"]["from"],(int)$v["row"]["value"];return 0;', 2, 0, b"R46", b""),
                ('function suffix(string &$s):string {$s="replacement";return "!";}'
                 '$s="old"; $s.=suffix($s); echo $s;return 0;', 2, 0, b"old!", b""),
                ('function erase(hash<int,string> &$h):int {clean($h);echo "E";return 2;}'
                 '$h hash<int,string>=["k"=>4]; $h["k"]+=erase($h);return 0;', 2, 1, b"E", b"hash_missing_key\n"),
                ('class Item {public int $n=7; public function add(int $v):int {return $this->n+$v;} }'
                 'function get(?Item $x):?Item {echo "G";return $x;}'
                 'function clear_item(?Item &$x):int {$x=null; echo "C";return 2;}'
                 '$x ?Item=null; echo get($x)?->add(clear_item($x)) ?? 1; $x=new Item(); echo $x?->n ?? 1;'
                 'echo get($x)?->add(clear_item($x)) ?? 1, $x?->n ?? 1;return 0;', 4, 0, b"G17GC91", b""),
            ]
            enum_cases = [
                ('enum Code:string {case A="a";case B="B\\0C";} enum Flag:byte {case Open=255;}'
                 '$hit=enum_try_from_value(Code::class,"B\\0C"); $miss=enum_try_from_value(Code::class,"z");'
                 'echo $hit?->name ?? "-", $hit?->value ?? "-", $miss?->name ?? "-",'
                 'enum_name(enum_from_value(Flag::class,255)),(int)enum_value(Flag::Open);return 0;', 1, 0, b"BB\0C-Open255", b""),
                ('enum Code:string {case A="A\\0B";} enum Level:byte {case High=255;}'
                 '$hit=enum_try_from_value(Code::class,"A\\0B"); $miss=enum_try_from_value(Code::class,"A");'
                 'echo match($hit){Code::A=>"H",default=>"?"};'
                 'switch($miss){case Code::A:echo "?";break;default:echo "M";}'
                 '$top ?Level=Level::High;'
                 'echo match($top){Level::High=>"T",default=>"?"};return 0;', 1, 0, b"HMT", b""),
                ('enum C:int {case A=-1;} echo enum_name(C::A); $e=enum_from_value(C::class,2); return 0;',
                 1, 1, b"A", b"Invalid value for enum helper\n"),
                ('enum Token {case First=1;case Last=2; public function change(Token &$target):Token {'
                 '$target=self::First;return $this;} public function name():string {return enum_name($this);}'
                 '} $t Token=Token::Last;'
                 'echo enum_name($t->change($t)),":",$t->name();return 0;', 3, 0, b"Last:First", b""),
            ]
            view_cases = [
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 'struct Box {public Part $item;}$p Box;$v vector<Box>=[];'
                 'for($i=1;$i<6;$i++){$p->item->n=$i;$v[]=$p;}echo "E";return 0;',
                 2, 0, b"D1D2D3D4D4D3D2D1D5ED5D4D3D2D1D5", b""),
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 '$p Part;$v vector<Part>=[];for($i=1;$i<6;$i++){$p->n=$i;$v[]=$p;}'
                 'echo "A";{$copy=$v;echo "B";}echo "E";return 0;',
                 2, 0, b"D1D2D3D4D4D3D2D1D5ABD5D4D3D2D1ED5D4D3D2D1D5", b""),
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 'class Maker {public virtual function make():Part {$p Part;$p->n=6;return $p;}}'
                 'class Other extends Maker {public override function make():Part {$p Part;$p->n=8;return $p;}}'
                 'function routed(Maker $m):int {$p=$m->make();echo "V";return $p->n;}'
                 '$m=new Maker();{$a=$m->make();echo "M",routed(new Other());}return 0;',
                 5, 0, b"MVD88D6", b""),
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 'function fresh():Part {$p Part;$p->n=4;return $p;}'
                 'class Box {public Part $child;}function snapshot(Box $p):Part {return $p->child;}'
                 '{$x=fresh();echo "A";$box=new Box();$box->child->n=7;{$y=snapshot($box);$y->n=5;echo "B";}echo $box->child->n;}return 0;',
                 4, 0, b"ABD57D7D4", b""),
                ('struct Part {public int $n=0;public function __construct(int $v){$this->n=$v;echo "C";'
                 'if($v===0){throw new Exception("bad");}}public function __destruct(){echo "D",$this->n;}}'
                 '{$p Part(4);echo "M";}try {$q Part(0);}catch(Exception $e){echo "F";}return 0;',
                 3, 0, b"CMD4CF", b""),
                ('struct Part {public int $n=1;public function __destruct(){echo "P",$this->n;}}'
                 'struct Box {public Part $item;public function __destruct(){echo "B",$this->item->n;}}'
                 '$p Box; $p->item->n=2;{$copy=$p;$copy->item->n=3;echo "M";}echo "E";return 0;',
                 3, 0, b"MB3P3EB2P2", b""),
                ('struct Token {public int $n=2;}abstract struct Node {public int $x=3;'
                 'public abstract function evaluate():int;}struct Leaf extends Node {public shared<Token> $item;'
                 'public override function evaluate():int {return $this->x;}}'
                 'function duplicate(Leaf $n):Leaf {return $n;}function read(shared<Node> $n):int {return $n->evaluate();}'
                 '$p Leaf;$p->item=new Token();$q=duplicate($p);$rows vector<Leaf>=[$q];$q->x=8;'
                 'echo $rows[0]->evaluate(),$p->evaluate(),$q->evaluate(),read(new Leaf()),'
                 '$p->item===$q->item?"S":"?";return 0;', 4, 0, b"3383S", b""),
                ('class Base {public virtual function id():int {return 1;}}'
                 'class Left extends Base {public int $n=3;}class Right extends Base {public int $v=5;}'
                 'function select_arm(bool $left):Left|Right {if($left){return new Left();}return new Right();}'
                 'function read_arm(Left|Right $x):int {if($x instanceof Left){$x->n=7;return $x->n;}return $x->v;}'
                 'echo read_arm(select_arm(true)),read_arm(select_arm(false));return 0;', 4, 0, b"75", b""),
                ('class Base {public int $mark=4;public virtual function read():int {return $this->mark;}}'
                 'class Left extends Base {}class Right extends Base {}'
                 'class Holder {public readonly Left|Right $target;'
                 'public function __construct(Right|Left $v){$this->target=$v;}}'
                 'function forward(Left|Right $v):Base {return $v;}'
                 'function exercise():weak<Base> {$h=new Holder(new Left());$h->target->mark=9;'
                 'echo $h->target->read();return weak(forward($h->target));}'
                 '$w=exercise();echo lock($w)?"?":"E";return 0;', 5, 0, b"9E", b""),
                ('interface Readable {public function read():int;}class Base {public int $n=3;public virtual function id():int {return 1;}}'
                 'class Both extends Base implements Readable {public override function read():int {return $this->n;}}'
                 'function read_it(Readable $v):int {return $v->read();}'
                 'function inspect(Base&Readable $v):int {$v->n=9;return read_it($v)+$v->read();}'
                 'function guarded(Base $v):int {if(!($v instanceof Readable)){return 0;}return inspect($v);}'
                 '$v=new Both();echo inspect($v),$v->n,guarded($v),guarded(new Base());return 0;', 6, 0, b"189180", b""),
            ]
            capacity_cases = [
                ('$v=vector_filled(3,"A\\0B");$v->resize(6,$v[0]);$v[0]="C";$v->compact(9);'
                 'echo $v->capacity(),$v[5];$v->compact();echo $v->capacity(),$v[0];return 0;',
                 1, 0, b"9A\0B6C", b""),
                ('struct Part {public int $n=2;public function __destruct(){echo "D",$this->n;}}'
                 '$p Part;$v=vector_filled(2,$p);echo "F";$v->resize(4,$p);echo "G";'
                 '$v->resize(1,$p);echo "S";return 0;', 2, 0, b"FD2D2GD2D2D2SD2D2", b""),
                ('struct Point {public int $x=3;}class Item {public int $x=2;}'
                 'function fill(int &$calls):Point {$calls++;$p Point;return $p;}'
                 '$p Point;$rows=vector_filled(2,$p);$p->x=6;$rows->resize(7,$rows[0]);'
                 '$q=$rows[6];$q->x=8;$rows[6]=$q;echo $rows[0]->x,$rows[6]->x,$p->x;'
                 '$calls=0;$rows->resize(1,fill($calls));echo $calls,count($rows),$rows->capacity();'
                 '$n=new Item();$items=vector_filled(2,$n);$items->resize(4,$items[0]);$n->x=9;'
                 'echo $items[3]->x;return 0;', 2, 0, b"3861179", b""),
                ('struct Point {public int $x=3;}$p Point;$rows=vector_filled(-1,$p);return 0;',
                 1, 1, b"", b"negative_vector_size\n"),
                ('class Item {public int $n=3;public function __destruct(){echo "D";}}'
                 '$p=new Item();$v vector<Item>=[$p];$v->reserve(9);$v->compact(0);'
                 '$p->n=6;echo $v[0]->n,$v->capacity(),$v->has(-1)?"?":"M";'
                 '$v->clear();echo $v->capacity(),count($v);return 0;', 2, 0, b"61M10D", b""),
                ('struct S {public int $x=3;}$v vector<S>=[];$v->compact(-1);return 0;',
                 1, 1, b"", b"negative_vector_capacity\n"),
                ('struct Part {public int $n=2;public function __destruct(){echo "D";}}'
                 '$p Part;$v vector<Part>=[];$v[]=$p;echo $v->capacity();$v->reserve(8);echo $v->capacity();'
                 '$v->reserve(3);$v->compact(2);echo $v->capacity();$v->compact();echo $v->capacity();'
                 'echo $v->has(0)?"Y":"?";$v->clear();echo count($v),$v->capacity();return 0;',
                 2, 0, b"D4D8D2D1YD01D", b""),
            ]
            part_factory = ('struct Part {public int $n;public function __destruct(){echo "D",$this->n;}}'
                            'function fresh(int $n):Part {echo "C",$n;$p Part;$p->n=$n;return $p;}')
            boxed_duplicates = [
                ('function mark(int $n):int {echo $n;return $n;}'
                 f'$h=({family})[1=>mark(1),"1"=>mark(2),3=>mark(3)];return 0;',
                 2, 1, b"123", b"duplicate_initializer_key\n") for family in ('mixed', 'dynamic')
            ]
            scalar_hash_source = 'class Key {}$key=new Key();'
            samples = [('int32', '-2000000000'), ('uint32', '4000000000')]
            for index, (kind, literal) in enumerate(samples):
                scalar_hash_source += (f'$n{index} {kind}={literal};$h{index} hash<{kind},Key>=[$key=>$n{index}];'
                                       f'echo (int)$h{index}[$key],":";')
            scalar_hash_source += ('$b hash<bool,Key>=[$key=>false];'
                                   'echo $b->has($key)?"Y":"N",$b[$key]?"T":"F";return 0;')
            scalar_hashes = [(scalar_hash_source, 1, 0, b"-2000000000:4000000000:YF", b"")]
            scalar_hashes.append((
                'class Key {}$key=new Key();$v vector<string>=["A\\0B"];'
                '$texts hash<vector<string>,Key>=[$key=>$v];$v[0]="changed";echo $texts[$key][0];'
                '$bs hash<vector<bool>,Key>=[$key=>[false,true]];$fs hash<vector<float>,Key>=[$key=>[1.5]];'
                'echo $bs[$key][0]?"T":"F",$bs[$key][1]?"T":"F",$fs[$key][0]>1.0?"Y":"N";return 0;',
                1, 0, b"A\0BFTY", b""))
            scalar_hashes.append((
                'struct Key {public int $n=7;}$key=new Key();$payload=new Key();$wk=weak($key);$wp=weak($payload);'
                '$h hash<function<int()>,shared<Key>>=[];$h[$key]=function()use($payload):int{return $payload->n;};'
                '$v vector<hash<function<int()>,shared<Key>>>=[$h];$h->clear();$key=null;$payload=null;'
                '$copy=$v[0];$v->clear();$held=lock($wk);$f=$copy[$held];echo $f();$copy->remove($held);$held=null;'
                'echo lock($wk)===null?"K":"X",lock($wp)!==null?"P":"X";'
                '$empty function<int()>;$f=$empty;echo lock($wp)===null?"D":"X";return 0;', 1, 0, b"7KPD", b""))
            unsigned_hashes = [
                ('class Item {public int $n=3;}$k uint32=4294967295;$e ?Item=null;$v=new Item();'
                 '$h hash<?Item,uint32>=[$k=>$v];$copy=$h;$h->clear();$same=$copy[$k];$same->n=9;'
                 'echo isset($copy[$k])?"Y":"N",$v->n;$copy[$k]=$e;echo isset($copy[$k])?"Y":"N",'
                 '$copy->has($k)?"Y":"N";return 0;', 1, 0, b"Y9NY", b""),
                ('struct Part {public int $n=3;}$k uint32=4000000000;$p Part;'
                 '$h hash<Part,uint32>=[];$h[$k]=$p;$q=$h[$k];$q->n=6;echo $h[$k]->n;'
                 '$h[$k]=$q;foreach($h as $key=>$v){echo ":",$key,":",$v->n;}'
                 '$h->remove($k);echo count($h);return 0;', 1, 0, b"3:4000000000:60", b""),
                ('function value():int {return 8;}$k uint32=4294967295;'
                 '$h hash<function<int()>,uint32>=[$k=>value(...)];$v vector<hash<function<int()>,uint32>>=[$h];'
                 '$h->clear();$t=$v[0];foreach($t as $key=>$f){echo $key,":",$f();}'
                 '$t->remove($k);echo count($t);return 0;', 2, 0, b"4294967295:80", b""),
            ]
            integer_callbacks = [
                ('function value():int {return 8;}$h hash<function<int()>,int>=[4=>value(...)];'
                 '$h[]=value(...);foreach($h as $k=>$f){echo $k,$f();}return 0;', 2, 0, b"4858", b""),
                ('function value():int {return 8;}$empty function<int()>;'
                 '$h hash<function<int()>,int>=[-7=>$empty,4=>value(...)];$h->remove(4);$h[]=value(...);'
                 '$v vector<hash<function<int()>,int>>=[$h];$h->clear();$t=$v[0];$g=$t[0];'
                 'echo isset($t[-7])?"Y":"N",isset($t[0])?"Y":"N",count($t),$g();return 0;',
                 2, 0, b"NY28", b""),
            ]
            callback_overflow = [
                ('function value():int {return 8;}$h hash<function<int()>,int>=[9223372036854775807=>value(...)];'
                 '$h[]=value(...);return 0;', 2, 1, b"", b"hash_append_key_overflow\n"),
            ]
            constructed_part = 'data struct Part {public int $id;public function __destruct(){echo "D",$this->id;}}'
            typed_path = ('function row():int {echo "I";return 0;}function key():string {echo "K";return "k";}'
                          'function change(vector<hash<int,string>> &$v):int {echo "R";$v[0]=["k"=>8,"s"=>4];return 7;}'
                          'function clear_rows(vector<hash<int,string>> &$v):int {echo "C";$v->clear();return 5;}')
            mutate_paths = [
                (typed_path + '$v vector<hash<int,string>>=[["k"=>3]];$v[row()][key()]+=change($v);'
                 '$v[row()][key()]++;echo $v[0]["k"],$v[0]["s"];return 0;', 5, 0, b"IKRIK114", b""),
                (typed_path + '$v vector<hash<int,string>>=[["k"=>3]];$v[row()][key()]+=clear_rows($v);return 0;',
                 5, 1, b"IKC", b"sequence_index_out_of_range\n"),
                ('function drop(vector<hash<int,string>> &$v):int {$v[0]=["s"=>4];echo "D";return 7;}'
                 '$v vector<hash<int,string>>=[["k"=>3]];$v[0]["k"]+=drop($v);return 0;',
                 2, 1, b"D", b"hash_missing_key\n"),
                ('$v vector<float>=[1.5];$v[0]++;echo $v[0]===2.5?"F":"X";'
                 '$v[0]--;echo $v[0]===1.5?"F":"X";return 0;', 1, 0, b"FF", b""),
                (typed_path + '$v vector<hash<int,string>>=[["k"=>3]];$v[row()][key()]--;'
                 'echo $v[0]["k"];return 0;', 5, 0, b"IK2", b""),
            ]
            write_paths = [
                (typed_path + '$v vector<hash<int,string>>=[[]];$v[row()][key()]=change($v);'
                 'echo $v[0]["k"],$v[0]["s"];return 0;', 5, 0, b"IKR74", b""),
                (typed_path + '$v vector<hash<int,string>>=[[]];$v[row()][key()]=clear_rows($v);return 0;',
                 5, 1, b"IKC", b"sequence_index_out_of_range\n"),
                ('function key():string {echo "K";return "r";}function change(hash<vector<int>,string> &$h):int {'
                 'echo "R";$h["r"]=[7];return 9;}$h hash<vector<int>,string>=[];'
                 '$h[key()][]=change($h);echo $h["r"][0],$h["r"][1];return 0;', 3, 0, b"KR79", b""),
            ]
            conditional_paths = [
                (typed_path + '$v vector<hash<int,string>>=[[]];$v[row()][key()]??=change($v);'
                 '$v[row()][key()]??=clear_rows($v);echo $v[0]["k"],$v[0]["s"];return 0;',
                 5, 0, b"IKRIK74", b""),
                (typed_path + '$v vector<hash<int,string>>=[[]];$v[row()][key()]??=clear_rows($v);return 0;',
                 5, 1, b"IKC", b"sequence_index_out_of_range\n"),
                (typed_path + '$v vector<hash<int,string>>=[];$v[row()][key()]??=change($v);return 0;',
                 5, 1, b"IK", b"sequence_index_out_of_range\n"),
                ('class Table {public vector<hash<int,string>> $rows;public function __construct(){'
                 '$row hash<int,string>=["s"=>4];$this->rows[]=$row;}public function __destruct(){'
                 'echo "D",$this->rows[0]["s"];}}function swap_table(Table &$t):string {$t=new Table();echo "K";return "k";}'
                 'function fill():int {echo "F";return 7;}$t=new Table();$t->rows[0][swap_table($t)]??=fill();'
                 'echo count($t->rows[0]);return 0;', 5, 0, b"KFD41D4", b""),
            ]
            data_defaults = [
                ('data struct Entry {public int $id;public nullable<int> $n;public mixed $m;public dynamic $d;}'
                 '$e Entry={id:7};echo $e->id,$e->n??9,is_null($e->m)?"M":"X",is_null($e->d)?"D":"X";'
                 '$e->n=0;echo $e->n??9;return 0;', 1, 0, b"79MD0", b""),
                ('data struct Row {public int $id;public Exception $error;}'
                 '$r Row={id:7};if(!$r->error){echo $r->id;}return 0;', 1, 0, b"7", b""),
                ('data struct Row {public int $id;public Exception $error;}'
                 '$r Row={error:new Exception("stored"),id:4};$copy=$r;$r->error=new Exception("other");'
                 'try{throw $copy->error;}catch(Exception $e){echo $e->get_message(),$copy->id;}return 0;',
                 1, 0, b"stored4", b""),
                ('enum Label:string {case A="A";case B="B";}enum Code:int {case Four=4;case Nine=9;}'
                 'data struct Row {public Label $label=Label::B;public Code $code=Code::Four;public int $id;}'
                 '$r Row={id:7};echo $r->label===Label::B?"B":"X",$r->code===Code::Four?"4":"X",$r->id;return 0;',
                 1, 0, b"B47", b""),
                ('data class Handler {public int $id;public function<int(int)> $run;}'
                 'function install(Handler $h):int {echo "A";$h->run=fn($n)=>$n;return 2;}'
                 '$h Handler={id:7};echo ($h->run)(install($h));return 0;',
                 2, 1, b"A", b"std::exception\n"),
                ('function value():int {return 7;}function fallback():function<int()> {echo "F";return value(...);}'
                 '$empty function<int()>;$v vector<function<int()>>=[$empty,value(...)];'
                 '$v[0]??=fallback();$v[1]??=fallback();$a=$v[0];$b=$v[1];echo $a(),$b();return 0;',
                 3, 0, b"F77", b""),
            ]
            constructed_inputs = [
                (constructed_part + '$v vector<Part>=[{id:1}];echo "A";$v[]={id:2};echo "B";'
                 '$v[0]={id:3};echo "C";return 0;', 2, 0, b"D1AD2BD3CD2D3", b""),
                (constructed_part + 'function use_parts(Part &...$items):int {echo "U";return count($items);}'
                 'echo use_parts({id:1},{id:2});return 0;', 3, 0, b"D1D2UD2D12", b""),
                (constructed_part + '$h hash<Part,int>=[];$h[1]={id:4};echo "I";$h[1]={id:5};echo "R";return 0;',
                 2, 0, b"D4D4ID5D5RD5", b""),
                (constructed_part + 'function fail():int {echo "X";throw new Exception("stop");}'
                 'function use_parts(Part &...$items):int {echo "U";return count($items);}'
                 'try{echo use_parts({id:1},{id:fail()});}catch(Exception $e){echo "F";}return 0;',
                 4, 0, b"D1XD1F", b""),
                ('data struct Handler {public int $id;public function<int()> $read;}'
                 '$h Handler={id:7};$h->read=fn()=>4;$copy=$h;$h->read=fn()=>9;'
                 'echo $copy->id,($copy->read)(),($h->read)();return 0;', 1, 0, b"749", b""),
            ]
            nested_teardown = [
                ('struct Part {public int $id=5;public function __destruct(){echo "D",$this->id;}}'
                 'struct Batch {public vector<Part> $items;}'
                 '$p Part;$b Batch;$b->items[]=$p;echo "B";$all vector<Batch>=[];$all[]=$b;echo "A";'
                 '$p->id=7;$b->items[0]=$p;$p->id=8;$all->reserve(9);echo "R";$all->clear();echo "C";return 0;',
                 2, 0, b"D5BAD7RD5CD7D8", b""),
                ('struct Part {public int $id=5;public function __destruct(){echo "D",$this->id;}}'
                 'function fresh(int $n):Part {$p Part;$p->id=$n;return $p;}'
                 '$v vector<Part>=[fresh(1)];echo "B";$v[0]=fresh(2);echo "A";'
                 '$v[3]=fresh(3);echo "unreachable";return 0;',
                 3, 1, b"D1BD2AD3D2", b"sequence_index_out_of_range\n"),
                ('struct Row {public vector<int> $items;}struct Batch {public Row $row;}'
                 'function fresh():Batch {$p Batch;$p->row->items[]=5;$p->row->items->reserve(9);return $p;}'
                 '$local=fresh();echo $local->row->items->capacity(),":";$v vector<Batch>=[fresh()];$v[0]=fresh();foreach($v as &$entry){echo $entry->row->items->capacity();}'
                 '$p=fresh();$v[0]=$p;$p->row->items[0]=7;foreach($v as &$entry){echo $entry->row->items->capacity(),'
                 '$entry->row->items[0];}echo $p->row->items[0];return 0;',
                 2, 0, b"9:1157", b""),
                ('struct Part {public int $id=5;}struct Batch {public vector<Part> $items;}'
                 '$p Part;$b Batch;$b->items[]=$p;$entry Batch;$entry->items[]=$p;'
                 '$entry->items->reserve(12);echo $entry->items->capacity(),":";'
                 '$entry=$b;echo $entry->items->capacity();return 0;',
                 1, 0, b"12:1", b""),
                ('struct Grid {public fixed_array<fixed_array<byte,4>,2> $cells;'
                 'public function __destruct(){echo "D";}}'
                 'function replace(shared<Grid> &$grid):byte {$grid=new Grid();echo "R";return 7;}'
                 '$grid=new Grid();$grid->cells[1][3]=replace($grid);echo "E",(int)$grid->cells[1][3];return 0;',
                 3, 0, b"RDE0D", b""),
                ('struct Grid {public fixed_array<fixed_array<byte,4>,2> $cells;public function __destruct(){echo "D";}}'
                 'function index_for(shared<Grid> &$grid):int {$grid=new Grid();echo "I";return 4;}'
                 'function amount():byte {echo "R";return 7;}'
                 '$grid=new Grid();$grid->cells[1][index_for($grid)]=amount();return 0;',
                 4, 1, b"IDD", b"sequence_index_out_of_range\n"),
                ('struct Part {public int $id=0;public function __destruct(){echo "D",$this->id;}}'
                 'function fresh(int $n):Part {$p Part;$p->id=$n;echo "C",$n;return $p;}'
                 'function consume(Part &...$items):int {echo "U";return count($items);}'
                 'echo consume(fresh(1),fresh(2));return 0;', 4, 0, b"C1D1C2D2UD2D12", b""),
                ('struct Part {public int $id=1;public function __destruct(){echo "D",$this->id;}}'
                 'function fresh():Part {$p Part;return $p;}function fail():Part {echo "X";throw new Exception("stop");}'
                 'function consume(Part &...$items):int {echo "U";return count($items);}'
                 'try{echo consume(fresh(),fail());}catch(Exception $e){echo "F";}return 0;',
                 5, 0, b"D1XD1F", b""),
            ]
            field_collections = [
                ('data struct Row {public vector<int> $items;}data struct Part {public Row $row;'
                 'public function __destruct(){echo "D",count($this->row->items);}}'
                 'data class Box {public Part $part;}'
                 '$p Part={row:{items:[7]}};$box Box={part:$p};$box->part->row->items[0]=6;'
                 'echo "E",$p->row->items[0],$box->part->row->items[0];return 0;',
                 2, 0, b"D0E76D1D1", b""),
                ('data struct Part {public vector<int> $items;public int $id;'
                 'public function __destruct(){echo "D",$this->id,count($this->items);}}'
                 'data class Box {public Part $part;}'
                 '$box Box={part:{items:[7],id:5}};echo "E",$box->part->items[0];return 0;',
                 2, 0, b"D50E7D51", b""),
                ('data struct Part {public vector<int> $items;}data class Box {public Part $part;}'
                 'function make():vector<int> {$v vector<int>=[3];$v->reserve(9);return $v;}'
                 '$fresh Box={part:{items:make()}};$p Part={items:make()};$named Box={part:$p};'
                 '$named->part->items[0]=6;echo $fresh->part->items->capacity(),$named->part->items->capacity(),'
                 '$p->items->capacity(),$p->items[0];return 0;', 2, 0, b"9193", b""),
                ('$row hash<int,string>=["a"=>5];$v vector<hash<int,string>>=[$row];'
                 'echo $v->capacity();$copy=$v;$v=[$row,$row];echo $copy->capacity(),$v->capacity(),$copy[0]["a"];'
                 '$filled=vector_filled(3,$row);$row["a"]=8;$first=$filled[0];$first["a"]=6;$filled[0]=$first;'
                 'echo count($filled),$filled[0]["a"],$filled[1]["a"],$row["a"];return 0;',
                 1, 0, b"41453658", b""),
                ('$row hash<int,string>=["p"=>7];$v vector<hash<int,string>>=[$row];'
                 '$v->reserve(9);$v->resize(2,$row);$h hash<vector<hash<int,string>>,string>=["g"=>$v];'
                 '$snapshot=$h["g"];$v->clear();$h->remove("g");echo count($snapshot),$snapshot[1]["p"],'
                 '$v->capacity(),count($h);return 0;', 1, 0, b"2790", b""),
                ('data struct Packet {public vector<int> $items;}function make():vector<int> {'
                 '$v vector<int>=[3];$v->reserve(9);return $v;}'
                 '$p Packet={items:make()};$q=$p;$q->items[0]=6;'
                 'echo $p->items->capacity(),$q->items->capacity(),$p->items[0],$q->items[0];return 0;',
                 2, 0, b"9136", b""),
                ('data class Box {public vector<int> $items;}function make():vector<int> {'
                 '$v vector<int>=[3];$v->reserve(9);return $v;}'
                 '$fresh Box={items:make()};$v=make();$borrowed Box={items:$v};$borrowed->items[0]=6;'
                 'echo $fresh->items->capacity(),$borrowed->items->capacity(),$v->capacity(),$v[0];return 0;',
                 2, 0, b"9193", b""),
                ('class Box {public int $n=0;}function replace(vector<Box> &$boxes):int {'
                 '$boxes[0]=new Box();return 9;}'
                 '$old=new Box();$boxes vector<Box>=[$old];$boxes[0]->n=replace($boxes);'
                 'echo $old->n,$boxes[0]->n;return 0;', 2, 0, b"90", b""),
                ('class Box {public vector<int> $items;}function replace(Box &$box):vector<int> {'
                 '$box=new Box();$v vector<int>=[5];$v->reserve(9);return $v;}'
                 '$box=new Box();$old=$box;$box->items=replace($box);echo $old->items->capacity(),$box->items->capacity();return 0;',
                 2, 0, b"09", b""),
                ('struct Part {public int $n;public function __destruct(){echo "D",$this->n;}}'
                 'class Box {public hash<Part,int> $items;}function make():hash<Part,int>{'
                 '$p Part;$p->n=7;$h hash<Part,int>=[];$h[1]=$p;return $h;}'
                 '$b=new Box();$b->items=make();echo "E";return 0;', 3, 0, b"D7D7D7ED7", b""),
                ('class Box {public vector<int> $items;}function make():vector<int> {$v vector<int>=[3];$v->reserve(9);return $v;}'
                 '$box=new Box();$box->items=make();echo $box->items->capacity();$v=make();$box->items=$v;'
                 '$box->items[0]=6;echo $box->items->capacity(),$v->capacity(),$v[0];return 0;',
                 2, 0, b"9193", b""),
            ]
            callable_results = [
                ('function make():vector<int> {$v vector<int>=[3];$v->reserve(9);return $v;}'
                 '$factory function<vector<int>()>=make(...);$arrow function<vector<int>()>=fn()=>make();'
                 '$a=$factory();$b=$arrow();$ops vector<function<vector<int>()>>=[$arrow];$c=$ops[0]();echo $a->capacity(),$b->capacity(),$c->capacity();return 0;', 2, 0, b"999", b""),
                ('$v vector<int>=[2];$v->reserve(8);$read=function()use(&$v):vector<int>{return $v;};'
                 '$a=$read();$a[0]=6;$b=$read();echo $v->capacity(),$v[0],$a->capacity(),$a[0],$b[0];return 0;',
                 1, 0, b"82162", b""),
                ('$v vector<int>=[3];$v->reserve(9);$ref function<vector<int>&(vector<int>&)>=fn&(&$x)=>$x;'
                 '$copy=$ref($v);$copy[0]=8;echo $copy->capacity(),$v->capacity(),$v[0];return 0;',
                 1, 0, b"193", b""),
            ]
            collection_arguments = [
                ('struct Part {public int $id;public function __destruct(){echo "D",$this->id;}}'
                 'function fresh(int $n):Part {echo "C",$n;$p Part;$p->id=$n;return $p;}'
                 'function fail():int {echo "X";throw new Exception("stop");}'
                 'function order(Part $first,int $k,Part $last):void {echo "U";}'
                 'try {order(last:fresh(2),k:fail(),first:fresh(1));}catch(Exception $e){echo "F";}return 0;',
                 5, 0, b"C2XD2F", b""),
                ('struct Part {public int $id;public function __destruct(){echo "D",$this->id;}}'
                 'function fresh(int $n):Part {echo "C",$n;$p Part;$p->id=$n;return $p;}'
                 'function order(Part $first,Part $last):void {echo "U",$first->id,$last->id;'
                 '$first->id=3;$last->id=4;}order(last:fresh(2),first:fresh(1));return 0;',
                 4, 0, b"C2C1U12D4D3D1D2", b""),
                ('struct Part {public vector<int> $items;public function __destruct(){echo "D",count($this->items);}}'
                 'function fresh():Part {$p Part;$p->items=[3];return $p;}function later():int {echo "L";return 2;}'
                 'function inspect(Part $p,int $k):void {echo "U",$p->items[0],$k;}'
                 'inspect(fresh(),2);echo "|";inspect(fresh(),later());return 0;',
                 5, 0, b"U32D1|LU32D1D0", b""),
                ('data struct Part {public vector<int> $items;}function make():Part {'
                 '$p Part={items:[3]};$p->items->reserve(9);return $p;}'
                 'class Box {public Part $p;}function change(Box $box):int {$box->p->items[0]+=3;$box->p->items->reserve(12);echo "X";return 2;}'
                 'function price(Part $p,int $k):void {echo $p->items->capacity(),$p->items[0],$k;}'
                 '$box=new Box();$box->p=make();price(make(),2);price(make(),change($box));price($box->p,change($box));'
                 'echo $box->p->items->capacity();return 0;', 4, 0, b"932X932X16212", b""),
                ('struct Part {public int $id;public function __destruct(){echo "D",$this->id;}}'
                 'function fresh():Part {$p Part;$p->id=7;return $p;}'
                 'function fail():int {echo "X";throw new Exception("stop");}'
                 'function use_part(Part $p,int $k):void {echo "U";$p->id=$k;}'
                 'try {use_part(fresh(),fail());}catch(Exception $e){echo "F";}return 0;',
                 5, 0, b"XD7D7F", b""),
                ('data struct Part {public vector<int> $items;}function fresh():Part {'
                 '$p Part={items:[3]};'
                 '$p->items->reserve(9);return $p;}function inspect(Part $p):int {'
                 '$p->items[0]=6;return $p->items->capacity();}$p=fresh();'
                 'echo inspect(fresh()),inspect($p),'
                 '$p->items->capacity(),$p->items[0];return 0;', 3, 0, b"9193", b""),
                ('struct S {public int $n=2;public function __destruct(){echo "D";}}'
                 'function make():hash<S,int>{$v S;$h hash<S,int>=[];$h[1]=$v;return $h;}'
                 'function fail():int {echo "X";throw new Exception("stop");}'
                 'function read(hash<S,int> $v,int $ignored):int {echo "bad";return count($v);}'
                 'try{read(make(),fail());}catch(Exception $e){echo "F";}return 0;',
                 5, 0, b"DDDXDF", b""),
                ('function make():vector<int> {$v vector<int>=[3];$v->reserve(9);return $v;}'
                 'function inspect(vector<int> $v):int {$v[0]=6;return $v->capacity();}'
                 '$f function<int(vector<int>)>=inspect(...);$v=make();echo $f(make()),$f($v),$v[0];return 0;',
                 3, 0, b"913", b""),
                ('function make():vector<int> {$v vector<int>=[3];$v->reserve(9);return $v;}'
                 'function inspect(vector<int> $v,int $after):int {echo $v[0];$v[0]=6;return $v->capacity();}'
                 'function change(vector<int> &$v):int {$v[0]=8;$v->reserve(12);return 1;}'
                 '$v=make();echo inspect(make(),0),inspect($v,change($v)),$v->capacity(),$v[0];return 0;',
                 4, 0, b"3931128", b""),
            ]
            callable_capacity = [
                ('$n=3;$f function<int()>=function()use($n):int {return $n;};'
                 '$v=vector_filled(3,$f);$n=7;$v->reserve(12);$v->compact(1);$g=$v[2];'
                 'echo $v->capacity(),$g();$v->resize(-1,$f);'
                 'return 0;', 1, 1, b"33", b"negative_vector_size\n"),
                ('function value():int {return 8;}$f function<int()>=value(...);'
                 '$v vector<function<int()>>=[$f];echo $v->capacity();$v->reserve(9);$v->resize(4,$v[0]);'
                 '$v->remove(1);$v->compact();$g=$v[2];echo $v->capacity(),$g();$v->clear();'
                 'echo $v->has(0)?"Y":"N",$v->capacity();return 0;', 2, 0, b"438N3", b""),
            ]
            nested_capacity = [
                ('function value():int {return 8;}$f function<int()>=value(...);'
                 '$row vector<function<int()>>=[$f];$v=vector_filled(3,$row);'
                 '$v->reserve(7);$v->resize(6,$v[0]);$v->remove(0);$v->compact(8);'
                 '$r=$v[4];$g=$r[0];echo count($v),$v->capacity(),$g();return 0;', 2, 0, b"588", b""),
                ('function value():int {return 7;}$f function<int()>=value(...);'
                 '$tab hash<function<int()>,string>=["k"=>$f];$v=vector_filled(2,$tab);$v->resize(4,$v[1]);'
                 '$t=$v[3];$g=$t["k"];echo count($v),$g();return 0;', 2, 0, b"47", b""),
            ]
            hash_reserve = [
                (part_factory + '$h hash<Part,int>=[1=>fresh(1),2=>fresh(2),3=>fresh(3),4=>fresh(4)];'
                 '$h->remove(2);echo "R";$h->reserve(3);echo "S";$h->reserve(4);echo "E";return 0;',
                 3, 0, b"C1C2C3C4D4D3D2D1D2RSD1D3D4ED1D3D4", b""),
                ('struct S {public int $n;}$h hash<S,int>=[];$h->reserve(-1);return 0;',
                 1, 1, b"", b"hash_reserve_size_limit\n"),
                ('class S {public int $n;}$h hash<S,string>=[];$h->reserve(2147483648);return 0;',
                 1, 1, b"", b"hash_reserve_size_limit\n"),
                ('function value():int {return 8;}$h hash<function<int()>,string>=[];'
                 '$h["test"]=value(...);$h->reserve(10);$f=$h["test"];echo $f();return 0;',
                 2, 0, b"8", b""),
                (part_factory + '$h hash<Part,int>=[];$h->reserve(2);'
                 'for($i=1;$i<=5;$i++){$h[$i]=fresh($i);echo "I";}echo "E";return 0;',
                 3, 0, b"C1D1D1IC2D2D2IC3D3D3IC4D4D4IC5D1D2D3D4D5D5IED1D2D3D4D5", b""),
            ]
            hash_literals = boxed_duplicates + [
                ('function mark(int $n):int {echo $n;return $n;}'
                 '$h=(mixed)[1=>mark(1),mark(-1)=>mark(2),3=>mark(3)];return 0;',
                 2, 1, b"1-1", b"packed_integer_key_limit\n"),
                ('struct Part {public int $n=1;}class Box {public Part $p;}function change(Box $b):Part {$b->p->n=9;return $b->p;}'
                 '$b=new Box();$h hash<Part,int>=[1=>$b->p,2=>change($b)];echo $h[1]->n,$h[2]->n,$b->p->n;return 0;',
                 2, 0, b"199", b""),
                ('function key():string {echo "K";return "A\\0B";}function v(int $n):int {echo $n;return $n;}'
                 '$h hash<int,string>=[key()=>v(1),key()=>v(2),"last"=>v(3)];return 0;',
                 3, 1, b"K1K23", b"duplicate_initializer_key\n"),
                (part_factory + 'function k():int {return 1;}'
                 '$h hash<Part,int>=[k()=>fresh(1),k()=>fresh(2),3=>fresh(3)];return 0;',
                 4, 1, b"C1C2C3D1D3D2D1", b"duplicate_initializer_key\n"),
                (part_factory + '$h hash<Part,int>=[1=>fresh(1),2=>fresh(2)];echo "E";return 0;',
                 3, 0, b"C1C2D2D1ED1D2", b""),
                (part_factory + 'function fail():Part {echo "X";throw new Exception("bad");}'
                 'try{$h hash<Part,int>=[1=>fresh(1),2=>fail()];}catch(Exception $e){echo "F";}return 0;',
                 4, 0, b"C1XD1F", b""),
            ]
            branch_vectors = [
                ('struct Part {public int $n;public function __destruct(){echo "D",$this->n;}}'
                 'function fresh(int $n):Part {$p Part;$p->n=$n;return $p;}'
                 '$h hash<Part,int>=[];$h[1]=fresh(2);echo "I";$h[1]=fresh(3);echo "R";return 0;',
                 3, 0, b"D2D2ID3D3RD3", b""),
                ('function choose(bool $own,hash<int,string> &$h):hash<int,string>{'
                 'if($own){$local hash<int,string>=["k"=>4];return $local;}return $h;}'
                 '$h hash<int,string>=["k"=>8];$out=choose(false,$h);$out["k"]=9;'
                 'echo $h["k"],$out["k"];$out=choose(true,$h);echo $out["k"];return 0;',
                 2, 0, b"894", b""),
                ('struct Part {public int $n=2;public function __destruct(){echo "D",$this->n;}}'
                 'function make():hash<Part,string> {$p Part;$h hash<Part,string>=[];$h["a"]=$p;echo "W";return $h;}'
                 '$out=make();echo "E";return 0;', 3, 0, b"D2D2WD2ED2", b""),
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 'function fresh(int $n):Part {$p Part;$p->n=$n;return $p;}'
                 'function fail():Part {throw new Exception("bad");}'
                 'try{$v vector<Part>=[fresh(1),fail()];echo "bad";}catch(Exception $e){echo "F";}return 0;',
                 4, 0, b"D1D1F", b""),
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 'function fresh(int $n):Part {$p Part;$p->n=$n;return $p;}'
                 '$v vector<Part>=[fresh(1),fresh(2)];echo "E";return 0;', 3, 0, b"D1D2ED2D1", b""),
                ('struct Part {public int $n=0;public function __destruct(){echo "D",$this->n;}}'
                 'function fresh(int $n):Part {$p Part;$p->n=$n;return $p;}'
                 '$v vector<Part>=[];$v[]=fresh(4);echo "E";return 0;', 3, 0, b"D4ED4", b""),
                ('function guarded(vector<int> &$input):vector<int>{try{return $input;}finally{'
                 '$input[0]=6;$input->reserve(12);echo "F";}}'
                 '$v vector<int>=[8];$v->reserve(9);$r=guarded($v);'
                 'echo $r->capacity(),$r[0],$v->capacity(),$v[0];return 0;', 2, 0, b"F18126", b""),
                ('function choose(bool $own,vector<int> &$input):vector<int> {'
                 'if($own){$local vector<int>=[2];$local->reserve(9);return $local;}return $input;}'
                 '$v vector<int>=[7];$v->reserve(11);$a=choose(true,$v);$b=choose(false,$v);'
                 '$b[0]=6;echo $a->capacity(),$b->capacity(),$v->capacity(),$v[0],$b[0];return 0;',
                 2, 0, b"911176", b""),
                ('function relay(vector<int> &$input):vector<int>{$alias =& $input;return $alias;}'
                 '$v vector<int>=[8];$v->reserve(13);$r=relay($v);$r[0]=9;'
                 'echo $r->capacity(),$v->capacity(),$v[0],$r[0];return 0;', 2, 0, b"11389", b""),
            ]
            removal_cases = [
                ('class Item {public int $n;public function __destruct(){echo "D",$this->n;}}'
                 'function item(int $n):Item {$x=new Item();$x->n=$n;return $x;}'
                 '{$h hash<Item,string>=[];$h["a"]=item(1);$h["b"]=item(2);$h["a"]=item(3);'
                 '$copy=$h;$h->clear();echo "C";$copy["c"]=item(4);}echo "E";return 0;',
                 3, 0, b"D1CD3D2D4E", b""),
                ('class Item {public int $n;public function __destruct(){echo "D",$this->n;}}'
                 'function item(int $n):Item {$x=new Item();$x->n=$n;return $x;}'
                 '$h hash<Item,int>=[];$h[10]=item(1);$h[20]=item(2);$h[30]=item(3);'
                 '$h->remove(20);$h[40]=item(4);echo "C";$h->clear();echo "E";return 0;',
                 3, 0, b"D2CD1D3D4E", b""),
                ('struct S {public int $n=7;}$s S;$v vector<S>=[$s];$i vector<int>=[2];'
                 'echo $v->capacity(),$i->capacity();$v=[$s,$s,$s];$i=[3,4];'
                 'echo $v->capacity(),$i->capacity();return 0;', 1, 0, b"4142", b""),
                ('struct S {public int $n=7;}function make():vector<S> {$s S;$v vector<S>=[$s];$v->reserve(9);return $v;}'
                 'function numbers():vector<int> {$v vector<int>=[2];$v->reserve(8);return $v;}'
                 '$v=make();$n=numbers();echo $v->capacity(),$n->capacity();'
                 '$c=$v;echo $c->capacity();$c->reserve(22);$c=$v;echo $c->capacity(),$v->capacity();'
                 '$c=make();$n=numbers();echo $c->capacity(),$n->capacity();return 0;',
                 3, 0, b"9811998", b""),
                ('struct S {public int $n=1;}class C {public int $n=1;}'
                 '$a S;$b S;$b->n=2;$c S;$c->n=3;$v vector<S>=[$a,$b,$c];'
                 'echo $v->remove(1)?"Y":"?",count($v),$v[1]->n;'
                 'echo $v->remove(-1) || $v->remove(2)?"?":"M";'
                 '$one=new C();$two=new C();$w vector<C>=[$one,$two];$obs=weak($one);'
                 '$w->remove(0);$two->n=7;echo $w[0]->n,lock($obs)?"L":"?";return 0;',
                 1, 0, b"Y23M7L", b""),
                ('class Item {public int $n=7;public function __destruct(){echo "D";}}'
                 'function put(hash<Item,string> &$h):weak<Item> {$n=new Item();$h["run"]=$n;return weak($n);}'
                 '$h hash<Item,string>=[];$w=put($h);$h->clear();echo lock($w)?"?":"E",count($h);'
                 '$h["new"]=new Item();echo $h["new"]->n;'
                 '$f hash<function<int(int)>,string>=["run"=>fn($x)=>$x+1];$saved=$f;$f->clear();'
                 'echo count($f),$saved["run"](4);return 0;', 3, 0, b"DE0705D", b""),
            ]
            callable_slots = [
                ('function key():string {echo "K";return "run";}'
                 'function change(vector<hash<function<int(int)>,string>> &$rows):string {'
                 'clean($rows);echo "C";return "run";}'
                 '$t hash<function<int(int)>,string>=["run"=>fn($x)=>$x+5];'
                 '$rows vector<hash<function<int(int)>,string>>=[$t];'
                 '$empty function<int(int)>; $v vector<function<int(int)>>=[$empty];'
                 '$matrix vector<vector<function<int(int)>>> = [$v];'
                 'echo isset($rows[3][key()])?"?":"M",isset($rows[0][key()])?"Y":"?",'
                 'isset($matrix[0][0])?"?":"E",$rows[0]["run"](2);'
                 'echo isset($rows[0][change($rows)])?"Y":"?",count($rows);return 0;', 3, 0, b"MKYE7CY0", b""),
                ('class Holder {public hash<function<int(int)>,string> $ops;'
                 'public function __destruct(){echo "D";}}'
                 'function replace_holder(Holder &$h):string {$h=new Holder();echo "K";return "run";}'
                 'function replace_table(hash<function<int(int)>,string> &$h):string {'
                 '$h=["run"=>fn($x)=>$x+8];echo "T";return "run";}'
                 '$h=new Holder();$h->ops["run"]=fn($x)=>$x+3;'
                 '$ok=isset($h->ops[replace_holder($h)]);echo $ok?"Y":"?";'
                 '$tab hash<function<int(int)>,string>=[];'
                 'echo isset($tab[replace_table($tab)])?"Y":"?";echo $tab["run"](1);return 0;',
                 4, 0, b"KDYTY9D", b""),
            ]
            cases = {"mutate-paths": mutate_paths, "write-paths": write_paths, "conditional-paths": conditional_paths, "data-defaults": data_defaults, "constructed-inputs": constructed_inputs, "nested-teardown": nested_teardown, "callback-overflow": callback_overflow, "shared-scalar-hashes": scalar_hashes, "unsigned-hashes": unsigned_hashes, "field-collections": field_collections, "callable-results": callable_results, "collection-arguments": collection_arguments, "integer-callbacks": integer_callbacks, "nested-capacity": nested_capacity, "callable-capacity": callable_capacity, "hash-reserve": hash_reserve, "hash-literals": hash_literals, "branch-vectors": branch_vectors, "removal": removal_cases, "capacity": capacity_cases, "callable-slots": callable_slots, "views": view_cases, "control": control_cases, "operations": operation_cases, "enum": enum_cases}[group]
            for program, bodies, status, output, error in cases:
                main.write_text(program)
                server.stdin.write("build\n")
                server.stdin.flush()
                report = json.loads(server.stdout.readline())
                assert report == {"prepared": bodies, "reused": 0, "emitted": 1}, report
                for unit in (ir, cpp):
                    binary = work / unit.suffix[1:]
                    subprocess.run([clang, "-std=c++23", "-stdlib=libc++", "-I", compiler.parent / "runtime/generated/public",
                                    unit, archive, "-o", binary], check=True)
                    run = subprocess.run([binary], capture_output=True, timeout=5)
                    assert (run.returncode, run.stdout, run.stderr) == (status, output, error), (unit, run)
        finally:
            server.stdin.close()

    if group != 'control':
        sys.exit(0)

    # Python's else suite runs on condition exhaustion, and a break skips it.
    python = project / "main.py"
    python.write_text("v: int = 0\nwhile True:\n    break\nelse:\n    v = 7\nwhile False:\n    v = 8\nelse:\n    v = v + 3\nh: hash<int,int> = {4: 90, 6: 70}\nfor key in h:\n    v = v + key\nreturn v\n")
    for backend, output in (("llvm", ir), ("cpp", cpp)):
        subprocess.run([php, compiler / "main.php", backend, "py", python, facts, output], check=True, stdout=subprocess.DEVNULL)
        binary = work / backend
        subprocess.run([clang, "-std=c++23", "-stdlib=libc++", "-I", compiler.parent / "runtime/generated/public",
                        output, archive, "-o", binary], check=True)
        run = subprocess.run([binary], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (13, b"", b""), run
