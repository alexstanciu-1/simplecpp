"""Check which branch, key, prior value and effects survive an indexed update."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_keyed_updates import EFFECTS, LONG


SELECT = EFFECTS + '''
function choose(int $n):bool {echo "S";return $n>0;}
function other():string {echo "O";return "other";}
function absent():string {echo "A";return "absent";}
'''
PARAMETERS = 'hash<T,string> &$a,T $z'
TABLE = f'$a hash<int,string>=["{LONG}"=>2,"other"=>8];'
STATE = f'echo "|",$a["{LONG}"],"|",$a["other"];'
BOTH = TABLE + 'echo probe<int>($a,1),"|",probe<int>($a,0);' + STATE
SELECTED = '(choose((int)$z)?$a[key()]:$a[other()])'
ALIAS = SELECT + f'''
function replace<U>(hash<U,string> &$b):int where U:Integer {{
    echo "W";$b["{LONG}"]=(U)90;return 3;
}}
function erase<U>(hash<U,string> &$b):int {{
    echo "E";$b->remove("{LONG}");return 3;
}}
'''


CASES = (
    *comparisons('selected', SELECT, [
        Probe('calculated', f'return (int)({SELECTED}+=2*rhs()+1);', 'SKR9|SOR15|9|15'),
        Probe('prior', f'return (int)({SELECTED}++);', 'SK2|SO8|3|9'),
        Probe('lazy', 'return (int)((choose((int)$z)?$a[key()]:$a[other()])+=($z>0?rhs():2));',
              'SKR5|SO10|5|10'),
    ], parameters=PARAMETERS, main=BOTH),
    *comparisons('selected', SELECT, [
        Probe('inactive', 'return (int)((choose((int)$z)?$a[key()]:$a[absent()])+=rhs());',
              'SKR5|5|8'),
    ], parameters=PARAMETERS, main=TABLE + 'echo probe<int>($a,1);' + STATE),
    *comparisons('selected', SELECT, [
        Probe('absent', 'return (int)((choose((int)$z)?$a[key()]:$a[absent()])+=rhs());',
              'SA|2|8', runtime_fault='hash_missing_key'),
    ], parameters=PARAMETERS, main=TABLE + 'try{echo probe<int>($a,0);}finally{' + STATE + '}'),
    *comparisons('presence', SELECT, [
        Probe('once', 'return (int)(($a[key()]??=(T)(rhs()+1))++);', 'KR4|K5|6|1'),
    ], parameters=PARAMETERS, main=f'''
        $a hash<int,string>=[];
        echo probe<int>($a,1),"|",probe<int>($a,1),"|",$a["{LONG}"],"|",count($a);
    '''),
    *comparisons('alias', ALIAS, [
        Probe('old', 'return (int)($a[key()]+=replace<T>($b));', 'KW5|5|8'),
        Probe('old_selected', f'return (int)({SELECTED}+=replace<T>($b));', 'SKW5|5|8'),
    ], parameters=PARAMETERS + ',hash<T,string> &$b', main=TABLE + 'echo probe<int>($a,1,$a);' + STATE),
    *comparisons('alias', ALIAS, [
        Probe('erased', f'return (int)({SELECTED}+=erase<T>($b));', 'SKE|1|8', runtime_fault='hash_missing_key'),
    ], parameters=PARAMETERS + ',hash<T,string> &$b', main=TABLE + '''
        try{echo probe<int>($a,1,$a);}finally{echo "|",count($a),"|",$a["other"];}
    '''),
    *comparisons('alias', ALIAS, [
        Probe('failed_rhs', 'return (int)($a[key()]+=replace<T>($b)+fail());', 'KWXstop|90|8'),
    ], parameters=PARAMETERS + ',hash<T,string> &$b', main=TABLE + '''
        try{echo probe<int>($a,1,$a);}catch(Exception $e){echo $e->get_message();}
    ''' + STATE),
    *comparisons('interior', '''
        data struct Row<U> {public U $n;}
        function clearRows<U>(vector<Row<U>> &$rows):int {$rows=[];return 1;}
    ''', [
        Probe('interior', '$a[0]->n+=clearRows<T>($a);return 1;', '',
              source_error='survives the right-hand side'),
    ], parameters='vector<Row<T>> &$a', main='$r Row<int>={n:2};$a vector<Row<int>>=[$r];echo probe<int>($a);'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
