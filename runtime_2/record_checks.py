"""Runtime 2 record delivery and cleanup boundaries."""
LONG = 'abcdefghijklmnopqrstuvwxyz'


def verify(case, verify_ir, inject):
    case('record_direct','''
        struct Entry {public int $a=1;public int $b=2;}
        function make(Entry $v, int $n):Entry{$v->a=8/$n;return $v;}
        $s Entry;$r=make($s,1);echo $s->a,$r->a,$r->b;
        try{$r=make($s,0);}finally{echo $r->a;}
    ''',1,'1828','division_by_zero\n')
    case('record_transfer','''
        struct Item {public int $n=6;public function __destruct(){echo $this->n;}}
        function make():Item{$x Item;return $x;}
        $a=make();$b=$a;$b->n=9;
    ''',out='96')
    case('record_exit','''
        struct Item {public int $n=1;public function __destruct(){echo $this->n;}}
        function f(int $n):int{
            $outer Item;
            try{$inner Item;$inner->n=2;return 5/$n;}finally{echo 3;}
        }
        echo f(1),f(0);
    ''',1,'2315231','division_by_zero\n')
    case('record_reset','''
        class N {public int $n=1; public function __destruct(){echo $this->n;}}
        struct Item {public N $n;public function __destruct(){echo "D";}}
        function f(int $k):int{
            $x Item;$x->n=new N();
            try{return 1/$k;}finally{echo 9;}
        }
        echo f(0);
    ''',1,'9D1','division_by_zero\n')
    case('record_snapshot','''
        struct Child {public string $v="a";public function __destruct(){echo $this->v;}}
        function change(Child $p):void{$p->v="b";}
        $s Child;change($s);echo $s->v;
    ''',out='baa')
    child = 'struct Child{public string $v="'+LONG+'";public function __destruct(){echo $this->v;}}'
    fields = 'public Child $a;public Child $b;'
    for heap in (False,True):
        name = 'record_heap' if heap else 'record_inline'
        outer = ('class' if heap else 'struct')+' Pair{'+fields+'public function __destruct(){echo "P";}}'
        init = '$c=new Pair();' if heap else '$c Pair;'
        case(name,child+outer+init+'$c->a->v="A";$c->b->v="B";',out='PBA')
        # Fail construction of each child in the string provider. Only completed children may run.
        for limit, output in [(1,''),(2,LONG)]:
            verify_ir(name,1,output,'allocation_failed\n',lambda text: inject(text,limit),provider=True)
    case('record_partial',child+'class Pair{'+fields+'''
        public function __construct(int $n){$this->b->v="B";echo 9/$n;}
        public function __destruct(){echo "P";}
    } $p=new Pair(0);''',1,'B'+LONG,'division_by_zero\n')


def cross_unit(check, helper):
    helper.write_text('struct Entry {public int $a=1;public int $b=2;}'
                      'function change(Entry $v):Entry{$v->b=9;return $v;}')
    check('$s Entry; $o=change($s); echo $s->b,$o->b;',out='29',name='record_cross')
    source = '''struct Entry {
        public string $a="a";
        public function __destruct(){echo $this->a;}
    }
    function make():Entry{$v Entry;return $v;}'''
    client = '$o=make();$o->a="Y";'
    helper.write_text(source)
    check(client,out='Y',name='record_cross')
    helper.write_text(source.replace('echo $this', 'echo "Z",$this'))
    updated = check(client,out='ZY',name='record_cross')
    fresh = check(client,out='ZY',name='record_clean')
    from pathlib import Path
    assert Path(updated['executable']).read_bytes() == Path(fresh['executable']).read_bytes()
