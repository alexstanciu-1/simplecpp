"""Private descriptor ABI, exact slots, forwarding and failure ownership."""
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
from managed_checks import LONG, FAILURE

def bodies(work, name, count, *, ordinary=()):
    ir = ''.join(p.read_text() for p in (work/name/'gen').glob('llvm-*.ll'))
    definitions = re.findall(r'^define i64 @fn_g\.([^ (]+)', ir, re.M)
    assert len(definitions) == len(set(definitions)) == count, definitions
    other = re.findall(r'^define [^@\n]+@fn_(?!g\.|runtime_hash_next_index\()([^ (]+)', ir, re.M)
    assert sorted(other) == sorted(ordinary), other
    return ir

def hash_bodies(work, name, methods, *, vector=(), helpers=()):
    """Check each shared definition once, including storage helpers and nested vectors."""
    expected = {'runtime_hash_position', 'runtime_hash_rebuild', 'runtime_hash_vacancy', *helpers}
    common = ('at', 'put', 'cache_limit', 'put_storage', 'reserve_storage')
    for owner, members in [('RuntimeHash', (*common, *methods)), ('RuntimeVector', vector)]:
        expected.update(f'Q_{len(owner)}_{owner}_member_{len(member)}_{member}' for member in members)
    ir = bodies(work, name, len(expected))
    definitions = set(re.findall(r'^define i64 @fn_g\.([^ (]+)', ir, re.M))
    assert definitions == expected, (name, definitions - expected, expected - definitions)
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
    case('nested_shared_destruction','''
        struct First {public int $n=1;public function __destruct(){echo "A";}}
        struct Last {public int $n=2;public function __destruct(){echo "B";}}
        struct Row {public First $first;public string $text;public Last $last;}
        function identity<T>(T $input):T where T: Copyable {return $input;}
        function witness():void {
            $source Row;
            $source->text="abcdefghijklmnopqrstuvwxyz";
            echo "S";
            try {$copy=identity($source);echo "|",strlen($copy->text),"E";}
            finally {echo "F";}
        }
        witness();
    ''',out='SBA|26EBAFBA')
    bodies(work,'nested_shared_destruction',1,ordinary=('witness',))
    case('weak_element_lifetime','''
        function weak_copy<T>(T $a,T $b):T {$saved T=$a;$saved=$b;return $saved;}
        class Observed {public int $id=7;public function __destruct(){echo "D";}}
        $owner ?Observed=new Observed();
        $absent ?Observed=null;
        $empty=weak($absent);
        $watch=weak($owner);
        $again=weak_copy<weak<Observed>>($empty,$watch);
        $again=weak_copy<weak<Observed>>($again,$again);
        $items buffer<weak<Observed>,2>;
        $items->construct_next($watch);
        $copy=$items;
        $watch=$empty;
        if(lock($again)->id!==7 || lock($copy->read_initialized(0))->id!==7){return 1;}
        echo "L";
        $owner=null;
        if(lock($again)!==null || lock($copy->read_initialized(0))!==null){return 2;}
        if(lock(weak_copy<weak<Observed>>($again,$empty))!==null){return 3;}
        $again=$empty;
        echo "E";
    ''',out='LDE')
    verify_ir('weak_element_lifetime',0,'LDE','')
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

    installed_element(check, build, work, module)
    installed_integer(check, build, work, module)
    installed_readonly_relay(check, build, work, module)
    installed_heap_staging(check, build, work, module)
    installed_preview_forwarding(check, build, work, module)


def installed_element(check, build, work, module):
    folder = work/'generic_lib'
    folder.mkdir()
    (folder/'module.json').write_text('{"name":"genericlib","kind":"library","sources":["lib.phs"],"general_api":true}')
    provider = folder/'lib.phs'
    provider.write_text('export function copy_one<T>(T $x):int where T:Integer {return (int)$x;}')
    build('', 'generic_archive', folder, reject='Unsupported generic export')
    provider.write_text('export function copy_one<T>(T $x):T {return $x;}')
    published = build('', 'generic_archive', folder)
    interface = Path(published['interface'])
    archive = Path(published['archive'])
    metadata = json.loads(interface.read_text())
    row, = metadata['functions'].values()
    abi = row['abi']
    symbol = abi['symbol']
    assert abi['version'] == 2 and abi['return'] == 'tagged-i64' and abi['destination'] == 'fresh-trailing-pointer'
    assert abi['projections'] == [[0,'element']]
    assert row['generic']['binders'] == [{'name':'T','constraint':'Element'}]
    symbols = subprocess.check_output(['nm', '--defined-only', archive], text=True)
    assert re.findall(r'^[0-9a-f]+ T (fn_g\..+)$', symbols, re.M) == [symbol]
    producer_ir, = (work/'generic_archive/gen/library-llvm').glob('*.ll')
    assert f'define i64 @{symbol}(ptr %d0, ptr %p0, ptr %out)' in producer_ir.read_text()

    default_source = provider.read_text()
    provider.write_text('export function copy_one<T>(T $x):T where T: Copyable {return $x;}')
    copyable = build('', 'copyable_archive', folder)
    copyable_row, = json.loads(Path(copyable['interface']).read_text())['functions'].values()
    assert copyable_row['generic']['binders'] == [{'name':'T','constraint':'Copyable'}]
    assert copyable_row['abi'] == abi and Path(copyable['archive']).read_bytes() == archive.read_bytes()
    provider.write_text(default_source)

    source = '''
        $original = "a heap-owned string longer than inline storage";
        $copy = copy_one<string>($original);
        $original[0] = (byte)90;
        echo copy_one<int>(37),"|",$copy,"|",$original;
    '''
    output = '37|a heap-owned string longer than inline storage|Z heap-owned string longer than inline storage'
    installed = work/'relocated_genericlib'
    name = 'installed_element'
    saved = module.copy()
    try:
        module['dependencies'] = {'genericlib':{'path':'../generic_lib'}}
        check(source, out=output, name='generic_source')
        shutil.move(work/'generic_archive/bin', installed)
        shutil.rmtree(folder)
        module['dependencies']['genericlib']['path'] = '../relocated_genericlib'
        initial = check(source, out=output, name=name)
        warm = check(source, out=output, name=name)
        assert not warm['linked'] and not warm['compiled'] and not warm['cpp_objects']
        ir = bodies(work, name, 0)
        assert ir.count(f'call i64 @{symbol}(') == 2 and f'declare i64 @{symbol}(ptr %d0, ptr %p0, ptr %out)' in ir
        manifest = json.loads((work/name/'gen/llvm-manifest.json').read_text())
        archive = installed/interface.parent.name/archive.name
        assert str(archive) in manifest['link_inputs']

        binary = Path(initial['executable'])
        original = binary.read_bytes()
        for field, value in [('version', 1), ('projections', [[0,'storage']]), ('symbol', symbol + '_stale')]:
            stale = work/('generic_stale_'+field)
            stale_generic(stale, archive, metadata, 'copy_one', **{field:value})
            module['dependencies']['genericlib']['path'] = '../'+stale.name
            build(source, name=name, reject='Invalid generic interface')
            assert binary.read_bytes() == original
        module['dependencies']['genericlib']['path'] = '../relocated_genericlib'
        recovered = check(source, out=output, name=name)
        clean = check(source, out=output, name='clean_installed_element')
        assert bodies(work, 'clean_installed_element', 0) == ir
        assert Path(recovered['executable']).read_bytes() == Path(clean['executable']).read_bytes() == original

        forward = 'function relay<T>(T $x):T where T: Copyable {return copy_one<T>($x);}'
        forward += source.replace('copy_one<', 'relay<')
        build(forward, name='copyable_through_element', reject='must satisfy Element: T')
        shutil.move(work/'copyable_archive/bin', work/'relocated_copyable')
        module['dependencies']['genericlib']['path'] = '../relocated_copyable'
        check(forward, out=output, name='installed_copyable')
        consumer_ir = bodies(work, 'installed_copyable', 1)
        assert f'call i64 @{symbol}(' in consumer_ir and f'declare i64 @{symbol}(' in consumer_ir
        build('''
            struct Row {public int $n;}
            function test():void { $owner unique<Row> = new Row(); copy_one<unique<Row>>(move($owner)); }
            test();
        ''', name='copyable_noncopyable', reject='must satisfy Copyable: unique<Row>')
    finally:
        module.clear()
        module.update(saved)


def stale_generic(stale, archive, metadata, function, **override):
    row = metadata['functions'][function]
    bad = dict(metadata, functions={function:dict(row, abi=dict(row['abi'], **override))})
    data = json.dumps(bad).encode()
    digest = hashlib.sha256(data).hexdigest()
    shutil.copytree(archive.parent, stale/digest)
    (stale/digest/'interface.json').write_bytes(data)
    (stale/'module.json').write_text(json.dumps(dict(name=metadata['module'],kind='archive',publication=digest)))


def installed_integer(check, build, work, module):
    folder = work/'integer_lib'
    folder.mkdir()
    (folder/'module.json').write_text('{"name":"integerlib","kind":"library","sources":["lib.phs"],"general_api":true}')
    (folder/'lib.phs').write_text('''
        export function checked_next<T>(T $x):T where T:Integer {return (T)((int)$x+1);}
        export function transfer_word<T>(T $x):T where T:Integer {return move($x);}
        export function relay_word<T>(T $x):T where T:Integer {return transfer_word<T>(move($x));}
    ''')
    published = build('', 'integer_archive', folder)
    interface = Path(published['interface'])
    archive = Path(published['archive'])
    metadata = json.loads(interface.read_text())
    row = metadata['functions']['checked_next']
    abi = row['abi']
    symbol = abi['symbol']
    assert abi['version'] == 2 and abi['projections'] == [[0,'element']]
    assert row['generic']['binders'] == [{'name':'T','constraint':'Integer'}]
    transfer_abi = metadata['functions']['transfer_word']['abi']
    assert transfer_abi['version'] == 2 and transfer_abi['projections'] == [[0,'element']]
    transfer = transfer_abi['symbol']
    relay_abi = metadata['functions']['relay_word']['abi']
    assert relay_abi['version'] == 2 and relay_abi['projections'] == [[0,'element']]
    relay = relay_abi['symbol']
    symbols = subprocess.check_output(['nm', '--defined-only', archive], text=True)
    assert sorted(re.findall(r'^[0-9a-f]+ T (fn_g\..+)$', symbols, re.M)) == sorted([symbol, transfer, relay])
    producer_ir, = (work/'integer_archive/gen/library-llvm').glob('*.ll')
    text = producer_ir.read_text()
    assert f'define i64 @{symbol}(ptr %d0, ptr %p0, ptr %out)' in text
    assert 'sext i8' in text and 'zext i8' in text and 'store i8' in text
    assert f'define i64 @{transfer}(ptr %d0, ptr %p0, ptr %out)' in text
    assert f'define i64 @{relay}(ptr %d0, ptr %p0, ptr %out)' in text
    assert f'call i64 @{transfer}(ptr %d0, ptr %p0, ptr %out)' in text

    source = '''
        function unsigned_arg():byte {echo 9;return 255;}
        function signed_arg():int8 {echo 9;return 127;}
        if (cli_argc() === 4) {
            $signed int8=-1;
            $unsigned byte=255;
            $word int=4294967296;
            echo (int)transfer_word<int8>(move($signed)), "|",
                (int)relay_word<byte>(move($unsigned)), "|", relay_word<int>(move($word));
            return 0;
        }
        if (cli_argc() === 2) {
            $old byte = 17; $other byte = 19;
            try {$old=checked_next<byte>(unsigned_arg());}
            finally {echo 8,(int)$old,(int)$other;}
            return 3;
        }
        if (cli_argc() === 3) {
            $old int8 = -17; $other byte = 19;
            try {$old=checked_next<int8>(signed_arg());}
            finally {echo 8,(int)$old,(int)$other;}
            return 3;
        }
    '''
    domains = [
        ('int8', -1, 1, -128, 127), ('byte', 254, 1, 0, 255),
        ('int16', -32768, 2, -32768, 32767), ('uint16', 65534, 2, 0, 65535),
        ('int32', -2147483648, 4, -2147483648, 2147483647), ('uint32', 4294967294, 4, 0, 4294967295),
        ('int', -9223372036854775808, 8, -9223372036854775808, 9223372036854775807),
    ]
    source += ''.join(f'echo (int)checked_next<{kind}>(({kind})({value}));' for kind, value, *_ in domains)
    out = ''.join(str(value+1) for _, value, *_ in domains)
    name = 'installed_integer'
    installed = work/'relocated_integerlib'
    shutil.move(work/'integer_archive/bin', installed)
    shutil.rmtree(folder)
    archive = installed/interface.parent.name/archive.name
    saved = module.copy()
    try:
        module['dependencies'] = dict(integerlib=dict(path='../relocated_integerlib'), runtime=dict(modules=['numeric']))
        initial = check(source, out=out, name=name)
        binary = Path(initial['executable'])
        for args, output in [(['x'], b'981719'), (['x','y'], b'98-1719')]:
            run = subprocess.run([binary, *args], capture_output=True, timeout=5)
            assert (run.returncode, run.stdout, run.stderr) == (1, output, b'integer_cast_out_of_range\n'), run
        moved = subprocess.run([binary, 'x', 'y', 'z'], capture_output=True, timeout=5)
        assert (moved.returncode, moved.stdout, moved.stderr) == (0, b'-1|255|4294967296', b''), moved
        ir = bodies(work, name, 0, ordinary=('signed_arg','unsigned_arg'))
        for _, _, width, low, high in domains:
            descriptor = f'@physical.integer.{width}.{width}.{low}.{high}'
            assert ir.count(descriptor + ' = private constant {%physical, i64, i64}') == 1
            assert f'@{symbol}(ptr {descriptor},' in ir
        assert f'call i64 @{transfer}(ptr @physical.integer.1.1.-128.127,' in ir
        assert f'call i64 @{relay}(ptr @physical.integer.1.1.0.255,' in ir
        assert f'call i64 @{relay}(ptr @physical.integer.8.8.-9223372036854775808.9223372036854775807,' in ir
        assert ir.count('define internal i1 @trivial.1.acquire(') == 1
        manifest = json.loads((work/name/'gen/llvm-manifest.json').read_text())
        assert str(archive) in manifest['link_inputs']
        assert not check(source, out=out, name=name)['linked']

        stale = work/'stale_integer_projection'
        stale_generic(stale, archive, metadata, 'checked_next', projections=[[0,'storage']])
        module['dependencies']['integerlib']['path'] = '../'+stale.name
        original = binary.read_bytes()
        build(source, name=name, reject='Invalid generic interface')
        assert binary.read_bytes() == original
        module['dependencies']['integerlib']['path'] = '../relocated_integerlib'
        recovered = check(source, out=out, name=name)
        clean = check(source, out=out, name='clean_installed_integer')
        assert bodies(work, 'clean_installed_integer', 0, ordinary=('signed_arg','unsigned_arg')) == ir
        assert Path(recovered['executable']).read_bytes() == Path(clean['executable']).read_bytes() == original

        module['dependencies'] = dict(runtime=dict(modules=['numeric']))
        local = 'local_integer_move_relay'
        check('''
            function transfer<T>(T $x):T where T:Integer {return move($x);}
            function relay<T>(T $x):T where T:Integer {return transfer<T>(move($x));}
            $signed int8=-1;
            $unsigned byte=255;
            $word int=4294967296;
            echo (int)transfer<int8>(move($signed)), "|",
                (int)relay<byte>(move($unsigned)), "|", relay<int>(move($word));
        ''', out='-1|255|4294967296', name=local)
        local_ir = bodies(work, local, 2)
        assert 'define i64 @fn_g.transfer(' in local_ir and 'define i64 @fn_g.relay(' in local_ir

        arithmetic_source = '''
            function restore_width<T>(T $a,T $b):int where T:Integer {
                $compound T=$a;
                $compound+=$b;
                return ($a+$b)+100*(int)$compound;
            }
            function concrete_byte(byte $a,byte $b):int {
                $compound byte=$a;
                $compound+=$b;
                return ($a+$b)+100*(int)$compound;
            }
            echo concrete_byte((byte)255,(byte)2);
        '''
        # Byte overflow distinguishes restoring T before the surrounding int calculation.
        arithmetic_cases = [
            ('int8', -5, -3), ('byte', 255, 1), ('int16', -1024, -1022),
            ('uint16', 1024, 1026), ('int32', -65536, -65534),
            ('uint32', 65536, 65538), ('int', 4294967296, 4294967298),
        ]
        arithmetic_output = '101'
        for kind, operand, restored in arithmetic_cases:
            arithmetic_source += f'echo "|",restore_width<{kind}>(({kind})({operand}),({kind})2);'
            arithmetic_output += '|' + str(restored * 101)
        name = 'local_integer_arithmetic'
        check(arithmetic_source, out=arithmetic_output, name=name)
        ir = ''.join(path.read_text() for path in (work/name/'gen').glob('llvm-*.ll'))
        shared_arithmetic, = re.findall(r'^define [^\n]* @fn_g\.restore_width\([^\n]*\n(.*?)\n}', ir, re.M | re.S)
        for width in (8, 16, 32, 64):
            assert f'store i{width} ' in shared_arithmetic
    finally:
        module.clear()
        module.update(saved)


def installed_readonly_relay(check, build, work, module):
    leaf = work/'relay_leaf_source'
    leaf.mkdir()
    (leaf/'module.json').write_text('{"name":"relayleaf","kind":"library","sources":["ops.phs"],"general_api":true}')
    provider = leaf/'ops.phs'
    leaf_code = '''
        namespace RelayLeaf;
        export function select<A,B>(const A &$a,const B &$b):B {return $b;}
        export function owned<T>(T $x):T {return $x;}
        function generation():int {return 1;}
    '''
    provider.write_text(leaf_code)
    leaf_report = build('', 'relay_leaf_archive', leaf)
    leaf_interface = Path(leaf_report['interface'])
    leaf_meta = json.loads(leaf_interface.read_text())
    target = leaf_meta['functions']['RelayLeaf\\select']['abi']['symbol']
    leaf_archive = work/'relocated_relay_leaf'
    shutil.move(work/'relay_leaf_archive/bin', leaf_archive)
    shutil.rmtree(leaf)

    relay = work/'relay_source'
    relay.mkdir()
    dependencies = {'relayleaf':{'path':'../relocated_relay_leaf'}}
    (relay/'module.json').write_text(json.dumps(dict(name='relay',kind='library',sources=['ops.phs'],
                                                    general_api=True,dependencies=dependencies)))
    source = relay/'ops.phs'
    for body in [
            r'export function relay<T>(T $value,T $other):T {return RelayLeaf\owned<T>(RelayLeaf\owned<T>($value));}',
            r'export function relay<T>(const T &$value):T {$hold T=$value;$hold=$value;return RelayLeaf\select<T,T>($hold,$hold);}',
    ]:
        source.write_text(body)
        build('', 'relay_archive', relay, reject='Unsupported generic export')
    source.write_text(r'''
        namespace Forwarded;
        function borrow_copy<T>(const T &$value):T {return $value;}
        export function local<T>(const T &$value):T {return borrow_copy<T>($value);}
        export function relay<A,B>(const A &$value,const B &$other):A {
            return \RelayLeaf\select<B,A>($other,$value);
        }
    ''')
    published = build('', 'relay_archive', relay)
    interface = Path(published['interface'])
    metadata = json.loads(interface.read_text())
    assert metadata['requires'] == {'relayleaf':leaf_interface.parent.name}
    assert metadata['archives'] == [Path(published['archive']).stem, *leaf_meta['archives']]
    assert set(metadata['functions']) == {'Forwarded\\local','Forwarded\\relay'}
    abi = metadata['functions']['Forwarded\\relay']['abi']
    assert abi['version'] == 2 and abi['projections'] == [[0,'element']]
    symbol = abi['symbol']
    ir, = (work/'relay_archive/gen/library-llvm').glob('*.ll')
    text = ir.read_text()
    assert len(re.findall(r'^define i64 @fn_g\..+?\(', text, re.M)) == 3
    body, = re.findall(rf'^define i64 @{re.escape(symbol)}[^\n]*\n(.*?)^\}}',text,re.M|re.S)
    assert 'alloca' not in body
    assert f'call i64 @{target}(ptr %d0, ptr %p1, ptr %p0, ptr %out)' in body
    installed = work/'relocated_relay'
    shutil.move(work/'relay_archive/bin', installed)
    shutil.rmtree(relay)

    name = 'installed_readonly_relay'
    source = r'''
        $word = 37; $flag = true;
        $first = "a borrowed heap value that survives the archive relay";
        $second = Forwarded\relay<string,int>($first,$word);
        $first[0] = (byte)90;
        echo Forwarded\relay<int,bool>($word,$flag),"|",Forwarded\local<string>($second),"|",$first;
    '''
    out = '37|a borrowed heap value that survives the archive relay|Z borrowed heap value that survives the archive relay'
    saved = module.copy()
    try:
        module['dependencies'] = {'relay':{'path':'../relocated_relay'}}
        initial = check(source, out=out, name=name)
        binary = Path(initial['executable'])
        original = binary.read_bytes()
        manifest = json.loads((work/name/'gen/llvm-manifest.json').read_text())
        links = [Path(path) for path in manifest['link_inputs'] if Path(path).is_relative_to(installed)]
        assert [path.stem for path in links] == metadata['archives']
        assert not check(source, out=out, name=name)['linked']
        bodies(work, name, 0)
        build('use function Forwarded\\borrow_copy; echo borrow_copy<int>(37);', name=name, reject='Unknown function import')

        leaf.mkdir()
        (leaf/'module.json').write_text('{"name":"relayleaf","kind":"library","sources":["ops.phs"],"general_api":true}')
        provider.write_text(leaf_code.replace('return 1;','return 2;'))
        alternate = build('', 'relay_leaf_new', leaf)
        assert Path(alternate['interface']).parent.name != leaf_interface.parent.name
        assert json.loads(Path(alternate['interface']).read_text())['functions'] == leaf_meta['functions']
        module['dependencies']['relayleaf'] = {'path':'../relay_leaf_new/bin'}
        build(source, name=name, reject='Conflicting library generation')
        assert binary.read_bytes() == original
        del module['dependencies']['relayleaf']
        recovered = check(source, out=out, name=name)
        clean = check(source, out=out, name='clean_installed_relay')
        assert bodies(work, 'clean_installed_relay', 0) == bodies(work, name, 0)
        assert Path(recovered['executable']).read_bytes() == Path(clean['executable']).read_bytes() == original
    finally:
        module.clear()
        module.update(saved)


def installed_heap_staging(check, build, work, module):
    folder = work/'staged_element_provider'
    folder.mkdir()
    (folder/'module.json').write_text('{"name":"staged","kind":"library","sources":["ops.phs"],"general_api":true}')
    (folder/'ops.phs').write_text('''
        export function keep<T>(T $x):T {return $x;}
        export function deep_copy<T>(T $x):T { $a T=$x; $b T=$a; return keep<T>($b); }
        export function owned_tail<T>(T $x):T {return keep<T>($x);}
    ''')
    published = build('', 'staged_element_archive', folder)
    interface = Path(published['interface'])
    archive = Path(published['archive'])
    metadata = json.loads(interface.read_text())
    symbols = {name:row['abi']['symbol'] for name,row in metadata['functions'].items()}
    assert set(symbols) == {'keep','deep_copy','owned_tail'}
    producer, = (work/'staged_element_archive/gen/library-llvm').glob('*.ll')
    ir = producer.read_text()
    for name in ('deep_copy','owned_tail'):
        symbol = re.escape(symbols[name])
        body, = re.findall(rf'^define i64 @{symbol}[^\n]*\n(.*?)^\}}',ir,re.M|re.S)
        assert body.count('call ptr @element.scratch(') == (3 if name == 'deep_copy' else 1)
        assert f'call i64 @{symbols["keep"]}(' in body
    archive_symbols = subprocess.check_output(['nm', '--defined-only', archive], text=True)
    assert sorted(re.findall(r'^[0-9a-f]+ T (fn_g\..+)$',archive_symbols,re.M)) == sorted(symbols.values())
    installed = work/'relocated_staged_elements'
    shutil.move(work/'staged_element_archive/bin', installed)
    shutil.rmtree(folder)
    source = '''
        struct Large {
            public buffer<string,85> $left;
            public string $tail;
            public buffer<string,85> $right;
        }
        $small int = 17;
        echo deep_copy<int>($small),"|";
        $slots buffer<string,85>;
        $slots->construct_next("first managed string longer than inline");
        $left = deep_copy<buffer<string,85>>($slots);
        $slots->clear();
        echo $left->read_initialized(0),"|";
        $value Large;
        $value->left->construct_next("left managed payload that outlives the source");
        $value->right->construct_next("right managed payload that outlives the source");
        $value->tail="right between the two large inline arrays";
        $copy=keep<Large>($value);
        $temporary=owned_tail<Large>($copy);
        $result=deep_copy<Large>($temporary);
        $value->left->clear();$value->right->clear();$value->tail="";
        $copy->left->clear();$copy->right->clear();$copy->tail="";
        $temporary->left->clear();$temporary->right->clear();$temporary->tail="";
        echo $result->left->read_initialized(0),"|",$result->tail,"|",$result->right->read_initialized(0);
    '''
    out = ('17|first managed string longer than inline|left managed payload that outlives the source|'
           'right between the two large inline arrays|right managed payload that outlives the source')
    name = 'installed_heap_staging'
    saved = module.copy()
    try:
        module['dependencies'] = {'staged':{'path':'../relocated_staged_elements'}}
        check(source, out=out, name=name)
        ir = bodies(work, name, 0)
        assert 'private constant %physical {i64 4120, i64 8' in ir
        for symbol in symbols.values():
            assert f'call i64 @{symbol}(' in ir
        manifest = json.loads((work/name/'gen/llvm-manifest.json').read_text())
        assert str(installed/interface.parent.name/archive.name) in manifest['link_inputs']
        assert not check(source, out=out, name=name)['linked']
    finally:
        module.clear()
        module.update(saved)



def installed_preview_forwarding(check, build, work, module):
    script = Path(__file__).with_name('legacy_generics.sh').read_text()

    def publish(name, source_path, dependencies):
        code, = re.findall(rf"^cat >{re.escape(source_path)} <<'PHS'\n(.*?)^PHS$", script, re.M | re.S)
        folder = work/f'{name}-source'
        folder.mkdir()
        (folder/'ops.phs').write_text(code)
        (folder/'module.json').write_text(json.dumps(dict(name=name, kind='library',
            sources=['ops.phs'], dependencies=dependencies)))
        report = build('', f'{name}-publication', folder)
        interface = Path(report['interface'])
        metadata = json.loads(interface.read_text())
        installed = work/f'{name}-installed'
        shutil.move(work/f'{name}-publication/bin', installed)
        shutil.rmtree(folder)
        return installed, interface.parent.name, metadata

    leaf, leaf_generation, leaf_metadata = publish('pick', 'lib/ops.phs', {})
    relay, _, relay_metadata = publish('relay', 'relay/ops.phs', {'pick': {'path': f'../{leaf.name}'}})
    assert relay_metadata['requires'] == {'pick': leaf_generation}
    assert relay_metadata['archives'][1:] == leaf_metadata['archives']
    symbol = relay_metadata['functions']['Values\\relay']['abi']['symbol']
    producer, = (work/'relay-publication/gen/library-llvm').glob('*.ll')
    body, = re.findall(rf'^define i64 @{re.escape(symbol)}[^\n]*\n(.*?)^\}}', producer.read_text(), re.M | re.S)
    assert 'call ptr @element.scratch(' in body
    assert 'call i64 @fn_g.' in body
    source = r'''
        struct Budget { public buffer<string,85> $rows; }
        struct Large {
            public buffer<string,85> $left;
            public string $tail;
            public buffer<string,85> $right;
        }
        $value Large;
        $value->left->construct_next("first managed payload longer than inline");
        $value->tail="original tail longer than inline";
        $other="a distinct managed forwarding argument";
        $copy=Values\relay<Large,bool,string>($value,true,$other);
        $word=Values\relay<int,bool,string>(32,true,$other);
        $value->left->clear(); $value->tail="changed";
        echo layout_sizeof(Budget),"/",layout_alignof(Budget),"|",layout_sizeof(Large),"/",layout_alignof(Large),"|";
        echo $copy->left->read_initialized(0),"|",$copy->tail,"|",Values\add_ten<int>($word);
    '''
    # Keep the published builder and Element-copy calls identical to the preview consumer.
    legacy = re.search(r"^cat >app/main\.phs <<'PHS'\n(.*?)^PHS$", script, re.M | re.S)[1]
    builder_start = legacy.index('$builder = text_builder_create();')
    builder_end = legacy.index('return 7; }', builder_start) + len('return 7; }')
    source = 'use function Values\\identity as keep;\n' + source + legacy[builder_start:builder_end]
    source += r'''
        echo "|",text_builder_to_string($builder),"|",text_builder_to_string($next);
        $managed=text_builder_create();
        text_builder_append_string($managed,"a managed prefix\0longer than an inline string");
        $copied=keep($managed);
        $copied=keep($managed);
        $snapshot=text_builder_to_string($copied);
        text_builder_append_string($copied,"!");
        $managed=text_builder_create();
        echo "|",text_builder_to_string($managed),"|",$snapshot,"|",text_builder_to_string($copied);
    '''
    hotel = re.search(r'^struct Hotel .*$', legacy, re.M)[0]
    optional_start = legacy.index('$x ?Hotel = $a;')
    optional_end = legacy.index('return 6; }', optional_start) + len('return 6; }')
    source += '\n' + hotel + '\n$a Hotel = new Hotel();\n' + legacy[optional_start:optional_end]
    source += r'''
        struct HotelSlots {public ?Hotel $first; public ?Hotel $second;}
        $managed_hotel Hotel;
        $managed_hotel->name="a managed hotel name longer than inline";
        $managed_hotel->address="a separate managed address with embedded\0byte";
        $source ?Hotel=$managed_hotel;
        $retained=Values\borrowed<?Hotel>($source);
        $hotel_copy=Values\relay<?Hotel,bool,int>($retained,false,7);
        $source=null; $retained=null; $managed_hotel->name="changed";
        echo "|",layout_field_sizeof(HotelSlots,first),"|",layout_alignof(HotelSlots),"|",
            layout_offsetof(HotelSlots,second),"|",isset($source),"|",$hotel_copy->name,"|",$hotel_copy->address;
    '''
    out = ('2048/8|4120/8|first managed payload longer than inline|original tail longer than inline|42'
           '|start|start!||a managed prefix\0longer than an inline string|a managed prefix\0longer than an inline string!'
           '|64|8|64|false|a managed hotel name longer than inline|a separate managed address with embedded\0byte')
    saved = module.copy()
    try:
        module['dependencies'] = {'pick': {'path': f'../{leaf.name}'}, 'relay': {'path': f'../{relay.name}'}}
        name = 'installed_preview_forwarding'
        check(source, out=out, name=name)
        ir = bodies(work, name, 0)
        assert f'call i64 @{symbol}(' in ir
        assert '@physical.text_builder = private constant %physical {i64 24, i64 8' in ir
        assert '@physical.ir_optional_record_Hotel = private constant %physical {i64 64, i64 8' in ir
        assert not check(source, out=out, name=name)['linked']
        installed_root_exception(check, work, leaf_metadata, legacy)
        installed_nullable_vector(check, work, leaf_metadata, relay_metadata, legacy)
    finally:
        module.clear()
        module.update(saved)




def installed_root_exception(check, work, leaf, legacy):
    name = 'installed_root_exception'
    start = legacy.index('$e = Exception::make("hello");')
    end = legacy.index('return 8; }', start) + len('return 8; }')
    source = 'use function Values\\identity as keep;\n' + legacy[start:end] + r'''
        $e = Exception::make("replacement");
        $original = Exception::make("managed\0message longer than the inline text limit");
        $kept = keep($original);
        $original = Exception::make("new");
        $kept = keep($kept);
        $borrowed = Values\borrowed<Exception>($kept);
        $kept = Exception::make("last");
        echo $f->get_message(), "|", $e->get_message(), "|", $borrowed->get_message(),
            "|", $original->get_message(), "|", $kept->get_message();
    '''
    out = 'hello|replacement|managed\0message longer than the inline text limit|new|last'
    check(source, out=out, name=name)
    ir = bodies(work, name, 0)
    assert '@physical.shared = private constant %physical {i64 8, i64 8, ptr @strong.acquire, ptr @strong.retire' in ir
    for function in ('identity', 'borrowed'):
        symbol = leaf['functions']['Values\\' + function]['abi']['symbol']
        assert f'call i64 @{symbol}(ptr @physical.shared,' in ir
    assert not check(source, out=out, name=name)['linked']


def installed_nullable_vector(check, work, leaf, relay, legacy):
    name = 'installed_nullable_vector'
    config = work/'config.json'
    saved = config.read_bytes()
    options = dict(json.loads(saved), runtime_sources=['collections'])
    config.write_text(json.dumps(options))
    try:
        source = r'''
            use function Values\identity as keep;
            struct Geometry {public ?vector<int> $first; public ?vector<int> $second;}
            $empty vector<int>;
            $zero ?vector<int> = move($empty);
            $absent ?vector<int> = null;
            $empty_copy=keep($zero);
            $absent_copy=keep($absent);
            if(isset($absent_copy)){return 1;}
            $plain vector<int>=[17,22];
            $source ?vector<int>=move($plain);
            $copied=Values\relay<?vector<int>,bool,string>($source,true,"other");
            $clone=Values\borrowed<?vector<int>>($copied);
            $copied[]=31;
            $source=null;
            $clone=keep($clone);
            $absent_copy=keep($clone);
            $clone=keep($absent);
            echo layout_sizeof(Geometry),"|",layout_alignof(Geometry),"|",layout_offsetof(Geometry,second),"|",
                layout_field_sizeof(Geometry,first),"|",isset($empty_copy),"|",$empty_copy->size(),"|",isset($clone),"|",
                $copied->size(),"|",$absent_copy->size(),"|",$absent_copy[1];
        '''
        expected = '32|8|16|16|true|0|false|3|2|22'
        check(source, out=expected, name=name)
        caller, = (text for path in (work/name/'gen').glob('llvm-*.ll')
                   if 'define i32 @main(' in (text := path.read_text()))
        definitions = re.findall(r'^define i64 @(fn_g\.[^ (]+)', caller, re.M)
        assert len(re.findall(r'^@physical\.ir_optional_record_\w+ = private constant %physical \{i64 16, i64 8', caller, re.M)) == 1
        for package, names in [(leaf, ('Values\\identity','Values\\borrowed')), (relay, ('Values\\relay',))]:
            for function in names:
                symbol = package['functions'][function]['abi']['symbol']
                assert f'call i64 @{symbol}(' in caller and symbol not in definitions
        assert not check(source, out=expected, name=name)['linked']
        check(legacy, code=42, name='installed_full_preview_generics')
        assert not check(legacy, code=42, name='installed_full_preview_generics')['linked']
    finally:
        config.write_bytes(saved)


def trailing_binders(check, build, work, helper):
    """Distinguish concrete callees differing only after two equal prefix binders."""
    source = '''
        #[Specialize]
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
