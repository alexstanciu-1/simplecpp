"""Preserve keyed read/modify/write results, key lifetime and failure ordering."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


PARAMETERS = 'hash<T,string> &$a'
ENTRY = '$a hash<int,string>=["k"=>2,"other"=>8];echo probe<int>($a),"|",$a["k"],"|",$a["other"];'
LONG = 'computed key that lives beyond inline string storage'
EFFECTS = f'''
function key():string {{echo "K";return "{LONG}";}}
function rhs():int {{echo "R";return 3;}}
function fail():int {{echo "X";throw new Exception("stop");}}
'''
MANAGED = ENTRY.replace('"k"', f'"{LONG}"')


def fixed_keys():
    for kind, key, module in (('byte', 254, ''), ('int16', -1234, 'runtime-numeric')):
        yield from comparisons('fixed_keys', '', [
            Probe(kind + '_statement', '$h[$i]++;return (int)$h[$i];', '33', extra_module=module),
            Probe(kind + '_postfix', 'return (int)($h[$i]++);', '23', extra_module=module),
            Probe(kind + '_add', '$h[$i]+=$z;return (int)$h[$i];', '44', extra_module=module),
        ], parameters=f'hash<T,{kind}> &$h,{kind} $i,T $z', main=f'''
            $i {kind}={key};$h hash<int,{kind}>=[$i=>2];
            $r=probe<int>($h,$i,2);echo $r,$h[$i];
        ''')


CASES = (
    *fixed_keys(),
    # Keep the second scalar even when the update statement leaves it unused.
    *comparisons('updates', '', [
        Probe('statement', '$a["k"]++;return (int)$a["k"];', '33'),
        Probe('selected', 'return (int)(($z>1 ? $a["k"] : $a["absent"])++);', '23'),
        Probe('select_add', '($z>1 ? $a["k"] : $a["absent"])+=$z;return (int)$a["k"];', '44'),
    ], parameters=PARAMETERS + ',T $z',
       main='$a hash<int,string>=["k"=>2];$r=probe<int>($a,2);echo $r,$a["k"];'),
    *comparisons('updates', '', [
        Probe('post_statement', '$a["k"]++;return 9;', '9|3|8'),
        Probe('pre_statement', '--$a["k"];return 9;', '9|1|8'),
        Probe('post_value', 'return (int)($a["k"]++);', '2|3|8'),
        Probe('pre_value', 'return (int)(++$a["k"]);', '3|3|8'),
        Probe('compound', '$a["k"]+=3;return 9;', '9|5|8'),
        Probe('compound_value', 'return (int)($a["k"]*=3);', '6|6|8'),
        Probe('expanded', '$x=$a["k"];$x++;$a["k"]=$x;return 9;', '9|3|8'),
    ], parameters=PARAMETERS, main=ENTRY),
    *comparisons('keys', EFFECTS, [
        Probe('managed', 'return (int)($a[key()]++);', 'K2|3|8'),
        Probe('ordered', 'return (int)($a[key()]+=rhs());', 'KR5|5|8'),
    ], parameters=PARAMETERS, main=MANAGED),
    # The RHS replaces the source string. Commit using the original key.
    *comparisons('keys', '''
        function change(string &$k):int {echo "C";$k="other";return 3;}
    ''', [
        Probe('retained', 'return (int)($a[$k]+=change($k));', 'C5|5|8|other'),
    ], parameters=PARAMETERS + ',string &$k', main=f'''
        $k="{LONG}";$a hash<int,string>=[$k=>2,"other"=>8];
        echo probe<int>($a,$k),"|",$a["{LONG}"],"|",$a["other"],"|",$k;
    '''),
    *comparisons('keys', '', [
        Probe('integer', '$i=4;$old=$a[$i++]--;return 10*$i+(int)$old;', '52|1|8'),
    ], parameters='hash<T,int> &$a',
       main='$a hash<int,int>=[4=>2,5=>8];echo probe<int>($a),"|",$a[4],"|",$a[5];'),
    *comparisons('keys', '', [
        Probe('generic_key', 'return (int)($a[$k]+=$z);', '5|5|8'),
    ], parameters='hash<V,K> &$a,K $k,V $z', binders=('V', 'K'),
       constraints='V:Integer,K:HashKey', type_arguments=('int', 'string'),
       main=MANAGED.replace('probe<int>($a)', f'probe<int,string>($a,"{LONG}",3)')),
    *comparisons('keys', '', [
        Probe('alias', '$old=$a["k"]++;return 10*(int)$old+(int)$b["k"];', '23|3|8'),
    ], parameters=PARAMETERS + ',const hash<T,string> &$b', main=ENTRY.replace('($a)', '($a,$a)')),
    *comparisons('narrow', '', [
        Probe('group_byte', '($h["k"] ??= $z)++;return (int)$h["k"];', '00'),
    ], parameters='hash<T,string> &$h,T $z', type_arguments=('byte',),
       main='$h hash<byte,string>=[];$r=probe<byte>($h,255);echo $r,(int)$h["k"];'),
    *comparisons('narrow', '', [
        Probe('byte', 'return (int)(++$a["k"]);', '0|0|8'),
    ], parameters=PARAMETERS, type_arguments=('byte',),
       main='$a hash<byte,string>=["k"=>255,"other"=>8];echo probe<byte>($a),"|",(int)$a["k"],"|",(int)$a["other"];'),
    *comparisons('narrow', '', [
        Probe('overflow', '$a["k"]+=1;return 9;', '255', runtime_fault='integer_cast_out_of_range'),
    ], parameters=PARAMETERS, type_arguments=('byte',),
       main='$a hash<byte,string>=["k"=>255];try{echo probe<byte>($a);}finally{echo (int)$a["k"];}'),
    *comparisons('missing', EFFECTS, [
        Probe('group_hit', 'return (int)(++($a[key()]??=(T)fail()));', 'K3|3|8'),
    ], parameters=PARAMETERS, main=MANAGED),
    *comparisons('missing', EFFECTS, [
        Probe('miss', '$a[key()]++;return 9;', 'K0', runtime_fault='hash_missing_key'),
        Probe('miss_rhs', '$a[key()]+=rhs();return 9;', 'K0', runtime_fault='hash_missing_key'),
    ], parameters=PARAMETERS, main='$a hash<int,string>=[];try{echo probe<int>($a);}finally{echo count($a);}'),
    *comparisons('missing', EFFECTS, [
        Probe('ensure', '$a[key()]??=$z;$a[key()]++;return (int)$a[key()];', 'KKK3|3|1'),
        Probe('grouped', 'return (int)(($a[key()]??=$z)++);', 'K2|3|1'),
        Probe('insert', '$a[key()]=$z;$a[key()]++;return (int)$a[key()];', 'KKK3|3|1'),
    ], parameters=PARAMETERS + ',T $z', main=f'''
        $a hash<int,string>=[];echo probe<int>($a,2),"|",$a["{LONG}"],"|",count($a);
    '''),
    *comparisons('failure', EFFECTS, [
        Probe('throw', '$a[key()]+=fail();return 9;', 'KXstop|2|8'),
    ], parameters=PARAMETERS, main=f'''
        $a hash<int,string>=["{LONG}"=>2,"other"=>8];
        try {{echo probe<int>($a);}} catch(Exception $e) {{echo $e->get_message();}}
        echo "|",$a["{LONG}"],"|",$a["other"];
    '''),
    *comparisons('failure', '', [
        Probe('divide', '$a["k"]/=0;return 9;', '2', runtime_fault='division_by_zero'),
    ], parameters=PARAMETERS, main='$a hash<int,string>=["k"=>2];try{echo probe<int>($a);}finally{echo $a["k"];}'),
    *comparisons('failure', '''
        function removeKey<U>(hash<U,string> &$a):int {echo "R";$a->remove("k");return 1;}
    ''', [
        Probe('invalidate', '$a["k"]+=removeKey<T>($a);return 9;', 'R0', runtime_fault='hash_missing_key'),
    ], parameters=PARAMETERS, main='$a hash<int,string>=["k"=>2];try{echo probe<int>($a);}finally{echo count($a);}'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
