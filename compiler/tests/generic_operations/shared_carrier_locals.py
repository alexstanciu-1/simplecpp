"""Compare locally observed checked and nullable vectors with ordinary extraction."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_owner_returns import ITEM, TEXT


READ = '$v vector<int>=probe<int>(2);echo $v[0];'
BOTH = 'echo probe<int>(2),"|",probe<int>(0);'
FETCH = '''
function fetch<U>(U $n):result<vector<U>> where U:Integer {
    echo "F";if($n<1)return new Exception("bad");return [$n];
}
'''


def fixed_results():
    # Keep initialization and extraction identical while changing only the enclosing result.
    body = '$r result<vector<int>>=[7];$a vector<int>=$r;'
    for name, result in (('vector', 'vector<int>'), ('wrapped', 'result<vector<int>>')):
        yield from comparisons('fixed', '', [
            Probe(name, body + 'return $a;', '7'),
        ], result=result, main=READ)
    for name, result in (('scalar', 'int'), ('nullable_scalar', '?int'), ('checked_scalar', 'result<int>')):
        yield from comparisons('fixed', '', [
            Probe(name, body + 'return $a[0];', '7'),
        ], result=result, main='$v int=probe<int>(2);echo $v;')


def permutations():
    # The result carrier always holds int. Only the position of its binder changes.
    for name, binders, types in (
        ('payload_first', ('T', 'U'), ('int', 'byte')),
        ('payload_second', ('U', 'T'), ('byte', 'int')),
    ):
        yield from comparisons('inputs', '', [
            Probe(name, '$r result<vector<T>>=[$z];$a vector<T>=$r;return (int)$a[0]+(int)$bias;', '257'),
        ], parameters='U $bias,T $z', binders=binders, constraints='T:Integer,U:Integer',
           type_arguments=types, arguments='255,2')


CASES = (
    *fixed_results(),
    *permutations(),
    *comparisons('inputs', 'function inc(int $n):int {echo "I";return $n+1;} ', [
        Probe('callable', '$r result<vector<T>>=[$z];$a vector<T>=$r;return $f((int)$a[0]);', 'I3'),
    ], parameters='T $z,function<int(int)> $f', arguments='2,inc(...)'),
    *comparisons('inputs', '', [
        Probe('leading', '$r result<vector<T>>=[$z];$a vector<T>=$r;return (int)$a[0];', '2|7'),
    ], parameters='vector<U> &$v,T $z', binders=('U', 'T'), constraints='T:Integer,U:Integer',
       type_arguments=('byte', 'int'), main='$v vector<byte>=[7];echo probe<byte,int>($v,2),"|",(int)$v[0];'),
    *comparisons('pending', '', [
        Probe('finally', """
            $r result<vector<T>>=[$z];$a vector<T>=$r;
            try{return $a;}finally{echo "F";$a[0]=(T)9;}
        """, 'F2'),
    ], result='result<vector<T>>', main=READ),
    *comparisons('pending', '', [
        Probe('cancel', """
            $r result<vector<T>>=[$z];$a vector<T>=$r;
            try{return $a;}finally{echo "F";throw new Exception("stop");}
        """, 'Fstop|old'),
    ], result='result<vector<T>>', constraints='T:Element', type_arguments=('string',), main=f"""
        $v vector<string>=["old"];
        try{{$a vector<string>=probe<string>("{TEXT}");$v=$a;}}
        catch(Exception $e){{echo $e->get_message(),"|",$v[0];}}
    """),
    *comparisons('open', '', [
        Probe('open_named', '$v vector<T>=[$z];$r result<vector<T>>=$v;$a vector<T>=$r;return $a;', '2'),
        Probe('open_literal', '$r result<vector<T>>=[$z];$a vector<T>=$r;return $a;', '2'),
        Probe('open_optional', '$r ?vector<T>=[$z];$a vector<T>=$r;return $a;', '2'),
    ], result='result<vector<T>>', main=READ),
    *comparisons('checked', '', [
        Probe('named', '$v vector<T>=[$z];$r result<vector<T>>=$v;$a vector<T>=$r;return $a[0];', '2'),
        Probe('inline', '$r result<vector<T>>=[$z];$a vector<T>=$r;return $a[0];', '2'),
        Probe('fixed', '$r result<vector<int>>=[(int)$z];$a vector<int>=$r;return $a[0];', '2'),
        Probe('empty', '$r result<vector<T>>=[];$a vector<T>=$r;return count($a);', '0'),
    ]),
    *comparisons('nullable', '', [
        Probe('fixed_nullable', '$a ?vector<int>=[(int)$z];return $a[0];', '2'),
        Probe('open_nullable', '$a ?vector<T>=[$z];return (int)$a[0];', '2'),
    ]),
    *comparisons('replacement', '', [
        Probe('clear', """
            $r ?vector<T>=[$z];$a vector<T>=$r;$r=null;
            echo ($r===null),"|";return $a[0]===$z;
        """, 'true|true'),
        Probe('rebind', """
            $r ?vector<T>=[$z];$a vector<T>=$r;$r=[$next];$b vector<T>=$r;$r=null;
            echo ($a[0]===$z),"|",($b[0]===$next),"|";return $a[0]!==$b[0];
        """, 'true|true|true'),
        Probe('indexed', """
            $r ?vector<T>=[$z];$a vector<T>=$r;$r[0]=$next;$b vector<T>=$r;$r=null;
            echo ($a[0]===$z),"|";return $b[0]===$next;
        """, 'true|true'),
        Probe('snapshot', """
            $r ?vector<T>=[$z];$copy=$r;$r[0]=$next;$r=null;
            $a vector<T>=$copy;$copy=null;return $a[0]===$z;
        """, 'true'),
    ], parameters='T $z,T $next', constraints='T:Element,Equatable', type_arguments=('string',),
       result='bool', main=f'echo probe<string>("{TEXT}","replacement long text past inline capacity");'),
    *comparisons('replacement', """
        function fail<U>(const U &$n):U where U:Element {echo "X";throw new Exception("stop");}
    """, [
        Probe('precommit', """
            $r ?vector<T>=[$z];
            try{$r=[$next,fail<T>($next)];}catch(Exception $e){echo $e->get_message(),"|";}
            $a vector<T>=$r;echo count($a),"|";return $a[0]===$z;
        """, 'Xstop|1|true'),
    ], parameters='T $z,T $next', constraints='T:Element,Equatable', type_arguments=('string',),
       result='bool', main=f'echo probe<string>("{TEXT}","replacement long text past inline capacity");'),
    *comparisons('replacement', ITEM + """
        function create(int $n):Item {$x=new Item();$x->id=$n;return $x;}
    """, [
        Probe('replacement_owner', """
            $r ?vector<Item>=[create(2)];$copy=$r;$r=[create(4)];$r=null;
            echo $copy[0]->id;return (int)$z;
        """, 'D42D22'),
    ]),
    *comparisons('selected', 'function choose(int $n):bool {echo "S";return $n>0;} ', [
        Probe('selected_checked', """
            $v vector<T>=[$z];$w vector<T>=[(T)8];
            $r result<vector<T>>=choose((int)$z)?$v:$w;
            $a vector<T>=$r;return (int)$a[0];
        """, 'S2|S8'),
        Probe('selected_nullable', """
            $v ?vector<T>=[$z];$none ?vector<T>=null;$r=choose((int)$z)?$v:$none;
            if(!isset($r))return 8;$a vector<T>=$r;return (int)$a[0];
        """, 'S2|S8'),
    ], main=BOTH),
    *comparisons('observe', FETCH, [
        Probe('call', '$r result<vector<T>>=fetch<T>($z);$a vector<T>=$r;return (int)$a[0];', 'F2'),
        Probe('inferred', '$r=fetch<T>($z);$a vector<T>=$r;return (int)$a[0];', 'F2'),
        Probe('take_twice', """
            $r=fetch<T>($z);
            if(!(take($a)=$r))return 1;
            $a[0]=(T)9;
            if(!(take($b)=$r))return 3;
            return (int)$a[0]*10+(int)$b[0];
        """, 'F92'),
    ]),
    *comparisons('observe', FETCH, [
        Probe('error', """
            $r result<vector<T>>=fetch<T>($z);
            $a vector<T>=[(T)7];
            take($a,$e,$ok)=$r;
            if(!$ok)echo $e->get_message(),":",$r->error()->get_message();
            return (int)$a[0];
        """, 'F2|Fbad:bad7'),
    ], main=BOTH),
    *comparisons('lifetime', '', [
        Probe('managed', """
            $r result<vector<T>>=[$z];$a vector<T>=$r;$b vector<T>=$r;
            $a[0]=$next;echo ($a[0]===$next),"|",($b[0]===$z);return count($a);
        """, 'true|true1'),
    ], parameters='T $z,T $next', constraints='T:Element,Equatable', type_arguments=('string',),
       main=f'echo probe<string>("{TEXT}","new");'),
    *comparisons('lifetime', ITEM, [
        Probe('owner', """
            $r ?vector<Item>=[new Item()];$a vector<Item>=$r;$r=null;
            echo $a[0]->id;return (int)$z;
        """, '7D72'),
        Probe('unwind', """
            $r ?vector<Item>=[new Item()];$a vector<Item>=$r;
            echo $a[0]->id;throw new Exception("stop");
        """, '7D7stop'),
    ], main='try{echo probe<int>(2);}catch(Exception $e){echo $e->get_message();}'),
    *comparisons('reject', '', [
        Probe('reassign', '$r result<vector<int>>=[7];$r=[8];return 0;', '',
              source_error='A result local can only be initialized once'),
        Probe('copy', '$r result<vector<int>>=[7];$s=$r;return 0;', '',
              source_error='Cannot copy a whole result'),
        Probe('unchecked', '$r result<vector<int>>=[7];return $r[0];', '',
              source_error='Indexed read requires a vector'),
    ]),
    *comparisons('return', '', [
        Probe('direct', 'return [$z];', '2'),
        Probe('relay', '$r result<vector<T>>=[$z];return $r;', '2'),
    ], result='result<vector<T>>', main=READ),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
