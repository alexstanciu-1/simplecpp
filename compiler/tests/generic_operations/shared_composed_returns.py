"""Compare nested collection, record and carrier returns across the three probe conventions."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


TEXT = 'a managed sibling beyond inline capacity'
BOX = 'data struct Box<X> {public vector<X> $items; public string $text;} '
PAIR = 'data struct Pair<X,Y> {public vector<X> $a; public string $text; public vector<Y> $b;} '
MUTATE = '$r->a[0]++; echo $r->a[0],"|",$r->b[0],"|",$r->text;'
BOX_READ = '$r=probe<int>(2); echo $r->text,"|",$r->items[0];'
OPTIONAL_READ = '$a=probe<int>(2); $b=probe<int>(0); echo $a[0],"|",($b===null);'


def box(element, value):
    """Keep the sibling layout identical when changing only the collection element binding."""
    return comparisons('records', BOX, [
        Probe('box_' + element, f'''
            $a vector<{element}>=[{value}];
            $b Box<{element}>={{items:$a,text:"{TEXT}"}};
            return $b;
        ''', TEXT + '|2'),
    ], result=f'Box<{element}>', main=BOX_READ)


CASES = (
    *comparisons('nested', '', [
        Probe('vectors', '''
            $a vector<int>=[(int)$z]; $b vector<vector<int>>=[$a];
            $a[0]=8; return $b;
        ''', '2'),
    ], result='vector<vector<int>>', main='$r=probe<int>(2); echo $r[0][0];'),
    *comparisons('nested', '', [
        Probe('hash_vector', '$a vector<int>=[(int)$z]; $b hash<vector<int>,string>=["k"=>$a]; return $b;', '2'),
    ], result='hash<vector<int>,string>', main='$r=probe<int>(2); echo $r["k"][0];'),
    *comparisons('nested', '', [
        Probe('vector_hash', '$a hash<int,string>=["k"=>(int)$z]; $b vector<hash<int,string>>=[$a]; return $b;', '2'),
    ], result='vector<hash<int,string>>', main='$r=probe<int>(2); echo $r[0]["k"];'),
    *comparisons('records', f'struct Bundle {{public string $text="{TEXT}"; public vector<int> $items;}} ', [
        Probe('bundle', '$a Bundle; $a->items[]=(int)$z; return $a;', TEXT + '|2'),
    ], result='Bundle', main=BOX_READ),
    *box('int', '(int)$z'),
    *box('T', '$z'),
    *comparisons('records', BOX + f'''
        function leaf<X>(X $z):Box<X> where X:Integer {{
            $a vector<X>=[$z]; $r Box<X>={{items:$a,text:"{TEXT}"}}; return $r;
        }}
    ''', [
        Probe('box_forward', 'return leaf<T>($z);', TEXT + '|2'),
    ], result='Box<T>', main=BOX_READ),
    # The repeated fields share a provider and start with the same contents.
    # Updating one copy must leave the other untouched.
    *comparisons('records', PAIR, [
        Probe('repeated', f'''
            $a vector<T>=[$z];
            $r Pair<T,T>={{b:$a,text:"{TEXT}",a:$a}}; return $r;
        ''', '3|2|' + TEXT),
    ], result='Pair<T,T>', main='$r=probe<int>(2);' + MUTATE),
    *comparisons('records', PAIR, [
        Probe('reordered', f'''
            $a vector<T>=[$z]; $b vector<U>=[$n];
            $r Pair<T,U>={{b:$b,text:"{TEXT}",a:$a}}; return $r;
        ''', '3|7|' + TEXT),
    ], binders=('T', 'U'), constraints='T:Integer,U:Integer', type_arguments=('int', 'byte'),
       parameters='T $z,U $n', result='Pair<T,U>', main='$r=probe<int,byte>(2,7);' + MUTATE),
    *comparisons('records', 'data struct Wrapper<X> {public X $items; public string $text;} ', [
        Probe('wrapped_vector', f'''
            $a vector<T>=[$z];
            $b Wrapper<vector<T>>={{items:$a,text:"{TEXT}"}};
            return $b;
        ''', TEXT + '|2'),
    ], result='Wrapper<vector<T>>', main=BOX_READ),
    *comparisons('records', 'data struct Row<X> {public vector<int> $items; public X $n;} ', [
        Probe('fixed_items', '$a vector<int>=[7]; $b Row<T>={items:$a,n:$z}; return $b;', '2|7'),
    ], result='Row<T>', main='$r=probe<int>(2); echo $r->n,"|",$r->items[0];'),
    *comparisons('records', 'data struct Row<X> {public X $n; public string $text;} ', [
        Probe('vector_row', f'''
            $r Row<T>={{n:$z,text:"{TEXT}"}};
            $a vector<Row<T>>=[$r]; return $a;
        ''', TEXT + '|2'),
    ], result='vector<Row<T>>', main='$r=probe<int>(2); echo $r[0]->text,"|",$r[0]->n;'),
    *comparisons('symbolic', '', [
        Probe('vector', '$a vector<T>=[$z]; return $a;', '2'),
    ], result='vector<T>', main='$r=probe<int>(2); echo $r[0];'),
    *comparisons('symbolic', '', [
        Probe('hash_insert', '$a hash<T,string>; $a["k"]=$z; return $a;', '2'),
        Probe('hash_local', '$a hash<T,string>=["k"=>$z]; return $a;', '2'),
        Probe('hash_literal', 'return ["k"=>$z];', '2'),
    ], result='hash<T,string>', main='$r=probe<int>(2); echo $r["k"];'),
    *comparisons('symbolic', '', [
        Probe('nested', '$a vector<T>=[$z]; $b vector<vector<T>>=[$a]; $a[0]++; return $b;', '2'),
    ], result='vector<vector<T>>', main='$r=probe<int>(2); echo $r[0][0];'),
    *comparisons('carriers', '', [
        Probe('nullable_slot', '$a vector<?int>=[null,(int)$z]; return $a;', '9|2'),
    ], result='vector<?int>', main='$r=probe<int>(2); echo ($r[0]??9),"|",($r[1]??9);'),
    *comparisons('carriers', '', [
        Probe('nullable', 'if ($z<1) return null; $a vector<int>=[(int)$z]; return $a;', '2|true'),
    ], result='?vector<int>', main=OPTIONAL_READ),
    *comparisons('carriers', '', [
        Probe('checked_text', f'''
            if ($z<1) return new Exception("bad");
            $a vector<string>=["{TEXT}"]; return $a;
        ''', TEXT + '|bad'),
    ], result='result<vector<string>>', main='''
        $a vector<string>=probe<int>(2); $b=probe<int>(0);
        echo $a[0],"|",$b->error()->get_message();
    '''),
    # An open nullable vector still fails even with explicit specialization.
    *comparisons('signatures', '', [
        Probe('nullable_open', 'if ($z<1) return null; $a vector<T>=[$z]; return $a;', '2|true',
              generic_error='Nullable vector element lifetime is outside the compact pilot'),
    ], result='?vector<T>', main=OPTIONAL_READ),
    *comparisons('signatures', '', [
        Probe('checked_int', '''
            if ($z<1) return new Exception("bad");
            $a vector<int>=[(int)$z]; return $a;
        ''', '2|bad'),
    ], result='result<vector<int>>', main='''
        $a vector<int>=probe<int>(2); $b=probe<int>(0);
        echo $a[0],"|",$b->error()->get_message();
    '''),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
