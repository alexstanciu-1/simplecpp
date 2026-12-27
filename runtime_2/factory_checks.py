"""Shared collection results, fresh delivery, fallback boundaries and caller invalidation."""
import re
from generic_checks import bodies
from managed_checks import LONG, FAILURE

WRAP = '''
    function wrap<T>(T $x):vector<T> {
        $v vector<T>; $v[]=$x; return $v;
    }
'''

def factories(case,verify_ir,inject,work,check):
    def shared(name,source,out):
        case(name,source,out=out)
        ir=''.join(p.read_text() for p in (work/name/'gen').glob('llvm-*.ll'))
        count=len(re.findall(r'^define i64 @fn_g\.',ir,re.M))
        assert count and '@g_init_' not in ir and '@scpp_record_move' not in ir
        return bodies(work,name,count)

    group=WRAP+'''
        struct Row {public string $s;}
        class Node {public int $n;public function __destruct(){echo $this->n;}}
        $a=wrap<int>(4);$b=wrap<string>("abcdefghijklmnopqrstuvwxyz");
        $v=wrap<vector<int>>($a);$a[0]=6;
        $r Row;$r->s="abc";$w=wrap<Row>($r);$q=$w[0];
        $n=new Node();$n->n=7;$z=wrap<Node>($n);$o=$z[0];$o->n=9;
        echo $v[0][0],$b[0],$q->s,$n->n;$z->clear();
    '''
    for name,init in [('factory_default',''),('factory_explicit',' = []')]:
        ir=shared(name,group.replace('$v vector<T>;', '$v vector<T>'+init+';'),'4'+LONG+'abc99')
        assert ir.count('define i64 @fn_g.wrap(')==1
        body=ir.split('define i64 @fn_g.wrap(',1)[1].split('\n}',1)[0]
        assert 'load i64, ptr %init' not in body
        assert body.count('call void @llvm.memset.')==1
        assert re.search(r'call void @llvm.memcpy.*ptr %out, ptr %\w+, i64 16,',body)
        assert 'call void %drop.' not in body.split('call void @llvm.memcpy',1)[1]
        assert re.search(r'call i64 @fn_g.wrap\(.*\) alwaysinline',ir)
        bodies(work,name,5)
    case('factory_callers',WRAP+'''
        function first(int $x):int {$a=wrap<int>($x);return $a[0];}
        function second(int $x):int {$b=wrap<int>($x);return $b[0]+1;}
        function text(string $s):string {$c=wrap<string>($s);return $c[0];}
        echo first(4),second(6),text("abcdefghijklmnopqrstuvwxyz");
    ''',out='47'+LONG)
    callers=''.join(p.read_text() for p in (work/'factory_callers/gen').glob('llvm-*.ll'))
    assert callers.count('define i64 @fn_g.wrap(')==1
    assert len(re.findall(r'call i64 @fn_g.wrap\(.*\) alwaysinline',callers))==3
    shared('factory_method','''
        data struct Factory<T> {
            public T $item;
            public function one():vector<T>{$a vector<T>;$a[]=$this->item;return $a;}
            public function none():vector<T>{$a vector<T>;return $a;}
        }
        $f Factory<int>;$f->item=8;$v=$f->one();echo $v[0],count($f->none());
    ''','80')
    shared('factory_permute','''
        function make<A,B>(A $a,B $b):vector<B>{$v vector<B>;$v[]=$b;return $v;}
        function relay<X,Y>(X $x,Y $y):vector<X>{return make<Y,X>($y,$x);}
        $v=relay<string,int>("abcdefghijklmnopqrstuvwxyz",4);echo $v[0];
        $w=relay<int,string>(8,"a");echo $w[0];
    ''',LONG+'8')
    shared('factory_chain',WRAP+'''
        function pass<T>(T $x):vector<T>{return wrap<T>($x);}
        function again<T>(T $x):vector<T>{return pass<T>($x);}
        $w vector<int> = [4];$a=again<vector<int>>($w);echo $a[0][0];
    ''','4')
    shared('factory_capacity','''
        function make<T>(T $x):vector<T>{$v vector<T>;$v->reserve(12);$v[]=$x;return $v;}
        $v=make<int>(3);echo $v->capacity(),$v[0];
    ''','123')
    shared('factory_choice','''
        function choose<T>(T $x,bool $ok):vector<T>{if($ok){return [$x];}return [];}
        $a=choose<string>("abcdefghijklmnopqrstuvwxyz",true);$b=choose<int>(3,false);
        echo $a[0],count($b);
    ''',LONG+'0')
    shared('factory_literals','''
        function make<T>(T $x):vector<T>{$v vector<T> = [$x,$x];return $v;}
        $v=make<byte>((byte)255);echo (int)$v[1];$b=make<bool>(true);echo $b[0];
        $c=make<float>(3.5);echo (int)$c[1];
    ''','255true3')
    shared('factory_alias',WRAP+'''
        $v vector<string> = ["abcdefghijklmnopqrstuvwxyz"];
        $v=wrap<string>($v[0]);echo $v[0];foreach(wrap<int>(8) as $x){echo $x;}
    ''',LONG+'8')
    clone='''
        function duplicate<T>(const vector<T> &$x):vector<T>{return $x;}
    '''
    shared('factory_borrow',clone+'''
        function relay<T>(const vector<T> &$v):vector<T>{return duplicate<T>($v);}
        $v vector<string> = ["abcdefghijklmnopqrstuvwxyz"];
        $a=relay<string>($v);$v->clear();echo $a[0];
    ''',LONG)
    shared('factory_copy_fail',clone+'''
        $a vector<string> = ["abcdefghijklmnopqrstuvwxyz","ABCDEFGHIJKLMNOPQRSTUVWXYZ"];
        $w vector<string> = ["old"];try{$w=duplicate<string>($a);}finally{echo $w[0];}
    ''',LONG)
    shared('factory_literal_fail','''
        function make<T>(T $x):vector<T>{return [$x,$x];}
        $v vector<string> = ["old"];
        try{$v=make<string>("abcdefghijklmnopqrstuvwxyz");}finally{echo $v[0];}
    ''',LONG)
    shared('factory_local_fail','''
        function make<T>(T $x):vector<T>{return [$x];}
        function relay<T>(T $x):vector<T>{$v=make<T>($x);$v[]=$x;return $v;}
        $a vector<string> = ["old"];
        try{$a=relay<string>("abcdefghijklmnopqrstuvwxyz");}finally{echo $a[0];}
    ''',LONG)
    # Application allocations during delivery only. The final observation can itself allocate.
    for name,first,last in [('factory_copy_fail',3,5),('factory_literal_fail',1,4),('factory_local_fail',1,5)]:
        for index in range(first,last+1):
            verify_ir(name,1,'old',FAILURE,lambda ir:inject(ir,index))

    consumers=WRAP+'''
        function first<T>(T $x):T{return wrap<T>($x)[0];}
        function relay<T>(T $x):T{return first<T>($x);}
        function method<T>(T $x):T{return wrap<T>($x)->at(0);}
        function literal<T>(T $x):T{$a vector<T> = [$x];return $a[0];}
        function choose<A,B>(A $x,B $y):B{$a=wrap<A>($x);$b=wrap<B>($y);return $b[0];}
        echo relay<int>(7),relay<string>("abcdefghijklmnopqrstuvwxyz");
        echo method<int>(8),method<string>("ok"),literal<int>(4),literal<string>("s");
        echo choose<int,string>(3,"yes"),choose<string,int>("hi",9);
    '''
    ir=shared('factory_consumers',consumers,'7'+LONG+'8ok4syes9')
    for symbol in ('first','relay','wrap','method','literal','choose'):
        assert ir.count('define i64 @fn_g.'+symbol+'(')==1
    case('factory_bounds',WRAP+'''
        function pick<T>(T $x):T{return wrap<T>($x)[3];}
        echo pick<string>("abcdefghijklmnopqrstuvwxyz");
    ''',1,'','sequence_index_out_of_range\n')
    bodies(work,'factory_bounds',4)
    shared('factory_nested_finally',WRAP+'''
        function saved<T>(T $x):vector<T>{
            $v vector<T> = [$x];
            try{try{return $v;}finally{$v->clear();}}finally{$v[]=$x;}
        }
        function direct<T>(T $x):vector<T>{try{return wrap<T>($x);}finally{}}
        function after<T>(T $x):vector<T>{$v vector<T> = [$x];try{$v[]=$x;}finally{}return $v;}
        $w=saved<string>("abcdefghijklmnopqrstuvwxyz");echo count($w),$w[0],direct<int>(7)[0],count(after<int>(5));
    ''','1'+LONG+'72')
    case('factory_release','''
        class Node {public int $n;public function __destruct(){echo $this->n;}}
        function saved<T>(T $x):vector<T>{$v vector<T> = [$x];try{return $v;}finally{echo 1/0;}}
        $n=new Node();$n->n=7;$v=saved<Node>($n);
    ''',1,'7','division_by_zero\n')
    bodies(work,'factory_release',2)
    shared('factory_protected_copy','''
        function saved<T>(T $x):vector<T>{
            $v vector<T> = [$x,$x];try{return $v;}finally{$v->clear();}
        }
        $a vector<string> = ["old"];
        try{$a=saved<string>("abcdefghijklmnopqrstuvwxyz");}finally{echo $a[0];}
    ''',LONG)
    for index in range(1,8):
        verify_ir('factory_protected_copy',1,'old',FAILURE,lambda ir:inject(ir,index))

    # Two simultaneous snapshots plus the owner's fixed 24-byte slot.
    for fields,expected in [(123,0),(124,1)]:
        name='factory_limit'+str(fields)
        source='struct Row {public string $s;'+''.join('public int $a'+str(i)+';' for i in range(fields))+'''}
            function twice<T>(T $x):vector<T>{return [$x,$x];}
            $r Row;$r->s="abc";$w=twice<Row>($r);$q=$w[1];echo $q->s;
        '''
        case(name,source,out='abc')
        ir=''.join(p.read_text() for p in (work/name/'gen').glob('llvm-*.ll'))
        assert len(re.findall(r'^define [^@\n]+@fn_(?!g\.)([^ (]+)',ir,re.M))==expected
    shared('factory_wider',WRAP+'''
        struct Row {public string $s;public int $a;public int $b;public int $c;}
        function pick<T>(T $x):T{return wrap<T>($x)[0];}
        function copy_local<T>(T $x):T{$a=wrap<T>($x);$y=$a[0];$y=$x;return $y;}
        $r Row;$r->s="abcdefghijklmnopqrstuvwxyz";$r->c=6;
        $r=pick<Row>($r);$r=copy_local<Row>($r);echo $r->s,$r->c;
    ''',LONG+'6')

    shared('factory_wide',WRAP+'''
        struct Row {public string $s;public int $n;}
        $r Row;$r->s="abc";$r->n=9;$w=wrap<Row>($r);$q=$w[0];echo $q->s,$q->n;
    ''',out='abc9')
    shared('factory_pending','''
        function make<T>(T $x):vector<T>{
            $a vector<T>;$a[]=$x;try{return $a;}finally{$a->clear();}
        }
        $v=make<string>("abcdefghijklmnopqrstuvwxyz");echo count($v);
    ''',out='1')
    case('factory_unwind','''
        function make<T>(T $x):vector<T>{
            $a vector<T>;$a[]=$x;try{return $a;}finally{echo 1/0;}
        }
        $v vector<string> = ["old"];
        try{$v=make<string>("abcdefghijklmnopqrstuvwxyz");}finally{echo $v[0];}
    ''',1,'old','division_by_zero\n')

    bodies(work,'factory_unwind',3)
    source=WRAP+'$v=wrap<int>(4);echo count($v);'
    check(source,out='1',name='factory_edit')
    source=source.replace('return $v;', '$v[]=$x;return $v;')
    check(source,out='2',name='factory_edit')
    assert not check(source,out='2',name='factory_edit')['linked']
    check(source,out='2',name='factory_clean')
    def units(name):
        return sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
    assert units('factory_edit')==units('factory_clean')

    # The same factory signature can exceed the compiler's small-body budget.
    large=WRAP.replace('$v[]=$x;', '$v[]=$x;'*6)+'$v=wrap<int>(5);echo count($v);'
    check(large,out='6',name='factory_edit')
    ir=b''.join(units('factory_edit'))
    assert b'define i64 @fn_g.wrap(' in ir
    assert not re.search(rb'call i64 @fn_g.wrap\(.*\) alwaysinline',ir)
    check(source,out='2',name='factory_edit')
    assert units('factory_edit')==units('factory_clean')

    # Add and remove an internal owner without changing the externally visible signature.
    original=WRAP+'function pick<T>(T $x):T{return $x;} echo pick<int>(7);'
    edited=original.replace('return $x;', 'return wrap<T>($x)[0];')
    check(original,out='7',name='consumer_edit')
    check(edited,out='7',name='consumer_edit')
    check(edited,out='7',name='consumer_clean')
    assert units('consumer_edit')==units('consumer_clean')
    check(original,out='7',name='consumer_edit')
    check(original,out='7',name='consumer_original')
    assert units('consumer_edit')==units('consumer_original')
