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

def strings(case, verify_ir, inject):
    byte_writes(case)
    decimals(case)
    algorithms(case,verify_ir,inject)
    long = 'abcdefghijklmnopqrstuvwxyz'
    case('text_spill', '$s="old";try{$s.="'+long+'";}finally{echo $s;}',out='old'+long)
    verify_ir('text_spill',1,'old','allocation_failed\n',lambda ir:inject(ir,1),provider=True)
    case('text_concat','$s="'+long+'"; $t=$s."'+long+'"; echo $t;',out=long*2)
    verify_ir('text_concat',1,'','allocation_failed\n',lambda ir:inject(ir,3),provider=True)
    case('text_cancel','function f(int $n):string {try {return "'+long+'";}finally{echo 9/$n;}}echo f(0);',1,'','division_by_zero\n')
    case('text_args','function f(string $s):string {$s.="!";return $s;} $s="'+long+'";echo f($s);echo $s;',out=long+'!'+long)
    case('text_fields','struct S {public string $t;} class Box {public string $s;} $v S;$v->t="hi";$b=new Box();$b->s="'+long+'";echo $v->t;echo $b->s;',out='hi'+long)
    case('text_alias','$s="'+long+'";$t=$s;$s.=$s;echo $s;echo $t;',out=long*3)
    case('text_mutation','function change(string &$s):string {$s="new";return "!";} $s="old"; $s.=change($s);echo $s;',out='old!')
    case('text_truth','''$s="";if($s){echo 1;}$s="0";if($s){echo 2;}$s="00";if($s){echo 3;}
        if($s==="00"){echo 4;} $t="001"; echo $s <=> $t; if($t>$s){echo 5;}''',out='34-15')
    case('text_bytes','$s="a\x00bé";echo strlen($s);echo (int)$s[1];echo (int)$s[3];echo "a\x00b";',out='50195a\0b')
    case('text_bounds','$s="'+long[:22]+'";echo strlen($s);$s.="!";echo strlen($s);echo (int)$s[22];echo (int)$s[23];',1,'222333','string_index_out_of_range\n')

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
    ''',1,'12z','string_index_out_of_range\n')
    case('text_write_bounds','''
        $s="abc";try{$s[-1]=(byte)97;}finally{echo $s;}
    ''',1,'abc','string_index_out_of_range\n')


def decimals(case):
    case('text_decimal',r'''
        function parsed(string $s):string{return (string)(int)$s;}
        echo parsed("-9223372036854775808"),parsed("+9223372036854775807");
        echo parsed("-0"),parsed("000000000000000000000000000000000009");
        $n=-18;echo "[$n]",(string)(byte)255,(string)true,(string)false,(string)null;
    ''',out='-9223372036854775808922337203685477580709[-18]255truefalsenull')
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
