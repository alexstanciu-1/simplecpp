"""Check collection result ownership, evaluation order and cancellation in all three probe modes."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


READ = '$r=probe<int>(2); echo $r[0];'
BOTH = '$a=probe<int>(2); $b=probe<int>(0); echo $a[0],"|",$b[0];'
TEXT = 'a managed name beyond inline storage'
ITEM = f'''
class Item {{
    public int $id=7;
    public string $text="{TEXT}";
    public function __destruct() {{echo "D",$this->id;}}
}}
'''
BUILD = '$x=new Item(); $x->id=(int)$z; $items vector<Item>=[$x];'
CATCH = '''
    $old=new Item(); $r vector<Item>=[$old];
    try {$r=probe<int>(2);}
    catch(Exception $e) {echo $e->get_message(),"|",$r[0]->id;}
'''

CASES = (
    *comparisons('sg21', '', [
        Probe('literal', 'return [7];', '7'),
        Probe('named', '$items vector<int>=[7]; return $items;', '7'),
        Probe('append', '$items vector<int>; $items[]=7; return $items;', '7'),
        Probe('cast_literal', 'return [(int)$z];', '2'),
        Probe('rebuild', '$items vector<int>=[7]; return [$items[0]];', '7'),
    ], result='vector<int>', main=READ),
    *comparisons('sg21', '', [
        Probe('hash', '$items hash<int,string>; $items["x"]=7; return $items;', '7'),
    ], result='hash<int,string>', main='$r=probe<int>(2); echo $r["x"];'),
    *comparisons('sg21', 'struct Slot {public int $id=7;} ', [
        Probe('slot', '$x Slot; $items vector<Slot>=[$x]; return $items;', '7'),
    ], result='vector<Slot>', main='$r=probe<int>(2); echo $r[0]->id;'),
    *comparisons('sg21', f'struct Slot {{public int $id=7; public string $name="{TEXT}";}} ', [
        Probe('managed', '$x Slot; $x->id=(int)$z; $items vector<Slot>=[$x]; return $items;', '2|' + TEXT),
    ], result='vector<Slot>', main='$r=probe<int>(2); echo $r[0]->id,"|",$r[0]->name;'),
    # Either source order must prepare both returns. Exercise both paths in one definition.
    *comparisons('sg21', '', [
        Probe('literal_first', '$a vector<int>=[7]; if ($z<1) return [9]; return $a;', '7|9'),
        Probe('local_first', '$a vector<int>=[7]; if ($z>=1) return $a; return [9];', '7|9'),
    ], result='vector<int>', main=BOTH),
    *comparisons('sg21', '', [
        Probe('symbolic', '$a vector<T>=[$z]; return $a;', '2'),
    ], result='vector<T>', main=READ),
    *comparisons('sg21', '', [
        Probe('param', 'return $items;', '7|8'),
    ], parameters='T $z,vector<int> $items', result='vector<int>',
       main='$v vector<int>=[7]; $r=probe<int>(2,$v); $v[0]=8; echo $r[0],"|",$v[0];'),
    *comparisons('sg21', '''
        function make():vector<int> {return [7];}
        function relay(vector<int> $x):vector<int> {return $x;}
    ''', [
        Probe('call', 'return make();', '7'),
        Probe('helper', '$a vector<int>=[7]; return relay($a);', '7'),
    ], result='vector<int>', main=READ),
    *comparisons('sg22', '''
        class Owner {
            public vector<int> $v;
            public function __destruct() {echo "D";}
        }
        function get(Owner $o):Owner {echo "G"; return $o;}
    ''', [
        Probe('field', '$o=new Owner(); $o->v[]=7; return $o->v;', 'D7'),
        Probe('field_once', '$o=new Owner(); $o->v[]=7; return get($o)->v;', 'GD7'),
    ], result='vector<int>', main=READ),
    *comparisons('sg22', '', [
        Probe('branch', '$a vector<int>=[7]; $b vector<int>=[9]; return $z>1 ? $a : $b;', '7|9'),
    ], result='vector<int>', main=BOTH),
    *comparisons('sg22', ITEM, [
        Probe('lifetime', BUILD + 'return $items;', '2|' + TEXT + 'D2'),
    ], result='vector<Item>', main='$r=probe<int>(2); echo $r[0]->id,"|",$r[0]->text;'),
    *comparisons('sg22', ITEM, [
        Probe('discard', BUILD + 'return $items;', 'D2|'),
    ], result='vector<Item>', main='probe<int>(2); echo "|";'),
    *comparisons('sg22', '', [
        Probe('pending', '$a vector<int>=[7]; try {return $a;} finally {$a[0]=9;}', '7'),
    ], result='vector<int>', main=READ),
    # The candidate dies once before the catch. The caller still owns its original item.
    *comparisons('sg22', ITEM, [
        Probe('failure', BUILD + 'if ($z>1) throw new Exception("stop"); return $items;', 'D2stop|7D7'),
        Probe('cancel', BUILD + '''
            try {return $items;}
            finally {echo "F"; throw new Exception("stop");}
        ''', 'FD2stop|7D7'),
    ], result='vector<Item>', main=CATCH),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
