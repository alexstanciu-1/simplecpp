"""Private acquisition, independent owner copies and projected result publication."""
from generic_checks import bodies
from managed_checks import LONG, FAILURE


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


def map_factories(case, verify_ir, inject, work):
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
    ir=bodies(work,'map_factory_forward',8)
    assert 'load i64, ptr %dresult' in ir and 'ptr %hashword' in ir
    case('map_factory_temp',make+'''
        function project<T>(T $x):T{$h=make<T>($x);return $h[1];}
        $v vector<string> = ["abcdefghijklmnopqrstuvwxyz"];
        $w=project<vector<string>>($v);$v[0]="changed";echo $w[0];
    ''',out=LONG)
    bodies(work,'map_factory_temp',11)
    case('map_factory_reorder','''
        function entry<V,K>(V $v,K $k):hash<V,K> where K:HashKey {
            $m hash<V,K>;$m[$k]=$v;return $m;
        }
        function flip<K,V>(K $k,V $v):hash<V,K> where K:HashKey {
            return entry<V,K>($v,$k);
        }
        $a=flip<string,int>("k",7);$b=flip<int,string>(3,"ok");echo $a["k"],$b[3];
    ''',out='7ok')
    bodies(work,'map_factory_reorder',8)
    case('map_factory_rollback',make+'''
        $v hash<string,int> = [2=>"old"];
        try{$v=make<string>("abcdefghijklmnopqrstuvwxyz");}finally{echo $v[1]??$v[2];}
    ''',out=LONG)
    for n in (1,2):
        verify_ir('map_factory_rollback',1,'old',FAILURE,lambda ir:inject(ir,n))
