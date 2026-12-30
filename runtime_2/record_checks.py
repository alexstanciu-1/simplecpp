"""Runtime 2 record delivery and cleanup boundaries."""
LONG = 'abcdefghijklmnopqrstuvwxyz'


def verify(case, verify_ir, inject):
    static_casts(case)
    restricted_unions(case)
    alternatives(case, verify_ir, inject)
    optional_records(case, verify_ir, inject)
    case('empty_required_shared_argument','''
        class Base {public int $value=7;}
        class Derived extends Base {}
        function use_owner(Base $owner, int $later):int {return $owner->value + $later;}
        function later():int {echo "L";return 1;}
        $empty ?Derived;
        try {echo use_owner(owner:$empty,later:later());}
        catch (Exception $unexpected) {echo "C";}
        finally {echo "F";}
    ''',1,'F','ownership_empty_access\n')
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
    case('record_reference_snapshot', '''
        struct Row {public string $data;}
        function &slot_ref(Row &$slot):Row {echo "R";return $slot;}
        $row Row;$row->data="old";
        $source Row;$source->data="abcdefghijklmnopqrstuvwxyz";
        $alias =& slot_ref($row);$alias->data="prior";
        try{$row=slot_ref($source);}
        finally{echo $alias->data,"|",$source->data;}
        $alias->data="changed";echo "|",$row->data,"|",$source->data;
    ''', out='RR'+LONG+'|'+LONG+'|changed|'+LONG)
    # The source already owns its text at the failed acquisition through the returned reference.
    verify_ir('record_reference_snapshot',1,'RRprior|'+LONG,'allocation_failed\n',lambda ir:inject(ir,1))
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

    # Last releases must stay interleaved with each owning subobject's destructor.
    family = '''
        class Leaf{public int $n;public function __destruct(){echo $this->n;}}
        struct Branch{
            public Leaf $a; public string $v;
            public function __destruct(){echo $this->v;}
        }
    '''
    for heap in (False,True):
        kind = 'class' if heap else 'struct'
        new = '$p=new Root();' if heap else '$p Root;'
        case('record_siblings_'+kind,family+kind+''' Root{public Branch $x;public Branch $y;}'''+new+'''
            $p->x->a=new Leaf();$p->x->a->n=1;$p->x->v="A";
            $p->y->a=new Leaf();$p->y->a->n=2;$p->y->v="B";
        ''',out='B2A1')
        case('record_unpublished_'+kind,family+kind+''' Root{
            public Branch $x;
            public function __construct(int $d){
                $this->x->a=new Leaf();$this->x->a->n=1;$this->x->v="A";echo 1/$d;
            }
            public function __destruct(){echo "unpublished";}
        }''' + ('$p=new Root(0);' if heap else '$p Root=new Root(0);'),1,'A1','division_by_zero\n')
    case('record_replacement_failure','''
        class Node{
            public string $v="A";
            public function __construct(int $d){echo 1/$d;}
            public function __destruct(){echo $this->v;}
        }
        class Holder{public Node $n;public function __construct(){$this->n=new Node(1);}}
        $h=new Holder();
        try{$h->n=new Node(0);}finally{echo $h->n->v;}
    ''',1,'1AA','division_by_zero\n')
    case('record_cancel_result','''
        class Leaf{public function __destruct(){echo "A";}}
        struct Envelope{public Leaf $a;}
        function make(int $d):Envelope{
            $c Envelope;$c->a=new Leaf();try{return $c;}finally{echo "F";echo 1/$d;}
        }
        $p=make(0);
    ''',1,'FA','division_by_zero\n')

    case('owner_identity','''
        class Node{public int $x=1;}
        function re(Node &$a):Node{$a=new Node();return $a;}
        function same(Node $a,Node $b):bool{return $a===$b;}
        $a=new Node();$b=$a;$c=new Node();
        echo $a===$b,$a!=$c,$a===re($a),same($a,re($a));
    ''',out='truetruefalsefalse')
    case('owner_presence','''
        struct Entry{public int $n=7;}
        function present(shared<Entry> $p):bool{return isset($p);}
        $a shared<Entry>=null;$b shared<Entry>=null;
        echo $a===$b,present($a),null===$b;
        $b=new Entry();$x=$a??$b;
        echo $x->n,$x===$b;
        if($x){echo 1;}if(!$a){echo 2;}
    ''',out='truefalsetrue7true12')
    case('owner_transfer','''
        struct Entry{public int $x=7;public function __destruct(){echo $this->x;}}
        function change(shared<Entry> $p):shared<Entry>{
            echo $p->x;$p=new Entry();$p->x=8;return $p;
        }
        $x shared<Entry>=new Entry();$y=change($x);
    ''',out='787')
    case('owner_input_failure','''
        class Node{public int $n=1;public function __destruct(){echo $this->n;}}
        function pass(Node $n):Node{return move($n);}
        function fail(Node $n,int $div):int{
            $n=new Node();$n->n=9;return 1/$div;
        }
        $a=new Node();$b=pass(move($a));$b->n=2;
        try{echo fail($b,0);}finally{echo $b->n;}
    ''',1,'922','division_by_zero\n')

    case('drop_boolean','''
        struct Flag{public bool $b; public function __destruct(){echo "inline:",$this->b;}}
        class SwitchFlag{public bool $b=true; public function __destruct(){echo "owner:",$this->b;}}
        $s Flag; $q=new SwitchFlag();
    ''',out='owner:trueinline:false')
    base = '''
        class Leaf{
            public int $id;
            public function __construct(int $i){$this->id=$i;}
            public function __destruct(){echo $this->id;}
        }
        class Base{
            public Leaf $x;
            public function __construct(int $d){$this->x=new Leaf(1);$this->x->id=1/$d;}
            public function __destruct(){echo "B";}
        }
        class Derived extends Base{
            public Leaf $y;
            public function __construct(int $first,int $second){
                parent::__construct($first);$this->y=new Leaf(2);$this->y->id=2/$second;
            }
            public function __destruct(){echo "D";}
        }
    '''
    case('base_complete',base+'$c=new Derived(1,1);',out='D2B1')
    case('base_failed',base+'$c=new Derived(0,1);',1,'1','division_by_zero\n')
    case('derived_failed',base+'$c=new Derived(1,0);',1,'2B1','division_by_zero\n')

    shared_fields = '''
        struct Price {public function __destruct(){echo "quote|";}}
        struct Ticket {
            public static bool $fail=false;
            public int $code=7;
            public function __construct(){
                if(Ticket::$fail){echo "guard|";throw new Exception("ticket failed");}
            }
        }
        class Entity {public int $id=4;}
        class Invoice extends Entity {
            public shared<Price> $discount;
            public shared<Price> $same;
            public Ticket $ticket;
            public ?int $credit;
            public function __destruct(){echo "invoice ",$this->id,"|";}
        }
        function make_invoice():Invoice{return new Invoice();}
        $invoice=make_invoice();
        $invoice->id=41;
        $invoice->credit=11;
        $invoice->discount=new Price();
        $invoice->same=$invoice->discount;
    '''
    replace = '''
        try{$invoice=make_invoice();echo "commit|";}
        catch(Exception $failure){echo $failure->get_message(),"|";}
        finally{
            echo "view ",$invoice->id,"|",$invoice->ticket->code,"|";
            echo $invoice->discount===null ? "empty|" : "owned|";
            echo $invoice->discount===$invoice->same ? "same|" : "different|";
            echo $invoice->credit??0,"|";
        }
    '''
    case('derived_default_shared_fields', shared_fields + replace,
         out='invoice 41|quote|commit|view 4|7|empty|same|0|invoice 4|')
    previous = 'view 41|7|owned|same|11|invoice 41|quote|'
    verify_ir('derived_default_shared_fields', 1, previous, 'allocation_failed\n', lambda ir: inject(ir, 3))
    case('derived_default_shared_field_rollback', shared_fields + 'Ticket::$fail=true;' + replace,
         out='guard|ticket failed|' + previous)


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
    helper.write_text('''
        class Item{public int $n=1;public function __destruct(){echo $this->n;}}
        function relay(Item $x):Item{return $x;}
        function is_same(Item $a,Item $b):bool{return $a===$b;}
    ''')
    client = '$a=new Item();$b=relay($a);echo is_same($a,$b);$b->n=9;'
    check(client, out='true9', name='owner_cross')
    helper.write_text(helper.read_text().replace('return $x;', 'return new Item();'))
    updated = check(client,out='false91',name='owner_cross')
    fresh = check(client,out='false91',name='owner_clean')
    assert Path(updated['executable']).read_bytes() == Path(fresh['executable']).read_bytes()


def references(case, module, app):
    # The three source flavors share the same writable record across units.
    provider, cpp, js = files = [app/name for name in ('records.phs','bump.cpp','bump.js')]
    provider.write_text('''
        struct Row {public int $n=7;public string $s="x";}
        class Holder {public Row $data;public function __destruct(){echo "H";}}
        function aliases(Row &$a,Row &$b,Row $old):void {
            $a->s.="y";$a->n++;echo $b->n,$b->s,$old->n,$old->s;
            $b=new Row();echo $a->n,$a->s;
        }
        function change(Row &$row,int $n):void {$row->n+=$n;echo $row->n;}
        function replace_holder(Holder &$p):int {$p=new Holder();echo "B";return 2;}
        function &slot(int $tag,Row &$row):Row {$alias =& $row;return $alias;}
        function &forward(Row &$row):Row {return slot(row:$row,tag:1);}
    ''')
    cpp.write_text('void cpp_bump(Row &item) { item->n += 1; }')
    js.write_text('function js_bump(&item: Row): void { item.s += "z"; }')
    old = module.copy()
    try:
        for index, paths in enumerate([files,files[::-1]]):
            module.update(entry='main.phs',sources=['main.phs',*(x.name for x in paths)])
            case('reference_units_'+str(index),'''
                $row Row;aliases($row,$row,$row);
                $alias =& forward($row);cpp_bump($alias);js_bump($alias);
                echo $row->n,$row->s;
                $p=new Holder();change($p->data,replace_holder($p));echo $p->data->n;
            ''',out='8xy7x7x8xzB9H7H')
    finally:
        module.clear()
        module.update(old)
        # Keep the generated-source audit independent of the C++-flavor input.
        for path in files:
            path.unlink()


def alternatives(case, verify_ir, inject):
    pair = '''
        enum Choice {case Pair(string,string);case Single(string);}
        function label(const Choice &$m):string {
            return match($m){Choice::Pair($s,$t)=>$s.$t,Choice::Single($b)=>$b,};
        }
    '''
    case('enum_replace',pair+'''
        $x=Choice::Single("old");
        $y=Choice::Pair("abcdefghijklmnopqrstuvwxyz","ABCDEFGHIJKLMNOPQRSTUVWXYZ");
        try{$x=$y;}finally{echo label($x);}
    ''',out='abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ')
    # The first two copies construct the source. The other two replace a live choice.
    for count in (1,2,3,4):
        verify_ir('enum_replace',1,'' if count<=2 else 'old','allocation_failed\n',lambda text:inject(text,count))
    case('enum_release','''
        class Node {public int $id;public function __destruct(){echo $this->id;}}
        enum Option {case Some(Node);case Empty;}
        function make(int $id):Option {$n=new Node();$n->id=$id;return Option::Some($n);}
        $x=make(3);$y=$x;$x=Option::Empty;echo 1;
        $y=$y;$z=make(4);$y=$z;echo 2;
        $y=Option::Empty;$z=Option::Empty;echo 5;
    ''',out='13245')
    case('nested_record_replace','''
        struct Contents {public int $before;public string $a;public string $b;}
        struct Outer {public int $id;public Contents $inner;}
        $x Outer;$x->id=1;$x->inner->before=2;$x->inner->a="A";$x->inner->b="B";
        $y Outer;$y->id=3;$y->inner->before=4;
        $y->inner->a="abcdefghijklmnopqrstuvwxyz";$y->inner->b="ABCDEFGHIJKLMNOPQRSTUVWXYZ";
        try{$x=$y;}finally{echo $x->id,$x->inner->before,$x->inner->a,$x->inner->b;}
    ''',out='34abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ')
    for count in (1,2):
        verify_ir('nested_record_replace',1,'12AB','allocation_failed\n',lambda text:inject(text,count))
    case('buffer_replace','''
        struct Contents {public int $id;public buffer<int> $data;}
        $x Contents;$x->id=1;$x->data->grow_to(1);$x->data->construct_next(2);
        $y Contents;$y->id=3;$y->data->grow_to(1);$y->data->construct_next(4);
        try{$x=$y;}finally{echo $x->id,$x->data->read_initialized(0);}
    ''',out='34')
    verify_ir('buffer_replace',1,'12','allocation_failed\n',lambda text:inject(text,3))


def lexical_owner_closures(case, config):
    import json

    lexical_owner = '''
        class Owner {public int $id=1;}
        $first=new Owner();$last=new Owner();$last->id=9;
        $values vector<Owner>=[$first];
    '''
    original = config.read_bytes()
    try:
        options = dict(json.loads(original), runtime_sources=['collections'])
        config.write_text(json.dumps(options))
        case('lexical_owner_recapture',lexical_owner + '''
            foreach($values as $key=>&$current){
                $outer=function() use (&$current,$last):void {
                    $inner=function() use (&$current,$last):void {$current=$last;};$inner();
                };
                $key=4;$outer();break;
            }
            echo $values[0]->id,"|",$first->id;
        ''',out='9|1')
        case('lexical_owner_unwind',lexical_owner + '''
            try {foreach($values as &$current){
                $outer=function() use (&$current,$last):void {
                    $current=$last;throw new Exception("stop");
                };$outer();
            }} catch(Exception $failure){echo $failure->get_message(),"|",$values[0]->id;}
            $values[]=$first;echo "|",$values[1]->id;
        ''',out='stop|9|1')
        case('lexical_weak_capture', '''
            struct Node {public int $n=9;public function __destruct(){echo "D";}}
            $owner shared<Node> = new Node();
            $watch=weak($owner);$empty weak<Node>;
            $snapshot=fn():bool=>lock($watch)!==null;
            $borrow=function() use (&$watch):bool {return $watch->is_empty();};
            $watch=$empty;
            if (!$snapshot() || !$snapshot() || !$borrow()) {return 1;}
            $owner=null;
            if ($snapshot()) {return 2;}
            echo "W";
        ''',out='DW')
        case('lexical_unique_capture', '''
            struct Node {public int $n=9;public function __destruct(){echo "D";}}
            function read(const unique<Node> &$owner):int {
                $read = function() use (&$owner):int {return $owner->n;};
                return $read();
            }
            $owner unique<Node> = new Node();
            if (read($owner)!==9) {return 1;}
            $clear=function() use (&$owner):void {$moved=move($owner);throw new Exception("leave");};
            try {$clear();}
            catch (Exception $failure) {
                if ($owner!==null || $failure->get_message()!=="leave") {return 2;}
                echo "U";
            }
        ''',out='DU')
        case('lexical_owner_defaults', '''
            struct Node {public function __destruct(){echo "D";}}
            $empty=function(weak<Node> $watch=null):bool {return $watch->is_empty();};
            $fill=function(shared<Node> $owner=null):void {$owner=new Node();};
            if (!$empty()) {return 1;}
            $fill();echo "A";
        ''',out='DA')
    finally:
        config.write_bytes(original)


def owner_units(case, module, app, verify_ir, inject):
    """The producer and consumer must agree about ownership on either exit."""
    provider = app/'ownership.phs'
    provider.write_text('''
        class Node {public int $n;public function __destruct(){echo $this->n;}}
        struct Envelope {public Node $n; public string $text;}
        function make(int $i):Node{$n=new Node();$n->n=$i;return $n;}
        function wrap(Node $n):Envelope{
            $r Envelope;$r->n=$n;$r->text="abcdefghijklmnopqrstuvwxyz";return $r;
        }
        function change(Node &$next,int $d):int{$next=make(2);return 3/$d;}
        function sum(Node $a,Node $b,int $x):int{return $a->n+$b->n+$x;}
        function deliver(Envelope $x,int $d):Envelope{
            echo $x->n->n;
            try{return $x;}finally{echo "F",1/$d;}
        }
        function replace(Envelope &$current,Envelope $next):Envelope{
            $old=$current;$current=$next;return $old;
        }
    ''')
    old = module.copy()
    try:
        for index,paths in enumerate((['main.phs',provider.name],[provider.name,'main.phs'])):
            module.update(entry='main.phs',sources=paths)
            case('owner_order_'+str(index),'''
                $a=wrap(make(1));$b=replace($a,wrap(make(2)));$c=replace($a,wrap(make(3)));
                echo $a->n->n,$b->n->n,$c->n->n,strlen($c->text);
            ''',out='31226213')
        case('owner_delivery','''
            $a=deliver(wrap(make(3)),1);echo $a->n->n,strlen($a->text);
        ''',out='3F13263')
        case('owner_delivery_cancel','$a=deliver(wrap(make(3)),0);',1,'3F3','division_by_zero\n')
        case('owner_input_cancel','''
            $x=make(2);$d=0;try{echo sum(make(1),$x,1/$d);}finally{echo "F";}
        ''',1,'1F2','division_by_zero\n')
        case('owner_receiver_cancel','''
            $x=make(3);try{$x->n+=change($x,0);}finally{echo "F";}
        ''',1,'3F2','division_by_zero\n')
        for limit, output in [(1,''),(2,'3')]:
            verify_ir('owner_delivery',1,output,'allocation_failed\n',
                      lambda ir: inject(ir,limit),provider=True)
    finally:
        module.clear()
        module.update(old)
        provider.unlink()


def weak_owners(case, module, app, verify_ir, inject, build):
    model = app/'weak_model.phs'
    helper = app/'weak_helpers.phs'
    old = module.copy()
    model.write_text('class Node{public int $x=8;public function __destruct(){echo 7;}}')
    helper.write_text('''
        function watch(Node $node):weak<Node>{return weak($node);}
        function relay(weak<Node> $observer):weak<Node>{return $observer;}
        function grab(const weak<Node> &$observer):?Node{return lock($observer);}
    ''')
    try:
        module.update(entry='main.phs',sources=['main.phs',model.name,helper.name])
        case('weak_cross_unit','''
            $empty weak<Node>;echo $empty->is_empty(),lock($empty)===null;
            $node ?Node=new Node();
            $watch=watch($node);$copy=relay($watch);$copy=$copy;$taken=move($copy);
            $kept=grab($taken);echo $kept===$node;
            $node=null;echo lock($watch)->x;
            $kept=null;echo $taken->is_empty(),lock($watch)===null;
            $watch=weak($node);echo $watch->is_empty(),lock($taken)===null;
        ''',out='truetruetrue87falsetruetruetrue')
        case('weak_argument_rollback','''
            function consume(weak<Node> $observer,int $n):void{echo 9;}
            $node ?Node=new Node();$watch=watch($node);
            try{consume(relay($watch),5/(cli_argc()-1));}
            finally{$node=null;echo lock($watch)===null;}
        ''',1,'7true','division_by_zero\n')
    finally:
        module.clear()
        module.update(old)
        helper.unlink()
        model.unlink()

    case('weak_self','''
        class SelfWatch {
            public weak<SelfWatch> $self;
            public function __construct(){$this->self=weak($this);echo lock($this->self)===null;}
            public function __destruct(){echo 5,lock($this->self)===null;unset($this->self);echo 6;}
        }
        $s ?SelfWatch=new SelfWatch();
        echo lock($s->self)===$s;
        $s=null;echo 8;
    ''',out='truetrue5true68')
    def full_count(ir, strong):
        prefix = 'store %control { i32 1, i32 1, i32 0, ptr @finish.'
        counts = 'i32 -1, i32 1' if strong else 'i32 1, i32 -1'
        assert ir.count(prefix) == 1
        return ir.replace(prefix, 'store %control { ' + counts + ', i32 0, ptr @finish.')
    verify_ir('weak_self',1,'true','',lambda ir: full_count(ir,True))
    verify_ir('weak_self',1,'','',lambda ir: full_count(ir,False))
    case('weak_base_construction','''
        class Journal{public weak<Base> $observer;}
        class Base {
            public int $n;
            public function __construct(Journal $j){
                $j->observer=weak($this);$this->n=8;echo lock($j->observer)===null;
            }
        }
        class Derived extends Base{
            public function __construct(Journal $j){parent::__construct($j);echo lock($j->observer)===null;}
        }
        $j=new Journal();$owner ?Derived=new Derived($j);echo lock($j->observer)->n;
        $owner=null;echo lock($j->observer)===null;
    ''',out='truetrue8true')
    case('weak_failed_construction','''
        class Journal{public weak<Observed> $observer;}
        class Child{public function __destruct(){echo 7;}}
        class Observed {
            public Child $child;
            public int $n;
            public function __construct(Journal $j,int $divisor){
                $this->child=new Child();$j->observer=weak($this);echo lock($j->observer)===null;
                $this->n=9/$divisor;
            }
            public function __destruct(){echo 5;}
        }
        $j=new Journal();$s ?Observed=new Observed($j,1);$prior=$s;
        try{$s=new Observed($j,0);}
        finally{echo lock($j->observer)===null,$s===$prior,$s->n;}
    ''',1,'truetrue7truetrue957','division_by_zero\n')
    verify_ir('weak_failed_construction',1,'truefalsetrue957','allocation_failed\n',lambda ir: inject(ir,4))
    case('weak_return_rollback','''
        class Node{
            public int $n;
            public function __construct(int $n){$this->n=$n;}
            public function __destruct(){echo $this->n;}
        }
        function cancelled(weak<Node> $watch,int $divisor):weak<Node>{
            try{return $watch;}finally{echo 9/$divisor;}
        }
        $a ?Node=new Node(3);$b ?Node=new Node(5);$watch=weak($a);
        try{$watch=cancelled(weak($b),0);}finally{echo lock($watch)===$a;}
    ''',1,'true53','division_by_zero\n')
    case('weak_buffer_temporary', '''
        class Node { public function __destruct(){echo "D";} }
        $v buffer<weak<Node>>;
        $v->grow_to(1);
        $v->construct_next(weak(new Node()));
        $copy=$v;
        echo lock($copy->read_initialized(0))===null;
    ''',out='Dtrue')


def virtual_units(case, module, app, verify_ir, inject):
    base = app/'base.phs'
    base.write_text('''
        class Page implements Stringable {
            public override function to_string():string{return "A";}
            public virtual function score(int $n):int{return $n;}
            public virtual function print_name(string $m):void{echo $m;}
        }
        function show(Page $p):string{return (string)$p;}
        function render(Page $p):void{$p->print_name("m");echo $p->score(2);}
        function fail(Page $p):int{try{return $p->score(0);}finally{echo "F";}}
    ''')
    derived = '''
        class Article extends Page {
            public string $text;
            public override function to_string():string{return $this->text;}
            public override function score(int $n):int{return 8/$n;}
            public override function print_name(string $m):void{echo strtoupper($m);}
            public function __destruct(){echo "D";}
        }
    '''
    old = module.copy()
    try:
        for i in range(2):
            paths = [base.name,'main.phs']
            module.update(entry='main.phs',sources=paths if i else paths[::-1])
            case('class_slots_'+str(i),derived+'''
                $p=new Article();$p->text="B";
                echo show(new Page()),show($p),$p,"$p",$p->to_string();
                render(new Page());render($p);echo fail($p);
            ''',1,'ABBBBm2M4FD','division_by_zero\n')
        case('slot_delivery',derived+'$p=new Article();$p->text="'+LONG+'";echo show($p);',out=LONG+'D')
        for limit, provider in [(1,True),(2,False)]:
            verify_ir('slot_delivery',1,'D','allocation_failed\n',lambda ir: inject(ir,limit),provider=provider)
    finally:
        module.clear()
        module.update(old)
        base.unlink()


def erased_slot_admission(case, build):
    update = 'function update(int &$value):void {$value=2;}'
    build('class Parent {public virtual ' + update + '''}
        class Child extends Parent {public override function update(int $value):void {}}
    ''', reject='Override signature must match exactly')
    build('''
        interface Item {public function update(int &$value):void;}
        class Child implements Item {public override function update(const int &$value):void {}}
    ''', reject='Override signature must match exactly')
    build('class Item {public virtual function &update(int &$value):int {return $value;}}',
          reject='Method reference return requires a final non-overriding instance method')
    parameter_reject = 'Runtime 2 virtual and interface collection parameters require a published transport'
    for collection in ('vector<bool>', 'hash<byte,int>'):
        build(f'class Item {{public virtual function read({collection} $items):int {{return count($items);}}}}',
              reject=parameter_reject)
        build(f'interface Item {{public function read({collection} $items):int;}}', reject=parameter_reject)
    borrow_reject = 'Writable inline record parameters require a direct synchronous call with an eligible borrow origin'
    for collection in ('vector<int>', 'hash<int,string>'):
        build(f'class Item {{public virtual function read({collection} &$items):int {{return count($items);}}}}',
              reject=borrow_reject)
        build(f'interface Item {{public function read({collection} &$items):int;}}', reject=borrow_reject)
    result_reject = 'Runtime 2 virtual and interface collection results require a published transport'
    for collection in ('vector<bool>', 'hash<byte,int>'):
        build(f'class Item {{public virtual function list_items():{collection} {{$items {collection}; return $items;}}}}',
              reject=result_reject)
        build(f'interface Item {{public function list_items():{collection};}}', reject=result_reject)

    case('direct_borrows_and_erased_scalar_value', 'class Item {public ' + update + '''
        public function append(vector<int> &$items):void {$items[]=4;}
        public function values():hash<int,string> {return ["key"=>8];}
    }
    interface Reader {public function read(int $value):int;}
    class SourceReader implements Reader {
        public override function read(int $value):int {return $value+1;}
    }
    interface StaticUpdate {public static function update(int &$value):void;}
    class StaticItem implements StaticUpdate {
        public static function update(int &$value):void {$value=7;}
    }
    function read_value(Reader $reader):int {return $reader->read(3);}
    $item=new Item();$number=1;$item->update($number);
    $values vector<int>;$item->append($values);
    $map=$item->values();
    echo $number,":",$values[0],":",$map["key"],":",read_value(new SourceReader());
    StaticItem::update($number);echo ":",$number;
    ''', out='2:4:8:4:7')

    writable_slots = '''
        struct Guard {public function __destruct(){echo "G";}}
        class Base {
            public virtual function update(int &$value,int $previous):int {return 100;}
        }
        class Derived extends Base {
            public override function update(int &$alias,int $saved):int {
                $guard Guard;
                $alias+=2;
                if ($saved<0) {throw new Exception("virtual");}
                return $saved;
            }
        }
        interface Mutator {public function update(int &$value,int $previous):int;}
        class Concrete implements Mutator {
            public override function update(int &$alias,int $saved):int {
                $guard Guard;
                $alias+=4;
                if ($saved<0) {throw new Exception("interface");}
                return $saved;
            }
        }
        function through_base(Base $target,int &$value):int {
            $alias =& $value;
            return $target->update(previous:$value,value:$alias);
        }
        function through_interface(Mutator $target,int &$value):int {
            $alias =& $value;
            return $target->update(previous:$value,value:$alias);
        }
    '''
    case('erased_writable_int_reference', writable_slots + '''
        $number=3;
        $first=through_base(new Derived(),$number);echo "V",$first,":",$number,"|";
        $second=through_interface(new Concrete(),$number);echo "I",$second,":",$number;
    ''', out='GV3:5|GI5:9')
    case('erased_writable_int_reference_failure', writable_slots + '''
        $number=-1;
        try {through_base(new Derived(),$number);}
        catch (Exception $failure) {echo $failure->get_message(),":",$number,"|";}
        $number=-2;
        try {through_interface(new Concrete(),$number);}
        catch (Exception $failure) {echo $failure->get_message(),":",$number;}
    ''', out='Gvirtual:1|Ginterface:2')

    reference_values = {
        'float': ('1.5', '2.25', '3.75'),
        'bool': ('false', 'true', 'false'),
        'string': ('"original"',
                   '"virtual heap-backed text \\0tail abcdefghijklmnop"',
                   '"interface heap-backed text \\0tail abcdefghijklmnop"'),
        'byte': ('(byte)1', '(byte)17', '(byte)252'),
    }
    for scalar, (initial, virtual, interface) in reference_values.items():
        case(f'erased_writable_{scalar}_reference', f'''
            struct Guard {{public function __destruct(){{echo "G";}}}}
            class Base {{public virtual function update({scalar} &$value):void {{$value={initial};}}}}
            class Derived extends Base {{
                public override function update({scalar} &$alias):void {{
                    $guard Guard;
                    $alias={virtual};
                }}
            }}
            interface Slot {{public function update({scalar} &$value):void;}}
            class Concrete implements Slot {{
                public override function update({scalar} &$alias):void {{
                    $guard Guard;
                    $alias={interface};
                    throw new Exception("interface");
                }}
            }}
            function virtual_write(Base $target,{scalar} &$value):void {{
                $alias =& $value;
                $target->update(value:$alias);
            }}
            function interface_write(Slot $target,{scalar} &$value):void {{
                $alias =& $value;
                $target->update(value:$alias);
            }}
            $value {scalar}={initial};
            virtual_write(new Derived(),$value);echo $value==={virtual},"|";
            try {{interface_write(new Concrete(),$value);}}
            catch (Exception $failure) {{echo $failure->get_message(),":",$value==={interface};}}
        ''', out='Gtrue|Ginterface:true')

    snapshot_slots = '''
        struct Guard {public function __destruct(){echo "G";}}
        class Base {
            public virtual function read(vector<int> $input,int $marker):int {return 100;}
        }
        class Derived extends Base {
            public override function read(vector<int> $items,int $tag):int {
                $guard Guard;
                $first=$items[0];
                $items->clear();
                if ($tag<0) throw new Exception("virtual snapshot");
                return $first+$tag;
            }
        }
        interface Reader {public function read(vector<int> $input,int $marker):int;}
        class Concrete implements Reader {
            public override function read(vector<int> $items,int $tag):int {
                $guard Guard;
                $first=$items[0];
                $items->clear();
                if ($tag<0) throw new Exception("interface snapshot");
                return $first+$tag;
            }
        }
        function change(vector<int> &$original,int $tag):int {
            $original[0]=91;
            return $tag;
        }
        function virtual_read(Base $target,vector<int> &$items,int $tag):int {
            return $target->read(input:$items,marker:change($items,$tag));
        }
        function interface_read(Reader $target,vector<int> &$items,int $tag):int {
            return $target->read(input:$items,marker:change($items,$tag));
        }
    '''
    case('erased_integer_vector_snapshot', snapshot_slots + '''
        $original vector<int>=[5,8];
        $found=virtual_read(new Derived(),$original,7);
        echo $found,":",$original[0],":",count($original),"|";
        $original[0]=6;
        $found=interface_read(new Concrete(),$original,7);
        echo $found,":",$original[0],":",count($original);
    ''', out='G12:91:2|G13:91:2')
    case('erased_integer_vector_snapshot_failure', snapshot_slots + '''
        $original vector<int>=[5,8];
        try { virtual_read(new Derived(),$original,-1); }
        catch (Exception $failure) {echo $failure->get_message(),":",$original[0],":",count($original),"|";}
        try { interface_read(new Concrete(),$original,-1); }
        catch (Exception $failure) {echo $failure->get_message(),":",$original[0],":",count($original);}
    ''', out='Gvirtual snapshot:91:2|Ginterface snapshot:91:2')


    result_slots = '''
        class Base {
            public virtual function read(vector<int> $input,int $mode):vector<int> {return [100];}
        }
        class Derived extends Base {
            public override function read(vector<int> $items,int $state):vector<int> {
                if ($state === 0) $items->clear();
                try {return move($items);}
                finally {
                    echo "V";
                    if ($state<0) throw new Exception("virtual result");
                }
            }
        }
        interface Reader {public function read(vector<int> $input,int $mode):vector<int>;}
        class Concrete implements Reader {
            public override function read(vector<int> $items,int $state):vector<int> {
                $items[0]+=2;
                try {return move($items);}
                finally {
                    echo "I";
                    if ($state<0) throw new Exception("interface result");
                }
            }
        }
        function virtual_read(Base $target,const vector<int> &$items,int $mode):vector<int> {
            return $target->read(input:$items,mode:$mode);
        }
        function interface_read(Reader $target,const vector<int> &$items,int $mode):vector<int> {
            return $target->read(input:$items,mode:$mode);
        }
    '''
    case('erased_integer_vector_result', result_slots + '''
        $original vector<int>=[5,8];
        $found=virtual_read(new Derived(),$original,1);
        $found[0]=42;
        echo $found[0],":",$original[0],"|";
        $found=interface_read(new Concrete(),$original,1);
        echo $found[0],":",$original[0],"|";
        $found=virtual_read(new Derived(),$original,0);
        echo count($found),":",count($original);
    ''', out='V42:5|I7:5|V0:2')
    case('erased_integer_vector_result_failure', result_slots + '''
        $original vector<int>=[5,8];
        $found vector<int>=[42];
        try {$found=virtual_read(new Derived(),$original,-1);}
        catch (Exception $failure) {echo $failure->get_message(),":",$found[0],"|";}
        try {$found=interface_read(new Concrete(),$original,-1);}
        catch (Exception $failure) {echo $failure->get_message(),":",$found[0],":",$original[0];}
    ''', out='Vvirtual result:42|Iinterface result:42:5')


    text_snapshot_slots = (snapshot_slots.replace('vector<int>', 'vector<string>')
                           .replace('$first+$tag', 'strlen($first)+$tag')
                           .replace('$original[0]=91;', '$original[0]="later replacement";'))
    case('erased_text_vector_snapshot', text_snapshot_slots + '''
        $original vector<string>=["abcdefghijklmnopqrstuvwxyz\\0tail","second"];
        $found=virtual_read(new Derived(),$original,7);
        echo $found,":",$original[0],":",count($original),"|";
        $original[0]="012345678901234567890123456789";
        $found=interface_read(new Concrete(),$original,7);
        echo $found,":",$original[0],":",count($original);
    ''', out='G38:later replacement:2|G37:later replacement:2')

    text_result_slots = (result_slots.replace('vector<int>', 'vector<string>')
                         .replace('return [100];', 'return ["base"];')
                         .replace('$items[0]+=2;', '$items[0]=$items[0]." modified";'))
    text_setup = '''$original vector<string>=["abcdefghijklmnopqrstuvwxyz\\0tail","second"];'''
    case('erased_text_vector_result', text_result_slots + text_setup + '''
        $found=virtual_read(new Derived(),$original,1);
        $found[0]="replacement";
        echo $found[0],":",$original[0],"|";
        $found=interface_read(new Concrete(),$original,1);
        echo $found[0],":",$original[0],"|";
        $found=virtual_read(new Derived(),$original,0);
        echo count($found),":",count($original);
    ''', out='Vreplacement:abcdefghijklmnopqrstuvwxyz\0tail|'
                 'Iabcdefghijklmnopqrstuvwxyz\0tail modified:abcdefghijklmnopqrstuvwxyz\0tail|V0:2')
    case('erased_text_vector_result_failure', text_result_slots + text_setup + '''
        $found vector<string>=["preserved heap-backed destination abcdefghijklmnop"];
        try {$found=virtual_read(new Derived(),$original,-1);}
        catch (Exception $failure) {echo $failure->get_message(),":",$found[0],"|";}
        try {$found=interface_read(new Concrete(),$original,-1);}
        catch (Exception $failure) {echo $failure->get_message(),":",$found[0],":",$original[0];}
    ''', out='Vvirtual result:preserved heap-backed destination abcdefghijklmnop|'
                 'Iinterface result:preserved heap-backed destination abcdefghijklmnop:abcdefghijklmnopqrstuvwxyz\0tail')


    hash_snapshot_slots = snapshot_slots.replace('vector<int>', 'hash<int,string>').replace('[0]', '["key"]')
    case('erased_integer_hash_snapshot', hash_snapshot_slots + '''
        $original hash<int,string>=["key"=>5,"tail"=>8];
        $found=virtual_read(new Derived(),$original,7);
        echo $found,":",$original["key"],":",count($original),"|";
        $original["key"]=6;
        $found=interface_read(new Concrete(),$original,7);
        echo $found,":",$original["key"],":",count($original);
    ''', out='G12:91:2|G13:91:2')
    hash_result_slots = (result_slots.replace('vector<int>', 'hash<int,string>')
                         .replace('return [100];', 'return ["key"=>100];')
                         .replace('[0]', '["key"]'))
    hash_setup = '''$original hash<int,string>=["key"=>5,"tail"=>8];'''
    case('erased_integer_hash_result', hash_result_slots + hash_setup + '''
        $found=virtual_read(new Derived(),$original,1);
        $found["key"]=42;
        echo $found["key"],":",$original["key"],"|";
        $found=interface_read(new Concrete(),$original,1);
        echo $found["key"],":",$original["key"],"|";
        $found=virtual_read(new Derived(),$original,0);
        echo count($found),":",count($original);
    ''', out='V42:5|I7:5|V0:2')
    case('erased_integer_hash_result_failure', hash_result_slots + hash_setup + '''
        $found hash<int,string>=["key"=>42];
        try {$found=virtual_read(new Derived(),$original,-1);}
        catch (Exception $failure) {echo $failure->get_message(),":",$found["key"],"|";}
        try {$found=interface_read(new Concrete(),$original,-1);}
        catch (Exception $failure) {echo $failure->get_message(),":",$found["key"],":",$original["key"];}
    ''', out='Vvirtual result:42|Iinterface result:42:5')


    additional_shapes = [
        ('byte_vector', 'vector<byte>', '0', '(byte)4', '(byte)252', '4', '252'),
        ('float_vector', 'vector<float>', '0', '4.5', '8.25', '4.5', '8.25'),
        ('text_hash', 'hash<string,string>', '"a heap-backed key abcdefghijklmnop"',
         '"original heap-backed text abcdefghijklmnop"', '"replacement heap-backed text abcdefghijklmnop"',
         'original heap-backed text abcdefghijklmnop', 'replacement heap-backed text abcdefghijklmnop'),
        ('byte_value_hash', 'hash<byte,string>', '"a heap-backed key abcdefghijklmnop"', '(byte)4', '(byte)252', '4', '252'),
        ('integer_hash', 'hash<int,int>', '4', '5', '8', '5', '8'),
        ('byte_key_hash', 'hash<int,byte>', '(byte)4', '5', '8', '5', '8'),
        ('integer_key_hash', 'hash<string,int>', '4', '"original heap-backed text abcdefghijklmnop"',
         '"replacement heap-backed text abcdefghijklmnop"',
         'original heap-backed text abcdefghijklmnop', 'replacement heap-backed text abcdefghijklmnop'),
        ('text_record_vector', 'vector<Row>', '0', '$first', '$second',
         '4:original heap-backed row text abcdefghijklmnop', '8:replacement heap-backed row text abcdefghijklmnop'),
    ]
    for name, collection, key, initial, changed, expected_initial, expected_changed in additional_shapes:
        declarations = ''
        setup = ''
        field = f'(string)$items[{key}]'
        assign = f'$items[{key}]={changed};'
        if name == 'text_record_vector':
            declarations = 'struct Row {public int $n; public string $text;}'
            setup = '$first Row; $first->n=4; $first->text="original heap-backed row text abcdefghijklmnop";'
            field = '(string)$items[0]->n.":".$items[0]->text'
            assign = ('$second Row; $second->n=8; $second->text="replacement heap-backed row text abcdefghijklmnop"; '
                      '$items[0]=$second;')
        init = f'[{key}=>{initial}]' if collection.startswith('hash') else f'[{initial}]'
        transported = (result_slots.replace('vector<int>', collection)
                       .replace('return [100];', f'$empty {collection}; return move($empty);')
                       .replace('$items[0]+=2;', assign))
        display = f'function describe(const {collection} &$items):string {{return {field};}}'
        case(f'erased_{name}_transport', declarations + transported + display + setup + f'''
            $original {collection}={init};
            $found=virtual_read(new Derived(),$original,1);
            echo describe($found),"|";
            $found=interface_read(new Concrete(),$original,1);
            echo describe($found),":",describe($original),"|";
            try {{$found=virtual_read(new Derived(),$original,-1);}}
            catch (Exception $failure) {{echo $failure->get_message(),":",describe($found),"|";}}
            try {{$found=interface_read(new Concrete(),$original,-1);}}
            catch (Exception $failure) {{echo $failure->get_message(),":",describe($found),":",describe($original);}}
        ''', out=(f'V{expected_initial}|I{expected_changed}:{expected_initial}|'
                   f'Vvirtual result:{expected_changed}|Iinterface result:{expected_changed}:{expected_initial}'))


def private_unique(case, build, module, app):
    """Qualify private payload borrows and rollback across source units."""
    case('unique_private_fieldless','''
        struct Empty {public function __destruct(){echo "D";}}
        $value unique<Empty>=new Empty();echo "E";
    ''',out='ED')
    before = module.copy()
    provider = app/'private_unique_provider.phs'
    module.update(entry='main.phs',sources=['main.phs',provider.name])
    try:
        provider.write_text('''
            struct S {
                public int $x=8;
                public function __construct(int $x){$this->x=$x;}
                public function score(int $n):int{return $this->x+$n;}
                public function __destruct(){echo "D",$this->x;}
            }
        ''')
        case('unique_private_one','$a unique<S>; $a=new S(7);echo 9,10;',out='910D7')
        case('unique_private_moves','''
            $a unique<S>; $a=new S(7);echo $a->score(2);
            $b=move($a);$b=move($b);echo $b->score(3);
        ''',out='910D7')
        case('unique_private_default','''
            function effect():int{echo "E";return 1;}
            $a unique<S>;if(cli_argc()>1){$a=new S(7);}echo $a->score(effect());
        ''',1,'','ownership_empty_access\n')
        case('unique_private_reinitialized','''
            $a unique<S>=new S(4);$b=move($a);$a=new S(7);echo $a->x,$b->x;
        ''',out='74D4D7')
        build('$a unique<S>=new S(7);$b unique<S>=$a;',reject='Cannot copy a local of type unique<S>')
        build('''
            function invalidate(unique<S> &$p):int {$v=move($p);return $v->x;}
            $a unique<S>=new S(8);echo $a->score(invalidate($a));
        ''',reject='Argument may invalidate the unique method receiver')
        case('unique_boundary_consume','''
            function consume(unique<S> $p):int{return $p->x;}
            $a unique<S>=new S(7);echo consume(move($a)),"|",isset($a);
        ''',out='D77|false')
        case('unique_boundary_return','''
            function make():unique<S>{return new S(7);}
            function relay(unique<S> $p):unique<S>{try{return move($p);}finally{echo "F";}}
            $a=make();$b=relay(move($a));echo isset($a),"|",$b->score(2);
        ''',out='Ffalse|9D7')
        case('unique_boundary_late_failure','''
            function consume(unique<S> $p,int $x):int{return $p->x+$x;}
            function later(int $d):int{echo "L";return 1/$d;}
            $a unique<S>=new S(4);
            try {consume(move($a),later(0));} finally {echo "|",isset($a);}
        ''',1,'LD4|false','division_by_zero\n')
        case('unique_boundary_cancelled_return','''
            function cancel():unique<S>{try{return new S(6);}finally{echo "F";throw new Exception("cancel");}}
            try {$owner=cancel();}catch(Exception $failure){echo "|",$failure->get_message();}
        ''',out='FD6|cancel')
        provider.write_text('''
            struct S {
                public string $a="abcdefghijklmnopqrstuvwxyz";
                public string $b="012345678901234567890123456789";
                public int $x;
                public function __construct(int $x,int $denominator){$this->x=$x;echo 1/$denominator;}
                public function __destruct(){echo "D",$this->x;}
            }
        ''')
        program = '$a unique<S>=new S(8,1); try{$a=new S(9,N);}finally{echo "F",$a->x,$a->a;}'
        case('unique_private_replace',program.replace('N','1'),out='11D8F9'+LONG+'D9')
        case('unique_private_constructor_failure',program.replace('N','0'),1,'1F8'+LONG+'D8','division_by_zero\n')
    finally:
        provider.unlink()
        module.clear()
        module.update(before)


def owner_descriptors(case, module, app):
    provider = app/'owner_descriptor_types.phs'
    provider.write_text('''
        interface Readable {public function read():int;}
        interface Marked {public function mark():int;}
        class Base {
            public int $id=5;
            public virtual function score():int {return $this->id;}
            public function __destruct(){echo "D",$this->id;}
        }
        class Left extends Base implements Readable, Marked {
            public override function score():int {return 1;}
            public override function read():int {return 11;}
            public override function mark():int {return 21;}
        }
        class Right extends Base implements Readable {
            public override function score():int {return 2;}
            public override function read():int {return 12;}
        }
        function choose(bool $left):Readable {if($left){return new Left();}return new Right();}
    ''')
    old = module.copy()
    try:
        module.update(entry='main.phs',sources=['main.phs',provider.name])
        case('owner_descriptor_dispatch','''
            $left=choose(true);$right=choose(false);$empty ?Readable=null;
            echo $left->read(),"|",$right->read(),"|",$left instanceof Left,"|",$right instanceof Left,"|",$empty instanceof Left;
            $mark=object_cast($left,Marked::class);$base=object_cast($left,Base::class);$same=object_cast($mark,Readable::class);
            echo "|",$mark->mark(),"|",$base->score(),"|",$same===$left;
        ''',out='11|12|true|false|false|21|1|trueD5D5')
        case('owner_descriptor_mismatch','''
            $right=choose(false);
            try {$wrong=object_cast($right,Marked::class);}finally {echo "F|",$right->read();}
        ''',1,'F|12D5','invalid_object_cast\n')
        case('owner_closure_word_result','''
            $value=choose(true);
            $read=function() use($value):int{return $value->read();};
            $value=choose(false);echo $read(),"|",$value->read();
        ''',out='11|12D5D5')
    finally:
        provider.unlink()
        module.clear()
        module.update(old)


def optional_records(case, verify_ir, inject):
    item = '''
        struct Item {public string $v="abcdefghijklmnopqrstuvwxyz";public function __destruct(){echo "Z";}}
        class Box {public ?Item $v;public function __destruct(){echo "P";}}
    '''
    case('empty_item',item+'$a=new Box();try{echo $a->v->v;}finally{echo "F";}',
         1,'FP','carrier_no_value\n')
    case('cleared_item',item+'$i Item;$a=new Box();$a->v=$i;$a->v=null;',out='ZPZ')
    case('self_item',item+'$i Item;$a=new Box();$a->v=$i;$a->v=$a->v;',out='ZPZZ')
    case('published_item',item+'$i Item;$a=new Box();$a->v=$i;echo $a->v->v;',out=LONG+'PZZ')
    for limit, output in [(1,''),(2,'Z'),(3,'PZ')]:
        verify_ir('published_item',1,output,'allocation_failed\n',lambda ir: inject(ir,limit))
    case('checked_item','''
        struct Entry {public int $n=7;}
        function make(bool $present):?Entry{if($present){$x Entry;return $x;}return null;}
        function take_slot(?Entry $s):void{echo $s->n;}
        $x=make(false);echo isset($x);$x=make(true);take_slot($x);echo isset($x);
    ''',out='false7true')
    case('shared_item','''
        class Child{public function __destruct(){echo "Z";}}
        struct R{public Child $c;public function __destruct(){echo "N";}}
        class C{public ?R $v;}
        $y R;$y->c=new Child();$o=new C();$o->v=$y;
    ''',out='NNZ')
    case('returned_item','''
        struct R{public string $n="abcdefghijklmnopqrstuvwxyz";}
        function some():?R{$r R;return $r;}$v=some();echo $v->n;
    ''',out=LONG)


def static_casts(case):
    classes='''
        class ParentRecord{public int $n=4;}
        class ChildRecord extends ParentRecord{public function __destruct(){echo "D";}}
        function selected(?ChildRecord $x):?ChildRecord {echo "S";return $x;}
        function require_parent(?ChildRecord $x):ParentRecord {
            return object_cast(selected($x),ParentRecord::class);
        }
    '''
    case('owner_known_cast',classes+'''
        $a=new ChildRecord(); $b=require_parent($a); $b->n=9;
        echo $a->n,selected($a) instanceof ParentRecord,selected(null) instanceof ParentRecord;
    ''',out='S9StrueSfalseD')
    case('owner_failed_cast',classes+'''
        $b=require_parent(new ChildRecord());
        try{$b=require_parent(null);}finally{echo $b->n;}
    ''',1,'SS4D','invalid_object_cast\n')


def restricted_unions(case):
    pair='''
        struct Pair {public int $x=1;public int $y=2;}
        union Choice {public byte $b; public int $n; public Pair $pair;}
    '''
    case('union_layout',pair+'''
        function relay(Choice $v):Choice {return $v;}
        $v Choice;$p Pair;$v->pair=$p;$copy=relay($v);$v->b=(byte)255;
        echo $copy->pair->x,$copy->pair->y,(int)$v->b;
        echo layout_sizeof(Choice),layout_alignof(Choice),layout_offsetof(Choice,n),
             layout_offsetof(Choice,pair),layout_field_sizeof(Choice,b),layout_field_sizeof(Choice,pair);
    ''',out='1225524888116')
    case('union_empty',pair+'struct Frame{public Choice $v;} $f Frame;echo $f->v->n;',1,'','inactive_union_member\n')
    case('union_inactive',pair+'$v Choice;$v->n=9;try{$v->pair->x=1;}finally{echo $v->n;}',
         1,'9','inactive_union_member\n')
    case('union_rollback',pair+'$v Choice;$v->n=9;$n=255+cli_argc();try{$v->b=(byte)$n;}finally{echo $v->n;}',
         1,'9','integer_cast_out_of_range\n')
