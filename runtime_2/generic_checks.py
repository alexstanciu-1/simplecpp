"""Private descriptor ABI, exact slots, forwarding and failure ownership."""
import re
from managed_checks import LONG, FAILURE

def bodies(work, name, count, *, ordinary=()):
    ir = ''.join(p.read_text() for p in (work/name/'gen').glob('llvm-*.ll'))
    definitions = re.findall(r'^define i64 @fn_g\.([^ (]+)', ir, re.M)
    assert len(definitions) == len(set(definitions)) == count, definitions
    other = re.findall(r'^define [^@\n]+@fn_(?!g\.|runtime_hash_next_index\()([^ (]+)', ir, re.M)
    assert sorted(other) == sorted(ordinary), other
    return ir

def projections(case, verify_ir, inject, work):
    case('scalar_widths','''
        $a buffer<int,2>; $a->construct_next(529); $a->grow_to(4);
        $a->copy_from(1,$a,0,1); $b=$a; $a->replace_initialized(1,1);
        echo $b->read_initialized(1); echo $a->read_initialized(1);
        $c buffer<float,2>; $c->construct_next(15.75); echo (int)$c->read_initialized(0);
        $v buffer<bool,2>; $v->construct_next(true); if($v->read_initialized(0)){echo 1;}
        $s buffer<byte,2>; $s->construct_next((byte)255);echo (int)$s->read_initialized(0);
    ''',out='5291151255')
    verify_ir('scalar_widths',1,'',FAILURE,lambda ir:inject(ir,1))
    case('shared_whole','''
        function ident<T>(T $x):T {return $x;}
        function ignore<T>(const T &$x):int {return 1;}
        function useit<T>(T $x, T $y):T {$b T=$x; $b=$y;return $b;}
        $a="ab";echo ignore<string>($a);echo ident<string>($a);echo (int)ident<byte>((byte)255);
        echo (int)ident<float>(15.75); if(ident<bool>(true)){echo ident<int>(529);}
        echo useit<string>("abc","def");
    ''',out='1ab25515529def')
    ir=bodies(work,'shared_whole',3)
    assert 'define i64 @fn_g.ignore(ptr %p0, ptr %out)' in ir
    case('shared_relay','''
        function pick<A,B,C>(A $a,B $b,C $c):C{return $c;}
        function via<A,B,C>(A $a,B $b,C $c):A{return pick<B,C,A>($b,$c,$a);}
        echo via<string,byte,int>("abcdefghijklmnopqrstuvwxyz",(byte)1,23);
    ''',out=LONG)
    bodies(work,'shared_relay',2)
    verify_ir('shared_relay',1,'',FAILURE,lambda ir:inject(ir,2))

def dense(case, verify_ir, inject, work, root):
    case('permutations',(root/'permutations.phs').read_text()+'''
        $p Pair<byte,string>; $c buffer<int>;
        $p->left->grow_to(1); $p->left->construct_next((byte)2);
        $p->right->grow_to(1); $p->right->construct_next("abc");
        $c->grow_to(1); $c->construct_next(1);
        $p->relay<int>($c,(byte)255,"abcdefghijklmnopqrstuvwxyz",529);
        echo (int)$p->left->read_initialized(0); echo $p->right->read_initialized(0); echo $c->read_initialized(0);
        $a buffer<string>; $b buffer<int>;
        reorder<string,int,int>($a,$b,$c);
        $a->construct_next("first"); $b->construct_next(42);
        foo<string,int>($a,$b,"last",824);
        echo $a->read_initialized(0); echo $b->read_initialized(0);
        finish<string,int,int>($a,$b,$c); echo $a->initialized_count(); echo $c->capacity();
    ''',out='255'+LONG+'529last824011')
    bodies(work,'permutations',11)
    case('inline_shared','''
        function fill<T>(buffer<T,2,64> &$a,T $x):T {
            $a->construct_next($x); $a->grow_to(6); $a->construct_next($x);
            $a->truncate(1);return $a->read_initialized(0);
        }
        $b buffer<string,2,64>; echo fill<string>($b,"abcdefghijklmnopqrstuvwxyz");
        $c buffer<int,2,64>; echo fill<int>($c,529);
        $v buffer<byte,2,64>;echo (int)fill<byte>($v,(byte)255);
        $d buffer<bool,2,64>;if(fill<bool>($d,true)){echo 1;}
        $e buffer<float,2,64>;echo (int)fill<float>($e,12.5);
    ''',out=LONG+'529255112')
    bodies(work,'inline_shared',1)
    case('range_shared','''
        function duplicate<T>(buffer<T,2> &$b):void {
            $b->grow_and_copy_from(5,1,$b,0,2);$b->copy_from(0,$b,1,2);
        }
        $a buffer<string,2>; $a->construct_next("abcdefghijklmnopqrstuvwxyz");$a->construct_next("abc");
        duplicate<string>($a);echo $a->read_initialized(0); echo $a->read_initialized(1);echo $a->read_initialized(2);
        $b buffer<int,2>; $b->construct_next(529);$b->construct_next(1234);
        duplicate<int>($b);echo $b->read_initialized(0);echo $b->read_initialized(1);
    ''',out=LONG+'abcabc5291234')
    bodies(work,'range_shared',1)
    for n in (2,3,4):
        verify_ir('range_shared',1,'',FAILURE,lambda ir:inject(ir,n))
    case('local_shared','''
        function via_heap<T>(T $x):T {
            $b buffer<T>; $b->grow_to(1);$b->construct_next($x); return $b->read_initialized(0);
        }
        function via_inline<T>(T $x):T {
            $b buffer<T,2>; $b->construct_next($x); return $b->read_initialized(0);
        }
        echo via_heap<string>("abcdefghijklmnopqrstuvwxyz"); echo (int)via_heap<byte>((byte)255);
        echo via_inline<string>("abcdefghijklmnopqrstuvwxyz");echo via_inline<int>(529);
    ''',out=LONG+'255'+LONG+'529')
    bodies(work,'local_shared',2)
    verify_ir('local_shared',1,'',FAILURE,lambda ir:inject(ir,3))
    case('shared_limit','''
        function bad<T>(buffer<T,0,64> &$b):void {$b->grow_to(384307168202282326);}
        $v buffer<string,0,64>;bad<string>($v);
    ''',1,'','buffer_capacity_out_of_range\n')
    case('shared_commit','''
        function assign_first<T>(buffer<T> &$a,T $x):T {
            $v T=$x; $v=$a->read_initialized(0);return $v;
        }
        $a buffer<string>; $a->grow_to(1); $a->construct_next("abcdefghijklmnopqrstuvwxyz");
        echo assign_first<string>($a,"zyxwvutsrqponmlkjihgfedcba"); echo $a->read_initialized(0);
    ''',out=LONG*2)
    bodies(work,'shared_commit',1)
    verify_ir('shared_commit',1,'',FAILURE,lambda ir:inject(ir,4))
    case('header_shared','''
        function countof<T>(const buffer<T> &$x):int {return $x->initialized_count();}
        $b buffer<string>;echo countof<string>($b);
    ''',out='0')
    assert 'define i64 @fn_g.countof(ptr %p0, ptr %out)' in bodies(work,'header_shared',1)

def incremental(check,build,work,module,app):
    helper=app/'contract.phs'
    module.update(entry='main.phs',sources=['main.phs',helper.name])
    main='echo ident<string>("hello");echo ident<int>(529);'
    source='function ident<T>(T $x):T {return $x;}'
    helper.write_text(source)
    def run(name='shared_cross'):
        return check(main,out='hello529',name=name)
    run()
    assert not run()['linked']
    bodies(work,'shared_cross',1)
    helper.write_text(source.replace('return $x;', '$b T=$x; return $b;'))
    run()
    run('shared_clean')
    def units(name):
        return sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
    assert units('shared_clean') == units('shared_cross')
    helper.write_text(source.replace('return $x;', 'return $absent;'))
    build(main,name='shared_cross',reject='absent')
    helper.write_text(source)
    run()
    check('echo 3;',out='3',name='shared_cross')
    assert '@fn_g.' not in bodies(work,'shared_cross',0)
    trailing_binders(check,build,work,helper)
    helper.write_text('function unused():void {}')
    check('function ident<T>(T $x):T {return $x;} $b buffer<string>; $c=ident<buffer<string>>($b);echo $c->capacity();',
          out='0',name='compact_empty')
    bodies(work,'compact_empty',1,ordinary=('unused',))
    module.pop('entry')
    module['sources']=['main.phs']

    folder = work/'generic_lib'
    folder.mkdir()
    (folder/'module.json').write_text('{"name":"genericlib","kind":"library","sources":["lib.phs"],"general_api":true}')
    (folder/'lib.phs').write_text('export function ident<T>(T $x):T{return $x;}')
    build('', 'generic_archive',folder,reject='generic exports require an installed descriptor ABI')


def trailing_binders(check, build, work, helper):
    """Distinguish concrete callees differing only after two equal prefix binders."""
    source = '''
        function same<A,B,C>(A $a,B $b,C $x,C $y):bool where C:Equatable{return $x===$y;}
        function pick<A,B,C>(A $a,B $b,C $x):C{return $x;}
    '''
    helper.write_text(source)
    numbers = 'echo same<int,int,int>(1,2,3,3);'
    strings = 'echo same<int,int,string>(1,2,"a","b");'
    shared = 'echo pick<int,int,int>(1,2,4),pick<int,int,string>(1,2,"x");'

    def run(calls, output, name='trailing'):
        report = check(calls+shared,out=output+'4x',name=name)
        ir = sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
        text = b''.join(ir)
        owned = re.findall(rb'^define (?!available_externally)[^@\n]+@fn_Q_0__internal_7_generic_internal_([^ (]+)',text,re.M)
        assert len(set(owned)) == len(owned) == calls.count('same<'),owned
        assert text.count(b'define i64 @fn_g.pick(')==1
        return sorted(owned),ir,report

    names = run(numbers+strings,'truefalse')[0]
    assert run(strings+numbers,'falsetrue')[0] == names
    one = run(strings,'false')[0]
    assert one[0] in names
    helper.write_text(source.replace('return $x===','return $missing==='))
    build(numbers+strings+shared,name='trailing',reject='missing')
    helper.write_text(source)
    recovered = run(numbers+strings,'truefalse')
    assert recovered[:2] == run(numbers+strings,'truefalse','trailing_clean')[:2]
    assert not run(numbers+strings,'truefalse')[2]['linked']
