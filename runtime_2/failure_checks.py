"""Focused R2-2 oracles, also exercised by the isolated integration runner."""
def verify(check, build, work, root, sanitized=False, *, module):
    import os, subprocess
    div = 'division_by_zero\n'
    cases = set()
    checks = dict(ordinary=0,transformed=0,instrumented=0)
    def verify_ir(name, code, out, err, transform=None, provider=False):
        directory = work/name
        tests = []
        import re
        matched = False
        for source in (directory/'gen').glob('llvm-*.ll'):
            ir = source.read_text()
            if transform and (provider is None or ('define i32 @main(' in ir) != provider):
                before = ir
                ir = transform(ir)
                matched |= ir != before
            assert not any(token in ir for token in ('landingpad', 'personality', 'invoke ', '__cxa_', 'swifterror'))
            if sanitized:
                # Include nounwind key helpers, visibility copies and one-line bodies.
                expected = len(re.findall(r'^define ',ir,flags=re.M))
                ir, count = re.subn(r'^(define [^\n]*?\)(?: [\w.]+)*) \{',r'\1 sanitize_address {',ir,flags=re.M)
                assert count == expected, (name,source,count,expected)
            test = directory/('fixture'+str(len(tests))+'.ll')
            test.write_text(ir)
            tests.append(test)
        assert transform is None or matched, name
        flags = ['-O1', '-fsanitize=address,undefined', '-fno-omit-frame-pointer'] if sanitized else ['-O0']
        exe = directory/'checked'
        subprocess.run(['clang', *flags, *tests, '-o', exe],check=True)
        run = subprocess.run([exe], capture_output=True, text=True, timeout=5,
                             env=dict(os.environ,ASAN_OPTIONS='detect_leaks=1:halt_on_error=1'))
        assert (run.returncode,run.stdout,run.stderr)==(code,out,err), (name,run)

        checks['transformed' if transform else 'ordinary'] += 1
        if sanitized:
            checks['instrumented'] += 1

    def verify_rollback(name, acquisitions, previous, success):
        from pathlib import Path
        from tempfile import TemporaryDirectory
        from rollback import compile_probe, run

        directory = work/name
        with TemporaryDirectory(dir=directory) as temporary:
            probe = compile_probe(directory, Path(temporary), sanitized)
            for acquisition in acquisitions:
                _, output = run(probe, acquisition)
                assert output == previous.encode(), (name, acquisition, output)
            total, output = run(probe, 0)
            assert total >= max(acquisitions) and output == success.encode(), (name, total, output)
        checks['transformed'] += len(acquisitions) + 1
        if sanitized:
            checks['instrumented'] += len(acquisitions) + 1

    def case(name, text, code=0, out='', err=''):
        assert name not in cases, name
        cases.add(name)
        check(text,code,out,err,name=name)
        if sanitized:
            verify_ir(name,code,out,err)

    from rehearsal_checks import file_invocations
    file_invocations(case,verify_ir,work,module,check,build)
    from scalar_checks import verify as scalar_checks
    scalar_checks(case)
    from scalar_checks import dense_widths, divisions
    from scalar_checks import split_words, sentinels
    split_words(case,module,work/"app")
    sentinels(case,build,module,work/"app")
    divisions(case,module,work/"app")
    from text_checks import builders, member_calls, parts_builders
    member_calls(case,build,module,work/"app")
    dense_widths(case,module,work)
    divide = 'function divide(int $n): int {return 8/$n;} '
    guard = 'class Guard {public int $id; public function __destruct(){echo $this->id;}} '
    case('relay',divide+'function relay(int $d): int {return divide($d);} echo relay(2); echo relay(0); echo 9;',1,'4',div)
    chain = 'function g0(int $n):int{return 8/$n;}'
    chain += ''.join(f'function g{i}(int $n):int{{return g{i-1}($n)+{i};}}' for i in range(1,8))
    case('chain',chain+'echo g7(2); echo g7(0); echo 9;',1,'32',div)
    case('void','function f(int $d):void {echo 5/$d;} f(0); echo 4;',1,'',div)
    case('guard',guard+divide+'$g=new Guard(); $g->id=7; echo divide(0);',1,'7',div)
    pair = '''
class Child {
    public int $id;
    public function __construct(int $i){ $this->id=$i; }
    public function __destruct(){echo $this->id;}
}
class Pair {
    public Child $first;
    public Child $second;
    public int $n;
    public function __construct(int $d){
        $this->first=new Child(1);
        $this->second=new Child(2);
        $this->n=8/$d;
    }
    public function __destruct(){echo 9;}
}
$p=new Pair(0);
'''
    case('first',pair.replace('new Child(2)','new Child(2/$d)'),1,'1',div)
    case('second',pair,1,'21',div)
    case('complete',pair.replace('Pair(0)','Pair(1)'),0,'921')
    case('reorder',pair.replace('public Child $first;', 'public float $fraction;')
         .replace('public int $n;','public Child $first; public int $n;'),1,'12',div)

    # Inject a null allocation at each acquisition, including the second child.
    def inject(text, limit):
        if 'call ptr @malloc(' not in text:
            return text
        return text.replace('call ptr @malloc(', 'call ptr @acquire(') + '''
@calls = private global i64 0
define internal ptr @acquire(i64 %bytes) {
  %n = load i64, ptr @calls
  %next = add i64 %n, 1
  store i64 %next, ptr @calls
  %fail = icmp eq i64 %next, LIMIT
  br i1 %fail, label %no, label %yes
no:
  ret ptr null
yes:
  %p = call ptr @malloc(i64 %bytes)
  ret ptr %p
}
'''.replace('LIMIT',str(limit))
    builders(case, verify_ir, inject, build)
    parts_builders(case, verify_ir, inject, build, module)
    from result_checks import checked_nullable_int, narrow_words, nullable_int_sentinel, scalar_words
    from result_checks import checked_owner_results, checked_vector_string_results, root_members_and_returns, root_value_throws, unique_results
    from result_checks import false_inline_record_sentinels, nullable_record_sentinels, sentinel_vector_string_results
    from result_checks import verify as authored_results, words as word_results
    authored_results(case,work,module,build)
    checked_owner_results(case,verify_ir,inject,work,module,build)
    unique_results(case,verify_ir,inject,work,module,build)
    checked_vector_string_results(case,verify_ir,inject,work,module)
    from result_checks import checked_vector_int_results, compact_collection_results, sentinel_vector_int_results
    from result_checks import compact_composed_collection_results
    checked_vector_int_results(case, verify_ir, inject, work, module, build)
    sentinel_vector_int_results(case, verify_ir, inject, work, module, build)
    compact_collection_results(case, verify_ir, inject, work, module, build)
    compact_composed_collection_results(case, verify_ir, inject, work, module, build)
    sentinel_vector_string_results(case,work,module)
    nullable_record_sentinels(case,work,module)
    false_inline_record_sentinels(case,work,module)
    root_value_throws(case,verify_ir,inject,work,module,build)
    root_members_and_returns(case,verify_ir,inject,work,root,module,build)
    word_results(case,verify_ir,inject,work,module,build)
    scalar_words(case,verify_ir,inject,work,module,build)
    narrow_words(case,verify_ir,inject,work,module,build)
    nullable_int_sentinel(case,work,module,build)
    checked_nullable_int(case,verify_ir,inject,work,module,build)
    from nullable_checks import verify as nullable_text
    nullable_text(case,verify_ir,inject,work,root,module,check,build)
    from rehearsal_checks import tables
    tables(case,verify_ir,inject,work,module,check)
    from record_checks import verify as records
    records(case, verify_ir, inject)
    from record_checks import lexical_owner_closures, references, owner_descriptors, owner_units, private_unique, weak_owners
    private_unique(case,build,module,work/'app')
    from record_checks import virtual_units
    virtual_units(case,module,work/"app",verify_ir,inject)
    references(case,module,work/"app")
    lexical_owner_closures(case,work/'config.json')
    owner_units(case,module,work/"app",verify_ir,inject)
    owner_descriptors(case,module,work/'app')
    weak_owners(case,module,work/"app",verify_ir,inject,build)
    from composition_checks import projections as composed
    composed(case, verify_ir, inject, work)
    for limit in (1,2,3):
        verify_ir('complete',1,'1' if limit==3 else '','allocation_failed\n',lambda ir: inject(ir,limit))

    make = guard+'function make(int $d): Guard { $g = new Guard(); $g->id=8/$d; return $g; } '
    case('replace',make+'$g=make(2); $g=make(0); echo 9;',1,'04',div)
    case('alias',make+'$g=make(2);$a=$g;$g=make(1);echo 7;',0,'748')
    limit=2
    verify_ir('replace',1,'4','allocation_failed\n',lambda ir: inject(ir,limit))

    tags = guard+'''function make(int $n): Guard {$m=new Guard();$m->id=$n;return $m;}
function gate(int $v):int{return $v;}
function relay(int $v):int {try{return gate($v);}finally{echo 8;}}
echo relay(3);'''
    case('tags',tags,0,'83')
    def substitute(text):
        helper = subprocess.check_output([os.getenv('PHP','php'),root/'owned_probe.php',mode],text=True)
        assert text.count('call { i64, i64 } @fn_gate(')==1
        return text.replace('call { i64, i64 } @fn_gate(', 'call { i64, i64 } @probe(')+helper
    for mode in ('throw','consume','discard'):
        if mode=='discard':
            verify_ir('tags',0,'380','',substitute)
        else:
            verify_ir('tags',1,'83','Unhandled exception\n',substitute)
    print('Managed checkpoint passed, including injected acquisition failures and owned tags',flush=True)

    case('cancel',guard+'''function make(int $n): Guard {
        try {$v = new Guard();$v->id=7;return $v;}finally{echo 8;echo 1/$n;}
    } $v=make(0);''',1,'87',div)
    case('nested','function f(int $d):int {try {try {return 1/$d;} finally {echo 7;}} finally {echo 8;}} echo f(0);',1,'78',div)
    case('supersede','function f(int $d):int {try {return 1/$d;}finally {echo 7; echo 1%$d;}} echo f(0);',1,'7','modulo_by_zero\n')
    case('discard_pending',tags.replace('echo 8;', 'echo 8; echo 1%($v-3);'),1,'8','modulo_by_zero\n')
    mode='throw'
    verify_ir('discard_pending',1,'83','modulo_by_zero\n',substitute)
    case('loops','function f(int $x):int {while($x>0){try{$x--; if($x==1){continue;} break;}finally{echo $x;}}return $x;} echo f(2);',0,'100')
    case('early',guard+'function f():int {$g=new Guard();$g->id=3;try{return 7;}finally{echo 5;}}echo f();',0,'537')
    case('fatal','class C {public int $i; public function __destruct(){echo 3; echo 1/$this->i;}} $g=new C(); echo 4;',1,'43')

    case('scalar_cursor_lifetime','''
        function values():Iterator<int> {
            try {echo "A";yield 2;echo "B";yield 3;} finally {echo "F";}
        }
        values();
        foreach (values() as $value) {echo $value;break;}
        $cursor=values();
        foreach ($cursor as $value) {echo $value;break;}
        echo "|";
        foreach ($cursor as $value) {echo $value;}
        foreach ($cursor as $value) {echo "unexpected";}
    ''',out='A2FA2|B3F')
    case('scalar_cursor_lexical_guards','''
        struct Guard {public function __destruct(){echo "G";}}
        function values(int $n):Iterator<int> {
            $outer Guard;
            try {
                {$inner Guard; yield $n;}
                echo "A"; yield 2;
            } finally {echo "F";}
        }
        values(7);
        echo "|";
        $cursor=values(7);
        foreach ($cursor as $value) {echo $value;break;}
        echo "|";
        foreach ($cursor as $value) {echo $value;}
        foreach ($cursor as $value) {echo "unexpected";}
    ''',out='|7|GA2FG')
    case('scalar_cursor_lexical_guard_abandon','''
        struct Guard {public function __destruct(){echo "G";}}
        function values():Iterator<int> {
            $outer Guard;
            try {$inner Guard;yield 1;} finally {echo "F";}
        }
        function move_cursor(cursor<values> $cursor):void {
            foreach ($cursor as $value) {echo $value;break;}
        }
        $cursor=values();
        move_cursor(move($cursor));
        foreach ($cursor as $value) {echo "unexpected";}
    ''',out='1GFG')
    case('scalar_cursor_local_regions','''
        struct InnerGuard {public function __destruct(){echo "D";}}
        function repeat_regions():Iterator<int> {
            $i = 0;
            try {
                while ($i < 4) {
                    $i++;
                    try {
                        $guard InnerGuard;
                        yield $i;
                        if ($i === 1) {continue;}
                        if ($i === 3) {break;}
                        echo "X";
                    } finally {echo "F", $i;}
                }
                yield 9;
            } finally {echo "O";}
        }
        foreach (repeat_regions() as $v) {echo $v;}
        foreach (repeat_regions() as $v) {echo $v;break;}
        echo "|";
        $cursor=repeat_regions();
        foreach ($cursor as $v) {echo $v;break;}
        echo "R";
        foreach ($cursor as $v) {echo $v;}
    ''',out='1DF12XDF23DF39O1DF1O|1RDF12XDF23DF39O')
    case('scalar_cursor_two_slots', '''
        function values():Iterator<int> {
            $first int=1;
            $second int=2;
            try {
                yield $first;
                $second+=$first;
                yield $second;
            } finally {echo "F", $second;}
        }
        function forward(cursor<values> $cursor):cursor<values> {return move($cursor);}
        $initial=values();
        foreach ($initial as $value) {echo $value;break;}
        $moved=forward(move($initial));
        foreach ($moved as $value) {echo $value;}
        foreach ($initial as $value) {echo "unexpected";}
    ''',out='13F3')
    case('scalar_cursor_lexical_guard_failed_yield','''
        struct Outer {public function __destruct(){echo "O";}}
        struct Inner {public function __destruct(){echo "I";}}
        function values(int $n):Iterator<byte> {
            $outer Outer;
            try {$inner Inner;yield $n;}
            finally {echo "F";throw new Exception("replacement");}
        }
        try {foreach (values(256) as $value) {echo "unexpected";}} finally {echo "C";}
    ''',1,'IFOC','replacement\n')
    case('scalar_cursor_default_record_guard', '''
        struct Guard {public int $n=7; public function __destruct(){echo $this->n;}}
        function values():Iterator<int> {$guard Guard;yield 1;}
        foreach (values() as $value) {echo $value;}
    ''', out='17')
    record_guard = '''
        struct Guard {
            public int $n;
            public function __construct(int $id){echo "S",$id;$this->n=84/$id;}
            public function __destruct(){echo "D",$this->n;}
        }
        function after_yield(int $n):void {
            if ($n === 7) {throw new Exception("advance");}
            echo "R";
        }
        function values(int $n):Iterator<int> {
            $outer Guard(2);
            try {$inner Guard($n);yield 1;after_yield($n);}
            finally {echo "F";}
        }
    '''
    case('scalar_cursor_record_guard_lifetime', record_guard + '''
        function abandon(cursor<values> $cursor):void {echo "B";}
        values(0);echo "|";
        $cursor=values(3);
        foreach ($cursor as $value) {echo $value;break;}
        echo "|";
        foreach ($cursor as $value) {echo "unexpected";}
        foreach ($cursor as $value) {echo "unexpected";}
        echo "|";
        $owned=values(3);
        foreach ($owned as $value) {echo $value;break;}
        abandon(move($owned));
        foreach ($owned as $value) {echo "unexpected";}
    ''', out='|S2S31|RD28FD42|S2S31BD28FD42')
    case('scalar_cursor_record_guard_constructor_failure', record_guard + '''
        try {foreach (values(0) as $value) {echo "unexpected";}} finally {echo "C";}
    ''', 1, 'S2S0FD42C', div)
    case('scalar_cursor_record_guard_advance_failure', record_guard + '''
        $cursor=values(7);
        try {foreach ($cursor as $value) {echo $value;}}
        catch (Exception $failure) {echo "C",$failure->get_message();}
        foreach ($cursor as $value) {echo "unexpected";}
    ''', out='S2S71D12FD42Cadvance')
    case('scalar_cursor_record_guard_consumer_failure', record_guard + '''
        function fail():void {
            foreach (values(3) as $value) {echo $value;throw new Exception("consumer");}
        }
        try {fail();} finally {echo "C";}
    ''', 1, 'S2S31D28FD42C', 'consumer\n')
    case('scalar_cursor_record_guard_throwing_destructor', '''
        struct Guard {
            public int $n=9;
            public function __destruct(){echo $this->n;throw new Exception("drop");}
        }
        function values():Iterator<int> {$guard Guard;yield 1;}
        foreach (values() as $value) {echo $value;break;}
        echo "unreached";
    ''', 1, '19')
    build('''
        struct Guard {public string $n="text"; public function __destruct(){echo $this->n;}}
        function values():Iterator<int> {$guard Guard;yield 1;}
        foreach (values() as $value) {echo $value;}
    ''',reject=r'Unsupported scalar lowering: scpp\compiler\ast_local_declaration')
    case('scalar_cursor_finalizer_failure','''
        function values():Iterator<int> {
            try {
                try {yield 1;} finally {echo "T";throw new Exception("inner");}
            } finally {echo "U";throw new Exception("outer");}
        }
        try {foreach (values() as $value) {echo $value;}} finally {echo "F";}
    ''',1,'1TUF','outer\n')
    case('scalar_cursor_abandon_failure','''
        function values():Iterator<int> {
            try {yield 1;} finally {echo "F";throw new Exception("abort");}
        }
        foreach (values() as $value) {echo $value;break;}
        echo "unexpected";
    ''',1,'1F')
    case('scalar_cursor_transfer','''
        function items():Iterator<int> {try {yield 1;yield 2;yield 3;} finally {echo "F";}}
        function once(cursor<items> &$cursor):void {foreach($cursor as $value){echo $value;break;}}
        function finish(cursor<items> $cursor):void {foreach($cursor as $value){echo $value;}}
        function opened():cursor<items> {$c=items();once($c);return move($c);}
        $cursor=opened();finish(move($cursor));
        foreach($cursor as $value){echo "unexpected";}
    ''',out='123F')
    case('scalar_cursor_integer_capture','''
        function word():int {echo "A";return -19;}
        function values(int $captured):Iterator<int> {
            try {yield $captured;yield $captured;} finally {echo "F";}
        }
        function forward(cursor<values> $cursor):cursor<values> {return move($cursor);}
        $cursor=values(word()); echo "|";
        foreach ($cursor as $value) {echo $value;break;}
        $moved=forward(move($cursor));
        foreach ($cursor as $value) {echo "unexpected";}
        foreach ($moved as $value) {echo $value;}
    ''',out='A|-19-19F')
    checked_output = '''function checked_output(int $n): Iterator<byte> {
        try { yield $n; }
        finally { echo "G"; }
    }'''
    case('scalar_cursor_byte_capture', checked_output + 'foreach (checked_output(255) as $v) {echo (int)$v;}',out='255G')
    for label, argument in [('upper',256), ('lower',-1)]:
        case('scalar_cursor_byte_' + label, checked_output + f'foreach (checked_output({argument}) as $v) {{echo "unexpected";}}',
             1,'G','integer_cast_out_of_range\n')

    computed = '''
        function keep<T>(T $value):T {return $value;}
        function produce(int $n):int {echo "S";return 12/$n;}
    '''
    case('scalar_cursor_computed_lifetime', computed + '''
        function values():Iterator<int> {
            try {yield keep<int>(produce(2));yield keep<int>(produce(3));} finally {echo "F";}
        }
        values();
        $cursor=values();echo "|";
        foreach ($cursor as $value) {echo $value;break;}
        echo "|";
        foreach ($cursor as $value) {echo $value;}
        foreach ($cursor as $value) {echo "unexpected";}
    ''', out='|S6|S4F')
    case('scalar_cursor_computed_failure', computed + '''
        function values():Iterator<int> {
            try {
                try {yield keep<int>(produce(2));yield keep<int>(produce(0));yield 9;}
                finally {echo "I";}
            } finally {echo "O";}
        }
        try {foreach (values() as $value) {echo $value;}} finally {echo "C";}
    ''', 1, 'S6SIOC', div)
    case('scalar_cursor_computed_supersede', '''
        function keep<T>(T $value):T {return $value;}
        function fail():int {echo "S";throw new Exception("producer");}
        function values():Iterator<int> {
            try {yield keep<int>(fail());}
            finally {echo "F";throw new Exception("finalizer");}
        }
        try {foreach (values() as $value) {echo "unexpected";}} finally {echo "C";}
    ''', 1, 'SFC', 'finalizer\n')

    calls = '''
        function mark(int $n):int {echo $n;return $n;}
        function pair(int $first, int $second):void {echo "T",$first,$second;}
        function discard_result(int $n=6):int {echo "N",$n;return 17;}
    '''
    case('scalar_cursor_direct_calls', calls + '''
        function values(int $n):Iterator<int> {
            try {
                yield 1;
                pair(second: mark(2), first: mark($n));
                discard_result();
                yield $n;
            } finally {echo "F";}
        }
        values(3);
        $cursor=values(3);
        foreach ($cursor as $value) {echo $value;break;}
        echo "|";
        foreach ($cursor as $value) {echo $value;}
    ''',out='1|23T32N63F')
    case('scalar_cursor_direct_call_failure', calls + '''
        function fail():int {echo "X";throw new Exception("producer call failed");}
        function values():Iterator<int> {
            try {
                yield 1;
                pair(second: mark(2), first: fail());
                discard_result();
                yield 3;
            } finally {echo "F";}
        }
        try {foreach (values() as $value) {echo $value;}} finally {echo "C";}
    ''',1,'12XFC','producer call failed\n')
    case('scalar_cursor_direct_outer_failure', calls + '''
        function fail(int $n=4):void {echo $n;throw new Exception("direct call failed");}
        function values():Iterator<int> {
            try {yield 1;fail();yield 3;} finally {echo "F";}
        }
        try {foreach (values() as $value) {echo $value;}} finally {echo "C";}
    ''',1,'14FC','direct call failed\n')

    case('scalar_cursor_computed_call', calls + '''
        function observe(int $n):void {echo "O",$n;}
        function bump(int &$n):int {echo "B";++$n;return $n;}
        function values(int $n):Iterator<int> {
            try {
                observe($n + 1);
                $local = 6;
                yield $n;
                pair(second: mark($local) + 1, first: mark($n) * 2);
                observe($local);
                pair(second: bump($n), first: $n);
                yield $n;
            } finally {echo "F";}
        }
        values(3);
        $cursor=values(3);echo "|";
        foreach ($cursor as $value) {echo $value;break;}
        echo "|";
        foreach ($cursor as $value) {echo $value;}
        foreach ($cursor as $value) {echo "unexpected";}
    ''', out='|O43|63T67O6BT444F')
    case('scalar_cursor_computed_call_failure', calls + '''
        function values(int $n):Iterator<int> {
            try {
                yield 1;
                pair(second: mark($n) + 2, first: mark(12) / $n);
                yield 3;
            } finally {echo "F";}
        }
        try {foreach (values(0) as $value) {echo $value;}} finally {echo "C";}
    ''', 1, '1012FC', div)

    build('''
        function observe(int $n):void {echo $n;}
        function values(int $n, int $more):Iterator<int> {observe($n + $more);yield $n;}
        foreach (values(2, 1) as $value) {echo $value;}
    ''',reject='Unavailable runtime service: generator')

    from buffer_checks import buffers
    buffers(case, build, verify_ir, inject)
    from text_checks import strings, enum_lookup, general_bytes
    general_bytes(case,module,build)
    strings(case, verify_ir, inject)
    enum_lookup(case,work)
    from managed_checks import qualify, values, ranges
    qualify(build, root)
    values(case, verify_ir, inject)
    ranges(case, verify_ir, inject)
    from generic_checks import projections, dense
    projections(case, verify_ir, inject, work)
    dense(case,verify_ir,inject,work,root)
    from vector_checks import mutations, vectors
    mutations(case,verify_ir,inject)
    vectors(case,verify_ir,inject,work,root,build,check,module,verify_rollback=verify_rollback)
    return dict(cases=len(cases),**checks)
