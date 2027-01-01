"""Reserved-byte nullable text storage and its ordinary ownership boundaries."""
import json
import os
from pathlib import Path
import shutil
import subprocess


def metadata(root, work):
    installation = work/'nullable_catalog'
    metadata_dir = installation/'compiler/metadata'
    shutil.copytree(root/'compiler/metadata', metadata_dir)
    shutil.copytree(root/'compiler/host', metadata_dir.parent/'host')
    (installation/'tools').symlink_to(root/'tools', target_is_directory=True)
    target = metadata_dir/'linux-x86_64.json'
    facts = json.loads(target.read_text())
    original = facts['nullable_storage']['nullable_string']
    for field, value in [('offset', 22), ('size', 32), ('alignment', 4), ('null', 151), ('null', 127)]:
        facts['nullable_storage']['nullable_string'] = dict(original, **{field: value})
        target.write_text(json.dumps(facts))
        failed = subprocess.run([os.getenv('PHP','php'),
                                 metadata_dir/'publish.php', installation/'compiler/generated'],
                                capture_output=True, text=True)
        assert failed.returncode == 1 and failed.stderr == 'Invalid reserved nullable layout nullable_string\n', failed
    assert not (installation/'compiler/generated').exists()


def verify(case, verify_ir, inject, work, root, module, check, build):
    metadata(root, work)
    case('nullable_text_states', '''
        function fallback():string {echo "F";return "new";}
        function mutate(?string &$slot):?string {$slot="changed";return "abcdefghijklmnopqrstuvwxyz";}
        $a ?string=null;$b ?string="";$z ?string="0";
        echo $a===null,"|",$b===null,"|",$a===$b,"|",$b==="";
        if($a||$b||$z){echo "wrong";}
        $b??=fallback();$a??=fallback();$a.="!";
        $old ?string="abcdefghijklmnopqrstuvwxyz";
        echo "|",$a??"absent","|",strlen($b),"|",$old===mutate($old),"|",$old??"absent";
    ''',out='true|false|false|trueF|new!|0|true|changed')
    case('nullable_text_extract', '''
        $a ?string=null;try{$text string=$a;echo $text;}finally{echo "F";}
    ''',1,'F','carrier_no_value\n')
    indexing = '''
        function index():?int {echo "I";return 0;}
        function replacement():byte {echo "V";return (byte)90;}
        function make_text():?string {echo "T";return "abc";}
    '''
    case('nullable_text_index', indexing + '''
        $text ?string = "abc";
        $text[index()] = replacement();
        echo (int)$text[index()], ":", (int)make_text()[0];
        $plain string = "ab";
        $plain[index()] = replacement();
        echo ":", (int)$plain[index()];
    ''',out='IVI90:T97IV:I90')
    case('nullable_text_index_absent', indexing + '''
        $text ?string = null;
        $text[index()] = replacement();
    ''',1,'IV','carrier_no_value\n')
    case('nullable_text_index_rebind', '''
        class Box {public ?string $text = "abc";}
        function replacement(Box &$receiver):byte {
            $receiver = new Box(); $receiver->text = "new"; return (byte)90;
        }
        $original = new Box();
        $receiver = $original;
        $receiver->text[0] = replacement($receiver);
        echo $original->text ?? "absent", "|", $receiver->text ?? "absent";
    ''',out='Zbc|new')
    case('nullable_text_empty', '''
        function text(bool $zero):?string {echo "T";return $zero ? "0" : "";}
        echo empty(""),"|",empty("0"),"|",empty(text(false)),"|",empty(text(true));
    ''',out='true|false|Ttrue|Tfalse')
    case('nullable_text_empty_absent', '''
        function text():?string {echo "T";return null;}
        try {echo empty(text());}
        finally {echo "F";}
    ''',1,'TF','carrier_no_value\n')
    case('nullable_text_default_argument', '''
        function pass_text(?string $input=null):?string{return $input;}
        $absent=pass_text();$empty=pass_text("");$present=pass_text("abcdefghijklmnopqrstuvwxyz");
        echo isset($absent),"|",isset($empty),"|",strlen($empty??"missing"),"|",$present??"missing";
    ''',out='false|true|0|abcdefghijklmnopqrstuvwxyz')
    compound = '''
        struct Text {public ?string $value;}
        class Holder {public Text $text;}
        function suffix(Holder &$slot,bool $ok):result<string> {
            echo "R";$slot->text->value="rhs";$slot=new Holder();
            if($ok){return "!";}
            return new Exception("failed result");
        }
        $prior=new Holder();$slot=$prior;
    '''
    case('nullable_text_checked_append', compound + '''
        $prior->text->value="original";$slot->text->value .= suffix($slot,true);
        echo "|",(string)$prior->text->value,"|",isset($slot->text->value);
    ''',out='R|original!|false')
    case('nullable_text_checked_append_absent', compound + '''
        try {$slot->text->value .= suffix($slot,true);}
        finally {echo "F|",isset($prior->text->value);}
    ''',1,'F|false','carrier_no_value\n')
    case('nullable_text_checked_append_failure', compound + '''
        $prior->text->value="original";
        try {$slot->text->value .= suffix($slot,false);}
        finally {echo "F|",(string)$prior->text->value,"|",isset($slot->text->value);}
    ''',1,'RF|rhs|false','carrier_no_value\n')
    case('nullable_text_move', '''
        $a ?string="abcdefghijklmnopqrstuvwxyz";$b ?string=move($a);
        $a="reused";echo isset($b),"|",$a??"missing";
    ''',out='true|reused')
    # The initial heap wrap is the only acquisition in the application unit.
    verify_ir('nullable_text_move',0,'true|reused','',lambda ir: inject(ir,2))
    build('$a ?string="old";$b ?string=move($a);echo isset($a);',reject='Value may already be moved')
    case('nullable_text_record', '''
        struct Pair{public int $id;public ?string $text;}
        $old Pair;$old->id=1;$old->text="old";
        $next Pair;$next->id=2;$next->text="abcdefghijklmnopqrstuvwxyz";
        try{$old=$next;}finally{echo $old->id,$old->text??"missing";}
    ''',out='2abcdefghijklmnopqrstuvwxyz')
    verify_ir('nullable_text_record',1,'1old','allocation_failed\n',lambda ir: inject(ir,3))
    case('nullable_text_geometry', '''
        struct Layout {public ?string $text;public byte $tail;}
        $l Layout; echo layout_sizeof(Layout),"|",layout_alignof(Layout),"|",
            layout_offsetof(Layout,tail),"|",layout_field_sizeof(Layout,text),"|",isset($l->text);
    ''',out='32|8|24|24|false')
    case('nullable_text_buffer_empty','$p buffer<?string>;echo $p->capacity();',out='0')
    case('nullable_text_static_absence','''
        class GlobalText{public static ?string $value=null;}
        echo isset(GlobalText::$value),"|";GlobalText::$value??="";echo isset(GlobalText::$value);
    ''',out='false|true')

    old_module = module.copy()
    helper = work/'app/nullable_provider.phs'
    provider = '''
        class Box {
            public ?string $absent;
            public ?string $emptyText="";
            public ?string $inlineText="abcdefghijklmnopqrstuv";
            public ?string $text;
            public function __construct(?string $value){$this->text=$value;}
        }
        function relay(const ?string &$value):?string{return $value;}
        function returned_move(?string $value):?string{return move($value);}
        function set_text(?string &$slot,?string $value):void{$slot=$value;}
        function cancel_return(?string $value,int $n):?string {
            try {return $value;} finally {echo 1/$n;}
        }
    '''
    try:
        module.update(entry='main.phs',sources=['main.phs',helper.name])
        helper.write_text(provider)
        main = '''
            $x ?string="abcdefghijklmnopqrstuvwxyz";$box=new Box($x);
            echo isset($box->absent),"|",isset($box->emptyText),"|",strlen($box->inlineText),"|";
            $box->text=relay($box->text);relay($box->text);set_text($x,null);
            echo $box->text??"missing","|",$x??"absent";
            $box->text=null;echo "|",isset($box->text);
        '''
        expected = 'false|true|22|abcdefghijklmnopqrstuvwxyz|absent|false'
        case('nullable_text_delivery',main,out=expected)
        case('nullable_text_return_move', '''
            $a ?string="abcdefghijklmnopqrstuvwxyz";$b ?string=returned_move(move($a));
            $a="reused";echo isset($b),"|",$a??"missing";
        ''',out='true|reused')
        verify_ir('nullable_text_return_move',0,'true|reused','',lambda ir: inject(ir,2))
        verify_ir('nullable_text_return_move',0,'true|reused','',
                  lambda ir: inject(ir,1) if 'define i64 @fn_returned_move(' in ir else ir,provider=True)
        case('nullable_text_finalizer', '''
            $x ?string="abcdefghijklmnopqrstuvwxyz";$y ?string="012345678901234567890123456789";
            try {$y=cancel_return($x,0);}finally{echo $y??"missing";}
        ''',1,'012345678901234567890123456789','division_by_zero\n')

        updated = provider.replace('return $value;}','return "changed";}',1)
        helper.write_text(updated)
        changed = check(main,out=expected.replace('abcdefghijklmnopqrstuvwxyz','changed'),name='nullable_text_delivery')
        assert changed['linked']
        helper.write_text(provider.replace('return $value;}','return $missing;}',1))
        build(main,name='nullable_text_delivery',reject='missing')
        helper.write_text(updated)
        recovered = check(main,out=expected.replace('abcdefghijklmnopqrstuvwxyz','changed'),name='nullable_text_delivery')
        clean = check(main,out=expected.replace('abcdefghijklmnopqrstuvwxyz','changed'),name='nullable_text_clean')
        for directory in ('nullable_text_delivery','nullable_text_clean'):
            files = sorted((work/directory/'gen').glob('llvm-*.ll'))
            assert any('define i64 @fn_relay(ptr %out, ptr %p0)' in item.read_text() for item in files)
        assert sorted(item.read_bytes() for item in (work/'nullable_text_delivery/gen').glob('llvm-*.ll')) == sorted(
            item.read_bytes() for item in (work/'nullable_text_clean/gen').glob('llvm-*.ll'))
        assert Path(recovered['executable']).read_bytes() == Path(clean['executable']).read_bytes()
    finally:
        helper.unlink()
        module.clear()
        module.update(old_module)
