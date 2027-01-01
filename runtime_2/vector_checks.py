"""Private authored vector, descriptor forwarding, rollback and module invalidation."""
import json
from pathlib import Path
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

def vectors(case, verify_ir, inject, work, root, build, check, module, *, verify_rollback):
    config=work/'config.json'
    original=config.read_bytes()
    build('$v vector<int>;',reject='Type does not accept arguments: vector')
    build('$v RuntimeVector<int>;',reject='Type does not accept arguments: RuntimeVector')
    build('$h RuntimeHash<int,int>;',reject='Type does not accept arguments: RuntimeHash')
    options=json.loads(original)
    options['runtime_sources']=['collections']
    config.write_text(json.dumps(options))
    try:
        fills(case,verify_ir,inject,module,build)
        from composition_checks import acquired_owners, range_admission
        acquired_owners(case)
        range_admission(case, build)
        from record_checks import erased_slot_admission
        erased_slot_admission(case, build)
        exercise(case,verify_ir,inject,work,build)
        from nullable_vector_checks import verify as nullable_vectors
        nullable_vectors(case,verify_ir,inject,work,root,module,check,build,verify_rollback=verify_rollback)
        standard(case,verify_ir,inject,work,build)
        cursor_extents(case, work)
        clean_scalar_vectors(case,work,module,build)
        from collection_reset_checks import verify as clean_text_record_owners
        clean_text_record_owners(case, build)
        typed_membership(case,work,module,build)
        synchronous_vector_callbacks(case,work,module,build)
        capture_free_vector_callables(case,build)
        inline_owned_vector_reader(case,build)
        readonly_collection_callables(case,build)
        qualified_readonly_collection_callables(case,build)
        capture_free_text_vector_callables(case,build)
        managed_by_value_callables(case,build)
        caller_segments(case,verify_ir,inject,work,build)
        named_caller_segments(case,verify_ir,inject,work,build,module)
        fixed_caller_batches(case,verify_ir,inject,work,build)
        shared_root_throw(case,verify_ir,work,module)
        collection_names(case,work,build,check,module)
        composition(case, verify_rollback, work, check)
        from composition_checks import selected_destinations, owner_policies, mutation_trace
        owner_policies(case,verify_ir,inject,work)
        selected_destinations(case)
        mutation_trace(case,work)
        from factory_checks import factories,chains
        factories(case,verify_ir,inject,work,check)
        chains(case,check,build,work)
        edits(check,build,root,work)
        from text_checks import fields
        fields(case,verify_ir,inject,work,check,build)
        from hash_checks import clean_scalar_hashes, clean_unsigned_key_hashes, escaping_collection_reader, inline_owned_hash_reader
        from hash_checks import keys,maps,places,walks,reads,copied_text,synchronous_hash_callbacks,cursor_snapshot,live_hash_cursor
        escaping_collection_reader(case,work,module,build,verify_rollback)
        inline_owned_hash_reader(case,work,module,build)
        synchronous_hash_callbacks(case,work,module,build)
        clean_scalar_hashes(case,work,module)
        clean_unsigned_key_hashes(case, work, module, build)
        cursor_snapshot(case, work, module)
        live_hash_cursor(case, work, module)
        keys(case,work,root,build)
        maps(case,verify_ir,verify_rollback,work,root,build,check)
        from hash_checks import mixed_authored_rows
        mixed_authored_rows(case, root)
        from nullable_hash_checks import verify as nullable_hashes, verify_reserved_int_hash_range, verify_reserved_scalar_children
        from nullable_hash_checks import verify_reentrant_hash_replacement, verify_reserved_identity_keys
        from nullable_hash_checks import verify_reserved_nested_hash_value
        nullable_hashes(case,verify_ir,inject,work,root,module,check,build)
        verify_reserved_int_hash_range(case, build, verify_rollback)
        verify_reserved_scalar_children(case, build, verify_rollback)
        verify_reserved_nested_hash_value(case, build, verify_rollback)
        verify_reentrant_hash_replacement(case, verify_rollback)
        verify_reserved_identity_keys(case, build, verify_rollback)
        copied_text(case,verify_ir,inject,build)
        for group in (places,walks,reads):
            group(case,work,root,build,check)
    finally:
        config.write_bytes(original)

def cursor_extents(case, work):
    """Keep live extent gates for captured field aliases and private mutations."""
    label = 'authored_vector_cursor_extents'
    case(label, """
struct Owner {public vector<int> $items;}
function shrink(vector<int> &$items):void {$items->resize(1, 0);}
function stable(vector<int> $items):Iterator<int> {
    foreach ($items as $item) {yield $item;}
}
function mutating(vector<int> $items):Iterator<int> {
    foreach ($items as $index => $item) {
        yield $item;
        if ($index === 0) {shrink($items);}
    }
}
function live(shared<Owner> $owner):Iterator<int> {
    foreach ($owner->items as $item) {yield $item;}
}
$v vector<int> = [5, 7];
foreach (stable($v) as $item) {echo $item; shrink($v);}
echo "|";
foreach (mutating([5, 7]) as $item) {echo $item;}
echo "|";
$owner = new Owner();
$owner->items = [5, 7];
foreach (live($owner) as $item) {echo $item; shrink($owner->items);}
""", out='57|5|5')
    gen = work / label / 'gen'
    manifest = json.loads((gen / 'llvm-manifest.json').read_text())
    text = (gen / manifest['sources']['main.phs']).read_text()
    for producer, bounds in [('stable', 1), ('mutating', 2), ('live', 2)]:
        entry = 'define {i64, i64} @fn_Q_cursor_next_' + producer + '('
        body = text.split(entry, 1)[1].split('\n}', 1)[0]
        size = '@fn_Q_cursor_operation_' + producer + '_0('
        item = '@fn_Q_cursor_operation_' + producer + '_1('
        assert body.count('icmp slt i64') == bounds, (producer, body)
        assert body.count(size) == bounds and item in body, (producer, body)
    assert 'RuntimeVector_member_2_at(' in text


def clean_scalar_vectors(case, work, module, build):
    for constraint in ('', ' where T:Integer'):
        build(f'function reset_values<T>(vector<T> &$values): void{constraint} {{clean($values);}}',
              reject='Cannot clean storage of type vector<T>')

    source = work/'app/clean_scalar_vectors_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''function reset_flags(vector<bool> &$values): void {
    clean($values);
}
function cleaned_copy(vector<bool> $values): int {
    clean($values);
    return count($values);
}
''')
    try:
        case('authored_scalar_vector_default_reset', '''$flags vector<bool> = [true,false];
$before=$flags->capacity();
$copy=$flags;
$alias=&$flags;
if (cleaned_copy($flags) !== 0 || count($flags) !== 2) {return 1;}
reset_flags($alias);
if (count($flags) !== 0 || $flags->capacity() !== 0 || $before === 0) {return 2;}
clean($alias);
$flags[]=false;
$flags[]=true;
if ($alias[0] || !$alias[1] || !$copy[0] || $copy[1]) {return 3;}
$reals vector<float> = [2.5];
$ints vector<int> = [4];
$texts vector<string> = ["copied heap-owned scalar vector text"];
$oldText=$texts;
clean($reals);
clean($ints);
clean($texts);
if (!empty($reals) || !empty($ints) || !empty($texts)
    || $reals->capacity() !== 0 || $ints->capacity() !== 0 || $texts->capacity() !== 0
    || $oldText[0] !== "copied heap-owned scalar vector text") {return 4;}
$reals[]=1.25;
$ints[]=13;
$texts[]="new";
if ($reals[0] !== 1.25 || $ints[0] !== 13 || $texts[0] !== "new") {return 5;}
echo "ok";
''', out='ok')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def typed_membership(case, work, module, build):
    source = work/'app/typed_membership_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(r'''function needle_text(): string { echo "N"; return "bytes \0 after inline storage limit"; }
function source_text(): hash<string,string> {
    echo "S";
    return ["key-only" => "x", "valid" => "bytes \0 after inline storage limit"];
}
function tag(bool $strict): bool { echo "F"; return $strict; }
function source_flags(): vector<bool> { echo "B"; return [false,true]; }
function source_reals(): vector<float> { echo "R"; return [1.25,2.5]; }
function empty_flags(): vector<bool> { echo "E"; return []; }
function change_flags(vector<bool> &$values): bool { echo "M"; $values[0]=true; return false; }
''')
    try:
        case('authored_typed_membership', r'''if (!in_array(true, source_flags(), tag(false))) {return 1;}
if (!in_array(false, source_flags(), tag(true))) {return 2;}
if (in_array(false,[true])) {return 3;}
if (!in_array(2.5,source_reals(),tag(true))) {return 4;}
if (!in_array(1.25,source_reals(),tag(false))) {return 5;}
if (in_array(2.25,source_reals())) {return 6;}
if (!in_array(needle_text(),source_text(),tag(false))) {return 7;}
if (!in_array(needle_text(),source_text(),tag(true))) {return 8;}
if (in_array("key-only",source_text(),tag(false))) {return 9;}
if (in_array("bytes \0 different",source_text(),tag(true))) {return 10;}
if (!in_array(-0.0,[0.0],true)) { return 11; }
if (in_array(true,empty_flags(),tag(true))) { return 12; }
$flags vector<bool> = [false];
if (!in_array(true,$flags,change_flags($flags))) { return 13; }
echo "ok";
''', out='BFBFRFRFRNSFNSFSFSFEFMok')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()
    build('$values vector<float>=[2.0]; echo in_array(2,$values,false);',
          reject='in_array requires value traversal with a matching comparable scalar needle')
    build('$values vector<bool>=[true]; echo in_array(false,$values,1);',
          reject='in_array strict flag requires bool')
    case('authored_fixed_byte_membership', '''
        function row_index_for_membership(): int { echo "R"; return 1; }
        function strict_for_membership(bool $flag): bool { echo "F"; return $flag; }
        $rows fixed_array<fixed_array<byte,2>,2> = [[0,2],[4,255]];
        $empty fixed_array<byte,0> = [];
        echo in_array((byte)255, $rows[row_index_for_membership()], strict_for_membership(false)), "|";
        echo in_array((byte)255, $rows[0], strict_for_membership(true)), "|";
        echo in_array((byte)0, $empty, strict_for_membership(false));
    ''', out='RFtrue|Ffalse|Ffalse')
    build('$values fixed_array<byte,1>=[2]; echo in_array(2,$values);',
          reject='in_array requires value traversal with a matching comparable scalar needle')
    case('authored_typed_filter_scalars', '''
        $values vector<bool>=[false,true,false,true];
        $found = array_filter($values);
        foreach ($found as $key => $value) {echo $key, ":", $value, "|";}
        $floats vector<float>=[-0.0,1.25,0.0,-2.5];
        $dense = sequence_filter($floats,fn(float $v):bool => $v > 0.0);
        echo count($dense), ":", $dense[0];
    ''',out='1:true|3:true|1:1.25')
    case('authored_fixed_byte_transforms', '''
        class ByteRows {public fixed_array<fixed_array<byte,2>,2> $rows;}
        function row_index(int &$selections):int {$selections += 1; return 1;}
        $grid = new ByteRows();
        $grid->rows[1][1] = 201;
        $calls int = 0;
        $selections int = 0;
        $labels = array_map(fn(byte $item):string => (int)$item === 0 ? "" : "a long\\0label from the old row",
            $grid->rows[row_index($selections)]);
        $result = array_filter($grid->rows[row_index($selections)], function(byte $item) use (&$grid, &$calls):bool {
            $calls += 1;
            if ($calls === 1) {$grid = new ByteRows();}
            return (int)$item !== 0;
        });
        $rollback fixed_array<byte,2> = [2,4];
        try {
            $result = array_filter($rollback, function(byte $item):bool {
                if ((int)$item === 4) {throw Exception::make("stop");}
                return true;
            });
            return 1;
        } catch (Exception $error) {if ($error->get_message() !== "stop") {return 2;}}
        $empty fixed_array<byte,0> = [];
        $absent function<string(byte)>;
        echo $selections, ":", $calls, ":", count($labels), ":", strlen($labels[0]), ":", strlen($labels[1]), ":",
            count($result), ":", (int)$result[1], ":", (int)$grid->rows[1][1], ":",
            count(array_map($absent,$empty)), ":", count(array_filter($empty));
    ''',out='2:2:2:0:29:1:201:0:0:0')
    build('$values fixed_array<byte,1>=[2]; echo count(sequence_filter($values,fn(byte $x):bool => true));',
          reject='Unsupported collection for sequence_filter')


def synchronous_vector_callbacks(case, work, module, build):
    source = work/'app/synchronous_vector_callback_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''function change(vector<string> $v):string {
    echo "S";
    $v[0]="changed text exceeding the inline limit";
    return $v[0];
}
function swap(vector<string> $v):vector<string> {
    echo "W";
    $v[0]="changed vector text exceeding the inline limit";
    return $v;
}
function makeEntry(int $n):vector<int> {
    echo "B";
    $values vector<int> = [$n];
    try {
        if ($n<0) { throw new Exception("build refused"); }
        return $values;
    } finally { echo "F",8/$n; }
}
function readEntry(vector<int> $list):int {
    echo "R";
    $saved=$list[0];
    $list[0]=42;
    return $saved;
}
function fold(callback<int,vector<int>> $read, callback<vector<int>,int> $build):int {
    $values=$build(2);
    $answer=$read($values);
    if ($values[0] !== 2) {return 19;}
    return $answer;
}
function forward_fold(callback<int,vector<int>> $read, callback<vector<int>,int> $build):int {
    return fold($read,$build);
}
function forward_build(callback<vector<int>,int> $build,int $n):vector<int> {
    return $build($n);
}
''')
    setup = '''$dest vector<int> = [17];
'''
    try:
        case('synchronous_named_vector_callbacks', setup + '''$origin vector<string> = ["the caller keeps this long text independently"];
$edit function<string(vector<string>)>=change(...);
if ($edit($origin) !== "changed text exceeding the inline limit") {return 1;}
$swap function<vector<string>(vector<string>)>=swap(...);
$new=$swap($origin);
if ($new[0] !== "changed vector text exceeding the inline limit" ||
    $origin[0] !== "the caller keeps this long text independently") {return 2;}
if (forward_fold(readEntry(...),makeEntry(...)) !== 2) {return 3;}
try { $dest=forward_build(makeEntry(...),-1); return 4; }
catch(Exception $e) { echo "C",$e->get_message(); }
if ($dest[0] !== 17) {return 5;}
echo "ok";
''', out='SWBF4RBF-8Cbuild refusedok')
        case('synchronous_named_vector_callback_cancel', setup + '''
try { $dest=forward_build(makeEntry(...),0); }
finally { echo "K",$dest[0]; }
''', 1, 'BFK17', 'division_by_zero\n')
        build('forward_fold(fn($x)=>$x[0],makeEntry(...));',
              reject='Runtime 2 typed callbacks require a named synchronous target')
        build('$base vector<int>=[2]; $make function<vector<int>(int)>=fn($i)=>[$base[0]+$i];',
              reject='Unavailable runtime service: closures')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def capture_free_vector_callables(case, build):
    setup = '''function checked_word(int $amount):int {
    echo "V";
    return 8/$amount;
}
$make function<vector<int>(int)>=fn($i)=>[$i];
$copy function<vector<int>(vector<int>)>=fn($v)=>$v;
$initial=$make(7);
$next=$copy($initial);
$initial[0]=0;
if ($next[0] !== 7 || $initial[0] !== 0) {return 1;}
$one function<vector<int>(int)>=fn($i)=>[$i,checked_word($i)];
'''
    delayed = '''$two function<vector<int>(int)>=function(int $i):vector<int> {
    $out vector<int>=[$i];
    try {return $out;}
    finally {echo "F",8/$i;}
};
'''
    case('capture_free_vector_callables', setup + delayed + '''$three function<vector<int>(vector<int>)>=function(vector<int> $v):vector<int> {
    $v[0]=9;
    return $v;
};
if ($one(2)[1]!==4 || $two(2)[0]!==2) {return 4;}
$changed=$three($next);
if ($changed[0]!==9 || $next[0]!==7) {return 5;}
echo "ok";
''', out='VF4ok')
    case('capture_free_vector_arrow_rollback', setup + '''
try { $next=$one(0); }
finally { echo "K",$next[0]; }
''', 1, 'VK7', 'division_by_zero\n')
    case('capture_free_vector_block_rollback', setup + delayed + '''
try { $next=$two(0); }
finally { echo "K",$next[0]; }
''', 1, 'FK7', 'division_by_zero\n')
    build('$make function<vector<string>(int)>=fn($i)=>[(string)$i];',
          reject='Unavailable runtime service: closures')


def inline_owned_vector_reader(case, build):
    setup = '''function apply_owned(function<int(vector<int>)> $read,vector<int> $data):int {
    echo "O";
    return $read($data);
}
function source_vector():vector<int> {
    echo "A";
    return [7];
}
$saved vector<int> = [17];
'''
    case('inline_owned_vector_reader', setup + '''$read=apply_owned(fn($list)=>$list[0],source_vector());
$owned=apply_owned(function(vector<int> $copy):int {
    $old=$copy[0]; $copy[0]=3; echo "S"; return $old;
},$saved);
if ($read!==7 || $owned!==17 || $saved[0]!==17) {return 1;}
echo "ok";
''', out='AOOSok')
    case('inline_owned_vector_reader_failure', setup + '''
$result=19;
try {
    $result=apply_owned(function(vector<int> $copy):int {
        $copy[0]=3;
        echo "B";
        return 8/0;
    },$saved);
} finally { echo "K",$saved[0],"/",$result; }
''', 1, 'OBK17/19', 'division_by_zero\n')
    build(setup + '$offset=2; echo apply_owned(fn($list)=>$list[0]+$offset,$saved);',
          reject='Unavailable runtime service: closures')


def readonly_collection_callables(case, build):
    setup = '''$vectorRead function<int(const vector<int>&)>=fn(const &$x)=>$x[0];
$mapRead function<int(const hash<int,string>&)>=fn(const &$x)=>$x["k"];
$values vector<int> = [7];
$items hash<int,string> = ["k"=>3];
$result = 19;
'''
    case('readonly_collection_callables', setup + '''if ($vectorRead($values)!==7 || $mapRead($items)!==3) { return 1; }
$values[0]=13;
$items["k"]=15;
if ($vectorRead($values)!==13 || $mapRead($items)!==15) { return 2; }
echo "ok";
''', out='ok')
    case('readonly_vector_callable_bounds', setup + '''
$values->clear();
try { $result=$vectorRead($values); }
finally { echo "V",count($values),"/",$result; }
''', 1, 'V0/19', 'sequence_index_out_of_range\n')
    case('readonly_hash_callable_lookup', setup + '''
$items->clear();
try { $result=$mapRead($items); }
finally { echo "H",count($items),"/",$result; }
''', 1, 'H0/19', 'hash_missing_key\n')
    build('$bias=1; $read function<int(const vector<int>&)>=fn(const &$values)=>$values[0]+$bias;',
          reject='Unavailable runtime service: closures')
    build('$read function<int(const vector<int>&)>=function(const vector<int> &$values):int {$values[0]=4;return 0;};',
          reject='read-only')


def qualified_readonly_collection_callables(case, build):
    shapes = (
        ('integer_vector', 'vector<int>', '[1]'),
        ('text_vector', 'vector<string>', '["long text retained by the caller abcdefghijklmnop"]'),
        ('byte_vector', 'vector<byte>', '[(byte)252]'),
        ('text_keyed_integers', 'hash<int,string>', '["long key retained by the caller abcdefghijklmnop"=>1]'),
        ('text_keyed_text', 'hash<string,string>',
         '["long key retained by the caller abcdefghijklmnop"=>"long text retained by the caller abcdefghijklmnop"]'),
        ('integer_hash', 'hash<int,int>', '[4=>5]'),
        ('byte_key_hash', 'hash<int,byte>', '[(byte)4=>5]'),
    )
    template = r'''function read_collection(const COLLECTION &$items):int {
    if (count($items) === 0) throw Exception::make("empty borrowed collection");
    return count($items);
}
function relay_readonly(callback<int,const COLLECTION&> $reader, const COLLECTION &$items):int {
    return $reader($items);
}
$items COLLECTION = INITIAL;
$alias =& $items;
$named function<int(const COLLECTION&)> = read_collection(...);
$lambda function<int(const COLLECTION&)> = fn(const &$items) => read_collection($items);
echo relay_readonly(read_collection(...), $alias), $named($alias), $lambda($alias), "|";
$alias->clear();
$prior=99;
try { $prior=relay_readonly(read_collection(...), $items); return 1; }
catch (Exception $failure) { echo $failure->get_message(), ":", $prior, "|"; }
try { $prior=$named($items); return 2; }
catch (Exception $failure) { echo $failure->get_message(), ":", $prior, "|"; }
try { $prior=$lambda($items); return 3; }
catch (Exception $failure) { echo $failure->get_message(), ":", $prior, "|"; }
$items=INITIAL;
echo relay_readonly(read_collection(...), $alias), $named($alias), $lambda($alias);
'''
    expected = '111|' + 'empty borrowed collection:99|' * 3 + '111'
    for name, collection, initial in shapes:
        source = template.replace('COLLECTION', collection).replace('INITIAL', initial)
        case(f'qualified_readonly_{name}_callables', source, out=expected)
    build('function read(vector<byte> &$items):int {return count($items);}'
          'function relay(callback<int,vector<byte>&> $reader, vector<byte> &$items):int {return $reader($items);}',
          reject='Unsupported callback signature component: vector<byte>&')
    build('$f function<int(const vector<float>&)>=fn(const &$items)=>count($items);',
          reject='Unavailable runtime service: closures')


def capture_free_text_vector_callables(case, build):
    setup = '''$original vector<string> = ["caller retains this long original string"];
$answer="prior destination";
$success function<string(vector<string>)>=function(vector<string> $copy):string {
    echo "S";
    $copy[0]="independently mutated long callback string";
    return $copy[0];
};
$failure function<string(vector<string>)>=function(vector<string> $copy):string {
    echo "T";
    $copy[0]="private mutation before throwing a diagnostic";
    throw new Exception("callback refused");
};
try { $answer=$failure($original); return 1; }
catch(Exception $e) { echo "C",$e->get_message(); }
if ($answer!=="prior destination" || $original[0]!=="caller retains this long original string") { return 2; }
'''
    case('capture_free_text_vector_callable', setup + '''$answer=$success($original);
if ($answer!=="independently mutated long callback string"
    || $original[0]!=="caller retains this long original string") {return 3;}
echo "ok";
''', out='TCcallback refusedSok')
    case('capture_free_text_vector_callable_cancel', setup + '''$cancel function<string(vector<string>)>=function(vector<string> $copy):string {
    $copy[0]="private mutation before the finally guard";
    try { return $copy[0]; }
    finally { echo "F",8/0; }
};
try { $answer=$cancel($original); }
finally { echo "K",$answer,"|",$original[0]; }
''', 1,
         'TCcallback refusedFKprior destination|caller retains this long original string', 'division_by_zero\n')
    build('$suffix="tail"; $read function<string(vector<string>)>=fn($copy)=>$copy[0].$suffix;',
          reject='Unavailable runtime service: closures')


    value_transport = '''
        $original vector<string>=["caller retains this long original string","second"];
        $read function<int(vector<string>)>=function(vector<string> $copy):int {
            $count=count($copy);$copy->clear();return $count;
        };
        $produce function<vector<string>(vector<string>)>=function(vector<string> $copy):vector<string> {
            $copy[0]="independently mutated long callback string";
            return move($copy);
        };
    '''
    case('capture_free_text_vector_value_transport', value_transport + '''
        $result=$produce($original);
        $count=$read($original);
        if ($count!==2 || count($original)!==2 || $original[0]!=="caller retains this long original string") return 1;
        if ($result[0]!=="independently mutated long callback string" || $result[1]!=="second") return 2;
        echo "ok";
    ''', out='ok')
    case('capture_free_text_vector_word_failure', value_transport + '''
        $fail function<int(vector<string>)>=function(vector<string> $copy):int {
            $copy->clear();
            throw new Exception("word result");
        };
        $result=19;
        try {$result=$fail($original);}
        catch (Exception $failure) {echo $failure->get_message(),":",$result,":",count($original);}
    ''', out='word result:19:2')
    case('capture_free_text_vector_record_failure', value_transport + '''
        $cancel function<vector<string>(vector<string>)>=function(vector<string> $copy):vector<string> {
            $copy[0]="private mutation before the finally guard";
            try {return move($copy);}
            finally {throw new Exception("record result");}
        };
        $result vector<string>=["prior destination"];
        try {$result=$cancel($original);}
        catch (Exception $failure) {echo $failure->get_message(),":",$result[0],"|",$original[0];}
    ''', out='record result:prior destination|caller retains this long original string')


    integer_text_transport = '''
        function render(vector<int> $copy):string {
            $copy[0]=-42;
            return "heap-backed named text abcdefghijklmnop\\0".(string)$copy[0];
        }
        $original vector<int>=[17,252];
        $named function<string(vector<int>)>=render(...);
        $lambda function<string(vector<int>)>=function(vector<int> $copy):string {
            $copy[0]=-36;
            return "heap-backed lambda text abcdefghijklmnop\\0".(string)$copy[0];
        };
        echo $named($original),"|",$lambda($original),"|",$original[0],":",count($original);
    '''
    case('capture_free_integer_vector_text_transport', integer_text_transport,
         out='heap-backed named text abcdefghijklmnop\0-42|heap-backed lambda text abcdefghijklmnop\0-36|17:2')
    case('capture_free_integer_vector_text_failure', '''
        $original vector<int>=[17,252];
        $cancel function<string(vector<int>)>=function(vector<int> $copy):string {
            $copy[0]=-36;
            try {return "discarded heap-backed result abcdefghijklmnop".(string)$copy[0];}
            finally {throw new Exception("text result cancelled");}
        };
        $answer="prior heap-backed destination abcdefghijklmnop";
        try {$answer=$cancel($original);}
        catch (Exception $failure) {echo $failure->get_message(),":",$answer,"|",$original[0],":",count($original);}
    ''', out='text result cancelled:prior heap-backed destination abcdefghijklmnop|17:2')
    build('$f function<string(vector<bool>)>=function(vector<bool> $copy):string {return (string)count($copy);};',
          reject='Unsupported callback signature component: vector<bool>')
    build('$f function<string(const vector<int>&)>=function(const vector<int> &$copy):string {return (string)$copy[0];};',
          reject='Unavailable runtime service: closures')


def managed_by_value_callables(case, build):
    shapes = [
        ('byte_vector', 'vector<byte>', '[(byte)252]'),
        ('float_vector', 'vector<float>', '[4.5]'),
        ('byte_value_hash', 'hash<byte,string>', '["a heap-backed key abcdefghijklmnop"=>(byte)252]'),
        ('text_hash', 'hash<string,string>',
         '["a heap-backed key abcdefghijklmnop"=>"a heap-backed value abcdefghijklmnop\\0tail"]'),
        ('integer_hash', 'hash<int,int>', '[4=>5]'),
        ('byte_key_hash', 'hash<int,byte>', '[(byte)4=>5]'),
        ('integer_key_hash', 'hash<string,int>', '[4=>"a heap-backed value abcdefghijklmnop"]'),
        ('text_record_vector', 'vector<Row>', '[$row]'),
    ]
    body = r'''function word(COLLECTION $copy):int {$n=count($copy);$copy->clear();return $n;}
function identity(COLLECTION $copy):COLLECTION {return move($copy);}
function text(COLLECTION $copy):string {
    $n=count($copy);$copy->clear();return "long owning callback text abcdefghijklmnop\0".(string)$n;
}
function through_word(callback<int,COLLECTION> $call, const COLLECTION &$value):int {return $call($value);}
function through_identity(callback<COLLECTION,COLLECTION> $call, const COLLECTION &$value):COLLECTION {return $call($value);}
$original COLLECTION=INITIAL;
$named_word function<int(COLLECTION)>=word(...);
$lambda_word function<int(COLLECTION)>=function(COLLECTION $copy):int {$n=count($copy);$copy->clear();return $n;};
echo through_word(word(...),$original),$named_word($original),$lambda_word($original),count($original),"|";
$named_identity function<COLLECTION(COLLECTION)>=identity(...);
$lambda_identity function<COLLECTION(COLLECTION)>=function(COLLECTION $copy):COLLECTION {return move($copy);};
$a=through_identity(identity(...),$original);
$b=$named_identity($original);
$c=$lambda_identity($original);
echo count($a),count($b),count($c),"|";
$a->clear();$b->clear();$c->clear();
$named_text function<string(COLLECTION)>=text(...);
$lambda_text function<string(COLLECTION)>=function(COLLECTION $copy):string {
    $n=count($copy);$copy->clear();return "long owning callback text abcdefghijklmnop\0".(string)$n;
};
echo $named_text($original),"|",$lambda_text($original),"|",count($original);
'''
    expected = '1111|111|long owning callback text abcdefghijklmnop\0' '1|long owning callback text abcdefghijklmnop\0' '1|1'
    for name, collection, initial in shapes:
        declarations = ''
        if name == 'text_record_vector':
            declarations = ('struct Row {public int $n; public string $text;}'
                            '$row Row; $row->n=4; $row->text="original heap-backed row text abcdefghijklmnop";')
        case(f'owned_and_borrowed_{name}_transport',
             declarations + body.replace('COLLECTION', collection).replace('INITIAL', initial), out=expected)
    case('owned_text_hash_callback_rollback', r'''
        $key = "original heap-backed key abcdefghijklmnop\0tail";
        $text = "original heap-backed text abcdefghijklmnop\0tail";
        $input hash<string,string> = [$key=>$text];
        $identity function<hash<string,string>(hash<string,string>)> = fn($copy) => $copy;
        $result = $identity($input);
        $result["separate"] = "output-only";
        $cancelMap function<hash<string,string>(hash<string,string>)> = function($copy) {
            $copy->clear();
            throw Exception::make("map cancelled");
        };
        $cancelText function<string(hash<string,string>)> = function($copy) {
            $copy->clear();
            throw Exception::make("text cancelled");
        };
        $answer = "prior owning text";
        try { $result=$cancelMap($input); return 1; }
        catch (Exception $failure) { echo $failure->get_message(), "|"; }
        try { $answer=$cancelText($input); return 2; }
        catch (Exception $failure) { echo $failure->get_message(), "|"; }
        if (count($input) !== 1 || $input[$key] !== $text || count($result) !== 2
            || $result[$key] !== $text || $result["separate"] !== "output-only" || $answer !== "prior owning text") return 3;
    ''', out='map cancelled|text cancelled|')
    build('$f function<int(hash<byte,int>)>=function(hash<byte,int> $copy):int {return count($copy);};',
          reject='Unsupported callback signature component: hash<byte,int>')
    build('$f function<int(const vector<float>&)>=function(const vector<float> &$copy):int {return count($copy);};',
          reject='Unavailable runtime service: closures')


def exercise(case, verify_ir, inject, work, build):
    build('$b buffer<int>; $b->construct_repeated(3,529);',reject='Unknown buffer method construct_repeated')
    case('authored_vector_diagnostic_spelling','throw new Exception("negative_vector_size");',1,'','negative_vector_size\n')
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

def caller_segments(case, verify_ir, inject, work, build):
    source='''
        function keep<T>(T $value):T {return $value;}
        function rebase(vector<int> &$items, int &$index):int {
            echo "B"; $items = [5,7,9]; $index=0; return 100;
        }
        $items vector<int> = [2,3];
        $index=1;
        $out vector<int> = parallel {
            job (value: $before=$index, read: $span=segment($items,$index,2),
                 value: $after=rebase($items,$index)) {
                return keep<int>($span[$before]) + count($span) + $after;
            }
        };
        $items->clear();
        echo $index,"|",$out[0];
    '''
    case('caller_segment_snapshot',source,out='B0|111')
    invalid=source.replace('$index,2','$index,3')
    case('caller_segment_reached_bounds',invalid,1,'B','Segment bounds\n')
    ir='\n'.join(path.read_text() for path in (work/'caller_segment_snapshot'/'gen').glob('llvm-*.ll'))
    assert sum(line.startswith('define i64 @fn_g.keep(') for line in ir.splitlines()) == 1
    assert 'call i64 @fn_g.keep(ptr' in ir and 'define internal { i64, i64 } @caller.segment.' in ir
    assert not any(token in ir for token in ('@pthread','@scpp_segments_join','__cxa_'))
    rollback='''
        function run(int $offset, int $length, int $index):void {
            $items vector<int> = [2,3,7];
            $out vector<int> = [99];
            try {
                $out = parallel {
                    job (read: $span=segment($items,$offset,$length), value: $i=$index) {
                        return $span[$i];
                    }
                };
            } finally { echo $items[1],"|",$out[0]; }
        }
    '''
    case('caller_segment_commit',rollback+'run(1,2,1);',out='3|7')
    for name,args,diagnostic in [
        ('negative_length','0,-1,0','Segment bounds'),
        ('negative_offset','-1,1,0','Segment bounds'),
        ('overflow_length','2,9223372036854775807,0','Segment bounds'),
        ('past_backing','4,0,0','Segment bounds'),
        ('outside_grant','1,1,1','Segment index'),
        ('empty_grant','3,0,0','Segment index'),
    ]:
        case('caller_segment_'+name,rollback+'run('+args+');',1,'3|99',diagnostic+'\n')
    worker_failure=rollback.replace('return $span[$i];', 'return $span[0]/$i;')
    case('caller_segment_worker_failure',worker_failure+'run(1,2,0);',1,'3|99','division_by_zero\n')
    # The caller owns the first local allocation when the authored vector inputs come from their provider.
    verify_ir('caller_segment_commit',1,'3|99',FAILURE,lambda ir:inject(ir,1))
    owner='$items vector<int> = [3];'
    job='job (read: $s=segment($items,0,1)) {return $s[0];}'
    build(owner+'$out = parallel {'+job+job+'};',reject='requires one job with one read-only vector segment')
    build(owner+'$out = parallel {'+job.replace('read:', 'write:')+'};',
          reject='requires one job with one read-only vector segment')
    build(owner+'$out = parallel {'+job.replace('return $s[0];', 'echo $s[0]; return 1;')+'};',
          reject='MT safety:')


def named_caller_segments(case, verify_ir, inject, work, build, module):
    worker=work/'app'/'segment_worker.phs'
    body='''
        function observe(read_segment<int> $items): int {return $items[0];}
        function fail_index(read_segment<int> $items): int {return $items[1];}
    '''
    source='''
        $items vector<int> = [4,8];
        $alias = &$items;
        $out vector<int> = [99];
        try {$out = JOIN;} finally {echo $out[0],"|",$items[0],$items[1];}
    '''
    previous_sources=module['sources']
    module['sources']=['main.phs',worker.name]
    worker.write_text(body)
    try:
        cases=[
            ('parallel','parallel {observe(segment($alias,1,1));}',0,'8|48',''),
            ('builtin','mt_join(observe(segment($alias,1,1)))',0,'8|48',''),
            ('bounds','mt_join(observe(segment($alias,2,1)))',1,'99|48','Segment bounds\n'),
            ('index','mt_join(fail_index(segment($alias,0,1)))',1,'99|48','Segment index\n'),
            ('empty','mt_join(observe(segment($alias,2,0)))',1,'99|48','Segment index\n'),
        ]
        for label,join,status,out,error in cases:
            case('named_caller_segment_'+label,source.replace('JOIN',join),status,out,error)
        ir='\n'.join(path.read_text() for path in (work/'named_caller_segment_builtin'/'gen').glob('llvm-*.ll'))
        assert sum(line.startswith('define { i64, i64 } @fn_observe(ptr ') for line in ir.splitlines())==1
        assert 'call { i64, i64 } @fn_observe(ptr %view)' in ir
        assert not any(token in ir for token in ('@pthread','@scpp_segments_join','__cxa_'))
        verify_ir('named_caller_segment_builtin',1,'99|48',FAILURE,lambda ir:inject(ir,1))
        build(source.replace('JOIN','mt_join(observe(segment($items,0,1)),observe(segment($alias,1,1)))'),
              reject='requires one job with one read-only vector segment')
        build(source.replace('JOIN','observe($items)'),reject='to read_segment<int64>')
        worker.write_text(body.replace('return $items[0];','echo "unexpected"; return $items[0];'))
        build(source.replace('JOIN','mt_join(observe(segment($items,0,1)))'),reject='MT safety:')
        worker.write_text(body.replace('read_segment<int>','segment<int>'))
        build(source.replace('JOIN','mt_join(observe(segment($items,0,1)))'),
              reject='Writable vector segments require explicit workers: 1')
        worker.write_text(body)
        case('named_caller_segment_discard','''
            $items vector<int> = [4,8];
            mt_join(observe(segment($items,1,1)));
            echo $items[0],$items[1];
        ''',out='48')
        library=work/'named_segment_export'
        library.mkdir()
        (library/'module.json').write_text(json.dumps(dict(name='segment_export',kind='library',
                                                          general_api=True,sources=['worker.phs'])))
        (library/'worker.phs').write_text(body.replace('function observe','export function observe'))
        build('',name='named_segment_export',project=library,reject='MT segments unavailable in this runtime')
    finally:
        module['sources']=previous_sources
        worker.unlink()


def fixed_caller_batches(case, verify_ir, inject, work, build):
    workers='''
        function increment(segment<int> $items): int {
            $items[0]=$items[0]+1;
            return $items[0];
        }
        function observe(read_segment<int> $items): int {return $items[0];}
        function fail_index(read_segment<int> $items): int {return $items[1];}
    '''
    vector='$items vector<int> = [4,8]; $alias=&$items; '
    wrap=workers+vector+'''
        $out vector<int> = [99];
        try {$out = parallel (workers: 1) {JOBS};}
        finally {echo $items[0],$items[1],"|",$out[0];}
    '''
    case('fixed_caller_batch_join',wrap.replace('JOBS',
         'increment(segment($items,1,1)); increment(segment($alias,0,1));'),out='59|9')
    case('fixed_caller_batch_overlap',wrap.replace('JOBS',
         'increment(segment($items,0,1)); observe(segment($alias,0,1));'),
         1,'48|99','Overlapping read and write segments\n')
    case('fixed_caller_batch_exclusive',wrap.replace('JOBS',
         'increment(segment($items,0,1)); increment(segment($alias,0,1));'),
         1,'48|99','Overlapping exclusive segments\n')
    case('fixed_caller_batch_bounds',wrap.replace('JOBS',
         'increment(segment($items,0,1)); observe(segment($alias,2,1));'),
         1,'48|99','Segment bounds\n')
    case('fixed_caller_batch_worker_failure',wrap.replace('JOBS',
         'fail_index(segment($items,0,1)); increment(segment($alias,1,1));'),
         1,'49|99','Segment index\n')
    failing_workers=workers+'''
        function write_then_fail(segment<int> $items):int {
            $items[0]=$items[0]+1; return $items[1];
        }
        function write_then_divide(segment<int> $items):int {
            $items[0]=$items[0]+1; return 3/($items[0]-9);
        }
        $items vector<int> = [4,8,12];
        try {
            parallel (workers: 1) {
                write_then_fail(segment($items,0,1));
                write_then_divide(segment($items,1,1));
                increment(segment($items,2,1));
            };
        } finally {echo $items[0],$items[1],$items[2];}
    '''
    case('fixed_caller_batch_first_failure',failing_workers,1,'5913','Segment index\n')
    first='write_then_fail(segment($items,0,1));'
    second='write_then_divide(segment($items,1,1));'
    static_first=failing_workers.replace(first,'FIRST').replace(second,first).replace('FIRST',second)
    case('fixed_caller_batch_static_first',static_first,1,'5913','division_by_zero\n')
    both_owned=failing_workers.replace(second,'write_then_fail(segment($items,1,1));')
    case('fixed_caller_batch_owned_failures',both_owned,1,'5913','Segment index\n')
    case('fixed_caller_batch_inline_grants',vector+'''
        $out=parallel (workers: 1) {
            job (read: $first=segment($items,0,1), value: $change=5,
                 write: $second=segment($alias,1,1)) {
                $second[0]=$first[0]+$change; return $second[0];
            }
            job (read: $empty=segment($items,2,0)) {return count($empty);}
        };
        echo $out[0],$out[1],"|",$items[0],$items[1];
    ''',out='90|49')
    case('fixed_caller_batch_same_job_overlap',vector+'''
        try {
            parallel (workers: 1) {
                job (read: $first=segment($items,0,1), write: $second=segment($alias,0,1)) {
                    $second[0]=$first[0]+1; return $second[0];
                }
            };
        } finally {echo $items[0],$items[1];}
    ''',1,'48','Overlapping read and write segments\n')
    case('fixed_caller_batch_late_backing',workers+'''
        function rebase(vector<int> &$target):int {echo "S";$target=[5,7,9];return 0;}
    '''+vector+'''
        try {
            parallel (workers: 1) {
                increment(segment($items,2,1));
                job (read: $span=segment($alias,2,1), value: $i=rebase($alias)) {return $span[$i];}
            };
        } finally {echo count($items),"|",$items[2];}
    ''',1,'S3|9','Overlapping read and write segments\n')

    verify_ir('fixed_caller_batch_join',1,'59|99',FAILURE,lambda ir:inject(ir,1))
    ir='\n'.join(path.read_text() for path in (work/'fixed_caller_batch_join'/'gen').glob('llvm-*.ll'))
    assert not any(token in ir for token in ('@pthread','@scpp_segments_join','__cxa_'))
    build(workers+vector+'mt_join(increment(segment($items,0,1)),observe(segment($alias,1,1)));',
          reject='requires one job with one read-only vector segment')
    build(workers+vector+'parallel (workers: 2) {observe(segment($items,0,1));};',
          reject='requires one job with one read-only vector segment')
    readonly_batch = '''
        function examine(const vector<int> &$items):int {
            $out = parallel (workers: 1) {JOB};
            return $out[0];
        }
        $values vector<int> = [4,8];
        echo examine($values);
    '''
    case('fixed_caller_batch_readonly_source', workers+readonly_batch.replace('JOB',
         'observe(segment($items,1,1));'),out='8')
    for label, job in (
        ('named', 'increment(segment($items,1,1));'),
        ('inline', 'job (write: $part=segment($items,1,1)) {return count($part);}'),
    ):
        build(workers+readonly_batch.replace('JOB',job), name='deny_readonly_segment_'+label,
              reject='Cannot write through read-only reference: items')
    build(vector+'''
        parallel (workers: 1) {
            job (each: $i in 0 ..< 1, read: $part=segment($items,0,1)) {return $part[0];}
        };
    ''',reject='Caller-executed batches require fixed jobs')


def shared_root_throw(case, verify_ir, work, module):
    helper=work/'app'/'map_ops.phs'
    helper.write_text('''
        function map_or_fail<V,K>(K $key,V $value,bool $fail):hash<V,K> where K:HashKey {
            $out hash<V,K> = [];
            $out[$key]=$value;
            if ($fail) {throw new Exception("rollback");}
            return $out;
        }
    ''')
    main='''
        $map=map_or_fail<string,int>(8,"the old value stays independently owned",false);
        try {
            $map=map_or_fail<string,int>(8,"new data",true);
            echo "unexpected";
        } catch (Exception $error) {
            echo $error->get_message(),"|";
        } finally {
            echo $map[8];
        }
    '''
    previous_sources=module['sources']
    module['sources']=['main.phs',helper.name]
    try:
        case('shared_root_throw',main,out='rollback|the old value stays independently owned')
        ir='\n'.join(path.read_text() for path in (work/'shared_root_throw'/'gen').glob('llvm-*.ll'))
        assert sum(line.startswith('define i64 @fn_g.map_or_fail(') for line in ir.splitlines())==1
        assert 'call ptr @root.error.make(' in ir and '.state.raw = ptrtoint ptr %root.throw.' in ir
        assert not any(token in ir for token in ('@__cxa_', 'personality', 'invoke '))

        def fail_root_acquisition(text):
            start, separator, body=text.partition('define internal ptr @root.error.make(')
            if not separator:
                return text
            return start+separator+body.replace('%owner = call ptr @malloc(i64 %size)',
                                                 '%owner = inttoptr i64 0 to ptr',1)

        # Both the defining unit and the caller can execute a copy of the shared body.
        verify_ir('shared_root_throw',1,'the old value stays independently owned',FAILURE,fail_root_acquisition,provider=None)
    finally:
        module['sources']=previous_sources
        helper.unlink()


def standard(case, verify_ir, inject, work, build):
    case('standard_vector','''
        $a vector<int> = [4,5]; $a[0]+=2; $a[1]--; echo $a[0],$a[1];
        $b vector<byte> = [(byte)4]; $b[0]++;echo (int)$b[0];
        $c vector<float> = [4.5]; $c[0]+=2.0;echo (int)$c[0];
        $d vector<bool> = [true,false]; foreach($d as &$x){$x=!$x;}echo $d[0],$d[1];
        $e vector<string> = ["a"]; $e[0].="b"; echo $e[0];
    ''',out='6456falsetrueab')
    bodies(work,'standard_vector',4)
    # Private descriptors in the independently emitted text provider belong to that unit.
    units = (path.read_text() for path in (work/'standard_vector'/'gen').glob('llvm-*.ll'))
    ir, = (unit for unit in units if 'define i32 @main(' in unit)
    integer = [line for line in ir.splitlines() if ' = private constant {%physical, i64, i64}' in line]
    plain = [line for line in ir.splitlines() if ' = private constant %physical {' in line]
    assert sorted(line.split()[0] for line in integer) == [
        '@physical.integer.1.1.0.255', '@physical.integer.8.8.-9223372036854775808.9223372036854775807',
    ]
    assert sorted(line.split()[0] for line in plain) == ['@physical.string', '@physical.trivial.8.8']
    scalar = [line for line in integer + plain if not line.startswith('@physical.string ')]
    for kind, result in [('acquire', 'i1'), ('retire', 'void'), ('replace', 'i1')]:
        one = f'@trivial.1.{kind}'
        eight = f'@trivial.8.{kind}'
        assert ir.count(f'define internal {result} {one}(') == ir.count(f'define internal {result} {eight}(') == 1
        assert sum(f'ptr {one},' in line for line in scalar) == 1
        assert sum(f'ptr {eight},' in line for line in scalar) == 2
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
    ]:
        build(source,reject=error)

def collection_names(case,work,build,check,module):
    case('standard_hidden', '''
        class RuntimeVector {public int $id;}
        class RuntimeHash {public int $id;}
        $v=new RuntimeVector();$v->id=19;$h=new RuntimeHash();$h->id=23;
        $items vector<RuntimeVector>; $items[]=$v;
        $map hash<RuntimeHash,int>; $map[1]=$h;
        echo $items[0]->id,$map[1]->id;
    ''', out='1923')
    case('standard_imported_compatibility', '''
        namespace Client {
            use RuntimeVector as RawVector;
            use RuntimeHash as RawHash;
            use vector as CanonicalVector;
            use hash as CanonicalHash;
            function update(RawVector<int> &$items, RawHash<int,int> &$table):void {$items[]=9;$table[1]=8;}
            $items CanonicalVector<int>;
            $table CanonicalHash<int,int>;
            update($items,$table);
            echo $items[0],$table[1];
        }
    ''', out='98')
    build('class RuntimeVector {} class RuntimeVector {}',reject='Duplicate struct')
    saved=module.copy()
    helper=work/'app/local_collection_name.phs'
    try:
        module.update(entry='main.phs',sources=['main.phs',helper.name])
        source='$p RuntimeVector<int>;$v vector<int>=[31];echo $p->size(),"|",$v[0];'
        helper.write_text('// No application declaration owns the compatibility name.\n')
        check(source,out='0|31',name='standard_alias_owner')
        helper.write_text('data struct RuntimeVector<T>{public T $item;public function size():int{return 77;}}')
        changed=check(source,out='77|31',name='standard_alias_owner')
        assert changed['linked']
        helper.write_text('data struct RuntimeVector<T>{public T $item;}')
        build(source,name='standard_alias_owner',reject='Unknown method :generic_record:RuntimeVector')
        helper.write_text('// No application declaration owns the compatibility name.\n')
        restored=check(source,out='0|31',name='standard_alias_owner')
        clean=check(source,out='0|31',name='standard_alias_owner_clean')
        assert Path(restored['executable']).read_bytes()==Path(clean['executable']).read_bytes()
    finally:
        module.clear()
        module.update(saved)
        helper.unlink()

def composition(case, verify_rollback, work, check):
    case('nested_copy','''
        $v vector<vector<int>> = [[1,2],[3]];  $v[]=$v[0]; $w=$v; $v[0][0]=7; echo
        $v[0][0],$w[0][0],$v[2][0]; $v->remove(0);  echo $v[0][0];
    ''',out='7113')
    case('nested_resize','''
        $v vector<vector<string>> = [["abcdefghijklmnopqrstuvwxyz"],["b"]]; $v->reserve(12);
        $v[1]=$v[0];  $v->resize(4,$v[1]); $v->remove(0); $v->compact(); echo $v[2][0]; $v->clear();
    ''',out=LONG)
    case('triple','''
        $v vector<vector<vector<int>>> = [[[7]]]; echo $v[0][0][0];  foreach($v as $a){foreach($a as
        $b){echo $b[0]; }}
    ''',out='77')
    case('record_vector','''
        struct Row {public string $s;  public vector<int> $n; }  $v vector<Row>; $x Row;
        $x->s="abcdefghijklmnopqrstuvwxyz"; $x->n[]=9; $v[]=$x; $y=$v[0]; echo $y->n[0],$y->s;
    ''',out='9'+LONG)
    case('nested_forward','''
        function first<T>(const vector<T> &$v):T {return $v[0]; }  function push<T>(vector<T> &$v,T
        $x):void {$v[]=$x; }  $v vector<vector<int>>;  $u vector<int> = [4];  push<vector<int>>($v,$u);
        $w=first<vector<int>>($v);  echo $w[0];  $z vector<vector<string>>;  $x vector<string> =
        ["abc"]; push<vector<string>>($z,$x);  $y=first<vector<string>>($z); echo $y[0];
    ''',out='4abc')
    bodies(work,'nested_forward',4)
    case('owner_alias','''
        class Node {public int $n; public function __destruct(){echo $this->n; }}  $n=new Node();
        $n->n=7; $v vector<Node>; $v[]=$n; $v[]=$v[0]; $v->reserve(12); $v[0]=$n; $v->remove(0);
        $q=$v[0]; $q->n=9; echo $n->n; $v->clear(); echo 1;
    ''',out='919')
    case('owner_buffer','''
        class Node {public int $n; public function __destruct(){echo $this->n; }}  $n=new Node();
        $n->n=7; $b buffer<Node>;  $b->grow_to(1); $b->construct_next($n); $n->n=8; $b->clear();
    ''',out='8')
    case('owner_record','''
        class Node {public int $n; public function __destruct(){echo $this->n; }}  struct Pair {public
        Node $first;  public string $s; }  $n=new Node(); $n->n=7; $r Pair; $r->first=$n; $r->s="abc";
        $v vector<Pair>; $v[]=$r; $q=$v[0]; echo $q->s;
    ''',out='abc7')
    case('inner_record','''
        struct A {public int $x; }  struct B {public A $a; public string $s; }  $v vector<B>;  $b B;
        $b->a->x=6; $b->s="abc"; $v[]=$b; $w=$v[0]; echo $w->a->x,$w->s;
    ''',out='6abc')
    case('wide_record','''
        struct Big {public int $a; public int $b; public int $c; public int $d; }  $v vector<Big>;  $x
        Big; $x->d=76;  $v[]=$x;  $y=$v[0]; echo $y->d;
    ''',out='76')
    case('wide_managed','''
        struct Row {public string $s;  public int $n; }  $v vector<Row>; $x Row;
        $x->s="abcdefghijklmnopqrstuvwxyz"; $x->n=9; $v[]=$x; $y=$v[0]; echo $y->n,$y->s;
    ''',out='9'+LONG)
    case('owner_final','''
        class Node {public int $n; public function __destruct(){echo $this->n; }}  function
        put(vector<Node> &$v):void {$n=new Node(); $n->n=7; $v[]=$n; }  $v vector<Node>; put($v);
        $v->clear(); echo 1;
    ''',out='71')
    case('record_buffer','''
        struct Row {public string $s; }  $b buffer<Row>;  $b->grow_to(1); $r Row; $r->s="abc";
        $b->construct_next($r); $q=$b->read_initialized(0); echo $q->s;
    ''',out='abc')
    case('nested_rhs','''
        function change(vector<vector<int>> &$v):int {$v->reserve(32); echo 2; return 5; }  $v
        vector<vector<int>> = [[3]]; $v[0][0]+=change($v); echo $v[0][0];
    ''',out='28')
    case('element_identity','''
        function ident<T>(T $x):T{return $x; }  class Obj {public int $x; }  struct Small {public int
        $x; }  $a Small; $a->x=42; $b=ident<Small>($a); echo $b->x; $h=new Obj(); $j=ident<Obj>($h);
        $j->x=8; echo $h->x; $v vector<int> = [4]; $w=ident<vector<int>>($v); echo $w[0];
    ''',out='4284')
    bodies(work,'element_identity',3)
    case('nested_walk','''
        $v vector<vector<int>> = [[1],[2]]; foreach ($v as &$x){$x=[3]; }echo $v[0][0];
    ''',out='3')
    case('record_atomic','''
        struct Row {public string $a;  public string $b; }  $r Row; $r->a="abcdefghijklmnopqrstuvwxyz";
        $r->b="ABCDEFGHIJKLMNOPQRSTUVWXYZ";  $v vector<Row>;  $v->reserve(3); try{$v->resize(3,$r);
        }finally{echo count($v); }
    ''',out='3')
    case('nested_atomic','''
        $v vector<vector<string>> = [["abcdefghijklmnopqrstuvwxyz","ABCDEFGHIJKLMNOPQRSTUVWXYZ"]];
        $v->reserve(4);  try{$v->resize(3,$v[0]); }finally{echo count($v),$v[0][0]; }
    ''',out='3'+LONG)
    case('nested_replace','''
        $v vector<vector<string>> = [["abcdefghijklmnopqrstuvwxyz"],["ABCDEFGHIJKLMNOPQRSTUVWXYZ"]];
        try{$v[0]=$v[1]; }finally{echo $v[0][0]; }
    ''',out=LONG.upper())
    case('record_destructor_vector','''
        struct Row {public int $n; public function __destruct(){echo "D",$this->n;}}
        $v vector<Row>;$x Row;$x->n=9;$v[]=$x;$x->n=7;
        echo "S",count($v),$v[0]->n;
        $v->clear();echo "C",count($v);
    ''',out='D9S19D9D9C0D7')
    case('wide_row_change','''
        struct Row {public int $a;public int $b;public int $c;public int $d;} function foo<T>(T $a,T $b):T{$x=$a;$x=$b;return $x;} $a Row;$b Row;$b->d=76;$c=foo<Row>($a,$b);echo $c->d;
    ''',out='76')
    case('independent_slots','''
        function pair<T>(const T &$x,const T &$y):T{$a T=$x; $b T=$y;return $a;}
        function relay<T>(const T &$x):T{return pair<T>($x,$x);}
        $a hash<int,int>=[1=>76];$c=relay<hash<int,int>>($a);$a->clear();echo $c[1];
        $x byte=99;echo (int)relay<byte>($x);
    ''',out='7699')

    # Count across all units. The surrounding construction and the final diagnostic
    # read also allocate. Only failures inside the update must preserve the old value.
    verify_rollback('record_atomic', range(4, 12), '0', '3')
    verify_rollback('nested_atomic', range(12, 24), '1'+LONG, '3'+LONG)
    verify_rollback('nested_replace', range(13, 17), LONG, LONG.upper())
    verify_rollback('nested_atomic', range(24, 28), '3', '3'+LONG)
    verify_rollback('nested_replace', range(17, 20), '', LONG.upper())

    source='struct Row {public string $s;} $r Row;$r->s="abc";$v vector<Row>;$v[]=$r;$w=$v[0];echo $w->s;'
    check(source,out='abc',name='composed_edit')
    source=source.replace('public string','public int $n;public string')
    check(source,out='abc',name='composed_edit')
    assert not check(source,out='abc',name='composed_edit')['linked']
    check(source,out='abc',name='composed_clean')
    def units(name):
        return sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
    assert units('composed_edit') == units('composed_clean')


def fills(case, verify_ir, inject, module, build):
    case('filled_order','''
        function mark(int $n):int {echo $n;return $n;}
        $empty vector<int> = vector_filled(mark(0),mark(5));
        $filled=vector_filled(3,"abc");echo count($empty),$filled[2];
        $filled->reserve(30);$filled->compact(7);echo $filled->capacity();
        $filled->compact();echo $filled->capacity();
    ''',out='050abc73')
    case('filled_owned','''
        try {
            $s="abcdefghijklmnopqrstuvwxyz";
            $v=vector_filled(3,$s);
            $s="";$v[0]="";
            echo count($v),$v[1],$v[2];
        } finally {echo "F";}
    ''',out='3'+LONG*2+'F')
    for n in range(1,6):
        verify_ir('filled_owned',1,'F',FAILURE,lambda ir:inject(ir,n))
    case('filled_error','''
        function observe():int {echo "V";return 4;}
        try {$v=vector_filled(-1,observe());}finally{echo "F";}
    ''',1,'VF','negative_vector_size\n')
    module['general_api']=False
    try:
        build('$v=vector_filled(2,1);',reject='Unknown function: vector_filled')
    finally:
        module['general_api']=True
