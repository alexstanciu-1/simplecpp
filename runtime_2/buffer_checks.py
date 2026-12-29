"""Dense byte storage with the standalone fundamentals catalog only."""
from pathlib import Path


def buffers(case, build, verify_ir, inject):
    index = 'buffer_index_out_of_range\n'
    full = 'buffer_full\n'
    capacity = 'buffer_capacity_out_of_range\n'
    alloc = 'allocation_failed\n'
    div = 'division_by_zero\n'
    example = '''
        $b buffer<byte,23,64>;
        echo $b->capacity();
        $b->construct_next((byte)255);
        $b->grow_to(44);
        $b->construct_next((byte)0);
        $b->replace_initialized(1,(byte)128);
        echo (int)$b->read_initialized(0);
        echo (int)$b->read_initialized(1);
        $b->truncate(1);
        echo $b->initialized_count();
        $b->clear();
        echo $b->capacity();
        $b->reset();
        echo $b->capacity();
    '''
    case('inline_bytes', example, out='2325512814423')
    for width in (32,64):
        case('large_inline'+str(width),example.replace('23,64',f'128,{width}').replace('(44)','(256)'),
             out='1282551281256128')
    case('owner_limit','$b buffer<byte,2039,64>;echo $b->capacity();',out='2039')
    build('$b buffer<byte,2040,64>;echo $b->capacity();',reject='Inline buffer exceeds local storage budget')
    case('nested_empty','$b buffer<buffer<byte>>;echo $b->capacity();',out='0')
    case('nested_inline_empty','$b buffer<buffer<byte,4>>;echo $b->capacity();',out='0')
    build('$b buffer<buffer<byte,2040,64>>;',reject='Inline buffer exceeds local storage budget')
    case('empty','$b buffer<byte>; $a buffer<byte,0,64>;echo $a->capacity();echo $b->capacity();',out='00')
    case('full','$b buffer<byte>;try{$b->construct_next((byte)1);}finally{echo $b->initialized_count();}',1,'0',full)
    verify_ir('full',1,'0',alloc,lambda ir: inject(ir,1))
    case('bad_capacity','$b buffer<byte>; $b->grow_to(4294967296);',1,'',capacity)
    case('negative_capacity','$b buffer<byte,0,64>; $b->grow_to(-1);',1,'',capacity)
    case('bad_truncate','$b buffer<byte>; $b->truncate(-1);',1,'','buffer_truncate_out_of_range\n')
    case('bad_read','$b buffer<byte,1>;echo (int)$b->read_initialized(0);',1,'',index)
    case('bad_replace','$b buffer<byte,1>; $b->replace_initialized(-1,(byte)9);',1,'',index)
    case('replace_error','$b buffer<byte>;try{$b->truncate(1);}finally{$b->construct_next((byte)0);}',1,'',full)
    case('spill','''
        $b buffer<byte,2>; $b->construct_next((byte)9);
        try {$b->grow_to(32);$b->grow_to(64);}
        finally {echo $b->capacity();echo (int)$b->read_initialized(0);}
    ''',out='649')
    for nth, out in [(1,'29'),(2,'329')]:
        verify_ir('spill',1,out,alloc,lambda ir: inject(ir,nth))
    print('Dense byte checkpoint 1 passed',flush=True)
    case('byte_bytes','''
struct Bytes {
    private buffer<byte,23,64> $storage;
    public function setup(int $space):void {
        $this->storage->construct_next((byte)7);
        $this->storage->grow_to($space);
        $this->storage->construct_next((byte)0);
    }
    public function at(int $index):int {
        return (int)$this->storage->read_initialized($index);
    }
    public function put():void { $this->storage->replace_initialized(0, (byte)8); }
}
function transferred(int $space):Bytes {
    $bytes Bytes;
    $bytes->setup($space);
    return move($bytes);
}
function exercise(int $space, int $index):void {
    $bytes = transferred($space);
    $snapshot = $bytes;
    $bytes->put();
    echo $snapshot->at(0);
    echo $bytes->at(0);
    echo $snapshot->at($index);
}
exercise(23, 1);
exercise(64, 1);
return 0;
''',out='780780')
    case('byte_more','''
$b buffer<byte,2>; $b->grow_to(8);$b->construct_next((byte)22); $a=$b; $c=move($b);echo $c->capacity();echo (int)$a->read_initialized(0);
''',out='822')
    case('byte_value','''
function consume(buffer<byte,2> $b):int {$b->replace_initialized(0,(byte)9);return (int)$b->read_initialized(0);}
$b buffer<byte,2>;$b->grow_to(44);$b->construct_next((byte)8);echo consume($b);echo (int)$b->read_initialized(0);
''',out='98')
    case('byte_borrow','''
function snapshot(const buffer<byte,2> &$b):buffer<byte,2> {return $b;}
$b buffer<byte,2>; $b->grow_to(44); $b->construct_next((byte)8); $a=snapshot($b);$b->reset();echo (int)$a->read_initialized(0);
''',out='8')
    case('byte_ref','''
function change(buffer<byte,2> &$b):void {$b->grow_to(44);$b->construct_next((byte)8);}
$b buffer<byte,2>;change($b);echo (int)$b->read_initialized(0);
''',out='8')
    case('byte_direct','''
function make(int $n):buffer<byte,2> {$b buffer<byte,2>; $b->grow_to($n);$b->construct_next((byte)8);return move($b);}
$b=make(32);echo $b->capacity();
''',out='32')
    case('byte_partial','''
class Box {public buffer<byte,2> $data;public function __construct(int $n){$this->data->grow_to(44);echo 4/$n;}public function __destruct(){echo 7;}}
$b=new Box(0);
''',1,'',div)
    case('byte_cancel','''
function make(int $n):buffer<byte,2> {$b buffer<byte,2>; $b->grow_to(44);try{return move($b);}finally{echo 9/$n;}}
$b=make(0);echo 4;
''',1,'',div)
    case('byte_rcancel','''
struct Data {public buffer<byte,2> $data;}
function produce(int $k):Data {$d Data; $d->data->grow_to(44); $d->data->construct_next((byte)77);try{return move($d);}finally{echo 9/$k;}}
$d=produce(0); echo $d->data->capacity();echo (int)$d->data->read_initialized(0);
''',1,'',div)
    print('Dense byte checkpoint 2 passed',flush=True)
    case('byte_ranges','''
$b buffer<byte,3,64>; $a buffer<byte,3,64>;
$b->construct_next((byte)255);$b->construct_next((byte)0);$b->construct_next((byte)128);
$a->copy_from(0,$b,0,3); echo $a->compare_range(0,$b,0,3);
$b->grow_and_copy_from(8,1,$b,0,3); echo $b->compare_range(1,$a,0,3);
echo $a->compare_range(0,$b,3,1); echo $a->compare_range(2,$b,1,1);
$b->copy_from(0,$b,1,3); echo $b->compare_range(0,$a,0,3);echo $b->initialized_count();
$b->grow_and_copy_from(16,4,$b,4,0);echo $b->capacity();
''',out='001-10416')
    case('shared_inline_range_peer','''
function copy_inline<T>(buffer<T,3> &$target, const buffer<T,3> &$source, int $at, int $count):void {
    $target->copy_from($at,$source,0,$count);
}
$source buffer<string,3>;
$source->construct_next("first heap-backed text");
$source->construct_next("second heap-backed text");
$source->construct_next("third heap-backed text");
$target buffer<string,3>;
copy_inline<string>($target,$source,0,3);
copy_inline<string>($target,$target,1,2);
$source->reset();
echo $target->read_initialized(0),"|",$target->read_initialized(1),"|",$target->read_initialized(2);
''',out='first heap-backed text|first heap-backed text|second heap-backed text')
    case('byte_args','''
function change(buffer<byte,2> &$b):int {$b->grow_to(32);echo 4;return 0;}
$b buffer<byte,2>;$b->construct_next((byte)99);$b->copy_from(1,$b,change($b),1);echo (int)$b->read_initialized(1);
''',out='499')
    case('append_loop','''
function run(int $n):int {
    $b buffer<byte,23,64>;
    $b->grow_to($n);
    for($i=0;$i<$n;$i++) {$b->construct_next((byte)($i & 255));}
    $b->grow_and_copy_from($n*2,$n,$b,0,$n);
    $sum=0;
    for($i=0;$i<$n*2;$i++) {$sum+=(int)$b->read_initialized($i);}
    return $sum;
}
echo run(0);echo run(3);echo run(32);
''',out='06992')
    case('bad_overlap','$b buffer<byte>; $b->copy_from(0,$b,1,0);',1,'',index)
    case('bad_compare','$b buffer<byte>; echo $b->compare_range(1,$b,1,0);',1,'',index)
    case('empty_compare','$b buffer<byte>; echo $b->compare_range(0,$b,0,0);',out='0')
    prefix = '$b buffer<byte,1>; $b->construct_next((byte)42);'
    case('bad_length',prefix+'$b->copy_from(1,$b,0,9223372036854775807);',1,'',index)
    case('range_full',prefix+'$b->copy_from(1,$b,0,1);',1,'',full)
    case('range_order',prefix+'$b->grow_and_copy_from(-1,2,$b,0,0);',1,'',index)
    case('range_limit',prefix+'$b->grow_and_copy_from(4294967296,1,$b,0,0);',1,'',capacity)
    case('atomic',prefix+'''
        try {$b->grow_and_copy_from(32,1,$b,0,1);}
        finally {echo $b->capacity();echo $b->initialized_count();echo (int)$b->read_initialized(0);}
    ''',out='32242')
    verify_ir('atomic',1,'1142',alloc,lambda ir: inject(ir,1))
    case('acquire',prefix+'''
        $b->grow_and_copy_from(8,1,$b,0,1);
        $a buffer<byte,1>; $a->construct_next((byte)3);
        try {$a=$b;}finally{echo (int)$a->read_initialized(0);}
    ''',out='42')
    verify_ir('acquire',1,'3',alloc,lambda ir: inject(ir,2))


def packages(check, build, save, work, module):
    folder = work/'byte_lib'
    folder.mkdir()
    save(folder/'module.json',dict(name='store',kind='library',sources=['store.phs'],general_api=True))
    body = folder/'store.phs'
    body.write_text('''export function pick(int $n):int {
        $b buffer<byte,23,64>;
        $b->construct_next((byte)41);
        $b->construct_next((byte)0);
        $b->grow_and_copy_from(48,1,$b,0,2);
        return (int)$b->read_initialized($n);
    }''')
    build('', 'byte_archive',folder)
    client = 'echo pick(1); echo pick(3);'
    for path in ('../byte_archive/bin','../byte_lib'):
        module['dependencies'] = {'store':{'path':path}}
        check(client,1,'41','buffer_index_out_of_range\n',name='byte_client')
    body.write_text(body.read_text().replace('41','42'))
    edited = check(client,1,'42','buffer_index_out_of_range\n',name='byte_client')
    assert edited['linked']
    clean = check(client,1,'42','buffer_index_out_of_range\n',name='byte_clean')
    assert Path(edited['executable']).read_bytes() == Path(clean['executable']).read_bytes()
    module.pop('dependencies')
