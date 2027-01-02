"""One source operation across exposed slots and role-backed collection methods."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


PAGES = '''
data struct PagedVector<X> implements List<X>,IndexReplaceable<X,int> {
    public X $first;
    public X $second;
    public function size():int {return 2;}
    public function at(int $key):X {
        if ($key===0) {return $this->first;}
        if ($key===1) {return $this->second;}
        throw new Exception("missing");
    }
    public function replace(int $key,X $item):void {
        if ($key===0) {$this->first=$item;return;}
        if ($key===1) {$this->second=$item;return;}
        throw new Exception("missing");
    }
}
'''
EFFECTS = '''
function key():int {echo "K";return 1;}
function amount():int {echo "R";return 3;}
'''
INIT = '$a PagedVector<int>={first:4,second:2};'
UPDATE = '$a[key()]+=amount();return 10*$a[0]+$a[1];'


def provider_mutations():
    for group, owner, setup, source in (
        ('paged', 'PagedVector<int>', INIT, PAGES),
        ('dense', 'vector<int>', '$a vector<int>=[4,2];', ''),
    ):
        change = f"""
            function change({owner} &$other):int {{
                echo "W";
                $other[0]=6;
                $other[1]=90;
                return 3;
            }}
        """
        # A compound update keeps the prior value. A value loop reads the next element after the mutation.
        yield from comparisons(group, source + EFFECTS + change, [
            Probe(group + '_computed', 'echo ($a[key()]+=change($a));return 10*$a[0]+$a[1];', 'KW565'),
            Probe(group + '_visits', """
                $n=0;
                foreach ($a as $k=>$v) {
                    if ($k===0) {change($a);}
                    $n=100*$n+$v;
                }
                return $n;
            """, 'W490'),
        ], parameters=owner + ' &$a,T $z', main=setup + 'echo probe<int>($a,2);')
        # A public replacement operation alone cannot lend an address to writable iteration.
        failure = 'Writable foreach requires a named local or parameter' if group == 'paged' else None
        yield from comparisons(group, source, [
            Probe(group + '_writable', 'foreach ($a as &$v) {$v++;} return $a[1];', '3', source_error=failure),
        ], parameters=owner + ' &$a,T $z', main=setup + 'echo probe<int>($a,2);')


def spill(element):
    return f"""
    $b buffer<{element},2>;
    $b->grow_to(8);
    $b->construct_next(({element})22);
    $a=$b;
    $c=move($b);
    $c->replace_initialized(0,({element})7);
    echo (int)$a->read_initialized(0),"|",(int)$c->read_initialized(0),"|";
    """


CASES = (
    *comparisons('providers', '', [
        Probe('second_receiver', '$a[0]++;return (int)$a[0]+(int)$z;', '7|5'),
    ], parameters='U $z,vector<T> &$a', binders=('U','T'), constraints='U:Integer,T:Integer',
       type_arguments=('byte','int'), main='$a vector<int>=[4];echo probe<byte,int>((byte)2,$a),"|",$a[0];'),
    *comparisons('providers', '', [
        Probe('second_result', 'return [$z];', '7'),
    ], parameters='U $unused,T $z', binders=('U','T'), constraints='U:Element,T:Integer',
       type_arguments=('string','int'), result='vector<T>',
       main='$a=probe<string,int>("label",7);echo $a[0];'),
    *comparisons('providers', 'data struct Row<X> {public X $value;public string $tag;}', [
        Probe('managed_sibling', 'echo $a[0]->tag;return (int)$a[0]->value;', 'R7'),
    ], parameters='const vector<Row<T>> &$a,T $z',
       main='$r Row<int>={value:7,tag:"R"};$a vector<Row<int>>=[$r];echo probe<int>($a,2);'),
    # A symbolic read and a fixed owner can share an element width without sharing a descriptor.
    *comparisons('mixed', '', [
        Probe('mixed_' + element, spill(element) + 'echo $c->capacity(),"|";return $source->read_initialized(0);',
              '22|7|8|41') for element in ('byte', 'int')
    ], parameters='const buffer<T> &$source', constraints='', result='T',
       main='$v buffer<int>;$v->grow_to(1);$v->construct_next(41);echo probe<int>($v);'),
    *comparisons('transfer', '', [
        Probe('spilled_copy', spill('byte') + 'return $c->capacity();', '22|7|8'),
        Probe('managed_copy', """
            $src vector<string>=["source"];
            $named=$src;
            $dst=move($named);
            $dst[0]="changed";
            $entries hash<string,int>=[1=>$src[0]];
            $saved=$entries;
            $entries[1]=$dst[0];
            echo $src[0],"|",$saved[1],"|",$entries[1],"|";
            return count($dst);
        """, 'source|source|changed|1'),
    ]),
    *provider_mutations(),
    # Concrete local layouts remain independent of the shared function's unrelated byte binder.
    *comparisons('exposed', '', [
        Probe('local_writable', """
            $a vector<int>=[4,2];
            $h hash<int,int>=[1=>7];
            foreach ($a as &$v) {$v++;}
            foreach ($h as &$item) {$item++;}
            return 10*$a[1]+$h[1];
        """, '38'),
    ], type_arguments=('byte',)),
    *comparisons('symbolic', '', [
        Probe('projected_writable', 'foreach ($a as &$v) {$v++;} return (int)$a[1];', '3|53'),
    ], parameters='vector<T> &$a,T $z', main='$a vector<int>=[4,2];echo probe<int>($a,2),"|",$a[0],$a[1];'),
    *comparisons('authored', PAGES + EFFECTS, [
        Probe('pages', INIT + UPDATE, 'KR45'),
        Probe('missing', INIT + '''
            try {$a[2]+=amount();} catch (Exception $e) {echo "F";}
            return $a[1];
        ''', 'F2'),
    ]),
    *comparisons('reference', PAGES + 'function bump(int &$x):void {$x++;} ', [
        Probe('no_borrow', INIT + 'bump($a[0]);return $a[0];', '', source_error='Reference argument requires stable variable storage'),
    ]),
    *comparisons('exposed', EFFECTS, [
        Probe('words', '$a vector<int>=[4,2];' + UPDATE, 'KR45'),
        Probe('entries', '$a hash<int,int>=[0=>4,1=>2];' + UPDATE, 'KR45'),
    ]),
    *comparisons('presence', EFFECTS + '''
        function selected(int $i):int {echo "K",$i;return $i;}
    ''', [
        Probe('nullable_lookup', '''
            $a hash<?int,int>=[1=>null,2=>0];
            echo $a->has(1),isset($a[1]),"|",$a->has(3),isset($a[3]),"|";
            echo ($a[selected(1)]??amount()),"|",($a[selected(2)]??amount()),"|",($a[selected(3)]??amount()),"|";
            return count($a);
        ''', 'truefalse|falsefalse|K1R3|K20|K3R3|2'),
    ]),
    *comparisons('bounds', EFFECTS, [
        Probe('missing_entry', '$a hash<int,int>=[0=>4];$a[key()]+=amount();return 9;', 'K',
              runtime_fault='hash_missing_key'),
        Probe('past_end', '$a vector<int>=[4];$a[key()]+=amount();return 9;', 'K',
              runtime_fault='sequence_index_out_of_range'),
    ]),
    *comparisons('alias', EFFECTS + '''
        function erase(hash<int,int> &$other):int {echo "E";$other->remove(1);return 3;}
    ''', [
        # Removing the selected entry can move its neighbour into the original slot.
        Probe('removed_entry', '$a[key()]+=erase($b);return 9;', 'KE|1|8', runtime_fault='hash_missing_key'),
    ], parameters='hash<int,int> &$a,hash<int,int> &$b,T $z', main='''
        $a hash<int,int>=[1=>2,2=>8];
        try {echo probe<int>($a,$a,2);} finally {echo "|",count($a),"|",$a[2];}
    '''),
    *comparisons('symbolic', EFFECTS, [
        Probe('binding', '$a[key()]++;return (int)$a[1];', 'K3|43'),
    ], parameters='vector<T> &$a,T $z',
       main='$a vector<int>=[4,2];echo probe<int>($a,2),"|",$a[0],$a[1];'),
)

if __name__ == '__main__':
    main(CASES, probe_only=True)
