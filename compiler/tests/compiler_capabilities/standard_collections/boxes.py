"""Boxing works with the core collections SDK alone. See fields.py for invocation."""
from pathlib import Path
import json
import re
import sys
import tempfile

from census import census
from fields import clients, observe
from run import ROOT, run, TARGETS


STRING_WRITES = r'''
function next_cell(int &$reads):int { $reads+=1; return 0; }
function replace_from_dynamic(string &$dst,dynamic $cells,int &$reads):void { $dst=$cells[next_cell($reads)]; }
$reads=0;
$text string="old";
$inputs mixed=["mixed value beyond inline storage"];
$text=$inputs[next_cell($reads)];
if ($text!=="mixed value beyond inline storage" || $reads!==1) {return 201;}
$dynamic_cells dynamic=["dynamic\0string"];
replace_from_dynamic($text,$dynamic_cells,$reads);
if ($text!=="dynamic\0string" || $reads!==2) {return 202;}
'''

BODY = (ROOT/'compiler/tests/fixtures/lowered_ir/runtime_module/predicates.phs').read_text() + STRING_WRITES + r'''
if (check_predicates() !== 0) { return 61; }
data struct Packet { public vector<string> $words; }
data struct Point { public int $id; }
data struct Flags { public vector<bool> $bits; }
function once():vector<int> {echo "!"; return [3,5];}
$ints vector<int> = [2,3];
$words vector<string> = ["a\0b","a longer string beyond inline capacity"];
$p Packet={words:$words};
$a mixed=(mixed)once();
$b dynamic=(dynamic)$ints;
$u mixed=(mixed)$words;
$v dynamic=(dynamic)$words;
$s mixed=(mixed)$p;
$t dynamic=(dynamic)$p;
$ints[1]=7;
$words[0]="changed";
echo (int)$a[1],(int)$b[1],(string)$u[0],(string)$v[1];
echo (string)$s["words"][1],(string)$t["words"][0];
$l mixed="left";
$r mixed="right";
echo (string)($l.$r);
$x dynamic=3;
$y dynamic=4;
echo (int)($x+$y);
$point Point={id:12};
$points vector<Point> = [$point];
$pointBox mixed=(mixed)$points;
echo (int)$pointBox[0]["id"];
$empty vector<int> = [];
$emptyBox mixed=(mixed)$empty;
echo count($emptyBox);
$shared dynamic=$b;
$copy mixed=$a;
$shared[0]=42;
$copy[0]=11;
echo (int)$b[0],(int)$a[0];
$number mixed=1234.125;
$whole dynamic=5678;
if (number_format($number,2,".",",") !== "1,234.13" || number_format($whole) !== "5,678") { return 62; }
$flags Flags={bits:[false,true]};
$weights vector<float> = [2.5,-1.25];
$fm mixed=(mixed)$flags->bits;
$fd dynamic=(dynamic)$flags->bits;
$wm mixed=(mixed)$weights;
$wd dynamic=(dynamic)$weights;
$envelope mixed=(mixed)$flags;
$mapMixed mixed=["key"=>1,19=>2];
$mapDynamic dynamic=["key"=>2,19=>3];
$filtered=array_filter($mapMixed,fn(mixed $x):bool=>(int)$x===2);
$mapped=array_map(fn(dynamic $x):dynamic=>$x+1,$mapDynamic);
if (count($filtered)!==1 || (int)$filtered[19]!==2 || (int)$mapped["key"]!==3) { return 63; }
$chainMixed=array_map(fn(mixed $x):mixed=>$x+2,array_filter($mapMixed,fn(mixed $x):bool=>(int)$x>1));
$chainDynamic=array_filter(array_map(fn(dynamic $x):dynamic=>$x+1,$mapDynamic),fn(dynamic $x):bool=>(int)$x===4);
if (count($chainMixed)!==1 || (int)$chainMixed[19]!==4 || count($chainDynamic)!==1 || (int)$chainDynamic[19]!==4) { return 64; }
$mappedValues=array_map(fn(int $n):int=>$n+1,$ints);
if (!in_array(8,$mappedValues,true)) {return 65;}
$lookup hash<int,int>=[5=>7,11=>12];
$subset=array_filter($lookup,fn(int $n):bool=>$n===12);
if (count($subset)!==1 || !in_array(12,$subset)) {return 66;}
var_dump($flags->bits);
var_dump($weights);
var_dump($fm);
var_dump($fd);
var_dump($wm);
var_dump($wd);
var_dump($envelope);
var_dump($s);
var_dump($t);
'''


def methods(suffix):
    def value(name, family, source):
        if suffix == 'js':
            return f'let {name}:{family}={source};'
        if suffix == 'cpp':
            return f'{family} {name}={source};'
        return f'{name} {family}={source};'

    marker = '$' if suffix == 'phs' else ''
    access = '.' if suffix == 'js' else '->'
    body = ''
    for family in ('mixed', 'dynamic'):
        name = marker + family[0]
        saved = marker + 'copy_' + family[0]
        body += value(name, family, '[]')
        body += f'{name}[1]=null;{name}["01"]=3;{name}["a\\0b"]=7;'
        body += value(saved, family, name)
        body += f'echo count({name}),{name}{access}has("1"),{name}{access}has("01"),{name}{access}has("a\\0b");'
        body += f'echo {name}{access}remove(1),{name}{access}remove("1"),count({name}),count({saved});'
        body += f'{name}{access}clear(); echo empty({name}),count({saved});'
    # C++ and JS echo have narrower output contracts than PHP.
    return re.sub(r'echo ([^;]+);', lambda m: 'echo ' + ','.join('(int)(' + x + ')' for x in m[1].split(',')) + ';', body) + 'return 0;'


def verify(work, trial):
    policy = Path(__file__).with_name('boxed_policies.phs').read_text()
    policy_output = 'Array|Object|yes'
    expected = None
    for target in TARGETS:
        _, rows = census(trial, {'boxes': BODY, 'policies': policy}, 'production', target, None)
        assert rows['policies'] == ['run', 0, policy_output.encode().hex(), ''], rows['policies']
        row = rows['boxes']
        assert row[:2] == ['run', 0] and row[3] == '', row
        current = (0, bytes.fromhex(row[2]), b'')
        if expected is not None:
            assert current == expected, (target, current, expected)
        expected = current
    assert expected[1].startswith(b'!53a\0b' + b'a longer string beyond inline capacity'*2 + b'a\0bleftright7120423'), expected
    assert expected[1].count(b'float(-1.25)') == 3 and expected[1].count(b'bool(true)') == 4, expected
    print('production C++ and LLVM matched', flush=True)
    for client, sanitized in clients(work, trial):
        out, _, paths = client.check('policies', policy, policy_output)
        if sanitized:
            client.sanitize(out, paths, sanitized, policy_output)
        # Optional companion qualification for the legacy boxed callback adapters.
        if client.target == 'llvm' and '--companion-callbacks' in sys.argv:
            options = json.loads(client.config.read_text())
            client.config.write_text(json.dumps(dict(options, llvm_independent=False)))
            print(client.name, 'explicit boxed callback companion', flush=True)
        out, _, paths = client.build('boxes', BODY)
        assert client.pkg/'modules/json/provider.a' not in paths, paths
        program = out/'bin/program'
        assert observe(program) == expected, client.name
        symbols = run('nm', '-C', '--defined-only', program).stdout
        assert not re.search(r'\bscpp::(?:vector_|hash_(?:int|string)|json::)', symbols)
        if sanitized:
            probe = client.instrument(out, paths, sanitized)
            assert observe(probe) == expected, client.name
        _, report, _ = client.build('boxes', BODY)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        for suffix in ('phs', 'cpp', 'js'):
            out, _, paths = client.build('methods-' + suffix, methods(suffix), suffix=suffix)
            methods_expected = (0, b'3111102313' + b'3111102210', b'')
            actual = observe(out/'bin/program')
            assert actual == methods_expected, (client.name, suffix, actual)
            if sanitized:
                assert observe(client.instrument(out, paths, sanitized)) == methods_expected, (client.name, suffix)
        # A failed unbox must keep the previous reference write and evaluate the index just once.
        failed, _, _ = client.build('string-failure', STRING_WRITES + r'''
$invalid mixed=[[]];
try { $text=$invalid[next_cell($reads)]; }
finally { echo $text,$reads; }
''')
        assert observe(failed / 'bin/program') == (1, b'dynamic\0string3', b'boxed_scalar_kind\n')
        print(client.name, 'boxed values passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='boxes-', dir=work))
    print(trial, flush=True)
    verify(work, trial)
