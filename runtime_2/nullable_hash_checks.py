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
    verify_rollback(name, (31, 32, 33, 34), 'saved:' + grown + '|retry|' + grown, grown)

    for element in ('hash<int,byte>', 'hash<float,string>', 'hash<string,int>'):
        build(f'$values hash<?{element},string>; echo count($values);',
              reject='Unavailable experimental buffer layout')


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
    build('$v vector<?hash<int,byte>>;echo $v->size();',reject='Unavailable experimental buffer layout')
    build('$v ?hash<?string,string> = null;echo isset($v);',reject='Nullable hash element lifetime is outside the compact pilot')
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
