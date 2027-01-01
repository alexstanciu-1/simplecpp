"""Whole compact authored hash storage. The payload retains ordinary map ownership."""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess


def metadata(root,work):
    install = work/'nullable_hash_catalog'
    metadata_dir = install/'compiler/metadata'
    shutil.copytree(root/'compiler/metadata', metadata_dir)
    shutil.copytree(root/'compiler/host', metadata_dir.parent/'host')
    (install/'tools').symlink_to(root/'tools', target_is_directory=True)
    target = metadata_dir/'linux-x86_64.json'
    facts = json.loads(target.read_text())
    original = facts['nullable_storage']['nullable_hash']
    for key, value in [('offset',16),('size',48),('alignment',4),('member','values'),
                       ('members',{'keys':None,'values':None,'buckets':'i64','hashes':'i64'}),
                       ('members',{'keys':None,'values':None,'hashes':'i32','buckets':'i64'}),
                       ('null',[None,0,0]),('shared_value','true')]:
        facts['nullable_storage']['nullable_hash'] = dict(original,**{key:value})
        target.write_text(json.dumps(facts))
        run = subprocess.run([os.getenv('PHP','php'),metadata_dir/'publish.php',install/'compiler/generated'],
                             capture_output=True,text=True)
        assert (run.returncode,run.stderr)==(1,'Invalid reserved nullable layout nullable_hash\n'),run
    assert not (install/'compiler/generated').exists()


def verify_reserved_int_hash_range(case, build, verify_rollback):
    case('nullable_int_hash_range', r'''
        struct Layout {public ?hash<int,string> $item;}
        $layout Layout;
        echo layout_sizeof(Layout), ":", layout_alignof(Layout), ":", layout_field_sizeof(Layout,item), "|";

        $key = "prefix\0long counted-NUL hash key from heap storage";
        $source hash<int,string> = [$key=>7, "zero"=>0];
        $empty hash<int,string>;
        $rows hash<?hash<int,string>,string> = ["absent"=>null, "empty"=>$empty, "present"=>$source];
        $snapshot = $rows;
        echo isset($rows["absent"]), "|", isset($rows["empty"]), ":", count($rows["empty"]), "|";
        $source[$key] = 8;
        $rows["absent"] = $source;
        $rows["present"] = null;
        $rows["empty"]["new"] = 9;
        echo $rows["absent"][$key], ":", isset($rows["present"]), ":", $rows["empty"]["new"], "|";
        $saved ?hash<int,string> = $snapshot["present"];
        echo isset($snapshot["absent"]), ":", count($snapshot["empty"]), ":", $saved[$key], ":", $saved["zero"];
        $plain hash<int,string> = $saved;
        foreach ($plain as $actual=>$value) { echo ":", $actual===$key; break; }
    ''', out='64:8:64|false|true:0|8:false:9|false:0:7:0:true')

    case('nullable_int_hash_range_consumers', r'''
        function copyIt<T>(T $value):T {return $value;}
        $key = "prefix\0long counted-NUL hash key from heap storage";
        $source hash<int,string> = [$key=>7];
        $empty hash<int,string>;
        $some ?hash<int,string> = $source;
        $none ?hash<int,string> = null;

        $rows vector<?hash<int,string>> = [null, $empty, $some];
        $rows->reserve(12);
        echo isset($rows[0]), ":", isset($rows[1]), ":", count($rows[1]), ":", $rows[2][$key], "|";

        $storage buffer<?hash<int,string>>;
        $storage->grow_to(2);
        $storage->construct_next($none);
        $storage->construct_next($some);
        $storage->replace_initialized(0,$some);
        $storage->replace_initialized(1,$none);
        $from_buffer ?hash<int,string> = $storage->read_initialized(0);
        $cleared ?hash<int,string> = $storage->read_initialized(1);

        $from_generic ?hash<int,string> = copyIt($some);
        $absent_generic ?hash<int,string> = copyIt($none);
        $some = null;
        $source[$key] = 9;
        echo $from_buffer[$key], ":", isset($cleared), "|", $from_generic[$key], ":", isset($absent_generic), "|";

        $text hash<string,string> = [$key=>"unchanged"];
        $prior vector<?hash<string,string>> = [null, $text];
        echo isset($prior[0]), ":", $prior[1][$key];
    ''', out='false:true:0:7|7:false|7:false|false:unchanged')

    name = 'nullable_int_hash_range_growth'
    grown = '3:false:true:0:7'
    case(name, r'''
        function report(const hash<?hash<int,string>,string> &$rows, string $key):void {
            echo count($rows), ":", isset($rows["absent"]), ":", isset($rows["empty"]), ":",
                count($rows["empty"]), ":", $rows["present"][$key];
        }
        $key = "prefix\0long counted-NUL hash key from heap storage";
        $source hash<int,string> = [$key=>7];
        $empty hash<int,string>;
        $rows hash<?hash<int,string>,string> = ["absent"=>null, "empty"=>$empty, "present"=>$source];
        $completed = false;
        try {
            $rows->reserve(96);
            $completed = true;
        } finally {
            if (!$completed) {
                echo "saved:";
                report($rows,$key);
                $rows->reserve(96);
                echo "|retry|";
            }
            report($rows,$key);
        }
    ''', out=grown)
    # The outer reserve grows keys, nullable values, hashes and the index in order.
    verify_rollback(name, (37, 38, 39, 40), 'saved:' + grown + '|retry|' + grown, grown)

    verify_reserved_integral_key_hash_range(case, verify_rollback)
    for element in ('hash<float,byte>', 'hash<float,string>', 'hash<bool,int>'):
        build(f'$values hash<?{element},string>; echo count($values);',
              reject='Unavailable experimental buffer layout')


def verify_reserved_integral_key_hash_range(case, verify_rollback):
    heap = 'old heap text with counted\0bytes'
    for key, key_literal in (('int', '-12'), ('byte', '(byte)251')):
        for value, old, updated, rendered in (
            ('int', '7', '9', '7'),
            ('string', r'"old heap text with counted\0bytes"', '"changed"', heap),
        ):
            source = r'''
            struct Layout {public ?hash<@value@,@key@> $item;}
            function copyIt<T>(T $value):T {return $value;}
            echo layout_sizeof(Layout), ":", layout_alignof(Layout), "|";
            $key = @sample_key@;
            $source hash<@value@,@key@> = [$key=>@old@];
            $empty hash<@value@,@key@>;
            $some ?hash<@value@,@key@> = $source;
            $none ?hash<@value@,@key@> = null;

            $rows hash<?hash<@value@,@key@>,string> = ["absent"=>$none, "empty"=>$empty, "present"=>$some];
            $snapshot = $rows;
            $rows["absent"] = $some;
            $rows["present"] = null;
            $source[$key] = @new@;
            echo isset($snapshot["absent"]), ":", isset($rows["empty"]), ":", count($rows["empty"]), ":",
                $snapshot["present"][$key], ":", $rows["absent"][$key], ":", isset($rows["present"]), "|";

            $vector vector<?hash<@value@,@key@>> = [null, $some];
            $vector->reserve(12);
            echo isset($vector[0]), ":", $vector[1][$key], "|";
            $storage buffer<?hash<@value@,@key@>>;
            $storage->grow_to(2);
            $storage->construct_next($none);
            $storage->construct_next($some);
            $storage->replace_initialized(0,$some);
            $storage->replace_initialized(1,$none);
            $from_buffer ?hash<@value@,@key@> = $storage->read_initialized(0);
            $cleared ?hash<@value@,@key@> = $storage->read_initialized(1);
            $from_generic ?hash<@value@,@key@> = copyIt($some);
            $some = null;
            echo $from_buffer[$key], ":", isset($cleared), ":", $from_generic[$key];
            '''
            for marker, text in (('key', key), ('sample_key', key_literal), ('value', value),
                                 ('old', old), ('new', updated)):
                source = source.replace(f'@{marker}@', text)
            output = f'64:8|false:true:0:{rendered}:{rendered}:false|false:{rendered}|{rendered}:false:{rendered}'
            case(f'nullable_{key}_key_{value}_hash_consumers', source, out=output)

        name = f'nullable_{key}_key_text_hash_growth'
        source = r'''
            function report(const hash<?hash<string,@key@>,string> &$rows, @key@ $key):void {
                echo count($rows), ":", isset($rows["absent"]), ":", isset($rows["empty"]), ":",
                    count($rows["empty"]), ":", $rows["present"][$key];
            }
            $key = @sample_key@;
            $source hash<string,@key@> = [$key=>"old heap text with counted\0bytes"];
            $empty hash<string,@key@>;
            $rows hash<?hash<string,@key@>,string> = ["absent"=>null, "empty"=>$empty, "present"=>$source];
            $completed = false;
            try {
                $rows->reserve(96);
                $completed = true;
            } finally {
                if (!$completed) {
                    echo "saved:";
                    report($rows,$key);
                    $rows->reserve(96);
                    echo "|retry|";
                }
                report($rows,$key);
            }
        '''.replace('@key@', key).replace('@sample_key@', key_literal)
        grown = f'3:false:true:0:{heap}'
        case(name, source, out=grown)
        # Deny each outer reserve allocation, including the nullable value range.
        verify_rollback(name, (33, 34, 35, 36), 'saved:' + grown + '|retry|' + grown, grown)


def verify_reserved_scalar_children(case, build, verify_rollback):
    heap = 'heap copy with counted\0bytes'
    case('nullable_scalar_collection_children', r'''
        enum Word:int {case Zero=0; case Other=7;}
        enum Tiny:byte {case Zero=0; case Other=7;}
        struct Geometry {
            public ?vector<?int> $vector;
            public ?hash<?string,string> $hash;
        }
        echo layout_sizeof(Geometry), ":", layout_field_sizeof(Geometry,vector), ":",
            layout_field_sizeof(Geometry,hash), "|";
        $geometry Geometry;
        $empty vector<?int>;
        $geometry->vector = $empty;
        echo isset($geometry->vector), ":", count($geometry->vector), ":", isset($geometry->hash), "|";

        $numbers vector<?int> = [null, 0, 7];
        $slot ?vector<?int> = $numbers;
        $copy ?vector<?int> = move($slot);
        $slot = null;
        $copy[2] = null;
        echo isset($slot), ":", isset($copy[0]), ":", isset($copy[1]), ":", $copy[1]??8, ":",
            isset($copy[2]), ":", $numbers[2]??0, "|";
        $number_map hash<?int,string> = ["none"=>null, "zero"=>0];
        $optional_numbers ?hash<?int,string> = $number_map;
        echo isset($optional_numbers["none"]), ":", isset($optional_numbers["zero"]), ":",
            $optional_numbers["zero"]??8, "|";

        $texts vector<?string> = [null, "", "heap copy with counted\0bytes"];
        $optional_texts ?vector<?string> = $texts;
        $optional_texts[2] = "changed";
        echo isset($optional_texts[0]), ":", isset($optional_texts[1]), ":",
            strlen($optional_texts[1]??"z"), ":", $texts[2]??"bad", "|";
        $text_map hash<?string,string> = ["none"=>null, "empty"=>"", "heap"=>"heap copy with counted\0bytes"];
        $optional_map ?hash<?string,string> = $text_map;
        $optional_map["heap"] = null;
        echo isset($optional_map["none"]), ":", isset($optional_map["empty"]), ":",
            strlen($optional_map["empty"]??"z"), ":", $text_map["heap"]??"bad", "|";

        $words vector<Word> = [Word::Zero, Word::Other];
        $optional_words ?vector<Word> = $words;
        $tiny_map hash<Tiny,string> = ["zero"=>Tiny::Zero, "other"=>Tiny::Other];
        $optional_labels ?hash<Tiny,string> = $tiny_map;
        echo $optional_words[0]===Word::Zero, ":", $optional_words[1]===Word::Other, ":",
            $optional_labels["zero"]===Tiny::Zero, ":", $optional_labels["other"]===Tiny::Other;
    ''', out=f'80:16:64|true:0:false|false:false:true:0:false:7|false:true:0|false:true:0:{heap}|false:true:0:{heap}|true:true:true:true')

    case('nullable_narrow_collection_children', r'''
        enum Tiny:byte {case Zero=0; case Seven=7;}
        $flags vector<?bool> = [null, false, true];
        $fractions vector<?float> = [null, 0.0, 7.5];
        $bytes vector<?byte> = [null, (byte)0, (byte)255];
        $labels vector<?Tiny> = [null, Tiny::Zero, Tiny::Seven];
        $optional_flags ?vector<?bool> = $flags;
        $optional_fractions ?vector<?float> = $fractions;
        $optional_bytes ?vector<?byte> = $bytes;
        $optional_labels ?vector<?Tiny> = $labels;
        echo isset($optional_flags[0]), ":", isset($optional_flags[1]), ":", $optional_flags[1]??true, ":",
            $optional_flags[2]??false, "|";
        echo isset($optional_fractions[0]), ":", isset($optional_fractions[1]), ":",
            $optional_fractions[1]??8.0, ":", $optional_fractions[2]??0.0, "|";
        echo isset($optional_bytes[0]), ":", isset($optional_bytes[1]), ":",
            (int)($optional_bytes[1]??(byte)8), ":", (int)($optional_bytes[2]??(byte)0), "|";
        echo isset($optional_labels[0]), ":", isset($optional_labels[1]), ":",
            ($optional_labels[1]??Tiny::Seven)===Tiny::Zero, ":", ($optional_labels[2]??Tiny::Zero)===Tiny::Seven, "|";

        $flag_map hash<?bool,string> = ["none"=>null, "false"=>false];
        $fraction_map hash<?float,string> = ["none"=>null, "zero"=>0.0];
        $byte_map hash<?byte,string> = ["none"=>null, "zero"=>(byte)0];
        $label_map hash<?Tiny,string> = ["none"=>null, "zero"=>Tiny::Zero];
        $optional_flag_map ?hash<?bool,string> = $flag_map;
        $optional_fraction_map ?hash<?float,string> = $fraction_map;
        $optional_byte_map ?hash<?byte,string> = $byte_map;
        $optional_label_map ?hash<?Tiny,string> = $label_map;
        echo isset($optional_flag_map["none"]), ":", isset($optional_flag_map["false"]), ":",
            $optional_flag_map["false"]??true, "|";
        echo isset($optional_fraction_map["none"]), ":", isset($optional_fraction_map["zero"]), ":",
            $optional_fraction_map["zero"]??8.0, "|";
        echo isset($optional_byte_map["none"]), ":", isset($optional_byte_map["zero"]), ":",
            (int)($optional_byte_map["zero"]??(byte)8), "|";
        echo isset($optional_label_map["none"]), ":", isset($optional_label_map["zero"]), ":",
            ($optional_label_map["zero"]??Tiny::Seven)===Tiny::Zero;
    ''', out='false:true:false:true|false:true:0:7.5|false:true:0:255|false:true:true:true|false:true:false|false:true:0|false:true:0|false:true:true')

    for shape, keys in (
        ('vector<?string>', ('0', '1', '2')),
        ('hash<?string,string>', ('"none"', '"first"', '"last"')),
    ):
        family = shape.split('<', 1)[0]
        none, first, last = keys
        source = '''
        $prior @shape@ = @prior@;
        $next @shape@ = @next@;
        $target ?@shape@ = $prior;
        $source ?@shape@ = $next;
        echo "armed|";
        try {
            $target = $source;
        } finally {
            echo count($target), ":", isset($target[@none@]), ":", $target[@first@]??"-",
                ":", $source[@last@]??"-";
        }
        '''
        if family == 'vector':
            prior = '[null, "original heap text stays available"]'
            incoming = '[null, "replacement first heap text", "replacement last heap text"]'
            acquisitions = (19, 20, 21)
        else:
            prior = f'[{none}=>null, {first}=>"original heap text stays available"]'
            incoming = f'[{none}=>null, {first}=>"replacement first heap text", {last}=>"replacement last heap text"]'
            acquisitions = (35, 36, 37, 38, 39, 40)
        for marker, value in (('shape', shape), ('none', none), ('first', first),
                              ('last', last), ('prior', prior), ('next', incoming)):
            source = source.replace(f'@{marker}@', value)
        name = f'nullable_scalar_{family}_replace'
        success = 'armed|3:false:replacement first heap text:replacement last heap text'
        previous = 'armed|2:false:original heap text stays available:replacement last heap text'
        case(name, source, out=success)
        # Deny each allocation in the replacement owner and its live text elements.
        verify_rollback(name, acquisitions, previous, success)

    build('struct Field {public string $text;} $owner ?vector<?Field> = null;',
          reject='Nullable vector element lifetime is outside the compact pilot')
    build('$rows vector<?hash<?int,string>>; echo count($rows);',
          reject='Unavailable experimental buffer layout')


def verify_reserved_nested_hash_value(case, build, verify_rollback):
    case('nullable_outer_hash_with_nullable_hash_values', r'''
        $present ?hash<?hash<string,string>,string> = null;
        echo isset($present), "|";
        $inner hash<string,string> = ["key"=>"original heap text with counted\0bytes"];
        $empty_inner hash<string,string>;
        $outer hash<?hash<string,string>,string> = ["absent"=>null, "empty"=>$empty_inner, "present"=>$inner];
        $present = $outer;
        $copy ?hash<?hash<string,string>,string> = $present;
        echo isset($copy["absent"]), ":", isset($copy["empty"]), ":", count($copy["empty"]), "|";

        $fresh hash<string,string> = ["key"=>"new heap-backed replacement text"];
        $present["absent"] = $fresh;
        $present["present"] = null;
        $outer->clear();
        $inner->clear();
        echo $present["absent"]["key"], ":", isset($present["present"]), "|";
        $present = null;
        echo isset($present), ":", $copy["present"]["key"], "|";
        $copy = null;
        echo isset($copy);
    ''', out='false|false:true:0|new heap-backed replacement text:false|false:'
             'original heap text with counted\0bytes|false')

    name = 'nullable_outer_hash_with_nullable_hash_value_rollback'
    case(name, '''
        $first hash<string,string> = ["key"=>"original nested heap text"];
        $later hash<string,string> = ["key"=>"replacement nested heap text"];
        $old hash<?hash<string,string>,string> = ["keep"=>$first];
        $new hash<?hash<string,string>,string> = ["keep"=>$later, "absent"=>null];
        $target ?hash<?hash<string,string>,string> = $old;
        $source ?hash<?hash<string,string>,string> = $new;
        echo "armed|";
        try {
            $target = $source;
        } finally {
            echo count($target), ":", $target["keep"]["key"], "|", $source["keep"]["key"];
        }
    ''', out='armed|2:replacement nested heap text|replacement nested heap text')
    # Deny each acquisition while copying the two nested presence states.
    verify_rollback(name, range(83, 92), 'armed|1:original nested heap text|replacement nested heap text',
                    'armed|2:replacement nested heap text|replacement nested heap text')

    for shape in ('hash<?hash<string,string>,int>', 'hash<?hash<string,byte>,string>'):
        build(f'$source {shape}; $owner ?{shape} = $source;',
              reject='Nullable hash element lifetime is outside the compact pilot')


def verify_reserved_identity_keys(case, build, verify_rollback):
    case('nullable_hash_identity_key_lifetime', '''
class Key {
    public int $id;
    public function __construct(int $id) {$this->id = $id;}
    public function __destruct() {echo "D", $this->id, "|";}
}
function make(weak<Key> &$watch):hash<int,Key> {
    $first = new Key(1);
    $watch = weak($first);
    $result hash<int,Key> = [$first=>7];
    return $result;
}
struct Geometry {public ?hash<int,Key> $owner;}
echo layout_sizeof(Geometry), ":", layout_alignof(Geometry), "|";
$other = new Key(1);
$watch weak<Key>;
$source = make($watch);
$slot ?hash<int,Key> = $source;
$copy ?hash<int,Key> = $slot;
foreach ($source as $first=>$value) {
    $first->id = 30;
    echo $copy[$first], ":", isset($copy[$other]), ":", count($copy), "|";
    break;
}
$source->clear();
$slot = null;
echo lock($watch)!==null, "|";
$copy = null;
echo lock($watch)===null, "|";
''', out='64:8|7:false:1|true|D30|true|D1|')

    case('nullable_hash_optional_identity_keys', '''
class Key {}
$present ?Key = new Key();
$absent ?Key = null;
$items hash<int,?Key> = [$absent=>1, $present=>2];
$owner ?hash<int,?Key> = $items;
$owner[$absent] = 3;
echo $owner[$absent], ":", $owner[$present], ":", $items[$absent], ":", count($owner);
''', out='3:2:1:2')

    case('nullable_hash_identity_key_reentrant', '''
class Key {
    public int $id;
    public weak<Slot> $slot;
    public bool $refill;
    public function __construct(int $id) {$this->id = $id;}
    public function __destruct() {
        echo "D", $this->id, "|";
        $owner = lock($this->slot);
        if ($owner !== null && $this->refill) {
            echo isset($owner->data), ":", count($owner->data), "|";
            $added = new Key(2);
            $fresh hash<string,Key> = [$added=>"refill value long enough for a heap allocation"];
            $owner->data = move($fresh);
            echo "refill|";
        }
    }
}
class Slot {public ?hash<string,Key> $data;}
function make(Slot $owner):hash<string,Key> {
    $dying = new Key(1);
    $dying->slot = weak($owner);
    $dying->refill = true;
    $result hash<string,Key> = [$dying=>"original data requiring a heap allocation"];
    return $result;
}
$owner = new Slot();
$first = make($owner);
$owner->data = move($first);
$second hash<string,Key>;
echo "replace|";
$owner->data = move($second);
echo "done|", count($owner->data), "|";
''', out='replace|D1|true:0|refill|done|1|D2|')

    name = 'nullable_hash_identity_key_copy_rollback'
    copied = 'armed|2:heap-text for incoming first key:heap-text for incoming second key|D3|D2|D1|'
    case(name, '''
class Key {
    public int $id;
    public function __construct(int $id) {$this->id = $id;}
    public function __destruct() {echo "D", $this->id, "|";}
}
$old = new Key(1);
$first = new Key(2);
$second = new Key(3);
$prior hash<string,Key> = [$old=>"original heap-text value"];
$incoming hash<string,Key> = [$first=>"heap-text for incoming first key", $second=>"heap-text for incoming second key"];
$target ?hash<string,Key> = $prior;
$source ?hash<string,Key> = $incoming;
echo "armed|";
try {
    $target = $source;
} finally {
    echo count($target), ":",
        $target[$old] ?? $target[$first], ":", $source[$second], "|";
}
''', out=copied)
    # Reject the four owner buffers and each heap text acquisition after retaining source keys.
    verify_rollback(name, (35, 36, 37, 38, 39, 40),
                    'armed|1:original heap-text value:heap-text for incoming second key|D3|D2|D1|', copied)

    build('class Key {} $owner ?hash<int,weak<Key>> = null;', reject='HashKey')
    build('class Key {} $rows vector<?hash<int,Key>>; echo count($rows);',
          reject='Unavailable experimental buffer layout')


def verify_reentrant_hash_replacement(case, verify_rollback):
    declarations = '''
class Key {
    public int $id;
    public weak<Slot> $slot;
    public bool $refill;

    public function __construct(int $id) {$this->id = $id;}
    public function __destruct() {
        echo "D", $this->id, "|";
        $owner = lock($this->slot);
        if ($owner !== null && $this->refill) {
            echo isset($owner->data), "|";
            if (isset($owner->data)) {echo count($owner->data), "|";}
            $added = new Key(2);
            $fresh hash<Key,string> = ["added"=>$added];
            $owner->data = move($fresh);
            echo "refill|";
        }
    }
}
class Slot {public ?hash<Key,string> $data;}

function make(Slot $owner):hash<Key,string> {
    $dying = new Key(1);
    $dying->slot = weak($owner);
    $dying->refill = true;
    $result hash<Key,string> = ["dying"=>$dying];
    return $result;
}
'''
    setup = '''
$owner = new Slot();
$first = make($owner);
$owner->data = move($first);
'''
    for name, staged, incoming in (
        ('payload', '', '$second'),
        ('wrapped', '$wrapped ?hash<Key,string> = $second;', '$wrapped'),
    ):
        case(f'nullable_hash_reentrant_move_{name}', declarations + setup + f'''
$second hash<Key,string>;
{staged}
$alias = $owner;
echo "replace|";
$alias->data = move({incoming});
echo "done|", count($owner->data), ":", $owner->data["added"]->id, "|";
''', out='replace|D1|true|0|refill|done|1:2|D2|')

    copy_case = 'nullable_hash_reentrant_copy'
    copied = 'replace|D1|true|1|refill|saved|1:true:false|done|2|D3|D2|'
    case(copy_case, declarations + setup + '''
$incoming = new Key(3);
$second hash<Key,string> = ["incoming"=>$incoming];
$wrapped ?hash<Key,string> = $second;
echo "replace|";
try {
    $owner->data = $wrapped;
} finally {
    echo "saved|", count($owner->data), ":", isset($owner->data["added"]), ":", isset($owner->data["dying"]), "|";
}
echo "done|", $owner->data["added"]->id, "|";
''', out=copied)
    # Copy failures precede publication and leave the old value in the field.
    verify_rollback(copy_case, (16, 17, 18, 19), 'replace|saved|1:false:true|D3|D1|', copied)

    case('nullable_hash_reentrant_clear', declarations + setup + '''
echo "clear|";
$owner->data = null;
echo "done|", count($owner->data), ":", $owner->data["added"]->id, "|";
''', out='clear|D1|false|refill|done|1:2|D2|')

    case('nullable_hash_reentrant_self', declarations + '''
$object = new Key(5);
$source hash<Key,string> = ["item"=>$object];
$target ?hash<Key,string> = move($source);
echo "same|";
$target = $target;
$target = move($target);
echo count($target), ":", $target["item"]->id, "|";
$target = null;
echo isset($target), "|";
''', out='same|1:5|false|D5|')


def verify(case, verify_ir, inject, work, root, module, check, build):
    metadata(root,work)
    case('nullable_hash_ternary_context', '''
        function choose(bool $flag):bool {echo "C"; return $flag;}
        function key_name():string {echo "K"; return "key";}
        function item():string {echo "V"; return "new";}
        function alternatives(bool $flag):void {
            $typed hash<string,string> = ["key" => "old"];
            $slot ?hash<string,string> = choose($flag) ? $typed : null;
            echo isset($slot) ? $slot["key"] : "null", "|";
            $slot = choose(!$flag) ? null : $typed;
            echo isset($slot) ? $slot["key"] : "null", "|";
            $slot = choose($flag) ? [key_name() => item()] : null;
            echo isset($slot) ? $slot["key"] : "null", "|";
            $slot = choose(!$flag) ? null : [key_name() => item()];
            echo isset($slot) ? $slot["key"] : "null", "|";
        }
        alternatives(false);
        alternatives(true);
    ''', out='Cnull|Cnull|Cnull|Cnull|Cold|Cold|CKVnew|CKVnew|')

    case('hash_nullable_inline_authored_order', '''
        struct Point {
            public int $id = 0;
            public string $label = "";
            public function __destruct() { echo "D",$this->id,"|"; }
        }
        $first Point;
        $first->id = 1;
        $first->label = str_repeat("first", 12);
        $next Point;
        $next->id = 2;
        $next->label = str_repeat("second", 12);

        $third Point; $third->id = 3; $third->label = str_repeat("third", 12);
        $fourth Point; $fourth->id = 4; $fourth->label = str_repeat("fourth", 12);
        echo "literal|";
        $rows hash<?Point,string> = ["a"=>$first,"missing"=>null,"b"=>$next,"c"=>$third];
        echo "before|";
        $rows->reserve(81);
        echo "grown:",$rows["a"]->id,":",$rows["b"]->id,":",$rows["c"]->id,"|";
        $rows["b"] = $fourth;
        echo "replaced|";
        $rows->remove("a");
        echo "shifted:";
        foreach ($rows as $key => $value) {
            echo $key;
            if ($value) { echo $value->id; }
            echo ",";
        }
        echo "|clear|";
        $rows->clear();
        echo "cleared|";
        $rows["c"] = $third;
        $rows["missing"] = null;
        $rows["b"] = $fourth;
        echo "retire|";
    ''', out='literal|before|grown:1D1|:2D2|:3D3||D2|replaced|D1|shifted:missing,b4,c3,D3|'
               '|clear|D4|D3|cleared|retire|D3|D4|D4|D3|D2|D1|')

    def fail_copy(ir, limit):
        # Observe allocations only between the begin/finish hooks in the emitted client.
        injected = inject(ir,limit).replace('@calls = private global i64 0',f'@calls = private global i64 {limit+1}')
        def reset(match):
            value = 0 if match[2]=='start' else limit+1
            return match[1]+f'  store i64 {value}, ptr @calls\n'
        changed,count = re.subn(r'(  %[^ ]+ = call i64 @fn_(start|finish)_hash_copy\(\)\n)',reset,injected)
        assert count==2,count
        return changed

    name = 'hash_nullable_inline_authored_copy_rollback'
    new_order = '3:a1,D1|n,b2,D2||'
    final_drop = 'D1|D2|D1|D2|D9|D2|D1|'
    case(name, '''
        struct Point {
            public int $id = 0;
            public string $label = "";
            public function __destruct() { echo "D",$this->id,"|"; }
        }
        function start_hash_copy():void {}
        function finish_hash_copy():void {}
        function report_map(const hash<?Point,string> &$items):void {
            echo count($items),":";
            foreach ($items as $key => $value) {
                echo substr($key,0,1);
                if ($value) { echo $value->id; }
                echo ",";
            }
            echo "|";
        }
        $one Point;
        $one->id=1;
        $one->label="first heap-owned source value";
        $two Point;
        $two->id=2;
        $two->label="second heap-owned source value";
        $old Point;
        $old->id=9;
        $old->label="prior heap-owned destination value";
        $rows hash<?Point,string>;
        $rows["a long first source key stored in heap"]=$one;
        $rows["n long absent source key value"] = null;
        $rows["b long last source key value"]=$two;
        $target hash<?Point,string>;
        $target["z long leftmost destination key"] = $old;
        $target["y long absent destination key"] = null;
        $target["x long rightmost destination key"] = $old;
        $completed = false;
        try {
            echo "armed|";
            start_hash_copy();
            $target = $rows;
            $completed = true;
        } finally {
            finish_hash_copy();
            echo "saved:";
            report_map($target);
            if (!$completed) {
                echo "retry|";
                $target = $rows;
                report_map($target);
            }
        }
        echo "final|";
    ''', out='armed|D9|D9|saved:' + new_order + 'final|' + final_drop)
    # Deny the last key copy, last value copy and last index allocation.
    # The retry runs with the hook disarmed and retires only the old destination.
    previous = 'armed|saved:3:z9,D9|y,x9,D9||retry|D9|D9|' + new_order + final_drop
    for ordinal in (4, 7, 9):
        verify_ir(name, 1, previous, 'allocation_failed\n', lambda ir: fail_copy(ir,ordinal))

    case('nullable_hash_zero', '''
        $none ?hash<int,byte> = null;$empty hash<int,byte>;
        $v ?hash<int,byte> = $empty;$copy ?hash<int,byte> = $v;$moved ?hash<int,byte> = move($copy);
        $v=$none;echo isset($moved),"|",$moved->size(),"|",isset($v);
    ''',out='true|0|false')
    verify_ir('nullable_hash_zero',0,'true|0|false','',lambda ir:inject(ir,1))

    case('nullable_hash_geometry', '''
        struct Layout {public ?hash<int,byte> $first;public ?hash<int,byte> $next;public byte $tail;}
        $l Layout; echo layout_sizeof(Layout),"|",layout_alignof(Layout),"|",layout_field_sizeof(Layout,first),"|",
            layout_offsetof(Layout,next),"|",layout_offsetof(Layout,tail),"|",isset($l->first),isset($l->next);
    ''',out='136|8|64|64|128|falsefalse')
    case('nullable_hash_owned_field', '''
        class Box{public ?hash<string,string> $slot;}
        $box=new Box();$input hash<string,string>=["key"=>"abcdefghijklmnopqrstuvwxyz"];
        echo isset($box->slot),"|";$box->slot=move($input);echo $box->slot["key"];
    ''',out='false|abcdefghijklmnopqrstuvwxyz')
    case('nullable_hash_move', '''
        function start_hash_copy():void {}
        function finish_hash_copy():void {}
        $plain hash<int,byte>; $plain->reserve(50);
        $plain->put((byte)9,90);$plain->put((byte)4,40);$plain->put((byte)2,21);
        start_hash_copy();
        $v ?hash<int,byte> = move($plain);$taken ?hash<int,byte> = move($v);$taken=move($taken);
        finish_hash_copy();
        foreach($taken as $key=>$value){echo (int)$key,"=",$value,";";}
        $taken->clear();echo "|",isset($taken),"|",$taken->size();
    ''',out='9=90;4=40;2=21;|true|0')
    verify_ir('nullable_hash_move',0,'9=90;4=40;2=21;|true|0','',lambda ir:fail_copy(ir,1))
    case('nullable_hash_extract', '''
        $v ?hash<int,byte> = null;
        function key():byte {echo "key";return (byte)0;}
        echo isset($v[key()]),"|";
        try {echo $v[key()];} finally {echo "F";}
    ''',1,'false|F','carrier_no_value\n')

    case('nullable_hash_replace', '''
        struct Slot {public ?hash<int,byte> $map;}
        function start_hash_copy():void {}
        function finish_hash_copy():void {}
        $old hash<int,byte>;$old->reserve(50);$old->put((byte)1,10);$old->put((byte)2,20);
        $incoming hash<int,byte>;$incoming->reserve(25);$incoming->put((byte)8,80);$incoming->put((byte)6,60);
        $left Slot;$left->map=move($old);$right Slot;$right->map=move($incoming);
        try {start_hash_copy();$left->map=$right->map;finish_hash_copy();}
        finally {
            foreach($left->map as $k=>$v){echo (int)$k,"=",$v,";";}
            echo "|";foreach($right->map as $k=>$v){echo (int)$k,"=",$v,";";}
        }
        $left->map->put((byte)8,81);echo "|",$left->map[(byte)8],$right->map[(byte)8];
    ''',out='8=80;6=60;|8=80;6=60;|8180')
    for ordinal in range(1,5):
        verify_ir('nullable_hash_replace',1,'1=10;2=20;|8=80;6=60;','allocation_failed\n',lambda ir:fail_copy(ir,ordinal))
    verify_ir('nullable_hash_replace',0,'8=80;6=60;|8=80;6=60;|8180','',lambda ir:fail_copy(ir,5))

    case('nullable_hash_nested', '''
        function start_hash_copy():void {}
        function finish_hash_copy():void {}
        $old_child vector<string>=["old value that requires its own heap storage"];
        $items vector<string>=["managed alpha requires its own heap storage","managed beta requires its own heap storage"];
        $old hash<vector<string>,string>;$source hash<vector<string>,string>;
        $old->put("old key that requires heap storage",$old_child);
        $source->put("first key that requires heap storage",$items);
        $source->put("second key that requires heap storage",$old_child);
        $left ?hash<vector<string>,string> = move($old);$right ?hash<vector<string>,string> = move($source);
        try {start_hash_copy();$left=$right;finish_hash_copy();}
        finally {
            echo $left->size(),"|",$left->value_at(0)[0],"|",$right->size(),"|",$right->value_at(0)[0];
        }
    ''',out='2|managed alpha requires its own heap storage|2|managed alpha requires its own heap storage')
    for ordinal in range(1,12):
        verify_ir('nullable_hash_nested',1,'1|old value that requires its own heap storage|2|managed alpha requires its own heap storage',
                  'allocation_failed\n',lambda ir:fail_copy(ir,ordinal))
    build('class Item{} $v ?hash<weak<Item>,int> = null;',
          reject='Nullable hash element lifetime is outside the compact pilot')
    case('nullable_hash_readonly_slot', '''
        function bound(const ?hash<int,byte> &$v):bool {return isset($v);}
        $slot ?hash<int,byte> = null;
        echo bound($slot), "|";
        $slot = [(byte)7 => 11];
        echo bound($slot);
    ''',out='false|true')
    case('nullable_hash_shared_values', '''
        class Tracked {
            public int $id;
            public function __construct(int $id){$this->id=$id;}
            public function __destruct(){echo "D",$this->id;}
        }
        function touch_key(int &$n):string{$n++;return "full";}
        $item ?Tracked=new Tracked(9);$watch=weak($item);
        $source hash<Tracked,string>=["full"=>$item];
        $a ?hash<Tracked,string>=$source;
        $b ?hash<Tracked,string>=$a;
        $item=null;$source=[];$a=null;
        echo "A",lock($watch)!==null,$b["full"]->id;
        $b=null;echo "B",lock($watch)===null;
        $reads=0;echo isset($b[touch_key($reads)]),$reads;
    ''',out='Atrue9D9Btruefalse0')

    saved = module.copy()
    helper = work/'app/nullable_hash_provider.phs'
    provider = '''
        function relay(?hash<int,byte> $v):?hash<int,byte> {
            if(isset($v)) $v->put((byte)9,90);
            try {return move($v);} finally {echo "F|";}
        }
        function cancel(?hash<int,byte> $v,int $n):?hash<int,byte> {
            try {return $v;} finally {echo "C|";echo 1/$n;}
        }
    '''
    call = '''
        $none ?hash<int,byte> = null;$none=relay($none);
        $plain hash<int,byte>=[(byte)5=>50];$v ?hash<int,byte> = move($plain);$copy=relay($v);
        echo isset($none),"|",$v->size(),"|",$copy[(byte)9],"|";
    '''
    try:
        module.update(entry='main.phs',sources=['main.phs',helper.name])
        helper.write_text(provider)
        case('nullable_hash_delivery',call,out='F|F|false|1|90|')
        case('nullable_hash_cancel',call+'''
            try {$v=cancel($copy,0);}finally{echo $v->size(),"|",$v[(byte)5],"|",$copy[(byte)9];}
        ''',1,'F|F|false|1|90|C|1|50|90','division_by_zero\n')
        name='nullable_hash_delivery'
        changed=provider.replace('(byte)9,90','(byte)9,93')
        helper.write_text(changed)
        assert check(call,out='F|F|false|1|93|',name=name)['linked']
        helper.write_text(provider.replace('return move($v);','return $missing;'))
        build(call,name=name,reject='missing')
        helper.write_text(changed)
        recovered=check(call,out='F|F|false|1|93|',name=name)
        clean=check(call,out='F|F|false|1|93|',name='nullable_hash_clean')
        paths={label:sorted((work/label/'gen').glob('llvm-*.ll')) for label in (name,'nullable_hash_clean')}
        assert [p.read_bytes() for p in paths[name]]==[p.read_bytes() for p in paths['nullable_hash_clean']]
        assert any('define i64 @fn_relay(ptr %result, ptr %p0)' in item.read_text() for item in paths[name])
        assert Path(recovered['executable']).read_bytes()==Path(clean['executable']).read_bytes()
    finally:
        helper.unlink()
        module.clear()
        module.update(saved)
