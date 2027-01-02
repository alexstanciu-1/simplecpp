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
CASES = (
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
