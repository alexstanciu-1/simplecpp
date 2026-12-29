"""Canonical text in the standalone LLVM installation."""
import os, subprocess
from pathlib import Path

def binding(root, build, check):
    package = root/'compiler/generated/text.json'
    data = package.read_bytes()
    source = root/'string/storage.phs'
    original = source.read_text()
    try:
        for bad, reason in [
            (original.replace('byte,23,64', 'byte,22,64'), 'Incompatible canonical text layout'),
            (original.replace('const StringStorage &$input,int &$count','const StringStorage &$input,int $count'), 'Incompatible text role replace'),
            (original.replace('result_or_false<int>', 'result_or_bool<int>'), 'Incompatible text result'),
            (original.replace('function truth(const ', 'function truth('), 'Incompatible text role truth'),
            (original+'\nfunction cycle(string $s):int{return 0;}', 'canonical-string')
        ]:
            source.write_text(bad)
            result = subprocess.run([os.getenv('PHP','php'), root/'publish_text.php'],capture_output=True,text=True)
            assert result.returncode and reason in result.stderr, result
            assert package.read_bytes() == data
    finally:
        source.write_text(original)
    try:
        package.unlink()
        check('echo 3;', out='3', name='without_text')
        build('function unused(string $x): int {return 1;} return 0;',reject='canonical-string')
        package.write_bytes(data+b' ')
        build('$s="bad";echo $s;',reject='damaged canonical-string')
    finally:
        package.write_bytes(data)
    build('echo size_of(3);',reject='size_of')
    build('echo number_format(1,2,".");',reject='Argument count')
    build('echo number_format(true);',reject='Unsupported first argument type')
    build('$r result_or_false<int>=1;echo number_format($r);',reject='Use an explicit')

def strings(case, verify_ir, inject):
    text_builder(case)
    byte_writes(case)
    byte_algorithms(case,verify_ir,inject)
    comparison_windows(case)
    positions(case,verify_ir,inject)
    spans(case)
    line_algorithms(case)
    counted_replacement(case,verify_ir,inject)
    decimals(case)
    binary64(case,verify_ir,inject)
    formatted(case,verify_ir,inject)
    grouped_decimal(case,verify_ir,inject)
    formatter_methods(case,verify_ir,inject)
    algorithms(case,verify_ir,inject)
    long = 'abcdefghijklmnopqrstuvwxyz'
    case('text_spill', '$s="old";try{$s.="'+long+'";}finally{echo $s;}',out='old'+long)
    verify_ir('text_spill',1,'old','allocation_failed\n',lambda ir:inject(ir,1),provider=True)
    case('text_concat','$s="'+long+'"; $t=$s."'+long+'"; echo $t;',out=long*2)
    verify_ir('text_concat',1,'','allocation_failed\n',lambda ir:inject(ir,3),provider=True)
    case('text_cancel','function f(int $n):string {try {return "'+long+'";}finally{echo 9/$n;}}echo f(0);',1,'','division_by_zero\n')
    case('text_args','function f(string $s):string {$s.="!";return $s;} $s="'+long+'";echo f($s);echo $s;',out=long+'!'+long)
    case('text_return_loop_copy', '''
        function returned(int $limit):string {
            $out string = "";
            while ($limit > 0) {
                $out .= "a string large enough to hold a heap allocation";
                return $out;
            }
            return "";
        }
        $held string = "old";
        try {$held = returned(1);} finally {echo $held;}
    ''', out='a string large enough to hold a heap allocation')
    case('text_fields','struct S {public string $t;} class Box {public string $s;} $v S;$v->t="hi";$b=new Box();$b->s="'+long+'";echo $v->t;echo $b->s;',out='hi'+long)
    case('text_alias','$s="'+long+'";$t=$s;$s.=$s;echo $s;echo $t;',out=long*3)
    case('text_mutation','function change(string &$s):string {$s="new";return "!";} $s="old"; $s.=change($s);echo $s;',out='old!')
    case('text_truth','''$s="";if($s){echo 1;}$s="0";if($s){echo 2;}$s="00";if($s){echo 3;}
        if($s==="00"){echo 4;} $t="001"; echo $s <=> $t; if($t>$s){echo 5;}''',out='34-15')
    case('text_bytes','$s="a\x00bé";echo strlen($s);echo (int)$s[1];echo (int)$s[3];echo "a\x00b";',out='50195a\0b')
    case('text_bounds','$s="'+long[:22]+'";echo strlen($s);$s.="!";echo strlen($s);echo (int)$s[22];echo (int)$s[23];',1,'222333','sequence_index_out_of_range\n')

def text_builder(case):
    words = 'x\0false-9223372036854775808true'
    case('text_builder_words',r'''
        $builder=text_builder_create();
        echo text_builder_byte_len($builder),"|",text_builder_capacity_bytes($builder),"|";
        text_builder_reserve_bytes($builder,40);$capacity=text_builder_capacity_bytes($builder);
        if($capacity<40){return 1;}
        text_builder_append_string($builder,"x\0");text_builder_append_bool($builder,false);
        text_builder_append_int($builder,-9223372036854775807-1);text_builder_append_bool($builder,true);
        echo text_builder_byte_len($builder),"|",text_builder_to_string($builder),"|",text_builder_take_string($builder),"|";
        if(text_builder_byte_len($builder)!==0 || text_builder_capacity_bytes($builder)!==$capacity){return 2;}
        text_builder_append_int($builder,17);text_builder_clear($builder);
        echo text_builder_byte_len($builder),"|",text_builder_capacity_bytes($builder)===$capacity;
    ''',out=f'0|0|{len(words)}|{words}|{words}|0|true')
    case('text_builder_take_rollback','''
        $builder=text_builder_create();text_builder_append_string($builder,"abcdefghijklmnopqrstuvwxyz");
        $capacity=text_builder_capacity_bytes($builder);$out string="old";
        try {$out=text_builder_take_string($builder);}
        finally {echo $out,"|",text_builder_byte_len($builder),"|",text_builder_capacity_bytes($builder)===$capacity;}
    ''',out='abcdefghijklmnopqrstuvwxyz|0|true')
    case('text_builder_negative_reserve','''
        $builder=text_builder_create();text_builder_append_string($builder,"old");
        try {text_builder_reserve_bytes($builder,-1);}
        finally {echo text_builder_to_string($builder);}
    ''',1,'old','negative text builder reserve\n')

def libraries(check, build, save, work, module):
    folder = work/'text_lib'
    folder.mkdir()
    save(folder/'module.json',dict(name='decorate',kind='library',sources=['lib.phs'],general_api=True))
    body = folder/'lib.phs'
    body.write_text('export function decorate(const string &$s):string {return $s."!";}')
    published = build('', 'text_archive',folder)
    import json
    assert 'canonical-string' in json.loads(Path(published['interface']).read_text())['services']
    client = '$s="abcdefghijklmnopqrstuvwxyz";echo decorate($s);'
    for path in ('../text_archive/bin','../text_lib'):
        module['dependencies'] = {'decorate':{'path':path}}
        check(client,out='abcdefghijklmnopqrstuvwxyz!',name='text_client')
    body.write_text(body.read_text().replace('!','?'))
    edited = check(client,out='abcdefghijklmnopqrstuvwxyz?',name='text_client')
    assert edited['linked']
    clean = check(client,out='abcdefghijklmnopqrstuvwxyz?',name='text_clean')
    assert Path(edited['executable']).read_bytes() == Path(clean['executable']).read_bytes()
    module.pop('dependencies')


def byte_writes(case):
    case('text_write',r'''
        function write(string &$s):void{$s[1]=(byte)0;}
        struct S{public string $v;}
        $r S;$r->v="abcdefghijklmnopqrstuvwxyz";$s=$r->v;
        $r->v[0]=(byte)120;write($s);
        echo (int)$s[1],strlen($s),$r->v;
    ''',out='026xbcdefghijklmnopqrstuvwxyz')
    case('text_write_order','''
        function key():int{echo 1;return 1;}
        function val(string &$s):byte{echo 2;$s="z";return (byte)120;}
        $s="abc";try{$s[key()]=val($s);}finally{echo $s;}
    ''',1,'12z','sequence_index_out_of_range\n')
    case('text_write_bounds','''
        $s="abc";try{$s[-1]=(byte)97;}finally{echo $s;}
    ''',1,'abc','sequence_index_out_of_range\n')


def decimals(case):
    case('text_decimal',r'''
        function parsed(string $s):string{return (string)(int)$s;}
        echo parsed("-9223372036854775808"),parsed("+9223372036854775807");
        echo parsed("-0"),parsed("000000000000000000000000000000000009");
        $n=-18;echo "[$n]",(string)(byte)255,(string)true,(string)false,(string)null;
    ''',out='-9223372036854775808922337203685477580709[-18]255truefalsenull')
    result_text = '''
        function source(string $text,bool $ok,int &$calls):result<string> {
            ++$calls;if($ok){return $text;}return new Exception("result failed");
        }
        $calls=0;
    '''
    case('text_decimal_result',result_text + '''
        echo (int)source("+12",true,$calls),"|",(int)source("-9223372036854775808",true,$calls),"|";
        try { echo (int)source("bad",false,$calls); }
        catch(Exception $failure){echo $failure->get_message(),"|";}
        finally {echo $calls;}
    ''',1,'12|-9223372036854775808|3','carrier_no_value\n')
    case('text_decimal_result_invalid',result_text + '''
        $destination=7;
        try {$destination=(int)source("bad",true,$calls);}
        finally {echo $destination,"|",$calls;}
    ''',1,'7|1','invalid_decimal_text\n')
    for n,value in enumerate(['9223372036854775808','-9223372036854775809','9223372036854775808x',
                              '+-1','+',r'1\0',' 3','']):
        case('parse_fail_'+str(n),'''
            function parse(string $s):int{echo 1;return (int)$s;}
            $a=7;try{$a=parse("'''+value+'''");}finally{echo $a;}
        ''',1,'17',('text_number_out_of_range' if n<2 else 'invalid_decimal_text')+'\n')


def algorithms(case,verify_ir,inject):
    case('text_ranges',r'''
        $s="a\0bc";
        echo strlen(substr($s,1)),(int)substr($s,1,1)[0],substr($s,-2);
        echo substr("abcd",1,-1),substr("abcd",3,-2);
        echo substr("ok",-9223372036854775807-1,9223372036854775807);
        echo str_repeat(times:2,string:"abc"),strlen(str_repeat("",9223372036854775807));
    ''',out='30bcbcokabcabc0')
    case('text_fold',r'''
        echo strtoupper("aBc"),strtolower("aBC"),ucfirst("abc"),lcfirst("ABC");
        echo trim("\0\t A\r\n"),trim("xxyzzxx","x"),ltrim("  abc"),rtrim("xaxtt","t");
        echo strlen(trim("  ","")),strlen(trim("  "));
    ''',out='ABCabcAbcaBCAyzzabcxax20')
    case('text_match',r'''
        echo str_contains("a\0b","\0b"),str_starts_with("ab","abc"),str_ends_with("ab","b");
        echo str_contains("",""),str_starts_with("a",""),str_ends_with("","");
        echo str_replace("aa","b","aaaaa"),str_replace("","b","abc");
        echo str_replace(subject:"axc",search:"x",replace:"b"),str_replace("\0","-","a\0b");
    ''',out='truefalsetruetruetruetruebbaabcabca-b')
    case('text_widened_arguments','''
        function index(string &$source):byte{echo "F";$source="new";return (byte)0;}
        function byte_at(string $s,int $i):byte{return $s[$i];}
        $s="First";echo substr($s,index($s)), $s;
        $a byte=97;echo chr($a),chr(byte_at("abc",1)),chr("abc"[2]);
        $n byte=2;echo str_repeat(times:$n,string:"xy");
    ''',out='FFirstnewabcxyxy')
    case('text_late_change','''
        function change(string &$s):int{$s="xy";return 2;}
        $s="A";echo str_repeat($s,change($s)),$s;
    ''',out='AAxy')
    case('text_growth','''
        $s="old";try{$s=str_replace("a","123456789012345678901234","aaaa");}
        finally{echo strlen($s);}
    ''',out='96')
    for index in (2,3):
        verify_ir('text_growth',1,'3','allocation_failed\n',lambda ir:inject(ir,index),provider=True)
    for count,error in [('-1','negative_string_repeat'),('9223372036854775807','string_repeat_too_large')]:
        case(error,'$s="old";try{$s=str_repeat("aa",'+count+');}finally{echo $s;}',1,'old',error+'\n')


def fields(case,verify_ir,inject,work,check,build):
    import json
    import re
    config=work/'config.json'
    original=config.read_bytes()
    options=json.loads(original)
    assert options['runtime_sources']==['collections']
    build('echo explode(",","a,b");',reject='Unknown function: explode')
    options['runtime_sources'].append('fields')
    config.write_text(json.dumps(options))
    try:
        case('field_split',r'''
            $v=explode(",","a,,b,");echo count($v),$v[2];
            $a=explode("::","a::::b::c",-1);echo count($a),implode("|",$a);
            $b=explode(":","a:b:c",0);echo count($b),$b[0];
            $c=explode(":","a:b:c",2);echo count($c),$c[0],$c[1];
            $d=explode(":","a:b:c",-9223372036854775807-1);echo count($d);
            $e=explode("\0","a\0b\0");echo count($e),implode("",$e);
        ''',out='4b3a||b1a:b:c2ab:c03ab')
        ir=''.join(p.read_text() for p in (work/'field_split/gen').glob('llvm-*.ll'))
        names=re.findall(r'^define [^@\n]+@fn_(?!g\.)([^ (]+)',ir,re.M)
        assert sorted(names)==['explode','implode','runtime_fields_split','runtime_hash_next_index','str_getcsv'],names
        csv_fields(case,verify_ir,inject)
        case('field_join','''
            $values vector<string> = ["a","","b"];echo implode(",",$values);
            $s="abcdefghijklmnopqrstuvwxyz";$x=explode("|",$s."|".$s);
            $s="new";echo implode("",$x);
        ''',out='a,,b'+'abcdefghijklmnopqrstuvwxyz'*2)
        case('field_invalid','''
            try{$x=explode("","abc");}finally{echo 1;}
        ''',1,'1','Split requires a nonempty separator\n')
        case('field_rollback','''
            $v vector<string> = ["old"];
            try{$v=explode(",","abcdefghijklmnopqrstuvwxyz,abcdefghijklmnopqrstuvwxyz");}
            finally{echo count($v);}
        ''',out='2')
        def fail_split(ir):
            return inject(ir,1) if 'define i64 @fn_explode(' in ir else ir
        verify_ir('field_rollback',1,'1','allocation_failed\n',fail_split,provider=True)
        client='echo implode("-",explode(",","x,y"));'
        check(client,out='x-y',name='fields_edit')
        assert not check(client,out='x-y',name='fields_edit')['linked']
    finally:
        config.write_bytes(original)
    build(client,name='fields_edit',reject='Unknown function:')

def binary64(case, verify_ir, inject):
    case('binary64_stream',r'''
        function render(float $x):void {echo $x,"\n";}
        render(-0.0); render(5e-324); render(2.2250738585072014e-308);
        render(-1.7976931348623157e308); render(1e23);
        render(1.152921504606847e18); render(0.001); render(0.0001);
        $x=1e300;$i=$x*$x;render($i-$i);render($i);render(-$i);
    ''',out='-0\n5e-324\n2.2250738585072014e-308\n-1.7976931348623157e+308\n'
            '1e+23\n1152921504606846976\n0.001\n1e-04\nnan\ninf\n-inf\n')
    case('binary64_failure','''
        function extreme():float{echo 1;return -1.7976931348623157e308;}
        try{echo extreme();}finally{echo 2;}
    ''',out='1-1.7976931348623157e+3082')
    verify_ir('binary64_failure',1,'12','allocation_failed\n',lambda text:inject(text,1),provider=True)


def enum_lookup(case, work):
    labels = r'''
        enum Label:string{case E="";case B="a\0b";case C="a\0c";case L="abcdefghijklmnopqrstuvwxyz";}
        function find(string $s):?Label{return enum_try_from_value(Label::class,$s);}
    '''
    case('enum_search',labels+r'''
        enum Other:string{case Name="a\0c";}
        $s string;
        echo enum_name(enum_from_value(Label::class,$s));
        echo enum_name(enum_from_value(Label::class,"a\0c"));
        echo enum_name(find("abcdefghijklmnopqrstuvwxyz")??Label::B);
        $hit=find("a\0b");$miss=find("a");
        echo isset($hit),isset($miss),enum_name($miss??Label::C);
        echo enum_name(enum_from_value(Other::class,"a\0c"));
    ''',out='ECLtruefalseCName')
    ir = ''.join(p.read_text() for p in (work/'enum_search'/'gen').glob('llvm-*.ll'))
    assert ir.count('define internal i64 @enum.lookup(')==1
    assert ir.count('@enum.keys.Label = private constant')==1
    case('enum_search_fail',labels+r'''
        function read_once():string{echo 1;return "a\0b\0";}
        $l=Label::E;
        try{$l=enum_from_value(Label::class,read_once());}
        finally{echo enum_name($l),2;}
    ''',1,'1E2','Invalid value for enum helper\n')


def byte_algorithms(case, verify_ir, inject):
    # Round-trip the entire byte domain through both URL policies. Output stays ASCII.
    case('text_url', r'''
        $all="";
        for ($i=0;$i<256;++$i) {$all.=chr($i);}
        echo urlencode(string:"a b+~!\0"),rawurlencode("a b+~!\0");
        echo urldecode("%2b++%g%41%%Z%"),rawurldecode("++%41%");
        echo bin2hex(urldecode(urlencode($all))),bin2hex(rawurldecode(rawurlencode($all)));
        echo bin2hex(stripslashes(addslashes($all)));
    ''',out='a+b%2B%7E%21%00a%20b%2B~%21%00+  %gA%%Z%++A%'+bytes(range(256)).hex()*3)
    case('text_transforms',r'''
        echo ord(""),ord(chr(-1)),bin2hex(chr(256).chr(15).chr(255));
        echo bin2hex(strrev("a\0".chr(-1))),str_rot13("AaNnZm0!");
        echo chop("abb","b"),chop(" b  "),ucwords(string:"a b");
        echo ucwords(separators:"a",string:"aaaa");
        echo bin2hex(ucwords("a".chr(12)."b\0c"));
        echo bin2hex(addslashes(string:"A\"\\\0'")),stripslashes("ab\\");
    ''',out='0255000fff' 'ff0061NnAaMz0!a bA BAaAa410c420063415c225c5c5c305c27ab')
    case('text_url_rollback',r'''
        $s="??????????????????????";
        try {$s=urlencode($s);} finally {echo strlen($s);}
    ''',out='66')
    for count in (1,2):
        verify_ir('text_url_rollback',1,'22','allocation_failed\n',lambda text:inject(text,count),provider=True)


def formatted(case,verify_ir,inject):
    case('text_binary64',r'''
        function produce():float {echo 1;return 1.25;}
        function render(float $n):string {return (string)$n;}
        $n=-0.0;$q=1e23;$i=1e300;$i*=$i;
        echo render(produce()),"[$n|{$q}|$i]",(string)($i-$i),render(-$i);
    ''',out='11.25[-0|1e+23|inf]nan-inf')
    case('text_binary64_replace','''
        function extreme():float {echo 1;return -1.7976931348623157e308;}
        $s="old";try{$s=(string)extreme();}finally{echo $s;}
    ''',out='1-1.7976931348623157e+308')
    verify_ir('text_binary64_replace',1,'1old','allocation_failed\n',lambda text:inject(text,1),provider=True)


def formatter_methods(case,verify_ir,inject):
    case('text_scalar_methods',r'''
        function absent():null{echo 1;return null;}
        function produce():float{echo 2;return 3.5;}
        function binary():string{return "A\0B";}
        $n=-7;$b=true;$z=-0.0;$c byte=255;
        echo absent()->to_string(),$n->to_string(),$b->to_string(),$z->to_string(),$c->to_string();
        echo bin2hex(binary()->to_string());
        produce()->to_string();echo produce()->to_string();
    ''',out='1null-7true-0255410042223.5')
    case('text_method_snapshot','''
        function extreme():float{echo 1;return -1.7976931348623157e308;}
        $s="abcdefghijklmnopqrstuvwxyz";$t=$s->to_string();$s="changed";
        try{extreme()->to_string();}finally{echo $t;}
    ''',out='1abcdefghijklmnopqrstuvwxyz')
    verify_ir('text_method_snapshot',1,'1abcdefghijklmnopqrstuvwxyz','allocation_failed\n',
              lambda text:inject(text,2),provider=True)



def builders(case, verify_ir, inject, build):
    case('builder_rollback', '''
        function suffix():string {echo "S";return "plus!";}
        function observe(const text_builder &$b):string {return text_builder_to_string($b);}
        $builder=text_builder_create();
        text_builder_append_string($builder,"start");
        try {echo "A";text_builder_append_string($builder,suffix());echo "B";}
        finally {echo "F|",observe($builder);}
    ''',out='ASBF|startplus!')
    verify_ir('builder_rollback',1,'ASF|start','allocation_failed\n',lambda ir: inject(ir,2),provider=True)
    case('builder_call_copy', '''
        function extend(text_builder $b):text_builder {
            text_builder_append_string($b,"!");
            return $b;
        }
        $left text_builder;
        text_builder_append_string($left,"contents that are longer than an inline string");
        $right=extend($left);
        echo text_builder_to_string($left),"|",text_builder_to_string($right);
    ''',out='contents that are longer than an inline string|contents that are longer than an inline string!')
    build('$b=text_builder_create();echo $b->bytes;',reject='Member reads are not supported')
    build('text_builder_append_string(text_builder_create(),"x");',reject='Reference argument requires stable')



def parts_builders(case, verify_ir, inject, build, module):
    case('parts_builder', r'''
        struct Holder {
            public string_parts_builder $parts;
            public int $n=7;
            public function append():void {string_parts_builder_append_string($this->parts,"A\0é");}
            public function clear():void {string_parts_builder_clear($this->parts);}
        }
        function extend(string_parts_builder $parts):string_parts_builder {
            string_parts_builder_append_bool($parts,false);
            return $parts;
        }
        $parts=string_parts_builder_create();
        if (layout_sizeof(Holder)!==40 || layout_alignof(Holder)!==8 || string_parts_builder_capacity($parts)!==0) {return 1;}
        for ($i=0;$i<6;++$i) {
            string_parts_builder_append_string($parts,"");
            echo string_parts_builder_capacity($parts),"|";
        }
        string_parts_builder_reserve($parts,17);
        string_parts_builder_reserve($parts,9);
        string_parts_builder_append_int($parts,-9223372036854775807-1);
        $copy=extend($parts);
        if (string_parts_builder_count($parts)!==7 || string_parts_builder_count($copy)!==8
            || string_parts_builder_byte_len($copy)!==25 || string_parts_builder_capacity($parts)!==17) {return 2;}
        $holder Holder;
        $holder->append();
        $saved=$holder;
        $holder->clear();
        if (string_parts_builder_count($holder->parts)!==0 || string_parts_builder_count($saved->parts)!==1 || $saved->n!==7) {return 3;}
        function preserve<T>(T $value):T {return $value;}
        $field=preserve($saved->parts);
        $slots buffer<string_parts_builder>;
        $slots->grow_to(1);
        $slots->construct_next($field);
        string_parts_builder_clear($field);
        $field=$slots->read_initialized(0);
        string_parts_builder_clear($parts);
        if (string_parts_builder_capacity($parts)!==17 || string_parts_builder_byte_len($parts)!==0
            || string_parts_builder_count($parts)!==0) {return 4;}
        echo $field->to_string(),"|","$copy";
    ''', out='1|2|4|4|8|8|A\0é|-9223372036854775808false')
    reserve = '''
        $parts string_parts_builder;
        string_parts_builder_append_string($parts,"old");
        try {string_parts_builder_reserve($parts,COUNT);}
        catch (Exception $failure) {echo "caught";}
        finally {echo string_parts_builder_capacity($parts),"|",string_parts_builder_count($parts),"|",
            string_parts_builder_byte_len($parts),"|",string_parts_builder_to_string($parts);}
    '''
    case('parts_negative_reserve', reserve.replace('COUNT','-1'), 1, '1|1|3|old', 'negative string parts reserve\n')
    case('parts_oversize_reserve', reserve.replace('COUNT','9223372036854775807'), 1, '1|1|3|old', 'vector\n')
    case('parts_unallocatable_reserve', reserve.replace('COUNT','384307168202282326'), 1, '1|1|3|old', 'allocation_failed\n')
    case('parts_append_rollback', reserve.replace('string_parts_builder_reserve($parts,COUNT);',
        'string_parts_builder_append_string($parts,"a heap-owned suffix beyond inline capacity");'),
        out='2|2|45|olda heap-owned suffix beyond inline capacity')
    verify_ir('parts_append_rollback', 1, '1|1|3|old', 'allocation_failed\n', lambda ir:inject(ir,4), provider=True)
    build('$p=string_parts_builder_create();echo $p->parts;', reject='Member reads are not supported')
    build('string_parts_builder_clear(string_parts_builder_create());', reject='Reference argument requires stable')
    general = module.get('general_api')
    try:
        module['general_api'] = False
        build('string_parts_builder_create();', reject='Unknown function: string_parts_builder_create')
    finally:
        if general is None:
            module.pop('general_api')
        else:
            module['general_api'] = general


def member_calls(case, build, module, app):
    """Match the scalar subset of the original runtime_module member clients."""
    cpp, js = app/'member.cpp', app/'member.js'
    cpp.write_text('''
int check_cpp_members() {
    string text = "AbAb";
    string spaced = " Ab ";
    echo "|trim:", spaced.trim(), ":", spaced.trim_start(), ":", spaced.trim_end();
    echo "|case:", text.to_lower(), ":", text.to_upper(), ":", text.repeat(2);
    echo "|match:", (text.contains("Ab") ? 1 : 0), ":", (text.starts_with("Ab") ? 1 : 0), ":", (text.ends_with("Ab") ? 1 : 0);
    echo "|replace:", text.replace_all("Ab","x"), ":", text.replace_first("Ab","x");
    echo "|pad:", text.pad_start(6), ":", text.pad_start(6,"xy"), ":", text.pad_end(6), ":", text.pad_end(6,"xy");
    echo "|pos:", text.find("Ab"), ":", text.find("Ab",1), ":", text.rfind("Ab"), ":", text.rfind("Ab",1);
    echo "|past:", text.find("",8);
    echo "|slice:", text.substr(1), ":", text.substr(1,2);
    echo "|count:", text.count_matches("Ab"), ":", text.count_matches("Ab",1), ":", text.count_matches("Ab",1,2);
    return 0;
}

int cpp_negative_position(string text) { return text.find("Ab", -1); }
''')
    js.write_text('''
function check_js_members(): int {
    let text: string = "AbAb";
    let spaced: string = " Ab ";
    echo "|trim:", spaced.trim(), ":", spaced.trimStart(), ":", spaced.trimEnd();
    echo "|case:", text.toLowerCase(), ":", text.toUpperCase(), ":", text.repeat(2);
    echo "|match:", (text.includes("Ab") ? 1 : 0), ":", (text.startsWith("Ab") ? 1 : 0), ":", (text.endsWith("Ab") ? 1 : 0);
    echo "|replace:", text.replaceAll("Ab","x"), ":", text.replace("Ab","x");
    echo "|pad:", text.padStart(6), ":", text.padStart(6,"xy"), ":", text.padEnd(6), ":", text.padEnd(6,"xy");
    echo "|pos:", text.indexOf("Ab"), ":", text.indexOf("Ab",1), ":", text.lastIndexOf("Ab"), ":", text.lastIndexOf("Ab",1);
    echo "|past:", text.indexOf("",8);
    echo "|slice:", text.slice(1), ":", text.slice(1,2);
    echo "|count:", text.countMatches("Ab"), ":", text.countMatches("Ab",1), ":", text.countMatches("Ab",1,2);
    return 0;
}

function js_negative_position(text: string): int { return text.indexOf("Ab", -1); }
''')
    original = module.copy()
    prefix = ('|trim:Ab:Ab : Ab|case:abab:ABAB:AbAbAbAb|match:1:1:1|replace:xx:xAb'
              '|pad:  AbAb:xyAbAb:AbAb  :AbAbxy|pos:0:2:2:0')
    tail = '|count:2:1:0'
    try:
        module.update(entry='main.phs',sources=['main.phs',cpp.name,js.name])
        case('member_calls','check_cpp_members();check_js_members();',
             out=prefix+'|past:-1|slice:bAb:bA'+tail+prefix+'|past:4|slice:bAb:b'+tail)
        case('member_failure',r'''
            echo js_negative_position("x\0Ab");
            try {echo cpp_negative_position("x\0Ab");} finally {echo "done";}
        ''',1,'2done','Search position must be nonnegative\n')
        js.write_text('function trimmed(s:string):string{return s.trim();}')
        cpp.write_text('string window(string s){return s.substr(-3,-1);}')
        case('member_edges',r'''
            echo strlen(trimmed("\0a\0")),trimmed(chr(12)."A".chr(12)),window("abcd");
            echo strlen(trim("\0a\0")),strlen(trim(chr(12)."A".chr(12)));
        ''',out='3Abc13')
        js.write_text('function trimmed(s:string):string{return s.trim("a");}')
        build('echo trimmed("abc");','member_denied',reject='Argument count mismatch')
    finally:
        module.clear()
        module.update(original)
        cpp.unlink()
        js.unlink()
    case('count_window','''
        echo substr_count("aaaa","aa"),substr_count("aaaa","aa",-3),substr_count("aaaa","aa",1,-2);
    ''',out='210')
    for i,(args,error) in enumerate([('""','requires a nonempty needle'),
                                      ('"aa",-5','offset outside subject'),('"aa",3,2','length outside subject')]):
        case(f'count_error{i}',f'echo substr_count("aaaa",{args});',1,'','Substring count '+error+'\n')


def comparison_windows(case):
    case('text_order_windows',r'''
        echo strcmp("a","z"),"a"<=>"z",strcasecmp("X","x");
        echo strncmp("a\0b","a\0c",2),strncasecmp("X","y",1);
        echo strnatcmp("file2","file10"),strnatcasecmp("iTeM 11","ITEM 2");
        echo substr_compare("abc","bc",1),substr_compare("abc","d",2);
        echo substr_compare("abc","B",1,1,true),substr_compare("abc","b",-2,-1);
        echo substr_compare("abc","",-10),substr_compare("abc","",4);
    ''',out='-25-100-1-110-10000')
    case('text_order_limit','try {echo strncmp("a","z",-1);} finally {echo "done";}',
         1,'done','Byte comparison limit must be nonnegative\n')
    case('text_replace_windows',r'''
        echo substr_replace("abc","X",1),substr_replace("abcd","X",2,-1);
        echo strtr("abc","aba","XYZ");
        echo strlen(nl2br("a\nb")),strlen(nl2br("a\r\nb",false));
        echo bin2hex(nl2br("\n\r\0\n",false));
    ''',out='aXbcabXdZYc98'+'3c62723e0a0d003c62723e0a')
    case('text_transfer_encoding', r'''
        $all="";
        for ($i=0;$i<256;++$i) {$all.=chr($i);}
        echo bin2hex(quoted_printable_decode(quoted_printable_encode($all)));
        echo bin2hex(quoted_printable_decode("a=3D=00B\0X"));
        echo bin2hex(quoted_printable_encode(str_repeat("a",75)."= "));
        echo quoted_printable_decode("a= \t\r\nb=gh==41= ");
        echo rawurldecode("%41%gg%aZ%4a"),str_increment("z"),str_increment("9"),str_increment("A09");
    ''',out=bytes(range(256)).hex()+'613d0042'+'61'*75+'3d0d0a3d334420ab=gh=AA%gg%aZJaa10A10')
    for code,source,reason in [('empty','""','not be empty'),
                               ('alphabet','"a_"','be composed only of alphanumeric ASCII characters')]:
        case('text_increment_'+code,'echo str_increment('+source+');',
             1,'','str_increment(): Argument #1 ($string) must '+reason+'\n')


def line_algorithms(case):
    case('text_lines',r'''
        echo STR_PAD_LEFT,STR_PAD_RIGHT,STR_PAD_BOTH,"|";
        echo str_pad("X",6,"ab",STR_PAD_BOTH),"|",str_pad("X",3,"ab",STR_PAD_LEFT),"|",str_pad("X",3,"ab",STR_PAD_RIGHT),"|";
        echo str_pad("X",3,"ab"),"|",bin2hex(str_pad("X\0",7,"a\0",STR_PAD_BOTH)),"|";
        echo str_pad("Z",3),chunk_split("abcde",2,"|");
        echo bin2hex(chunk_split("")),bin2hex(chunk_split("Z",4));
        echo chunk_split("abc",1,""),wordwrap("abcde",2,"|",true);
        echo wordwrap("ab def   g",4,"!"),bin2hex(wordwrap("one two",3));
        echo wordwrap("short"),wordwrap("",0,"",true);
        echo bin2hex(wordwrap("ab\0cdex",2,"\0xy",true));
    ''',out='012|abXaba|abX|Xab|Xab|61005800610061|Z  ab|cd|e|0d0a5a0d0aabcab|cd|eab!def ! g6f6e650a74776fshort61620063646578')
    for index,(text,error) in enumerate([
        ('str_pad("long",1,"")','str_pad(): Argument #3 ($pad_string) must not be empty'),
        ('str_pad("x",2,"!",-1)','str_pad(): Argument #4 ($pad_type) must be STR_PAD_LEFT, STR_PAD_RIGHT, or STR_PAD_BOTH'),
        ('chunk_split("",0)','chunk_split(): Argument #2 ($length) must be greater than 0'),
        ('wordwrap("a",1,"")','wordwrap(): Argument #3 ($break) must not be empty'),
        ('wordwrap("a",0,"+",true)','wordwrap(): Argument #4 ($cut_long_words) cannot be true when argument #2 ($width) is 0')
    ]):
        case('text_line_failure_'+str(index),'try{echo '+text+';}finally{echo "F";}',1,'F',error+'\n')


def counted_replacement(case, verify_ir, inject):
    case('text_counted',r'''
        function replace_folds(string $s,int &$n):string {
            return str_ireplace(count:$n,subject:$s,search:"aa",replace:"b");
        }
        $n=9;$s="aAAaa";$s=replace_folds($s,$n);echo $s,$n;
        echo str_replace("aa","b","aAAaa",$n),$n;
        echo str_ireplace("","x","abc",$n),$n;
        echo str_ireplace("b\0","!","aB\0cb\0"),str_replace("a","z","a");
    ''',out='bba2aAAb1abc0a!c!z')
    case('text_counted_rollback','''
        $count=7;$s="aAaA";
        try{$s=str_ireplace("a","123456789012345678901234",$s,$count);}
        finally{echo strlen($s),":",$count;}
    ''',out='96:4')
    for nth in (1,2):
        verify_ir('text_counted_rollback',1,'4:7','allocation_failed\n',
                  lambda ir:inject(ir,nth),provider=True)


def csv_fields(case,verify_ir,inject):
    # Source-level records from the ordinary collection conformance controls.
    case('csv_records',r'''
        function dump(string $input):void {
            $fields=str_getcsv($input);
            foreach($fields as $f){echo bin2hex($f),"/";}echo "|";
        }
        dump("");dump("\r\n");dump("a\n\n");dump("a\r\n,b\r,c\n,");dump("\"\",,a,,");
        dump("  \"quoted\" tail, plain  ,a\"b");dump("\t\"a\"\"b\", \"c\r\nd\"");
        dump("\"a\\\"b\",x");dump("\"unfinished\r\n");dump("\"end\\\n");dump("a\0b,\"c\0d\",");
        dump(chr(255));dump("\"".str_repeat("a\"\"",40)."\",tail");dump(str_repeat("x,",64));
    ''',out='/|/|61/|61/62/63//|//61///|71756f746564207461696c/20706c61696e2020/612262/|'
            '612262/630d0a64/|615c2262/78/|756e66696e69736865640d0a/|656e645c0a/|'
            '610062/630064//|ff/|'+'6122'*40+'/7461696c/|'+'78/'*64+'/|')
    case('csv_controls',r'''
        echo bin2hex(implode("|",str_getcsv("\"a\\\"b\",x",",","\"","")));
        echo bin2hex(implode("|",str_getcsv("a\0\"b\0c\"","\0")));
        echo bin2hex(implode("|",str_getcsv("\0a,b\0,c",",","\0")));
        echo bin2hex(implode("|",str_getcsv("\"a\0\"b\",c",",","\"","\0")));
        echo implode("|",str_getcsv("A;\"B;B\"",";")),implode("|",str_getcsv("a;'b''c'",";","'"));
        echo implode("|",str_getcsv("a;'b!'c'",";","'","!")),implode("|",str_getcsv("\"a\"\"b\",c",",","\"","\""));
        echo implode("|",str_getcsv("  \"x y\" z"," ")),count(str_getcsv(chr(255),chr(255)));
    ''',out='615c62227c78617c620063612c627c63610022627c63A|B;Ba|b\'ca|b!\'ca"b|c||x y|z2')
    for index,(controls,error) in enumerate([
        ('"","","xx"','separator must be one byte'),
        ('",","","xx"','enclosure must be one byte'),
        ('",","q","xx"','escape must be empty or one byte')
    ]):
        case('csv_invalid_'+str(index),'try{$v=str_getcsv("",'+controls+');}finally{echo "F";}',
             1,'F','CSV '+error+'\n')
    case('csv_rollback',r'''
        $v vector<string>=["old"];
        try{$v=str_getcsv("a,\"abcdefghijklmnopqrstuvwxyz\",end");}
        finally{echo count($v),$v[0];}
    ''',out='3a')
    def fail_csv(ir):
        return inject(ir,1) if 'define i64 @fn_str_getcsv(' in ir else ir
    verify_ir('csv_rollback',1,'1old','allocation_failed\n',fail_csv,provider=True)


def positions(case,verify_ir,inject):
    case('search_offsets',r'''
        $s="Ab\0Ab";
        echo strpos($s,"A"),strrpos($s,"A"),stripos($s,"a"),strripos($s,"a");
        echo strpos($s,"b",-3),strrpos($s,"A",-3),stripos($s,"B",1),strripos($s,"B",2);
        echo strpos($s,"\0"),strripos($s,"\0a"),strpos($s,"",5),strrpos($s,"",-1);
        echo strpos("",""),strrpos("",""),is_success(strpos("","x"));
        echo strrpos($s,"A",4)===false,strpos($s,"A",0)===false;
    ''',out='03034014225400falsetruefalse')
    case('search_forward','''
        function signed(string $s):result_or_false<int>{return strpos($s,"x");}
        function hay():string{echo "H";return "abc";}function needle():string{echo "N";return "b";}
        function offset():int{echo "O";return -2;}
        echo (int)strpos(hay(),needle(),offset());
        $at=9;$ok=take($at)=signed("abc");echo $ok,$at;
        $found=take($at)=signed("xyz");echo $found,$at;
    ''',out='HNO1false9true0')
    source = '''
        function bound(int $at):void {
            $s="abcdefghijklmnopqrstuvwxyz";try{echo strripos($s,"z",$at);}finally{echo "F";}
        }
    '''
    case('search_live',source+'bound(-1);',out='25F')
    verify_ir('search_live',1,'','allocation_failed\n',lambda ir:inject(ir,1),provider=True)
    for name,value in [('low','-9223372036854775808'),('high','27')]:
        case('search_'+name,source+'bound('+value+');',1,'F','Search offset outside subject\n')


def spans(case):
    case('span_masks',r'''
        $s="\0a\0b";$empty ?int=null;$end ?int=-1;
        echo strspn($s,"a\0"),strcspn($s,"b"),strspn($s,"a\0",-3),strcspn($s,"\0",1);
        echo strspn($s,"\0ab",0,$empty),strcspn($s,"",0,$end),strspn($s,"",4,null);
        echo strspn($s,"\0ab",-9223372036854775808,9223372036854775807);
        echo strcspn($s,"a",0,-9223372036854775808);
        $all="";
        for($i=0;$i<256;++$i){$all.=string_byte_from_int($i);}
        echo strspn($all,$all),strcspn($all,string_byte_from_int(255));
        echo ord(chr(-1)),ord(chr(256));
    ''',out='3321430402562552550')
    for name,value in [('low',-1),('high',256)]:
        case('range_byte_'+name,'try{echo string_byte_from_int('+str(value)+');}finally{echo "F";}',
             1,'F','Byte value must be between 0 and 255\n')


def grouped_decimal(case,verify_ir,inject):
    case('precision_stream',r'''
        function render(float $x):void {
            echo number_format($x,-2),"|",number_format($x,2),"|",number_format($x,20),"\n";
        }
        render(-1.005); render(0.1);
    ''',out='0|-1.01|-1.00499999999999989342\n0|0.10|0.10000000000000000555\n')
    case('precision_windows',r'''
        function number():float {echo 1;return 1234567.5;}
        function point():string {echo 2;return "\0!";}
        function group():string {echo 3;return "_\0";}
        echo number_format(number(),2,point(),group()),"|",number_format(999.995,2,",","_"),"|";
        echo number_format(-9223372036854775808),"|",number_format(9223372036854775807,-19),"|";
        echo number_format(-49,-2),number_format(50,-2),number_format(-0.0),number_format(-0.05,1),"|";
        echo number_format(1e-7,7),"|",number_format(1e-6,6),"|",number_format(1e308,-9223372036854775808),"|";
        $v ?int=1234; echo number_format($v),"|",number_format(1.25,1100,".","");
    ''',out='1231_\x00234_\x00567\x00!50|1_000,00|-9,223,372,036,854,775,808|10,000,000,000,000,000,000|'
            '01000-0.1|0.0000001|0.000001|0|1,234|1.25'+'0'*1098)
    for i,number in enumerate(['1','0.5']):
        case('precision_size'+str(i),'echo number_format('+number+',9223372036854775807);',
             1,'','number_format_too_large\n')
    case('precision_atomic','''
        $s="old";try{$s=number_format(0.25,30);}finally{echo $s;}
    ''',out='0.25'+'0'*28)
    verify_ir('precision_atomic',1,'old','allocation_failed\n',lambda text:inject(text,1),provider=True)


def general_bytes(case,module,build):
    case('absolute_windows',r'''
        $s="A\0".chr(255);
        echo string_byte_len($s),string_byte_at($s,-1),string_byte_at($s,2),string_byte_at($s,3);
        echo string_byte_slice_equals($s,1,1,"\0"),string_byte_slice_equals($s,3,0,"");
        echo string_byte_slice_equals($s,4,0,""),string_byte_slice_equals($s,-1,0,"");
        echo string_byte_slice($s,-1,1),string_byte_slice($s,0,-1),string_byte_slice($s,4,1);
        echo bin2hex(string_byte_slice($s,1,9223372036854775807));
        echo string_byte_find($s,"A"),string_byte_find($s,"x")===false,string_byte_find($s,"",3);
    ''',out='3-1255-1truetruefalsefalse00ff0true3')
    for index,at in enumerate([-1,4]):
        case('invalid_absolute_'+str(index),'try{echo string_byte_find("abc","a",'+str(at)+');}finally{echo "F";}',
             1,'F','Search offset outside subject\n')
    module['general_api']=False
    try:
        build('echo string_byte_at("a",0);',reject='Unknown function: string_byte_at')
    finally:
        module['general_api']=True
