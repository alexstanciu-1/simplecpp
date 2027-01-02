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
    *comparisons('symbolic', EFFECTS, [
        Probe('binding', '$a[key()]++;return (int)$a[1];', 'K3|43'),
    ], parameters='vector<T> &$a,T $z',
       main='$a vector<int>=[4,2];echo probe<int>($a,2),"|",$a[0],$a[1];'),
)

if __name__ == '__main__':
    main(CASES, probe_only=True)
