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
