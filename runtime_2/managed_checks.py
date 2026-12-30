"""Dense ownership and atomic range oracles for the isolated Runtime 2 compiler."""
from pathlib import Path

LONG = 'abcdefghijklmnopqrstuvwxyz'
FAILURE = 'allocation_failed\n'

def qualify(build, root):
    package = root/'compiler/generated/text.json'
    data = package.read_bytes()
    try:
        package.unlink()
        for source in ('$b buffer<string>;echo 1;',
                       'struct B {public buffer<string,2> $items;} $v B;echo 42;',
                       'function f(const buffer<string> &$b):int{return 1;} echo 2;'):
            build(source, reject='Missing or damaged canonical-string')
    finally:
        package.write_bytes(data)
    build('struct B {public buffer<buffer<byte,2040,64>> $items;} $v B;echo 42;',reject='Inline buffer exceeds local storage budget')

def values(case, verify_ir, inject):
    case('managed_empty','''
        $a buffer<string>; $b buffer<string,2>; $c buffer<string,2,64>; $d buffer<string,0,64>;
        echo $a->initialized_count();echo $b->capacity();echo $c->capacity();echo $d->capacity();
    ''',out='0220')
    case('managed_limit','$b buffer<string,0,64>; $b->grow_to(384307168202282326);',
         1,'','buffer_capacity_out_of_range\n')
    case('managed_values','''
        function snapshot(const buffer<string,2> &$b):buffer<string,2> {return $b;}
        function update(buffer<string,2> &$b):void {$b->replace_initialized(0,"bye");}
        function consume(buffer<string,2> $b):string {update($b);return $b->read_initialized(0);}
        $b buffer<string,2>; $s="abcdefghijklmnopqrstuvwxyz";
        $b->construct_next($s);$b->construct_next($b->read_initialized(0));
        $s="gone";$b->grow_to(8);$a=snapshot($b);$c=move($b);
        echo consume($c);echo $c->read_initialized(0);$c->truncate(1);echo $c->initialized_count();
        $c->clear();echo $c->capacity();$c->reset();echo $c->capacity();echo $a->read_initialized(1);
    ''',out='bye'+LONG+'182'+LONG)
    case('managed_fields','''
        struct Box {public buffer<string,2> $data;}
        class Holder {public buffer<string,2,64> $data;}
        $b Box;$b->data->construct_next("abcdefghijklmnopqrstuvwxyz");$c=$b;
        $b->data->clear();$h=new Holder();$h->data->construct_next($c->data->read_initialized(0));
        $h->data->grow_to(4);echo $h->data->read_initialized(0);
    ''',out=LONG)
    case('managed_replace','''
        $b buffer<string,2>; $b->construct_next("old");
        try{$b->replace_initialized(0,"abcdefghijklmnopqrstuvwxyz");}
        finally{echo $b->read_initialized(0);}
    ''',out=LONG)
    verify_ir('managed_replace',1,'old',FAILURE,lambda ir:inject(ir,1))
    case('managed_rollback','''
        $b buffer<string,2,64>;
        try {
            $b->construct_next("abcdefghijklmnopqrstuvwxyz");
            $b->construct_next("abcdefghijklmnopqrstuvwxyz");
            $b->grow_to(8);
            $a=$b;
        } finally {echo $b->initialized_count();echo $b->capacity();}
    ''',out='28')
    for nth, out in enumerate(('02','12','22','28','28'),1):
        verify_ir('managed_rollback',1,out,FAILURE,lambda ir:inject(ir,nth))
    verify_ir('managed_rollback',0,'28','',lambda ir:inject(ir,6))
    print('Managed element checkpoints passed',flush=True)

def ranges(case, verify_ir, inject):
    # Three payload allocations in the application set up the owner. Literal
    # acquisition in the other IR module is deliberately outside this count.
    program = '''
        $b buffer<string,4,64>;
        $b->construct_next("abcdefghijklmnopqrstuvA");
        $b->construct_next("abcdefghijklmnopqrstuvB");
        $b->construct_next("abcdefghijklmnopqrstuvC");
        try { $b->grow_and_copy_from(MINIMUM,1,$b,0,3); }
        finally {
            echo $b->capacity();echo $b->initialized_count();
            for($i=0;$i<$b->initialized_count();$i++) {
                $s=$b->read_initialized($i);echo (int)$s[22];
            }
        }
    '''
    for minimum, cost in [(4,3),(8,4)]:
        name = 'managed_overlap'+str(minimum)
        expected = str(minimum)+'465656667'
        case(name,program.replace('MINIMUM',str(minimum)),out=expected)
        for nth in range(1,cost+1):
            verify_ir(name,1,'43656667',FAILURE,lambda ir:probe(ir,inject,nth,cost))
        verify_ir(name,0,expected,'',lambda ir:probe(ir,inject,0,cost))

    # A heap-backed owner and three overwritten slots also exercise the
    # dynamic scratch path (72 bytes) and rollback of its partial prefix.
    heap = program.replace('buffer<string,4,64>;', 'buffer<string>; $b->grow_to(4);')
    heap = heap.replace('MINIMUM,1', '4,0')
    case('managed_scratch',heap,out='43656667')
    for nth in range(5):
        verify_ir('managed_scratch',int(bool(nth)),'43656667',FAILURE if nth else '',
                  lambda ir:probe(ir,inject,nth,4,setup=4))

    case('managed_range','''
        $b buffer<string,4>; $b->construct_next("a");$b->construct_next("b");
        $b->construct_next("c");$b->construct_next("d");
        $b->copy_from(0,$b,1,3);
        $b->copy_from(1,$b,1,2);
        $b->grow_and_copy_from(8,4,$b,4,0);
        $b->copy_from(4,$b,0,4);
        for($i=0;$i<8;$i++){echo $b->read_initialized($i);}
        $b->grow_and_copy_from(12,1,$b,3,2);
        for($i=0;$i<8;$i++){echo $b->read_initialized($i);}
    ''',out='bcddbcdd'+'bdbdbcdd')
    case('managed_distinct','''
        $b buffer<string>; $a buffer<string>; $a->grow_to(1);
        $a->construct_next("abcdefghijklmnopqrstuvwxyz");
        $b->grow_and_copy_from(1,0,$a,0,1);$a->reset();
        echo $b->read_initialized(0);
    ''',out=LONG)
    case('managed_full','$b buffer<string,1>;$b->construct_next("x");$b->copy_from(1,$b,0,1);',
         1,'','buffer_full\n')
    case('managed_bounds','$b buffer<string>; $b->grow_and_copy_from(-1,0,$b,1,0);',
         1,'','buffer_index_out_of_range\n')
    case('managed_zero','$b buffer<string>; $b->grow_and_copy_from(4,0,$b,0,0);echo $b->capacity();',out='4')

def probe(ir, inject, nth, cost, setup=3):
    """Check at the end of the range operation, before any reads in finally."""
    import re
    ir = inject(ir,setup+nth if nth else 0)
    pattern = r'^(  %[^ ]+ = call i1 @[^ ]+\.range\(ptr (%\w+),.*)$'
    def check(match):
        owner = match[2]
        view = match[1].split("call i1 ")[1].split(".range(")[0]+".view"
        return f'''  %before = call {{ptr,i64,i64}} {view}(ptr {owner})
  %prior = extractvalue {{ptr,i64,i64}} %before, 0
{match[1]}
  %after = call {{ptr,i64,i64}} {view}(ptr {owner})
  %now = extractvalue {{ptr,i64,i64}} %after, 0
  %same = icmp eq ptr %now, %prior
  %audit.addr = or i1 %same, {"false" if nth else "true"}
  %actual = load i64, ptr @calls
  %expected = icmp eq i64 %actual, {setup+(nth or cost)}
  %verified = and i1 %expected, %audit.addr
  br i1 %verified, label %accepted, label %broken
broken:
  call void @llvm.trap()
  unreachable
accepted:'''
    ir, count = re.subn(pattern,check,ir,flags=re.M)
    assert count==1
    return ir+'\ndeclare void @llvm.trap()\n'

def packages(check, build, save, work, module):
    import json
    folder = work/'managed_lib'
    folder.mkdir()
    save(folder/'module.json',dict(name='owner',kind='library',sources=['lib.phs'],general_api=True))
    body = folder/'lib.phs'
    body.write_text('''export function build_text(int $n):string {
        $b buffer<string,2>;
        $b->construct_next("abcdefghijklmnopqrstuvwxyz");
        $b->grow_and_copy_from(4,1,$b,0,1);
        return $b->read_initialized($n);
    }''')
    publication = build('', 'managed_archive',folder)
    services = json.loads(Path(publication['interface']).read_text())['services']
    assert {'canonical-string','buffer-element:string','buffer-ranges'} <= set(services), services
    client = 'echo build_text(1); echo build_text(2);'
    failure = 'buffer_index_out_of_range\n'
    for path in ('../managed_archive/bin','../managed_lib'):
        module['dependencies'] = {'owner':{'path':path}}
        check(client,1,LONG,failure,name='managed_client')
    warm = check(client,1,LONG,failure,name='managed_client')
    assert not warm['linked'] and not warm['compiled']
    body.write_text(body.read_text().replace(LONG,'changed'))
    edited = check(client,1,'changed',failure,name='managed_client')
    assert edited['linked']
    clean = check(client,1,'changed',failure,name='managed_clean')
    assert Path(edited['executable']).read_bytes() == Path(clean['executable']).read_bytes()
    module.pop('dependencies')
