"""Check compact collection snapshots and scoped aliases in inferred lexical closures."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


TEXT = 'a managed value beyond inline storage'
CASES = (
    *comparisons('local', '', [
        Probe('vector', '''
            $a vector<T>=[$z];
            $f=fn():int=>(int)$a[0];
            $a[0]++;
            echo $f(),"|",$f(),"|";
            return (int)$a[0];
        ''', '2|2|3'),
        Probe('vector_reference', '''
            $a vector<T>=[$z];
            $f=function() use (&$a):int {$a[0]++;return (int)$a[0];};
            echo $f(),"|",$f(),"|";
            return (int)$a[0];
        ''', '3|4|4'),
        Probe('hash_reference', '''
            $a hash<T,string>=["k"=>$z];
            $f=function() use (&$a):int {return (int)$a["k"];};
            $a["k"]=(T)9;
            return $f();
        ''', '9'),
        Probe('hash', '''
            $a hash<T,string>=["k"=>$z];
            $f=fn():int=>(int)$a["k"];
            $a["k"]=(T)3;
            echo $f(),"|";
            return (int)$a["k"];
        ''', '2|3'),
    ]),
    *comparisons('lifetime', '', [
        Probe('snapshot_write', '''
            $a vector<T>=[$z];
            $f=function() use ($a):int {$a[0]++;return (int)$a[0];};
            return $f();
        ''', '', source_error='Cannot write to by-value capture: a'),
    ]),
    *comparisons('lifetime', '', [
        Probe('readonly', '''
            $f=function() use (&$a):int {$a[0]++;return (int)$a[0];};
            return $f();
        ''', '', source_error='Cannot write through read-only reference: a'),
    ], parameters='const vector<T> &$a', main='$v vector<int>=[2];echo probe<int>($v);'),
    *comparisons('lifetime', '', [
        Probe('escape', '''
            $f=function() use (&$a):int {return (int)$a[0];};
            return $f;
        ''', '', source_error='Owned callable cannot erase a borrowed environment'),
    ], parameters='vector<T> &$a', result='function<int()>', main='$v vector<int>=[2];$f=probe<int>($v);echo $f();'),
    *comparisons('input', '', [
        Probe('keyed', '''
            $f=fn():int=>(int)$a["k"];
            $a["k"]=(T)3;
            return $f();
        ''', '2|3'),
        Probe('keyed_reference', '''
            $f=function() use (&$a):int {$a["k"]=(T)3;return (int)$a["k"];};
            return $f();
        ''', '3|3'),
    ], parameters='hash<T,string> &$a', main='$a hash<int,string>=["k"=>2];echo probe<int>($a),"|",$a["k"];'),
    *comparisons('input', '', [
        Probe('key_binder', '''
            $f=fn():int=>(int)$a[$k];
            $a[$k]=(T)3;
            return $f();
        ''', '2|3'),
    ], parameters='hash<T,K> &$a,K $k', binders=('T', 'K'), constraints='T:Integer,K:HashKey',
       type_arguments=('int', 'string'), main='$a hash<int,string>=["k"=>2];echo probe<int,string>($a,"k"),"|",$a["k"];'),
    *comparisons('element', '', [
        Probe('vector_text', '''
            $f=fn():T=>$a[0];
            $a[0]=$replacement;
            return $f();
        ''', TEXT + '|new'),
    ], parameters='vector<T> &$a,T $replacement', constraints='T:Element', type_arguments=('string',), result='T',
       main=f'$a vector<string>=["{TEXT}"];echo probe<string>($a,"new"),"|",$a[0];'),
    *comparisons('element', '', [
        Probe('hash_text', '''
            $f=fn():T=>$a["k"];
            $a["k"]=$replacement;
            return $f();
        ''', TEXT + '|new'),
    ], parameters='hash<T,string> &$a,T $replacement', constraints='T:Element', type_arguments=('string',), result='T',
       main=f'$a hash<string,string>=["k"=>"{TEXT}"];echo probe<string>($a,"new"),"|",$a["k"];'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
