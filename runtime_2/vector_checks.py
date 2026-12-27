"""Private authored vector, descriptor forwarding, rollback and module invalidation."""
import json
from generic_checks import bodies
from managed_checks import LONG, FAILURE

def mutations(case, verify_ir, inject):
    case('fixed_input','''
        data struct Gate<T> {
            public buffer<T> $items;
            public function choose(bool $yes,T $x):void {
                if($yes){$this->items->grow_to(1);$this->items->construct_next($x);}
            }
        }
        $p Gate<int>;$p->choose(false,22);$p->choose(true,11);echo $p->items->read_initialized(0);
    ''',out='11')
    case('erase_static','''
        $b buffer<int,2>; $b->grow_to(8);$b->construct_next(529);$b->construct_next(711);
        $b->erase(0);$b->compact(0);echo $b->capacity();echo $b->read_initialized(0);
        $b->erase(0);$b->erase(0);
    ''',1,'2711','buffer_index_out_of_range\n')
    case('compact_shared','''
        function cut<T>(buffer<T,2,64> &$a):void {$a->erase(0);$a->compact(0);}
        $b buffer<string,2,64>; $b->grow_to(8);
        $b->construct_next("abcdefghijklmnopqrstuvwxyz");$b->construct_next("ABCDEFGHIJKLMNOPQRSTUVWXYZ");
        cut<string>($b);echo $b->capacity();echo $b->read_initialized(0);
    ''',out='2'+LONG.upper())
    case('compact_failure','''
        $b buffer<int>; $b->grow_to(8);$b->construct_next(529);
        try {$b->compact(2);} finally {echo $b->capacity();echo $b->read_initialized(0);}
    ''',out='2529')
    verify_ir('compact_failure',1,'8529',FAILURE,lambda ir:inject(ir,2))

def vectors(case, verify_ir, inject, work, root, build, check):
    config=work/'config.json'
    original=config.read_bytes()
    build('$v vector<int>;',reject='Type does not accept arguments: vector')
    options=json.loads(original)
    options['runtime_sources']=['collections']
    config.write_text(json.dumps(options))
    try:
        exercise(case,verify_ir,inject,work,build)
        standard(case,verify_ir,inject,work,build)
        edits(check,build,root,work)
    finally:
        config.write_bytes(original)

def exercise(case, verify_ir, inject, work, build):
    build('$b buffer<int>; $b->construct_repeated(3,529);',reject='Unknown buffer method construct_repeated')
    build('throw new Exception("negative_vector_size");',reject='Unavailable runtime service: exceptions')
    case('all_vector','''
        $v RuntimeVector<string>; $v->reserve(2);$v->append("abc");$v->append("def");
        $v->append($v->at(0)); $v->replace(0,"xyz");
        if($v->has(2)){echo $v->at(2);}if($v->remove(1)){echo $v->at(0);}
        $v->compact(0);echo $v->capacity();$v->resize(7,"more");$v->resize(3,"less");
        echo $v->size();$v->clear();echo $v->size();
        $a RuntimeVector<int>; $a->append(529);$a->append(6);$w=$a;$a->clear();echo $w->at(0);
        if($w->remove(4294967296)){echo 99;} if($w->has(-1)){echo 99;}
        $b RuntimeVector<byte>;$b->resize(4,(byte)255);echo (int)$b->at(3);
        $c RuntimeVector<bool>;$c->append(true);if($c->at(0)){echo 1;}
        $d RuntimeVector<float>;$d->append(15.75);echo (int)$d->at(0);
    ''',out='abcxyz230529255115')
    bodies(work,'all_vector',11)
    for name,call,message in [
        ('negative','reserve(-1)','negative_vector_capacity'),
        ('large','compact(4294967296)','vector_too_large'),
        ('resize','resize(-1,4)','negative_vector_size'),
        ('replace','replace(0,4)','sequence_index_out_of_range'),
        ('read','at(4294967296)','sequence_index_out_of_range')]:
        case('vector_'+name,'$v RuntimeVector<int>;try{$v->'+call+';}finally{echo 9;}',1,'9',message+'\n')
    case('vector_atomic','''
        $v RuntimeVector<string>; $v->reserve(4); $v->append("ok");
        try {$v->resize(4,"abcdefghijklmnopqrstuvwxyz");} finally {echo $v->size();echo $v->at(0);}
    ''',out='4ok')
    # Only the application descriptor acquires copies of the long fill value.
    for n in (2,3):
        verify_ir('vector_atomic',1,'1ok',FAILURE,lambda ir:inject(ir,n))
    case('vector_surface','''
        $v RuntimeVector<int>; $v[]=4; echo $v[0];foreach($v as $x){echo $x;}
    ''',out='44')
    case('vector_alias','''
        $v RuntimeVector<string>;$v->append("abcdefghijklmnopqrstuvwxyz");
        $v->resize(5,$v->at(0));$w=$v;$v->clear();$w->remove(0);$w->remove(1);
        echo $w->at(2);$w->resize(0,"");$w->compact(0);echo $w->capacity();
    ''',out=LONG+'0')

def edits(check,build,root,work):
    # The test runner owns a disposable installation.
    path=root/'runtime_2/collections/vector.phs'
    source=path.read_text()
    program='$v vector<int>; $v->append(42); echo $v->size();'
    def run(out,name='vector_edit'):
        return check(program,out=out,name=name)
    try:
        run('1')
        assert not run('1')['linked']
        path.write_text(source.replace('return $this->items->initialized_count();','return $this->items->initialized_count()+1;'))
        run('2')
        for before,after,error in [
            ('private buffer<T>', 'public buffer<T>', 'Invalid source collection contract'),
            ('function capacity():int', 'function capacity():bool', 'Invalid or missing vector method'),
            ('return $this->items->initialized_count();', '$this->items->clear();return 0;', 'Expected a read-only collection operation'),
        ]:
            path.write_text(source.replace(before,after))
            build(program,name='vector_edit',reject=error)
        path.write_text(source+' invalid syntax')
        build(program,name='vector_edit',reject='vector.phs')
    finally:
        path.write_text(source)
    run('1')
    run('1','vector_clean')
    def units(name):
        return sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
    assert units('vector_edit') == units('vector_clean')
    check('echo 3;',out='3',name='vector_edit')
    bodies(work,'vector_edit',0)
    # A user-authored copy gets no physical storage grant.
    build(source.replace('RuntimeVector','CopyVector')+' echo 1;',reject='Unknown buffer method construct_repeated')

def standard(case, verify_ir, inject, work, build):
    case('standard_vector','''
        $a vector<int> = [4,5]; $a[0]+=2; $a[1]--; echo $a[0],$a[1];
        $b vector<byte> = [(byte)4]; $b[0]++;echo (int)$b[0];
        $c vector<float> = [4.5]; $c[0]+=2.0;echo (int)$c[0];
        $d vector<bool> = [true,false]; foreach($d as &$x){$x=!$x;}echo $d[0],$d[1];
        $e vector<string> = ["a"]; $e[0].="b"; echo $e[0];
    ''',out='6456falsetrueab')
    ir=bodies(work,'standard_vector',4)
    assert ir.count(' = private constant %physical {') == 3
    case('standard_identity','''
        function probe(const RuntimeVector<int> &$a):int {return $a[0];}
        function add(vector<int> &$a):void {$a[]=$a[0];}
        $v vector<int> = [4,5]; add($v); $v[1]=7;
        echo probe($v),$v[1],$v[2],isset($v[0]),isset($v[-1]),isset($v[4294967296]);
        $w RuntimeVector<int> = $v; $w->append(9);echo $w->at(3),count($v);
        $empty vector<int> = []; $empty->compact();echo count($empty);
    ''',out='474truefalsefalse930')
    case('standard_order','''
        function index(int &$i):int {echo 1; $i++; return 0;}
        function change(vector<int> &$v):int {$v[0]=50;$v->reserve(16);echo 2;return 2;}
        $v vector<int> = [4];$i=0;$v[index($i)]+=change($v);echo $v[0],$i;
    ''',out='1261')
    case('standard_missing','''
        function change(vector<int> &$v):int {$v->clear();return 2;}
        $v vector<int> = [4];try{$v[0]+=change($v);}finally{echo count($v);}
    ''',1,'0','sequence_index_out_of_range\n')
    case('standard_walk','''
        function maker():vector<int> { $a vector<int> = [3];return $a; }
        foreach(maker() as $x) {echo $x;}
        $v vector<int> = [4,5];foreach ($v as $i=>$x){echo $i,$x; $v[]=$x;}
        foreach ($v as $x){echo $x;$v->clear();}
        $w vector<string> = ["abcdefghijklmnopqrstuvwxyz","two"];
        foreach($w as $j=>&$s){if($j===0){$s="first";continue;}$s="second";break;}
        echo $w[0],$w[1];
    ''',out='304154firstsecond')
    case('standard_copy','''
        function consume(vector<string> $v):void {echo 9;$v->clear();}
        $v vector<string> = ["abcdefghijklmnopqrstuvwxyz","ABCDEFGHIJKLMNOPQRSTUVWXYZ"];
        try{consume($v);}finally{echo count($v);}
    ''',out='92')
    # Fail the snapshot block, then each of the two heap string acquisitions.
    for n in (3,4,5):
        verify_ir('standard_copy',1,'2',FAILURE,lambda ir:inject(ir,n))
    case('standard_throw','''
        function f(vector<string> $v):void {echo $v[0];$v->clear();echo 1/0;}
        $v vector<string> = ["abcdefghijklmnopqrstuvwxyz"];try{f($v);}finally{echo $v[0];}
    ''',1,LONG*2,'division_by_zero\n')
    for source,error in [
        ('function f(const vector<int> &$v):void {$v->append(1);}', 'Cannot write through read-only reference'),
        ('$v vector<int> = [1];foreach($v as &$x){$v->clear();}', 'Cannot structurally mutate'),
        ('data struct RuntimeVector<T> {public T $item;} $v vector<int>;', 'Duplicate struct'),
        ('$v vector<vector<int>>;echo count($v);','buffer-element:r_'),
        ('struct Row {public string $s;} $v vector<Row>;echo count($v);','buffer-element:r_'),
    ]:
        build(source,reject=error)
