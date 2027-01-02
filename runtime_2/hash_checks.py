"""Private checks on an isolated installation, including trusted-only physical operations."""
import json
import re

from generic_checks import bodies, hash_bodies
from managed_checks import FAILURE

def keys(case,work,root,build):
    build('echo __runtime_first64(7);',reject='Unknown function: __runtime_first64')
    unit=root/'runtime_2/collections/vector.phs'
    before=unit.read_bytes()
    try:
        with unit.open('a') as f:
            f.write('''
function observe_key<K>(K $key):int where K:HashKey{return __scpp_key_hash($key);}
function relay_key<A,B>(A $x,B $y):int where A:HashKey,B:HashKey{return observe_key<B>($y);}
function same_key<K>(K $x,K $y):bool where K:HashKey{return __scpp_key_equal($x,$y);}
''')
        case('key_projection',r'''
            $zero string;
            echo same_key<string>($zero,""),same_key<string>("a\0b","a\0c");
            echo same_key<int>(-1,0),same_key<byte>((byte)255,(byte)255);
            echo observe_key<string>($zero)===observe_key<string>("");
            echo relay_key<int,string>(7,"abcdefghijklmnopqrstuvwxyz")===observe_key<string>("abcdefghijklmnopqrstuvwxyz");
            echo relay_key<string,int>("k",-1)===observe_key<int>(-1);
            echo observe_key<byte>((byte)255)>=0;
        ''',out='truefalsefalsetruetruetruetruetrue')
        bodies(work,'key_projection',3)
        with unit.open('a') as f:
            f.write('''
function lanes(const buffer<int> &$b,int $offset):int{return __runtime_group_masks($b,$offset,1);}
function scan_bits(int $x):void {
    echo __runtime_first32($x),__runtime_first64($x),__runtime_rest32($x),__runtime_rest64($x);
    echo __runtime_bits(__runtime_set_byte(0,7,255),56,255);
}
''')
        case('key_bits','scan_bits(0);scan_bits(4294967296);',out='326400255323200255')
        prefix='$b buffer<int>;$b->grow_to(6);'+'$b->construct_next(1);'*4
        case('key_masks',prefix+'echo lanes($b,0);echo lanes($b,1);',1,'-72340177099357951','buffer_index_out_of_range\n')
        case('key_short','$b buffer<int>;echo lanes($b,0);',1,'','buffer_index_out_of_range\n')
        case('key_negative',prefix+'echo lanes($b,-1);',1,'','buffer_index_out_of_range\n')
    finally:
        unit.write_bytes(before)

def mixed_authored_rows(case, root):
    fixture = root/'hash_record_mixed.phs'
    if not fixture.is_file():
        fixture = root/'compiler/tests/fixtures/lowered_ir/hash_record_mixed/main.phs'
    label = 'invoice-0123456789-abcdefghijklmno'
    case('authored_hash_mixed_fields', fixture.read_text(),
         out=f'D1|2{label}/7|D1D12{label}/7|9{label}!/8|D2D1D2RD1P7|D2P8|')


def cursor_snapshot(case, work, module):
    """Retain checked key/value delivery when removals change the private map's extent."""
    source = work / 'app/hash_cursor_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text("""
struct EntryGuard {public function __destruct() {echo "D";}}
function snapshot_entries(hash<int,int> $entries):Iterator<int,int> {
    try {
        foreach ($entries as $key => $value) {
            try {
                $guard EntryGuard;
                yield $key => $value;
                if ($key === 10) {remove_entries($entries);}
            }
            finally {
                echo "I", $value;
            }
        }
    }
    finally {
        echo "O", count($entries);
    }
}
""")
    label = 'authored_hash_cursor_snapshot'
    try:
        case(label, """
function remove_entries(hash<int,int> &$entries):void {
    echo "M";
    if (!$entries->remove(1000000000) || !$entries->remove(0)) {
        throw new Exception("missing removal");
    }
}
function observe(bool $abandon):void {
    $source hash<int,int> = [10 => 5, 1000000000 => 6, 0 => 7, -9 => 8];
    $cursor = snapshot_entries($source);
    $source[10] = 50;
    foreach ($cursor as $key => $value) {echo "[", $key, "=", $value, "]"; break;}
    $source[-9] = 80;
    echo "A";
    if ($abandon) {return;}
    foreach ($cursor as $key => $value) {echo "[", $key, "=", $value, "]";}
    echo "|", count($source), ":", $source[-9];
}
observe(false);
echo "|";
observe(true);
""", out='[10=5]AMDI5[-9=8]DI8O2|4:80|[10=5]ADI5O4')
        gen = work / label / 'gen'
        manifest = json.loads((gen / 'llvm-manifest.json').read_text())
        provider = (gen / manifest['sources'][source.name]).read_text()
        advance = provider.split('define {i64, i64} @fn_Q_cursor_next_snapshot_entries(', 1)[1].split('\n}', 1)[0]
        assert advance.count('icmp slt i64') == 2, advance
        assert advance.count('@fn_Q_cursor_operation_snapshot_entries_1(') == 2, advance
        assert 'RuntimeHash_member_6_key_at(' in provider and 'RuntimeHash_member_8_value_at(' in provider
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def live_hash_cursor(case, work, module):
    """Keep live limits and checked reads on the selected shared hash field."""
    source = work / 'app/live_hash_cursor_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text(r"""struct Holder {
    public hash<int,int> $entries;
}

struct MapGuard {
    public function __destruct() {
        echo "D";
    }
}

function live_entries(shared<Holder> $owner): Iterator<int,int> {
    try {
        foreach ($owner->entries as $key => $value) {
            try {
                $guard MapGuard;
                yield $key => $value;
            }
            finally {
                echo "I", $value;
            }
        }
    }
    finally {
        echo "O", count($owner->entries);
    }
}
""")
    label = 'authored_live_hash_cursor'
    try:
        case(label, r"""function mutate(hash<int,int> &$entries, bool $grow): void {
    echo "M";
    $entries->reserve(64);
    if (!$entries->remove(1000000000) || !$entries->remove(0)) {
        throw new Exception("missing removal");
    }
    $entries[-9] = 80;
    if ($grow) {
        $entries[1000000000] = 60;
        $entries[0] = 70;
        $entries[200] = 90;
    }
}

function run(bool $abandon, bool $grow): void {
    $source = new Holder();
    $source->entries = [10 => 5, 1000000000 => 6, 0 => 7, -9 => 8];
    $alias = $source;
    $cursor = live_entries($source);
    $alias->entries[10] = 50;
    foreach ($cursor as $key => $value) {
        echo "[", $key, "=", $value, "]";
        break;
    }
    echo "A";
    mutate($alias->entries, $grow);
    if ($abandon) {
        return;
    }
    $source = new Holder();
    foreach ($cursor as $key => $value) {
        echo "[", $key, "=", $value, "]";
    }
    echo "|", count($alias->entries), ":", $alias->entries[-9];
}
run(false, false);
echo "|";
run(true, false);
echo "|";
run(false, true);
""", out='[10=50]AMDI50[-9=80]DI80O2|2:80|[10=50]AMDI50O2|[10=50]AMDI50[-9=80]DI80[1000000000=60]DI60[0=70]DI70O5|5:80')
        gen = work / label / 'gen'
        manifest = json.loads((gen / 'llvm-manifest.json').read_text())
        provider = (gen / manifest['sources'][source.name]).read_text()
        advance = provider.split('define {i64, i64} @fn_Q_cursor_next_live_entries(', 1)[1].split('\n}', 1)[0]
        assert advance.count('icmp slt i64') == 2, advance
        pin = re.search(r'store ptr %pin\.owner\.[\d.]+, ptr (%local\.owner\.\d+)', advance)
        assert pin and advance.count(f'@fn_Q_cursor_operation_live_entries_1(ptr {pin[1]})') == 2, advance
        for read in ('key_at', 'value_at'):
            assert 'RuntimeHash_member_' + str(len(read)) + '_' + read + '(' in provider
        assert 'call void @retain(ptr %pin.owner.' in advance
        assert re.search(r'call void @release\(ptr %pin\.owner\.\d+\)', provider)
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def clean_unsigned_key_hashes(case, work, module, build):
    source = work / 'app/clean_unsigned_hash_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name],
                  dependencies={'runtime': {'modules': ['numeric']}})
    source.write_text('''
function reset_map(hash<string,uint64> &$items):void {
    clean($items);
}
''')
    try:
        heap = 'heap allocated text with counted\0bytes'
        case('authored_unsigned_key_hash_default_reset', r'''
$first = stable_hash_string_u64("first");
$second = stable_hash_string_u64("second");
$items hash<string,uint64> = [$first=>"heap allocated text with counted\0bytes", $second=>"second"];
$saved = $items;
$alias = &$items;
reset_map($alias);
echo count($items), ":", isset($items[$first]), ":", count($saved), "|";
clean($items);
$items[$second] = "refilled";
if ($alias[$second] !== "refilled" || $saved[$first] !== "heap allocated text with counted\0bytes") {return 1;}
foreach ($saved as $value) { echo $value, "|"; }
echo $alias[$second];
''', out=f'0:false:2|{heap}|second|refilled')

        build('$word = stable_hash_string_u64("first"); clean($word);',
              reject='Cannot clean storage of type uint64')
        build('$items hash<?string,uint64>; clean($items);',
              reject='Cannot clean storage of type hash<nullable<string>, uint64>')
        build('class Key {} $items hash<int,Key>; clean($items);',
              reject='Cannot clean storage of type hash<int64, Key>')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def clean_scalar_hashes(case, work, module):
    source = work/'app/clean_scalar_hash_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''function reset_texts(hash<string,string> &$items): void {
    clean($items);
}
function cleaned_copy(hash<string,string> $items): int {
    clean($items);
    return count($items);
}
''')
    try:
        case('authored_scalar_hash_default_reset', r'''$key = "z\0 long heap-owned key for the old hash";
$value = "long heap-owned value for the old hash";
$items hash<string,string> = [$key => $value, "b" => "no", "a" => "also"];
$copy=$items;
$alias=&$items;
if (cleaned_copy($items) !== 0 || count($items) !== 3) { return 1; }
reset_texts($alias);
if (count($items) !== 0 || isset($items[$key])) { return 2; }
clean($alias);
$items["second"]="new";
$items[$key]="refilled";
if ($alias[$key] !== "refilled" || $copy[$key] !== $value || count($copy) !== 3) { return 3; }
foreach ($copy as $name => $old) { echo strlen($name),"/",strlen($old)," "; }
foreach ($items as $name => $new) { echo $new," "; }
$words hash<int,string> = ["w" => 17];
$word_snapshot=$words;
clean($words);
if (count($words)!==0 || $word_snapshot["w"]!==17) {return 4;}
$texts hash<string,int> = [2 => $value];
$text_snapshot=$texts;
clean($texts);
if (count($texts)!==0 || $text_snapshot[2]!==$value) {return 5;}
$integers hash<int,int> = [7 => 13];
$old_integer=$integers;
clean($integers);
$integers[7]=19;
if ($integers[7]!==19 || $old_integer[7]!==13) {return 6;}
echo "ok";
''', out='39/38 1/2 1/4 new refilled ok')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def synchronous_hash_callbacks(case, work, module, build):
    source = work/'app/synchronous_hash_callback_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''function change(hash<int,string> $x):int {
    echo "S";
    $x["k"]=12;
    return $x["k"];
}
function make_table(int $n):hash<int,string> {
    echo "B";
    $table hash<int,string> = ["k"=>$n,"another long key beyond inline storage"=>2];
    try {
        if ($n<0) { throw new Exception("build refused"); }
        return $table;
    } finally { echo "F",8/$n; }
}
function fold_table(callback<int,hash<int,string>> $read, callback<hash<int,string>,int> $build):int {
    $values=$build(2);
    $answer=$read($values);
    if ($values["k"] !== 2) {return 19;}
    return $answer;
}
function forward_fold(callback<int,hash<int,string>> $read, callback<hash<int,string>,int> $build):int {
    return fold_table($read,$build);
}
function forward_build(callback<hash<int,string>,int> $build,int $n):hash<int,string> {
    return $build($n);
}
function read_table(const hash<int,string> &$read, int $suffix):int {
    echo "R";
    return $read["k"] + $suffix;
}
function replace_value(hash<int,string> &$items):int {
    echo "W";
    $items["k"]=10;
    return 2;
}
function call_read(callback<int,const hash<int,string>&,int> $read, const hash<int,string> &$items):int {
    return $read($items, 3);
}
''')
    setup = '''$dest hash<int,string> = ["k"=>17];
'''
    try:
        case('synchronous_named_hash_callbacks', setup + '''$origin hash<int,string> = ["k"=>3,"another long key beyond inline storage"=>9];
$edit function<int(hash<int,string>)>=change(...);
if ($edit($origin) !== 12 || $origin["k"] !== 3) {return 1;}
$build function<hash<int,string>(int)>=make_table(...);
$new=$build(4);
if ($new["k"]!==4 || $new["another long key beyond inline storage"]!==2) { return 2; }
if (forward_fold(change(...),make_table(...)) !== 12) {return 3;}
try { $dest=forward_build(make_table(...),-1); return 4; }
catch(Exception $e) { echo "C",$e->get_message(); }
if ($dest["k"] !== 17) {return 5;}
echo "ok";
''', out='SBF2BF4SBF-8Cbuild refusedok')
        case('synchronous_named_hash_callback_cancel', setup + '''
try { $dest=forward_build(make_table(...),0); }
finally { echo "K",$dest["k"]; }
''', 1, 'BFK17', 'division_by_zero\n')
        case('synchronous_named_hash_callback_readonly', '''$items hash<int,string> = ["k"=>7];
$inspect function<int(const hash<int,string>&,int)>=read_table(...);
if ($inspect($items,replace_value($items)) !== 12 || $items["k"]!==10) { return 1; }
if (call_read(read_table(...),$items) !== 13) {return 2;}
echo "ok";
''', out='WRRok')
        build('forward_fold(fn($x)=>$x["k"],make_table(...));',
              reject='Runtime 2 typed callbacks require a named synchronous target')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def inline_owned_hash_reader(case, work, module, build):
    source = work/'app/inline_owned_hash_reader_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''function apply_owned(function<int(hash<int,string>)> $read,hash<int,string> $data):int {
    echo "O";
    return $read($data);
}
''')
    setup = r'''$original hash<int,string> = ["k"=>3, "a binary \0 key beyond inline capacity"=>7];
$answer=19;
'''
    try:
        case('inline_owned_hash_reader_unused',
             '$read function<int(hash<int,string>)>=function(hash<int,string> $x):int {return $x["k"];};')
        case('inline_owned_hash_reader', setup + r'''$read function<int(hash<int,string>)>=function(hash<int,string> $copy):int {
    $copy["k"]=12;
    $copy["added"]=9;
    echo "S";
    return $copy["k"] + $copy["a binary \0 key beyond inline capacity"];
};
if ($read($original)!==19 || apply_owned($read,$original)!==19
    || $original["k"]!==3 || $original["a binary \0 key beyond inline capacity"]!==7
    || isset($original["added"]) || count($original)!==2) {return 1;}
foreach ($original as $key=>$value) { echo strlen($key),"/",$value," "; }
echo "ok";
''', out='SOS1/3 37/7 ok')
        case('inline_owned_hash_reader_guard', setup + '''
try {
    $answer=apply_owned(function(hash<int,string> $copy):int {
        $copy["k"]=12;
        $copy["added"]=9;
        echo "B";
        return 8/0;
    },$original);
} finally { echo "K",$original["k"],"/",$answer; }
''', 1, 'OBK3/19', 'division_by_zero\n')
        case('inline_owned_hash_reader_throw', setup + '''
try {
    $answer=apply_owned(function(hash<int,string> $copy):int {
        $copy["k"]=12;
        $copy["added"]=9;
        echo "B";
        throw new Exception("hash callback refused");
    },$original);
    return 2;
} catch (Exception $failure) { echo "C",$failure->get_message(); }
  finally { echo "K",$original["k"],"/",$answer; }
''', out='OBChash callback refusedK3/19')
        case('inline_owned_hash_result_transport', setup + r'''function keep_table(hash<int,string> $copy):hash<int,string> {
    $copy["k"]=14;
    return move($copy);
}
$named function<hash<int,string>(hash<int,string>)>=keep_table(...);
$lambda function<hash<int,string>(hash<int,string>)>=function(hash<int,string> $copy):hash<int,string> {
    $copy["k"]=23;
    return move($copy);
};
$named_result=$named($original);
$result=$lambda($original);
$result["added"]=9;
echo $named_result["k"],"|",$result["k"],"|",$result["a binary \0 key beyond inline capacity"],"|";
echo $original["k"],":",count($original);
''', out='14|23|7|3:2')
        case('inline_owned_hash_text_transport', setup + r'''function render_table(hash<int,string> $copy):string {
    $copy["k"]=14;
    return "heap-backed named text abcdefghijklmnop\0".(string)$copy["k"];
}
$named function<string(hash<int,string>)>=render_table(...);
$lambda function<string(hash<int,string>)>=function(hash<int,string> $copy):string {
    $copy["k"]=23;
    return "heap-backed lambda text abcdefghijklmnop\0".(string)$copy["k"];
};
echo $named($original),"|",$lambda($original),"|",$original["k"],":",count($original);
''', out='heap-backed named text abcdefghijklmnop\0' '14|heap-backed lambda text abcdefghijklmnop\0' '23|3:2')
        case('inline_owned_hash_result_and_text_failure', setup + '''
$record function<hash<int,string>(hash<int,string>)>=function(hash<int,string> $copy):hash<int,string> {
    $copy["k"]=14;
    try {return move($copy);}
    finally {throw new Exception("hash result cancelled");}
};
$text function<string(hash<int,string>)>=function(hash<int,string> $copy):string {
    $copy["k"]=23;
    try {return "discarded heap-backed result abcdefghijklmnop".(string)$copy["k"];}
    finally {throw new Exception("text result cancelled");}
};
$prior hash<int,string>=["k"=>42];
$answer_text="prior heap-backed destination abcdefghijklmnop";
try {$prior=$record($original);}
catch (Exception $failure) {echo $failure->get_message(),":",$prior["k"],"|";}
try {$answer_text=$text($original);}
catch (Exception $failure) {echo $failure->get_message(),":",$answer_text,"|",$original["k"],":",count($original);}
''', out='hash result cancelled:42|text result cancelled:prior heap-backed destination abcdefghijklmnop|3:2')
        build('$f function<string(const hash<int,string>&)>=function(const hash<int,string> &$copy):string '
              '{return (string)$copy["k"];};', reject='Unavailable runtime service: closures')
        build('$suffix=1; $read function<int(hash<int,string>)>=fn($copy)=>$copy["k"]+$suffix;',
              reject='Unavailable runtime service: closures')
        build('$bias=1; $read function<int(const hash<int,string>&)>=fn(const &$copy)=>$copy["k"]+$bias;',
              reject='Unavailable runtime service: closures')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def escaping_collection_reader(case, work, module, build, verify_rollback):
    source = work/'app/escaping_collection_reader_provider.phs'
    original_module = module.copy()
    module.update(entry='main.phs', sources=['main.phs', source.name])
    source.write_text('''function make_reader():function<string(int)> {
    $labels vector<string>=["this is a very long captured string", "another original label"];
    $details hash<string,string>=["a"=>"also beyond the inline string limit", "b"=>"a second preserved map entry"];
    $reader function<string(int)>=fn($i)=>$labels[$i].$details["a"];
    $labels[0]="replaced";
    $details["a"]="replaced";
    echo "F";
    return $reader;
}
''')
    setup = '''$reader=make_reader();
$alias=$reader;
unset($reader);
$text="original output";
'''
    try:
        case('escaping_collection_reader', setup + '''$first=$alias(0);
$second=$alias(1);
if ($first !== "this is a very long captured stringalso beyond the inline string limit"
    || $second !== "another original labelalso beyond the inline string limit") { return 1; }
$again=$alias;
unset($alias);
if ($again(0) !== $first) { return 2; }
unset($again);
echo "ok";
''', out='Fok')
        case('escaping_collection_reader_failure', setup + '''
try { $text=$alias(9); }
finally { echo "K",$text; }
''', 1, 'FKoriginal output', 'sequence_index_out_of_range\n')
        pair = '''function make_reader():function<string(int)> {
    $labels vector<int>=[17,36];
    $details hash<string,string>=["a"=>"captured text beyond inline storage:","b"=>"another saved entry"];
    echo "B";
    $reader function<string(int)>=function(int $i) use ($details,$labels):string {
        return $details["a"].(string)$labels[$i];
    };
    $labels[0]=42;
    $details["a"]="replaced";
    $labels->clear();
    $details->clear();
    echo "F";
    return $reader;
}
'''
        byte_pair = (pair.replace('vector<int>=[17,36]', 'vector<byte>=[(byte)17,(byte)252]')
                     .replace('$labels[0]=42;', '$labels[0]=(byte)42;'))
        for kind, pair_source, second in [('integer', pair, 36), ('byte', byte_pair, 252)]:
            source.write_text(pair_source)
            name = f'escaping_{kind}_collection_reader'
            success = f'BFcaptured text beyond inline storage:17|captured text beyond inline storage:{second}'
            case(name, setup + '''$first=$alias(0);
$again=$alias;
unset($alias);
echo $first,"|",$again(1);
unset($again);
''', out=success)
            # Fail environment allocation, each hash snapshot acquisition, and the final vector copy.
            verify_rollback(name, range(11, 18), 'B', success)
            case(name + '_failure', setup + '''
try { $text=$alias(9); }
finally { echo "K",$text; }
''', 1, 'BFKoriginal output', 'sequence_index_out_of_range\n')
        map_pair = '''function make_reader():function<string(int)> {
    $labels vector<string>=["a heap-backed label abcdefghijklmnop:"];
    $details MAP_TYPE=[MAP_KEY=>MAP_VALUE];
    echo "B";
    $reader function<string(int)>=function(int $i) use ($details,$labels):string {
        return $labels[$i].(string)$details[MAP_KEY];
    };
    echo "E";
    $labels[0]="replaced";
    $details[MAP_KEY]=MAP_REPLACEMENT;
    $labels->clear();
    $details->clear();
    echo "F";
    return $reader;
}
'''
        map_cases = [
            ('integer_value', 'hash<int,string>', '"a long heap-backed key abcdefghijklmnop"', '81', '42', '81', range(15, 23)),
            ('byte_value', 'hash<byte,string>', '"a long heap-backed key abcdefghijklmnop"', '(byte)252', '(byte)42', '252', range(15, 23)),
            ('integer_key', 'hash<string,int>', '4', '"saved heap-backed text abcdefghijklmnop"', '"replaced"',
             'saved heap-backed text abcdefghijklmnop', range(12, 20)),
        ]
        for kind, map_type, key, value, replacement, expected, acquisitions in map_cases:
            source.write_text(map_pair.replace('MAP_TYPE', map_type).replace('MAP_KEY', key)
                              .replace('MAP_VALUE', value).replace('MAP_REPLACEMENT', replacement))
            name = f'escaping_{kind}_hash_reader'
            success = f'BEFa heap-backed label abcdefghijklmnop:{expected}'
            case(name, setup + '''$again=$alias;
unset($alias);
echo $again(0);
unset($again);
''', out=success)
            # The B-to-E interval covers only environment allocation and snapshot copies.
            verify_rollback(name, acquisitions, 'B', success)
            case(name + '_failure', setup + '''
try { $text=$alias(9); }
finally { echo "K",$text; }
''', 1, 'BEFKoriginal output', 'sequence_index_out_of_range\n')
        build('$labels vector<string>=["value:"]; $details hash<byte,int>=[4=>(byte)252]; '
              '$reader function<string(int)>=fn($i)=>$labels[$i].(string)$details[4];',
              reject='Unavailable runtime service: closures')
        build('$labels vector<string>=["value:"]; $details hash<byte,string>=["a"=>(byte)252]; '
              '$reader function<string(int)>=function(int $i) use (&$details,$labels):string '
              '{return $labels[$i].(string)$details["a"];};',
              reject='Owned callable cannot erase a borrowed environment')
        source.write_text('''function make_reader():function<string(int)> {
    $labels vector<int>=[17,-36];
    echo "B";
    $reader function<string(int)>=fn($i)=>(string)$labels[$i];
    $labels[0]=42;
    $labels->clear();
    echo "F";
    return $reader;
}
''')
        name = 'escaping_single_integer_vector_reader'
        case(name, setup + '''$again=$alias;
unset($alias);
echo $again(0),"|",$again(1);
unset($again);
''', out='BF17|-36')
        # After the source exists, acquire the environment and then the captured compact owner.
        verify_rollback(name, (3, 4), 'B', 'BF17|-36')
        case('escaping_single_integer_vector_reader_failure', setup + '''
try {$text=$alias(9);}
finally {echo "K",$text;}
''', 1, 'BFKoriginal output', 'sequence_index_out_of_range\n')
        source.write_text('''function make_reader():function<string(int)> {
    $labels vector<string>=["first heap-backed text abcdefghijklmnop\\0tail", "second heap-backed text abcdefghijklmnop"];
    echo "B";
    $reader function<string(int)>=fn($i)=>$labels[$i];
    $labels[0]="replaced";
    $labels->clear();
    echo "F";
    return $reader;
}
''')
        name = 'escaping_single_text_vector_reader'
        success = 'BFfirst heap-backed text abcdefghijklmnop\0tail|second heap-backed text abcdefghijklmnop'
        case(name, setup + '''$again=$alias;
unset($alias);
echo $again(0),"|",$again(1);
unset($again);
''', out=success)
        # Fail environment allocation, vector storage, and each separately copied text value.
        verify_rollback(name, (7, 8, 9, 10), 'B', success)
        case('escaping_single_text_vector_reader_failure', setup + '''
try {$text=$alias(9);}
finally {echo "K",$text;}
''', 1, 'BFKoriginal output', 'sequence_index_out_of_range\n')
        source.write_text('''function make_reader():function<string(int)> {
    $labels vector<byte>=[(byte)17,(byte)252];
    echo "B";
    $reader function<string(int)>=fn($i)=>(string)$labels[$i];
    $labels[0]=(byte)42;
    $labels->clear();
    echo "F";
    return $reader;
}
''')
        name = 'escaping_single_byte_vector_reader'
        case(name, setup + '''$again=$alias;
unset($alias);
echo $again(0),"|",$again(1);
unset($again);
''', out='BF17|252')
        # Fail environment allocation and the compact byte snapshot separately.
        verify_rollback(name, (3, 4), 'B', 'BF17|252')
        case('escaping_single_byte_vector_reader_failure', setup + '''
try {$text=$alias(9);}
finally {echo "K",$text;}
''', 1, 'BFKoriginal output', 'sequence_index_out_of_range\n')
        build('$labels vector<float>=[1.5]; $f function<string(int)>=fn($i)=>(string)$labels[$i];',
              reject='Unavailable runtime service: closures')
    finally:
        module.clear()
        module.update(original_module)
        source.unlink()


def owned_row_staging(case, verify_ir, work):
    name = 'map_owned_row_staging'
    source = '''
        function merge_table<V,K>(const hash<V,K> &$src,hash<V,K> &$dst):void where K:HashKey {
            foreach ($src as $k => $v) {$dst[$k]=$v;}
        }
        struct Large {
            public buffer<string,85> $left;
            public string $tail;
            public buffer<string,85> $right;
        }
        $old Large; $old->tail="prior";
        $first Large; $first->left->construct_next("first incoming value longer than inline"); $first->tail="first";
        $second Large; $second->right->construct_next("second incoming value longer than inline"); $second->tail="second";
        $src hash<Large,int> = [];
        $dst hash<Large,int> = [];
        $dst[1]=$old;
        merge_table<Large,int>($src,$dst);
        $empty=$dst[1]; echo $empty->tail,"|";
        $src[1]=$first; $src[2]=$second;
        try { echo "A"; merge_table<Large,int>($src,$dst); echo "B"; }
        finally { $current=$dst[1]; echo "F|",count($dst),"|",count($src),"|",$current->tail; }
        merge_table<Large,int>($dst,$dst);
        $src->clear();
        $left=$dst[1]; $right=$dst[2];
        echo "|",$left->left->read_initialized(0),"|",$right->right->read_initialized(0),"|",$right->tail;
    '''
    expected = ('prior|ABF|2|2|first|first incoming value longer than inline|'
                'second incoming value longer than inline|second')
    shared_row = re.compile(r'^define i64 @fn_g\.merge_table\([^\n]*\{\n(.*?)^\}', re.M | re.S)
    inner_put = re.compile(r'^define i64 @fn_g\.Q_11_RuntimeHash_member_3_put\([^\n]*\{\n(.*?)^\}', re.M | re.S)

    def fail_stage(ir, stage):
        match = shared_row.search(ir)
        if not match:
            return ir
        body = match[1]
        if stage == 'copy':
            # Deny the value copy after the key and both selected operands have been acquired.
            pattern = r'call i1 %op\.\d+\.fn\(ptr %d0, ptr %\w+, ptr %\w+, i64 1\)'
            body, count = re.subn(pattern, 'or i1 false, false', body)
            assert count == 1
        else:
            calls = list(re.finditer(r'call ptr @element\.scratch\([^)]*\)', body))
            call = calls[stage]
            body = body[:call.start()] + 'inttoptr i64 0 to ptr' + body[call.end():]
        return ir[:match.start(1)] + body + ir[match.end(1):]

    for label, width, program, explicit in (
        (name, 136, source.replace('buffer<string,85>', 'buffer<string,2>'), False),
        (name + '_large', 4120, source, False),
        (name + '_specialized', 4120, source.replace('function merge_table', '#[Specialize]\nfunction merge_table'), True),
    ):
        case(label, program, out=expected)
        ir = ''.join(path.read_text() for path in (work/label/'gen').glob('llvm-*.ll'))
        assert f'private constant %physical {{i64 {width}, i64 8' in ir
        put, = inner_put.findall(ir)
        assert 'call i64 @fn_g.Q_11_RuntimeHash_member_3_put(' in ir
        assert put.count('call ptr @element.scratch(') == 2
        if explicit:
            assert '@fn_g.merge_table(' not in ir
            continue
        body, = shared_row.findall(ir)
        _, visits = body.split('\nnext', 1)
        assert body.count('.backing = alloca i8') == 1
        assert 'alloca ' not in visits
        assert visits.count('call ptr @element.scratch(') == 4
        # The empty input precedes the failing visit. Its destination must survive unchanged.
        for stage in (1, 3, 'copy'):
            verify_ir(label, 1, 'prior|AF|1|2|prior', FAILURE, lambda ir: fail_stage(ir, stage))


def embedded_authored_rows(case, verify_rollback):
    name = 'hash_embedded_authored_row_rollback'
    retired = 'E2D2E1D1E2D2P8E1D1P7'
    case(name, '''
struct Item {
    public int $id;
    public function __destruct() { echo "P", $this->id; }
}
struct Row {
    public vector<int> $units;
    public shared<Item> $item;
    public string $label;
    public int $id;
    public function __destruct() { echo "D", $this->id; }
}

struct Envelope {
    public Row $row;
    public string $tail;
    public int $tag;
    public function __destruct() { echo "E", $this->tag; }
}
function replacement():void {
    $old Envelope;
    $old->tag = 1;
    $old->tail = "original trailing text lives on heap";
    $old->row->id = 1;
    $old->row->units = [11];
    $old->row->label = "original text too long for inline";
    $old_item shared<Item> = new Item();
    $old_item->id = 7;
    $old->row->item = $old_item;
    $fresh Envelope;
    $fresh->tag = 2;
    $fresh->tail = "replacement trailing text lives on heap";
    $fresh->row->id = 2;
    $fresh->row->units = [22];
    $fresh->row->label = "replacement text too long for inline";
    $new_item shared<Item> = new Item();
    $new_item->id = 8;
    $fresh->row->item = $new_item;
    $rows hash<Envelope,string> = ["left"=>$old, "right"=>$old];
    $complete = false;
    echo "armed|";
    try {
        $rows["left"] = $fresh;
        $complete = true;
    } finally {
        echo "saved:";
        foreach ($rows as $key => $value) {
            echo $key,$value->row->id,":",$value->row->units[0],":",$value->row->item->id,",";
        }
        echo "|";
        if (!$complete) {
            echo "retry|";
            $rows["left"] = $fresh;
        }
    }
    echo "exit|";
}
replacement();
    ''', out='armed|saved:left2:22:8,right1:11:7,E1D1|exit|' + retired)
    # Include the trailing heap text after the inline row has been acquired.
    verify_rollback(name, range(39, 48), 'armed|saved:left1:11:7,right1:11:7,E1D1|retry|' + retired,
                    'armed|saved:left2:22:8,right1:11:7,E1D1|exit|' + retired)


def maps(case,verify_ir,verify_rollback,work,root,build,check):
    embedded_authored_rows(case, verify_rollback)
    from composition_checks import map_factories, enum_storage, optional_storage
    enum_storage(case,work)
    optional_storage(case,work,build)
    map_factories(case,verify_rollback,work)
    owned_row_staging(case,verify_ir,work)
    case('map_authored_record_forward_range', '''
        data struct Row {
            public int $id;
            public string $text;
            public function __destruct() {echo "D", $this->id, "|";}
        }
        $first Row = {id: 1, text: "first heap-backed value stored in the hash"};
        $second Row = {id: 2, text: "second heap-backed value stored in the hash"};
        $replacement Row = {id: 9, text: "replacement heap-backed value stored in the hash"};
        $rows hash<Row,string> = ["second" => $first, "first" => $second];
        $rows["second"] = $replacement;
        echo "read:", $rows["second"]->id, "|";
        foreach ($rows as $key => &$row) {echo $key, ":", $row->id, "|";}
        echo "retire|";
    ''', out='read:9D9||second:9|first:2|retire|D9|D2|D9|D2|D1|')
    build('$h hash<int,float>;',reject='must satisfy HashKey')
    case('map_shared','''
        $h hash<string,string>;$h->put("a","b");$h->put("c","d");$h->remove("a");$h->put("a","e");
        echo $h->key_at(0),$h->key_at(1),$h->value_at(1);$h->clear();echo $h->size();
        $x hash<int,int>;$x->put(5,9);echo $x->at(5);
        $z hash<int,string>;$z->put("k",1);echo $z->at("k");
        $q hash<string,int>;$q->put(1,"a");$q->put(1,"b");echo $q->size(),$q->at(1);
        $w hash<int,byte>;$w->put((byte)255,42);echo $w->at((byte)255);
        $a hash<vector<int>,string>;$v vector<int> = [1,2,3];$a->put("v",$v);$v->clear();echo $a->at("v")[1];
    ''',out='cae0911b422')
    hash_bodies(work, 'map_shared', ('size', 'clear', 'key_at', 'value_at', 'remove', 'remove_position'),
                vector=('append', 'at', 'clear'))
    case('map_rollback','''
        $h hash<string,string> = ["abcdefghijklmnopqrstuvwxyz"=>"ABCDEFGHIJKLMNOPQRSTUVWXYZ"];
        $v vector<hash<string,string>>; $v->reserve(2);
        try{$v[]=$h;}finally{echo count($v),count($h);}
    ''',out='11')
    # Across all units the snapshot copies four buffers and two heap strings.
    verify_rollback('map_rollback', range(17, 23), '01', '11')
    # A failed owned read is not a missing entry. The fallback must stay silent.
    case('hit_copy','''
        function fallback():string{echo 9;return "fallback";}
        $h hash<string,int> = [0=>"abcdefghijklmnopqrstuvwxyz"];
        try{$s=$h[0]??fallback();echo $s;}finally{echo count($h);}
    ''',out='abcdefghijklmnopqrstuvwxyz1')
    verify_rollback('hit_copy', (9,), '1', 'abcdefghijklmnopqrstuvwxyz1')
    case('nullable_text_elements','''
        $long="a text value longer than inline storage";
        $map hash<?string,string> =["empty"=>"", "null"=>null, "heap"=>$long];
        $list vector<?string> =[null, "", $long];
        $copy=$map;$items=$list;
        $map["heap"]=null;$list[2]=null;
        echo isset($copy["empty"]),isset($copy["null"]),isset($copy["absent"]),
            "|",$copy["heap"]??"absent","|",$map["heap"]??"absent","|",
            isset($items[0]),isset($items[1]),"|",$items[2]??"absent","|",$list[2]??"absent";
    ''',out='truefalsefalse|a text value longer than inline storage|absent|falsetrue|a text value longer than inline storage|absent')
    case('nullable_text_map_replace','''
        $stored hash<?string,string> = ["heap"=>"previous text longer than inline storage"];
        $next hash<?string,string> = ["first"=>null, "second"=>"replacement text longer than inline storage"];
        try {echo "start|"; $stored=$next; echo "copied|";}
        finally {echo count($stored),"|",$stored["heap"]??"absent","|",$next["second"]??"absent";}
    ''',out='start|copied|2|absent|replacement text longer than inline storage')
    case('map_growth','''
        $h hash<int,int>;for($i=0;$i<500;$i++){$h->put($i,$i+3);}
        for($i=0;$i<500;$i+=2){$h->remove($i);}
        $sum=0;for($i=1;$i<500;$i+=2){$sum+=$h->at($i);}
        echo $h->size(),$sum,$h->key_at(0),$h->value_at(0);
    ''',out='2506325014')
    hash_bodies(work, 'map_growth', ('size', 'key_at', 'value_at', 'remove', 'remove_position'))
    # Force every key through the same fingerprint and full hash. This also
    # exercises deletion from a full group followed by index reconstruction.
    def collide(ir):
        import re
        ir,n=re.subn(r'(^define internal i64 @physical\.key_hash_word\([^\n]*\{).*?^}',
                     r'\1\n  ret i64 0\n}',ir,flags=re.M|re.S)
        assert n==1
        return ir
    verify_ir('map_growth',0,'2506325014','',collide)
    case('map_bytes',r'''
        $h hash<int,string>;$h->put("a\0b",1);$h->put("a\0c",2);$zero string;$h->put($zero,3);
        echo $h->at("a\0b"),$h->at("a\0c"),$h->at("");
        $h->replace("a\0b",4);echo $h->at("a\0b"),$h->has("x");$h->at("missing");
    ''',1,'1234false','hash_missing_key\n')
    for name,operation,error in [('reserve','reserve(2147483648)','hash_reserve_size_limit'),
                                 ('negative','reserve(-1)','hash_reserve_size_limit'),
                                 ('duplicate','insert_initial(1,3)','duplicate_initializer_key'),
                                 ('replace','replace(2,3)','hash_missing_key')]:
        case('map_'+name,'$h hash<int,int>;$h->put(1,2);try{$h->'+operation+';}finally{echo $h->size(),$h->at(1);}',
             1,'12',error+'\n')
    case('map_atomic','''
        $h hash<string,string>;$h->reserve(2);$h->put("old","safe");
        $k="abcdefghijklmnopqrstuvwxyz";$v="ABCDEFGHIJKLMNOPQRSTUVWXYZ";
        try{$h->put($k,$v);}finally{echo $h->size(),$h->at("old"),$h->has($k);}
    ''',out='2safetrue')
    # Descriptor acquisitions include the value copy after the key has been constructed.
    verify_rollback('map_atomic', range(7, 14), '1safefalse', '2safetrue')
    verify_rollback('map_atomic', range(14, 17), '2safe', '2safetrue')
    case('map_update','''
        $h hash<string,string>;$h->put("old","safe");$v="ABCDEFGHIJKLMNOPQRSTUVWXYZ";
        try{$h->replace("old",$v);}finally{echo $h->at("old");}
    ''',out='ABCDEFGHIJKLMNOPQRSTUVWXYZ')
    verify_rollback('map_update', (6, 7), 'safe', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ')
    source='$h hash<int,int>;$h->put(-3,4);echo $h->size();'
    path=root/'runtime_2/collections/hash.phs'
    original=path.read_text()
    try:
        check(source,out='1',name='map_edit')
        assert not check(source,out='1',name='map_edit')['linked']
        path.write_text(original.replace('return $this->keys->initialized_count();','return $this->keys->initialized_count()+1;'))
        check(source,out='2',name='map_edit')
        path.write_text(original.replace('private buffer<K>', 'public buffer<K>'))
        build(source,name='map_edit',reject='Invalid source collection contract')
    finally:
        path.write_text(original)
    check(source,out='1',name='map_edit')
    check(source,out='1',name='map_clean')
    def units(name):
        return sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
    assert units('map_clean')==units('map_edit')

def places(case,work,root,build,check):
    case('map_append','''
        function change(hash<int,int> &$h):int{$h[12]=2;echo 8;return 5;}
        $h hash<int,int> = [-3=>1];$h[]=4;echo $h[0];$h[]=change($h);echo $h[13];
        $h->remove(13);$h[]=6;echo $h[13];$h->clear();$h[]=9;echo $h[0];
        $s hash<string,int>;$s[]="abcdefghijklmnopqrstuvwxyz";echo $s[0];
    ''',out='48569abcdefghijklmnopqrstuvwxyz')
    case('map_overflow','''
        $h hash<int,int> = [9223372036854775807=>1];
        try{$h[]=5;}finally{echo count($h),$h[9223372036854775807];}
    ''',1,'11','hash_append_key_overflow\n')
    case('map_literal_order','''
        function value(int $i):int{echo $i;return $i;}
        $h hash<int,string> = ["x"=>value(1),"x"=>value(2),"y"=>value(3)];
    ''',1,'123','duplicate_initializer_key\n')
    case('map_places','''
        function key(int &$n):string{$n++;return "a";}
        function value():int{echo 9;return 3;}
        $h hash<int,string> = ["a"=>2];$i=0;$h[key($i)]??=value();echo $i,$h["a"];
        $h["z"]??=value();echo $h["z"],isset($h["a"]),isset($h["y"]);
        $h["a"]+=3;$h["a"]++;echo $h["a"];
        $s hash<string,string> = ["a"=>"x"];$s["a"].="y";echo $s["a"];
    ''',out='1293truefalse6xy')
    case('map_nested_writes','''
        $h hash<int,string> = ["x"=>2];$v vector<hash<int,string>> = [$h];$v[0]["x"]+=3;
        $a hash<hash<int,string>,int> = [1=>$h];$a[1]["x"]+=4;
        $b hash<vector<int>,string>;$w vector<int> = [2];$b["x"]=$w;$b["x"][0]+=5;
        echo $v[0]["x"],$a[1]["x"],$b["x"][0],$h["x"],$w[0];
    ''',out='56722')
    case('map_reselect','''
        function change(hash<int,string> &$h):int{$h->remove("a");return 3;}
        $h hash<int,string> = ["a"=>2,"b"=>5];try{$h["a"]+=change($h);}finally{echo $h["b"];}
    ''',1,'5','hash_missing_key\n')
    build('$b buffer<int>;echo runtime_hash_next_index($b);',reject='Private collection operation')
    build('$h hash<int,string>;$h[]=1;',reject='Append requires an appendable collection')
    path=root/'runtime_2/collections/hash.phs'
    original=path.read_text()
    import os
    stamp=path.stat().st_mtime_ns
    source='$h hash<int,int>;$h[]=4;echo $h->key_at(0);'
    try:
        check(source,out='0',name='ordinal_edit')
        path.write_text(original.replace('$next = 0;', '$next = 7;'))
        os.utime(path,ns=(stamp,stamp))
        check(source,out='7',name='ordinal_edit')
        path.write_text(original.replace('function runtime_hash_next_index','function renamed_index'))
        build(source,name='ordinal_edit',reject='Invalid source map append provider')
    finally:
        path.write_text(original)
    os.utime(path,ns=(stamp,stamp))
    check(source,out='0',name='ordinal_edit')
    check(source,out='0',name='ordinal_clean')
    def units(name):
        return sorted(p.read_bytes() for p in (work/name/'gen').glob('llvm-*.ll'))
    assert units('ordinal_edit')==units('ordinal_clean')

def walks(case,work,root,build,check):
    case('map_walk','''
        $h hash<int,string> = ["x"=>2,"y"=>3];
        foreach($h as $k=>$v){echo $k,$v;$h->put("z",5);}
        foreach($h as $k=>&$v){$v++;if($k==="x"){continue;}break;}
        echo $h["x"],$h["y"],$h["z"];
        $a hash<string,string> = ["a"=>"first","b"=>"second"];
        foreach($a as $k=>&$v){$v.=$k;}echo $a["a"],$a["b"];
    ''',out='x2y3345firstasecondb')
    case('map_break','''
        $h hash<int,int> = [2=>4,3=>6];
        try{foreach($h as &$v){$v=9;echo 1/0;}}finally{echo $h[2],$h[3];}
    ''',1,'96','division_by_zero\n')
    case('map_delivery','''
        function make():hash<int,string>{$h hash<int,string> = ["x"=>2];return $h;}
        function take_map(hash<int,string> $h):int{$h["x"]++;return $h["x"];}
        $h=make();$a=$h;$h->clear();echo take_map($a),$a["x"];
    ''',out='32')
    case('map_recursive','''
        function ident<T>(T $x):T{return $x;}
        $h hash<string,string> = ["abcdefghijklmnopqrstuvwxyz"=>"ABCDEFGHIJKLMNOPQRSTUVWXYZ"];
        $a=ident<hash<string,string>>($h);
        $v vector<hash<string,string>> = [$h];$m hash<hash<string,string>,int> = [1=>$h];
        $h->clear();$k="abcdefghijklmnopqrstuvwxyz";
        echo $a[$k],$v[0][$k],$m[1][$k];
    ''',out='ABCDEFGHIJKLMNOPQRSTUVWXYZ'*3)
    hash_bodies(work, 'map_recursive', ('clear', 'has', 'insert_initial'),
                vector=('append', 'at'), helpers=('ident',))
    for op in ('$h->clear();','$h->remove(1);','$h[2]=3;'):
        build('$h hash<int,int> = [1=>5];foreach($h as &$x){'+op+'}',reject='Cannot structurally mutate')

def copied_text(case,verify_ir,inject,build):
    case('hash_find_text_states', '''
        function find_key(string $key):string {echo "K";return $key;}
        $h hash<string,string>=["hit"=>"abcdefghijklmnopqrstuvwxyz","empty"=>""];
        $found=hash_find($h,find_key("hit"));$empty=hash_find($h,find_key("empty"));
        $missing=hash_find($h,find_key("absent"));$h["hit"]="changed";$h->clear();
        echo isset($found),"|",$found??"missing","|",isset($empty),"|",$empty??"missing","|",
            isset($missing),"|",$missing??"missing";
    ''',out='KKKtrue|abcdefghijklmnopqrstuvwxyz|true||false|missing')
    case('hash_find_text_receiver', '''
        class Bag{public hash<string,string> $items;}
        function release(?Bag &$bag):string {$bag=null;return "x";}
        $bag ?Bag=new Bag();$bag->items["x"]="abcdefghijklmnopqrstuvwxyz";
        $value=hash_find($bag->items,release($bag));echo isset($bag),"|",$value??"missing";
    ''',out='false|abcdefghijklmnopqrstuvwxyz')
    case('hash_find_text_integer_key', '''
        function make():hash<string,int>{return [1=>"abcdefghijklmnopqrstuvwxyz"];}
        function find():?string {return hash_find(make(),1);}
        echo find()??"missing";
    ''',out='abcdefghijklmnopqrstuvwxyz')
    build('$h hash<string,int>;hash_find($h,1.0);',reject='hash_find requires int')
    build('$h hash<int,string>;hash_find($h,"key");',reject='published optional lookup')

    replacement = '''
        function start_hash_copy():void {}
        function finish_hash_copy():void {}
        $h hash<string,string>=["hit"=>"abcdefghijklmnopqrstuvwxyz"];
        $old ?string="012345678901234567890123456789";
        try {start_hash_copy();$old=hash_find($h,"KEY");finish_hash_copy();}
        finally {echo $old??"missing","|",$h["hit"];}
    '''
    hit = 'abcdefghijklmnopqrstuvwxyz|abcdefghijklmnopqrstuvwxyz'
    old = '012345678901234567890123456789|abcdefghijklmnopqrstuvwxyz'
    miss = 'missing|abcdefghijklmnopqrstuvwxyz'
    case('hash_find_text_hit',replacement.replace('KEY','hit'),out=hit)
    case('hash_find_text_miss',replacement.replace('KEY','absent'),out=miss)

    def inject_lookup(ir,limit):
        import re
        # Setup and observation allocate too. Fail only the acquisitions during the lookup.
        def reset(match):
            count = 0 if match[2]=='start' else limit+1
            return match[1]+f'  store i64 {count}, ptr @calls\n'
        injected = inject(ir,limit).replace('@calls = private global i64 0',f'@calls = private global i64 {limit+1}')
        transformed, n = re.subn(r'(  %[^ ]+ = call i64 @fn_(start|finish)_hash_copy\(\)\n)',reset,injected)
        assert n==2,n
        return transformed

    verify_ir('hash_find_text_hit',1,old,FAILURE,lambda ir:inject_lookup(ir,1))
    verify_ir('hash_find_text_hit',0,hit,'',lambda ir:inject_lookup(ir,2))
    verify_ir('hash_find_text_miss',0,miss,'',lambda ir:inject_lookup(ir,1))


def reads(case,work,root,build,check):
    case('map_fallback','''
        function key(int $i):int{echo $i;return $i;}
        function fallback():int{echo 9;return 7;}
        $h hash<int,int> = [1=>0];echo $h[key(1)]??fallback(),$h[key(2)]??fallback();
        $a hash<bool,int> = [0=>false];if($a[0]??true){echo 0;}echo $a[1]??true;
        $b hash<float,int> = [0=>1.5];echo (int)($b[0]??2.5),(int)($b[1]??2.5);
        $c hash<int,string> = ["a"=>0];echo $c["a"]??9,$c["b"]??8;
    ''',out='10297true1208')
    case('map_fallback_storage','''
        struct P{public int $x=3;}
        $a P;$p hash<P,int>;$p[1]=$a;$copy=$p[1]??$a;echo $copy->x;
        $h hash<string,int> = [0=>"abcdefghijklmnopqrstuvwxyz",1=>""];
        $s="ABCDEFGHIJKLMNOPQRSTUVWXY";$s=$h[0]??"bad";echo $h[1]??"bad";
        $h->clear();echo $s,$h[0]??"ok";
        $v vector<int> = [7];$m hash<vector<int>,int>;$m[1]=$v;
        $r vector<int> = [2];$r=$m[1]??$v;$m->clear();$v[0]=8;
        $other=$m[1]??$v;$v->clear();echo $r[0],$other[0];
    ''',out='3abcdefghijklmnopqrstuvwxyzok78')
    build('$h hash<int,int>;echo $h[0]??"bad";',reject='Indexed coalescing fallback requires')
