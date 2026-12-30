"""Contract expectations for Runtime 2 promotion. Never infer expected output from emission."""


def example(name, requires, text, out='', *, error='', reject='', collections=False, file='main.phs'):
    module = dict(name='app',entry=file,sources=[file],general_api=True)
    if name.startswith('width.') and not name.startswith('width.byte') and name != 'width.disabled':
        module['dependencies'] = dict(runtime=dict(modules=['numeric']))
        requires = 'runtime-numeric'
    return dict(id=name, requires=requires, module=module,
                files={file:text}, out=out, code=int(bool(error)), err=error+'\n' if error else '',
                reject=reject, collections=collections)


def scalars():
    for type_, low, high in [('int8',-128,127),('int16',-32768,32767),('int32',-2147483648,2147483647),
                             ('byte',0,255),('uint16',0,65535),('uint32',0,4294967295)]:
        head = f'function checked(int $x):{type_}{{return ({type_})$x;}}'
        yield example('width.'+type_, 'checked-word', head+f'''
            struct Cell{{public {type_} $value;}}
            $c Cell;$c->value=checked({low});echo (int)$c->value;
            $x {type_} = checked({high});$x-=1;++$x;echo (int)$x;
        ''',str(low)+str(high))
        for label, bad in [('below',low-1),('above',high+1)]:
            yield example(f'width.{type_}_{label}', 'checked-word', head+f'''
                function operand():int{{echo 1;return {bad};}}
                try{{echo (int)checked(operand());}}finally{{echo 2;}}
            ''','12',error='integer_cast_out_of_range')
    for name, expr, out in [
        ('division','$a / $b','3'), ('remainder','$a % $b','1'), ('power','$a ** $b','1000'),
        ('left_shift','$a << $b','80'), ('right_shift','$a >> $b','1'), ('complement','~$a','-11'),
        ('bits','($a & $b) | ($a ^ $b)','11'), ('spaceship','$a <=> $b','1'),
        ('bool_cast','(bool)$b','true'), ('mix','(int)(($a+0.5)*$b)','31'),
        ('divide_float','(int)(($a+0.5)/$b)','3'), ('float_order','($a+0.5) <=> $b','1'),
        ('float_bool','(bool)($a-10.0)','false'), ('numeric_truth','$a && $b','true'),
        ('strict','$a === 10.0','false'), ('conditional','$a > $b ? $a : $b','10'),
    ]:
        yield example('expr.'+name,'numeric',f'$a=10;$b=3;echo {expr};',out)
    for name,text,out in [
        ('lazy','function side():bool{echo 9;return true;} $a=false;echo $a && side(),!$a || side();','falsetrue'),
        ('effects','function mark(int $x):int{echo $x;return $x;}echo mark(4)-mark(2);','422'),
        ('match','$x=3;echo match($x){1=>2,3=>6,default=>9};','6'),
        ('switch','$x=3;switch($x){case 3:echo 7;break;default:echo 8;}','7'),
        ('loop','$s=0;for($i=0;$i<9;$i++){if($i===1){continue;}if($i===4){break;}$s+=$i;}echo $s;','5'),
        ('enum','enum Kind:int{case A=1;case B=10;}echo Kind::A < Kind::B,Kind::B <=> Kind::A;','true1'),
        ('null','echo null,true,false;','nulltruefalse'),
        ('float_output','echo 1.25,-0.0;','1.25-0'),
        ('ref','function mut(int &$n):int{$n=9;return 3;}$a=4;$a+=mut($a);echo $a;','7'),
    ]:
        yield example('control.'+name,'scalar',text,out)


def owners():
    for name,text,out in [
        ('inline','struct S{public string $v;} $a S;$a->v="abc";$b=$a;$a->v.="d";echo $b->v,$a->v;','abcabcd'),
        ('self','struct S{public string $v;} $a S;$a->v="abcdefghijklmnopqrstuvwxyz";$a=$a;echo $a->v;','abcdefghijklmnopqrstuvwxyz'),
        ('return','struct S{public string $v;}function f(string $s):S{$x S;$x->v=$s;return $x;}$a=f("text");echo $a->v;','text'),
        ('shared','class S{public string $v;public function __destruct(){echo $this->v;}} $s=new S();$s->v="a";$a=$s;$a->v.="b";echo $s->v;','abab'),
        ('exact','struct S{public int $x=8;}$s shared<S> = new S();$b=$s;$b->x++;echo $s->x;','9'),
        ('unique','struct S{public int $x=8;}function make():unique<S>{return new S();}$s=make();$b=move($s);echo $b->x;','8'),
        ('weak','class S{public int $x=8;}$s=new S();$w=weak($s);echo lock($w)->x;','8'),
        ('optional','function opt(bool $b):?int{if($b){return 0;}return null;}echo opt(true)??4,opt(false)??4;','04'),
        ('optional_text','$a ?string = null;echo $a??"a";$a="";echo isset($a),$a??"b";','atrue'),
        ('result','function f():result<int>{return 4;}$r=f();echo is_success($r),$r+2;','true6'),
        ('nested_result','function f():result<?int>{return null;}$r=f();echo is_success($r),$r??9;','true9'),
        ('mixed','$x mixed = 3;echo (int)$x;','3'),
        ('dynamic','$x dynamic = 3;echo (int)$x;','3'),
        ('catch','try{throw new Exception("e");}catch(Exception $e){echo 7;}','7'),
    ]:
        yield example('owner.'+name,'lifetime:'+name,text,out)
    yield example('owner.protected','protected-exits','''
        class A{public int $x;public function __destruct(){echo $this->x;}}
        function f(int $n):int{$a=new A();$a->x=1;try{$b=new A();$b->x=2;return 6/$n;}finally{echo 3;}}echo f(0);
    ''','231',error='division_by_zero')


def collections():
    for name,text,out in [
        ('buffer_string','function ident<T>(T $x):T{return $x;}$b buffer<string>;$b->grow_to(1);$b->construct_next("x");$c=ident<buffer<string>>($b);$b->clear();echo $c->read_initialized(0);','x'),
        ('buffer_word','function ident<T>(T $x):T{return $x;}$b buffer<int>;$b->grow_to(1);$b->construct_next(9);$c=ident<buffer<int>>($b);echo $c->read_initialized(0);','9'),
        ('nested_buffer','$b buffer<buffer<byte>>;$v buffer<byte>;$b->grow_to(1);$b->construct_next($v);echo $b->initialized_count();','1'),
        ('pair','function pick<A,B>(A $a,B $b):B{return $b;}function relay<X,Y>(X $x,Y $y):X{return pick<Y,X>($y,$x);}echo relay<string,int>("x",1);','x'),
        ('triple','function last<A,B,C>(A $a,B $b,C $c):C{return $c;}function relay<A,B,C>(A $a,B $b,C $c):B{return last<C,A,B>($c,$a,$b);}echo relay<int,string,int>(2,"z",3);','z'),
        ('vector_record','struct S{public string $v;}$s S;$s->v="a";$v vector<S>; $v[]=$s;$s->v="b";echo $v[0]->v;','a'),
        ('vector_map','$m hash<string,int> = [2=>"x"];$v vector<hash<string,int>> = [$m];$v[0][2].="y";echo $m[2],$v[0][2];','xxy'),
        ('map_vector','$v vector<string> = ["x"];$m hash<vector<string>,string> = ["k"=>$v];$m["k"][0].="y";echo $v[0],$m["k"][0];','xxy'),
        ('map_map','$m hash<int,string> = ["k"=>4];$a hash<hash<int,string>,string> = ["s"=>$m];$a["s"]["k"]++;echo $m["k"],$a["s"]["k"];','45'),
        ('vector_self','$v vector<string> = ["abcdefghijklmnopqrstuvwxyz"];$v[]=$v[0];$v[0]="b";echo $v[1];','abcdefghijklmnopqrstuvwxyz'),
        ('map_self','$m hash<string,int> = [0=>"abcdefghijklmnopqrstuvwxyz"];$m[]=$m[0];$m->remove(0);echo $m[1];','abcdefghijklmnopqrstuvwxyz'),
        ('fresh','function one<T>(T $x):vector<T>{$v vector<T>; $v[]=$x;return $v;}echo one<string>("ok")[0];','ok'),
        ('map_factory','function one<T>(T $x):hash<T,int>{$h hash<T,int>;$h[1]=$x;return $h;}$v=one<string>("ok");echo $v[1];','ok'),
        ('walk','$v vector<int> = [1,2];foreach($v as &$x){$x+=3;}echo $v[0],$v[1];','45'),
        ('map_walk','$m hash<string,string> = ["a"=>"x","b"=>"y"];foreach($m as $k=>&$x){$x.=$k;}echo $m["a"],$m["b"];','xayb'),
    ]:
        yield example('collection.'+name,'composed-elements',text,out,collections=True)
    yield example('collection.invalid_key','HashKey','$m hash<int,float>;',reject='must satisfy HashKey',collections=True)
    yield example('collection.missing','hash_missing_key','$m hash<int,int>;echo $m[1];',error='hash_missing_key',collections=True)


def strings():
    for name,text,out in [
        ('truth','echo !!"0",!!"abc";','falsetrue'),
        ('append','$a="abc";$a.=$a;echo $a;','abcabc'),
        ('compare','echo "a" <=> "b","test"==="test";','-1true'),
        ('read',r'$s="a\0b";echo strlen($s),(int)$s[1];','30'),
        ('write','$s="abc";$s[1]=(byte)120;echo $s;','axc'),
        ('int_cast','echo (string)42;','42'),
        ('parse','$s="+42";echo (int)$s;','42'),
        ('format','$i=7;echo "answer=$i";','answer=7'),
        ('substring','echo substr("abcdef",1,3);','bcd'),
        ('find','echo (int)strpos("abc","b");','1'),
        ('repeat','echo str_repeat("ab",3);','ababab'),
        ('split','$v=explode(",","a,,b,");echo count($v),$v[2];','4b'),
        ('join','$v vector<string> = ["a","","b"];echo implode(",",$v);','a,,b'),
        ('trim','echo trim("  a ");','a'),
        ('upper','echo strtoupper("aBc");','ABC'),
        ('lower','echo strtolower("aBc");','abc'),
        ('replace','echo str_replace("a","b","aab");','bbb'),
    ]:
        yield example('text.'+name,'canonical-string',text,out,collections=name in ('split','join'))


def cases():
    yield from scalars()
    yield from owners()
    yield from collections()
    yield from strings()
    yield from cross_unit()
    yield example('width.disabled','module gate','$s int16 = 3;',reject='requires module runtime-numeric')


def cross_unit():
    for suffix, source in (
            ('cpp','int other(int x){return x*2+1;}'),
            ('js','function other(x:int):int{return x*2+1;}'),
            ('py','def other(x: int) -> int:\n    return x*2+1\n'),
            ('phs','function other(int $x):int{return $x*2+1;}')):
        row = example('module.'+suffix,'scalar','echo other(4);','9')
        name = 'other.'+suffix
        row['files'][name] = source
        row['module']['sources'].append(name)
        yield row
