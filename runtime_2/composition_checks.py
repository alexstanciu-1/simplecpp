"""Private acquisition, independent owner copies and projected result publication."""
import re
from generic_checks import bodies, hash_bodies
from managed_checks import LONG, FAILURE


def range_admission(case, build):
    nested = '''
        struct Field {public string $text;}
        struct Row {public Field $field;}
        $row Row;
        $row->field->text = "abcdefghijklmnopqrstuvwxyz";
    '''
    vector = '$values vector<?Row> = [null, $row]; $value = $values[1];'
    table = '$values hash<?Row,string> = ["missing" => null, "valid" => $row]; $value = $values["valid"];'
    for name, collection in (('vector', vector), ('hash', table)):
        case('nested_managed_nullable_' + name, nested + collection
             + 'if ($value !== null) echo $value->field->text;', out=LONG)

    case('nested_authored_nullable_inline_buffer', r'''
        struct Child {
            public int $id;
            public string $text;
            public function __destruct(){echo "D",$this->id,"|";}
        }
        struct Row {public Child $left; public Child $right;}
        $first Row;
        $first->left->id = 1;
        $first->left->text = "first long left heap\0backed text";
        $first->right->id = 2;
        $first->right->text = "first long right heap\0backed text";
        $next Row;
        $next->left->id = 3;
        $next->left->text = "second long left heap\0backed text";
        $next->right->id = 4;
        $next->right->text = "second long right heap\0backed text";
        struct Holder {public ?Row $value;}
        $holder Holder;
        $holder->value = $first;
        $buffer buffer<?Row,3>;
        $none ?Row = null;
        $buffer->construct_next($none);
        $buffer->construct_next($holder->value);
        $buffer->grow_to(6);
        $buffer->erase(0);
        $read ?Row = $buffer->read_initialized(0);
        echo layout_sizeof(Holder),":",layout_alignof(Holder),":",$read->right->id,":",$read->left->text,"|";
        $holder->value = null;
        echo "holder|";
        $buffer->clear();
        echo "buffer|";
    ''', out='D2|D1|88:8:2:first long left heap\0backed text|D2|D1|holder|D2|D1|buffer|D2|D1|D4|D3|D2|D1|')
    build('''
        struct Field {public string $text; public function __construct() {} public function __destruct() {}}
        struct Row {public Field $field;}
        $value ?Row = null;
    ''', reject='Nullable record requires inert backing and active cleanup: Row')

    case('nested_managed_without_guarded_range', nested + '''
        $rows vector<Row> = [$row];
        $value ?Row = $rows[0];
        if ($value !== null) echo $value->field->text;
    ''', out=LONG)
    immediate = 'struct Row {public string $text;} $row Row; $row->text = "abcdefghijklmnopqrstuvwxyz";'
    for name, collection in (('vector', vector), ('hash', table)):
        case('immediate_nullable_' + name, immediate + collection + 'if ($value !== null) echo $value->text;', out=LONG)

    variant = '''
        enum Packet {case Text(string); case Empty;}
        $item = Packet::Text("abcdefghijklmnopqrstuvwxyz");
    '''
    case('single_text_case_range', variant + '''
        $values buffer<Packet,2>;
        $values->construct_next($item);
        $values->construct_next(Packet::Empty);
        $values->erase(1);
        echo match ($values->read_initialized(0)) {Packet::Text($text) => $text, Packet::Empty => ""};
    ''', out=LONG)
    case('three_text_case_range', '''
        enum Packet {case Left(string); case Empty; case Middle(string); case Right(string);}
        function label(Packet $item):string {
            return match ($item) {
                Packet::Left($text) => "L:" . $text, Packet::Empty => "",
                Packet::Middle($text) => "M:" . $text, Packet::Right($text) => "R:" . $text,
            };
        }
        $values buffer<Packet,2>;
        $values->construct_next(Packet::Middle("abcdefghijklmnopqrstuvwxyz"));
        $values->construct_next(Packet::Right("right"));
        echo label($values->read_initialized(1)), "|";
        $values->replace_initialized(1, Packet::Left("left"));
        echo label($values->read_initialized(0)), "|", label($values->read_initialized(1));
    ''', out='R:right|M:' + LONG + '|L:left')
    case('managed_enum_value_copy', variant + '''
        $copy = $item;
        $item = Packet::Empty;
        echo match ($copy) {Packet::Text($text) => $text, Packet::Empty => ""};
    ''', out=LONG)
    case('scalar_enum_range', '''
        enum Packet {case Number(int); case Empty;}
        $values buffer<Packet,2>;
        $values->construct_next(Packet::Number(7));
        echo match ($values->read_initialized(0)) {Packet::Number($number) => $number, Packet::Empty => 0};
    ''', out='7')


def projections(case, verify_ir, inject, work):
    case('nested_words','''
        function re<T>(T $a,T $b):T{$c T=$a;$c=$b;return $c;}
        $x buffer<int>;$y buffer<int>;$y->grow_to(1);$y->construct_next(9);
        $z=re<buffer<int>>($x,$y);$y->clear();echo $z->read_initialized(0);
    ''',out='9')
    bodies(work,'nested_words',1)
    case('nested_byte_read','''
        struct B{public buffer<buffer<byte>> $items;}
        $b B;$x buffer<byte>;$x->grow_to(1);$x->construct_next((byte)9);
        $b->items->grow_to(1);$b->items->construct_next($x);$x->clear();
        $z=$b->items->read_initialized(0);$b->items->clear();echo (int)$z->read_initialized(0);
    ''',out='9')
    case('nested_text','''
        function ident<T>(T $x):T{return $x;}
        $x buffer<string>;$x->grow_to(1);$x->construct_next("abcdefghijklmnopqrstuvwxyz");
        $y buffer<buffer<string>>;$y->grow_to(1);$y->construct_next($x);
        $r=ident<buffer<buffer<string>>>($y);$x->clear();$y->clear();
        $z=$r->read_initialized(0);$r->clear();echo $z->read_initialized(0);
    ''',out=LONG)
    ir = bodies(work,'nested_text',1)
    assert '@physical.compact_compact_string' in ir and '@physical.compact_string' in ir
    case('nested_alias','''
        $x buffer<string>;$x->grow_to(1);$x->construct_next("abcdefghijklmnopqrstuvwxyz");
        $y buffer<buffer<string>>;$y->grow_to(1);$y->construct_next($x);
        $x->replace_initialized(0,"new");$y->replace_initialized(0,$y->read_initialized(0));
        $x->clear();$z=$y->read_initialized(0);$y->clear();
        echo $z->initialized_count(),$z->read_initialized(0);
    ''',out='1'+LONG)
    case('nested_rollback','''
        $x buffer<string>;$x->grow_to(2);
        $x->construct_next("abcdefghijklmnopqrstuvwxyz");
        $x->construct_next("ABCDEFGHIJKLMNOPQRSTUVWXYZ");
        $y buffer<buffer<string>>;$y->grow_to(1);
        try{$y->construct_next($x);}finally{echo $y->initialized_count(),$x->initialized_count();}
    ''',out='12')
    for n in (5,6,7):
        verify_ir('nested_rollback',1,'02',FAILURE,lambda ir:inject(ir,n))
    case('projected_fields','''
        data struct Triple<A,B,C>{public A $first;public B $second;public C $third;}
        function roll<A,B,C>(A $a,B $b,C $c):Triple<C,A,B>{
            $out Triple<C,A,B> = {third:$b,first:$c,second:$a};return $out;
        }
        $x=roll<int,string,bool>(1,"last",false);
        echo $x->first,$x->second,$x->third;
        $y=roll<string,int,byte>("abcdefghijklmnopqrstuvwxyz",7,(byte)255);
        echo (int)$y->first,$y->second,$y->third;
    ''',out='false1last255'+LONG+'7')
    bodies(work,'projected_fields',1)


def map_factories(case, verify_rollback, work):
    # The returned owner spans four compact buffers. Each frame owns its snapshots.
    make = '''
        function make<T>(T $x):hash<T,int>{
            $h hash<T,int>;$h[1]=$x;return $h;
        }
    '''
    case('map_factory_forward',make+'''
        function relay<T>(T $x):hash<T,int>{return make<T>($x);}
        $v=relay<string>("abcdefghijklmnopqrstuvwxyz");
        $w=relay<int>(7);echo $v[1],$w[1];
    ''',out=LONG+'7')
    ir=hash_bodies(work, 'map_factory_forward', (), helpers=('make', 'relay'))
    assert 'load i64, ptr %dresult' in ir and 'ptr %hashword' in ir
    case('map_factory_temp',make+'''
        function project<T>(T $x):T{$h=make<T>($x);return $h[1];}
        $v vector<string> = ["abcdefghijklmnopqrstuvwxyz"];
        $w=project<vector<string>>($v);$v[0]="changed";echo $w[0];
    ''',out=LONG)
    hash_bodies(work, 'map_factory_temp', (), vector=('at', 'append', 'replace'), helpers=('make', 'project'))
    case('map_factory_reorder','''
        function entry<V,K>(V $v,K $k):hash<V,K> where K:HashKey {
            $m hash<V,K>;$m[$k]=$v;return $m;
        }
        function flip<K,V>(K $k,V $v):hash<V,K> where K:HashKey {
            return entry<V,K>($v,$k);
        }
        $a=flip<string,int>("k",7);$b=flip<int,string>(3,"ok");echo $a["k"],$b[3];
    ''',out='7ok')
    hash_bodies(work, 'map_factory_reorder', (), helpers=('entry', 'flip'))
    case('map_factory_rollback',make+'''
        $v hash<string,int> = [2=>"old"];
        try{$v=make<string>("abcdefghijklmnopqrstuvwxyz");}finally{echo $v[1]??$v[2];}
    ''',out=LONG)
    verify_rollback('map_factory_rollback', range(5, 13), 'old', LONG)


def selected_destinations(case):
    """Pin selected object receivers. Re-select interior collection paths at write-back."""
    keys = '''
        function outer_index():int{echo 1;return 0;}
        function inner_index():int{echo 2;return 0;}
    '''
    case('selected_vector_owner',keys+'''
        class Node{
            public vector<int> $v;
            public function __destruct(){if(count($this->v)){echo $this->v[0];}else{echo 0;}}
        }
        function change(vector<Node> &$v):int{echo 3;$v[0]=new Node();return 7;}
        $v vector<Node>=[new Node()];$v[0]->v[]=5;
        $v[outer_index()]->v[inner_index()]+=change($v);
    ''',out='123120')
    case('selected_map_owner',keys+'''
        class Node{
            public hash<int,int> $v;
            public function __destruct(){echo $this->v[0]??0;}
        }
        function change(hash<Node,int> &$v):int{echo 3;$v->remove(0);$v[0]=new Node();return 7;}
        $v hash<Node,int>=[0=>new Node()];$v[0]->v[0]=5;
        $v[outer_index()]->v[inner_index()]+=change($v);
    ''',out='123120')
    case('missing_map_owner',keys+'''
        class Node{public vector<int> $v;}
        function change():int{echo 3;return 7;}
        $v hash<Node,int>;$v[outer_index()]->v[inner_index()]=change();
    ''',1,'1','hash_missing_key\n')
    case('recursive_children','''
        class Node{
            public int $id;public vector<Node> $children;
            public function __destruct(){echo $this->id;}
        }
        function child(int $i):Node{$c=new Node();$c->id=$i;return $c;}
        $n=child(1);$n->children[]=child(2);$n->children[0]=child(3);$n->children[]=child(4);
    ''',out='2143')
    text = keys+'''
        function change(hash<vector<string>,int> &$v):string{
            echo 3;$v->remove(0);$n vector<string>=["hello"];$v[0]=$n;return "Z";
        }
        $n vector<string>=["abcdefghijklmnopqrstuvwxyz"];$v hash<vector<string>,int>=[0=>$n];
        $v[outer_index()][inner_index()].=change($v);echo $v[0][0];
    '''
    case('selected_inner_text',text,out='123'+LONG+'Z')
    case('missing_inner_text',text.replace('$v[0]=$n;return', 'return'),1,'123','hash_missing_key\n')
    case('nested_append_current',keys+'''
        function change(hash<hash<int,int>,int> &$v):int{
            echo 3;$v->remove(0);$n hash<int,int>=[20=>21];$v[0]=$n;return 7;
        }
        $n hash<int,int>=[0=>5];$v hash<hash<int,int>,int>=[0=>$n];
        $v[outer_index()][]=change($v);echo $v[0][20],$v[0][21];
    ''',out='13217')


def enum_storage(case,work):
    # Inert alternatives have fully initialized scalar lanes, even when the tag changes.
    case('enum_storage','''
        enum Data{case Pair(int,byte);case Other(bool);case Empty;}
        function pass_value<T>(T $x):T{return $x;}
        $p=Data::Pair(7,(byte)255);
        $q=Data::Other(true);
        $b buffer<Data>;
        $b->grow_to(1);
        $b->construct_next(pass_value<Data>($p));
        $v vector<Data>=[$b->read_initialized(0),$q,Data::Empty];
        $m hash<Data,int>=[1=>$v[0],2=>$v[1],3=>$v[2]];
        $v[0]=Data::Empty;
        $m[1]=pass_value<Data>($m[1]);$v[1]=$p;
        foreach($m as $k=>$x){echo $k,match($x){Data::Pair($a,$c)=>$a+(int)$c,Data::Other($b0)=>$b0?8:9,Data::Empty=>0,};}
    ''',out='12622830')
    hash_bodies(work, 'enum_storage', ('has', 'insert_initial', 'size', 'key_at', 'value_at'),
                vector=('at', 'append', 'replace'), helpers=('pass_value',))
    case('backed_enum_hash_values', '''
        enum Signed:int {case Negative=-7; case Positive=12;}
        enum Unsigned:int {case Zero=0; case High=255;}
        function signed_value():Signed {return Signed::Negative;}
        function unsigned_value():Unsigned {return Unsigned::High;}
        $signed hash<Signed,string> = ["first"=>signed_value()];
        $unsigned hash<Unsigned,string> = ["first"=>unsigned_value()];
        $signed["next"] = Signed::Positive;
        $unsigned["next"] = Unsigned::Zero;
        echo enum_value($signed["first"]), ":", enum_value($signed["next"]), "|",
            enum_value($unsigned["first"]), ":", enum_value($unsigned["next"]);
    ''',out='-7:12|255:0')
    case('enum_owned_payload','''
        enum Data{case Pair(string);case Empty;}
        $v vector<Data>=[Data::Pair("owned")];
        $copy=$v[0];$v[0]=Data::Empty;
        echo match($copy){Data::Pair($s)=>$s,Data::Empty=>"empty",};
    ''',out='owned')


def owner_policies(case, verify_ir, inject, work):
    case('owner_policies','''
        function echo_owner<T>(T $x):T{return $x;}
        $a buffer<byte,4>;$a->construct_next((byte)255);
        $b buffer<int,4>;$b->construct_next(-7);
        $c buffer<string,2,64>;$c->construct_next("abcdefghijklmnopqrstuvwxyz");
        $aa=echo_owner<buffer<byte,4>>($a);
        $bb=echo_owner<buffer<int,4>>($b);
        $cc=echo_owner<buffer<string,2,64>>($c);
        $a->clear();$b->clear();$c->clear();
        echo (int)$aa->read_initialized(0),$bb->read_initialized(0),$cc->read_initialized(0);
    ''',out='255-7'+LONG)
    bodies(work,'owner_policies',1)
    case('owner_field','''
        struct Entry{public byte $flag;public buffer<int,4> $keys;public buffer<string,1,64> $live;public int $id;}
        $e Entry;$e->flag=(byte)255;$e->keys->construct_next(42);$e->id=71;
        $e->live->construct_next("abcdefghijklmnopqrstuvwxyz");
        $e->live->grow_to(3);$e->live->construct_next("published");
        $v vector<Entry>;$v[]=$e;$e->live->clear();$e->keys->clear();
        $row=$v[0];$v->clear();
        echo (int)$row->flag,$row->keys->read_initialized(0),$row->live->read_initialized(0),
            $row->live->read_initialized(1),$row->id;
    ''',out='25542'+LONG+'published71')
    bodies(work,'owner_field',3)
    case('owner_wide','''
        struct B {public buffer<buffer<byte,0,64>> $items;} $v B;
        $v->items->grow_to(1);$b buffer<byte,0,64>;$b->grow_to(1);$b->construct_next((byte)42);
        $v->items->construct_next($b);$b->clear();$temp=$v->items->read_initialized(0);$v->items->clear();
        echo (int)$temp->read_initialized(0);
    ''',out='42')
    case('owner_policy_failure','''
        $x buffer<string,1,64>;$x->grow_to(2);
        $x->construct_next("abcdefghijklmnopqrstuvwxyz");
        $x->construct_next("ABCDEFGHIJKLMNOPQRSTUVWXYZ");
        $y buffer<buffer<string,1,64>>;$y->grow_to(1);
        try{$y->construct_next($x);}finally{echo $y->initialized_count(),$x->initialized_count();}
    ''',out='12')
    for n in (5,6,7):
        verify_ir('owner_policy_failure',1,'02',FAILURE,lambda ir:inject(ir,n))


def mutation_trace(case, work):
    """Compare every mutation and periodic ordered snapshots with independent containers."""
    rows = {}
    trace = []
    state = 17
    for i in range(384):
        state = (state*48271) % 2147483647
        key = 'key-' + str(state%83) + '-'*24
        val = 'x'*(i%47)+str(i)
        op = state%11
        if op == 0:
            trace.append('true' if key in rows else 'false')
            rows.pop(key,None)
        elif op == 1 and key in rows:
            rows[key] = [val]*(i%4)
        elif op == 2 and rows:
            rows[key] = list(next(iter(rows.values())))
        elif op == 3:
            rows.pop(key,None)
            rows[key] = [val]
        else:
            old = rows.get(key,[])
            rows[key] = old+[val]
        trace.append(f'{len(rows)}/{len(rows.get(key,[]))};')
        if i%31 == 0 or i == 383:
            for k, entries in rows.items():
                trace.append(k+':'+','.join(entries)+'.')
    case('nested_mutations',r'''
        $rows hash<vector<string>,string>;
        $state=17;
        for($i=0;$i<384;++$i) {
            $state=($state*48271)%2147483647;
            $key="key-".(string)($state%83).str_repeat("-",24);
            $val=str_repeat("x",$i%47).(string)$i;
            $op=$state%11;
            $empty vector<string>;
            if($op===0){echo $rows->remove($key);}
            else if($op===1 && $rows->has($key)){
                $empty->resize($i%4,$val);$rows[$key]=$empty;
            }else if($op===2 && count($rows)>0){
                $rows[$key]=$rows->value_at(0);
            }else if($op===3){
                $rows->remove($key);$rows[$key]=[$val];
            }else{
                $old=$rows[$key]??$empty;
                $old[]=$val;$rows[$key]=$old;
            }
            $entries=$rows[$key]??$empty;
            echo count($rows),"/",count($entries),";";
            if($i%31===0 || $i===383){
                foreach($rows as $k=>$values){
                    echo $k,":";
                    foreach($values as $index=>$text){if($index!==0){echo ",";}echo $text;}
                    echo ".";
                }
            }
        }
    ''',out=''.join(trace))
    # Eleven hash methods and four vector methods share these three generic key helpers.
    helpers = {'runtime_hash_position', 'runtime_hash_rebuild', 'runtime_hash_vacancy'}
    ir = bodies(work, 'nested_mutations', 11 + 4 + len(helpers))
    actual = set(re.findall(r'^define i64 @fn_g\.(runtime_hash_[^ (]+)', ir, re.M))
    assert actual == helpers, actual


def optional_storage(case,work,build):
    row = 'struct Row{public int $v=7;} $x Row;$p ?Row=$x;$e ?Row=null;'
    case('split_buffer','''
        function pass_value<T>(T $x):T{return $x;}
        $v buffer<?int>;$v->grow_to(2);$x ?int=7;
        $v->construct_next(pass_value<?int>($x));$x=null;$v->construct_next($x);
        $a=$v->read_initialized(0);$b=$v->read_initialized(1);echo $a,isset($b);
        $other buffer<?byte>;$other->grow_to(1);$n ?byte=(byte)255;
        $other->construct_next(pass_value<?byte>($n));echo $other->read_initialized(0);
    ''',out='7false255')
    bodies(work,'split_buffer',1)
    case('optional_buffer',row+'''
        $v buffer<?Row>;$v->grow_to(2);$v->construct_next($e);$v->construct_next($p);
        $a=$v->read_initialized(0);$b=$v->read_initialized(1);echo isset($a),$b->v;
        $x->v=9;$p=$x;$v->replace_initialized(0,$p);$c=$v->read_initialized(0);echo isset($c),$c->v;
    ''',out='false7true9')
    case('optional_in_slot','''
        struct Row{public int $v=6;}struct Outer {public ?Row $r;}
        $q Outer;$v vector<Outer>;$v[]=$q;$x Row;$q->r=$x;$v[]=$q;
        echo $v[0]->r===null,$v[1]->r===null,$v[1]->r->v;
    ''',out='truefalse6')
    case('optional_in_map',row+'''
        $v hash<?Row,string>;$v["x"]=$p;$v["y"]=$e;
        echo $v["x"]->v;try{echo $v["y"]->v;}finally{echo "F";}
    ''',1,'7F','carrier_no_value\n')
    case('optional_managed_vector','''
        struct Row {public string $v;}
        $x Row;
        $x->v="a managed member longer than inline text";
        $z ?Row=$x;
        $e ?Row=null;
        $v vector<?Row>;
        $v[]=$e;$v[]=$z;
        $x->v="replaced";$z=$x;
        $other=$v;
        $v[1]=$e;
        echo isset($other[0]),"|",isset($v[1]),"|",$other[1]->v;
    ''',out='false|false|a managed member longer than inline text')
    case('optional_record_destructor_vector','''
        struct Row {public int $v;public function __destruct(){echo "D";}}
        $x Row;$z ?Row=$x;$v vector<?Row>;$v[]=$z;
    ''',out='DDD')



def acquired_owners(case):
    """The qualification runner also fails each acquisition across unit boundaries."""
    case('keyed_release','''
        class Watch {public int $x;public function __destruct(){echo $this->x;}}
        function make(int $x):Watch{$w=new Watch();$w->x=$x; echo "N";return $w;}
        $m hash<Watch,string>=[];
        $m["abcdefghijklmnopqrstuvwxyz"]=make(1);
        $m["abcdefghijklmnopqrstuvwxyz"]=make(2);
        echo "A";$m->clear();echo "B";
    ''',out='NN1A2B')
    case('filled_release','''
        class Watch {public int $x=1;public function __destruct(){echo $this->x;}}
        struct Row{public string $title;public Watch $w;}
        function make():Row{$r Row;$r->w=new Watch();$r->title="abcdefghijklmnopqrstuvwxyz";return $r;}
        $v=vector_filled(3,make());$copy=$v;$v->clear();$copy->clear();echo "END";
    ''',out='1END')
    case('filled_map_delivery','''
        function run():void {
            $v vector<string>=["abcdefghijklmnopqrstuvwxyz"];
            $m hash<vector<string>,string> = ["abcdefghijklmnopqrstuvwxyz"=>$v];
            $w=vector_filled(2,$m);$v->clear();$m->clear();
            $w[1]["abcdefghijklmnopqrstuvwxyz"][]=$w[0]["abcdefghijklmnopqrstuvwxyz"][0];
            echo $w[1]["abcdefghijklmnopqrstuvwxyz"][1];
        }
        echo "BEGIN";run();echo "END";
    ''',out='BEGIN'+LONG+'END')
    case('projected_discard','''
        data struct Pair<T,U> {
            public T $left; public U $right;
            public function reversed():Pair<U,T>{return pair_of<U,T>($this->right,$this->left);}
        }
        function pair_of<T,U>(T $a,U $b):Pair<T,U>{
            $row Pair<T,U> = {right:$b,left:$a}; $copy=$row;return $copy;
        }
        function identity<T>(T $x):T{return $x;}
        function through<T,U>(T $a,U $b):Pair<U,T>{
            $row=pair_of<T,U>($a,$b);$keep=identity<T>($a);return $row->reversed();
        }
        function clone_map<V,K>(const hash<V,K> &$m):hash<V,K> where K:HashKey{return $m;}
        function table<V,K>(const hash<V,K> &$input):hash<V,K> where K:HashKey {
            $copy=clone_map<V,K>($input);return clone_map<V,K>($copy);
        }
        $m hash<string,string>=["abcdefghijklmnopqrstuvwxyz"=>"abc"];
        $p=through<hash<string,string>,string>($m,"longer than twenty two bytes");table<string,string>($m);$m->clear();
        through<string,hash<string,string>>($p->left,$p->right);
        echo $p->right["abcdefghijklmnopqrstuvwxyz"];
    ''',out='abc')
