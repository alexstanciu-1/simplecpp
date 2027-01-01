"""Compare closed collection initializers whose elements or keys read an Integer binder."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


HELPERS = """
function mark(int $n):int {echo $n; return $n+1;}
function row(int $n):vector<int> {echo "R"; return [$n,$n+1];}
function table(int $n):hash<int,string> {echo "H"; return ["key"=>$n];}
"""
CASES = (
    *comparisons('initializers', '', [
        Probe('literal', '$a vector<int>=[2,3]; return 10*$a[0]+$a[1];', '23'),
        Probe('saved', '$n=(int)$z; $a vector<int>=[$n,$n+1]; return 10*$a[0]+$a[1];', '23'),
        Probe('direct', '$a vector<int>=[(int)$z,(int)$z+1]; return 10*$a[0]+$a[1];', '23'),
        Probe('keyed_literal', '$h hash<int,int>=[2=>3]; return $h[2];', '3'),
        Probe('keyed_saved', '$n=(int)$z; $h hash<int,int>=[$n=>$n+1]; return $h[2];', '3'),
        Probe('keyed', '$h hash<int,int>=[(int)$z=>(int)$z+1]; return $h[2];', '3'),
    ]),
    *comparisons('initializers', HELPERS, [
        Probe('ordered', '$a vector<int>=[mark((int)$z),mark((int)$z+1)]; return 10*$a[0]+$a[1];', '2334'),
        Probe('key_value', '$h hash<int,int>=[mark((int)$z)=>mark((int)$z+1)]; return $h[3];', '234'),
        Probe('vector_call', '$a vector<int>=row((int)$z); return 10*$a[0]+$a[1];', 'R23'),
        Probe('hash_call', '$h hash<int,string>=table((int)$z); return $h["key"];', 'H2'),
    ]),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
