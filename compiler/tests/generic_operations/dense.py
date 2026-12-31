"""Compare vector mutation results, index effects and RHS invalidation across shared and concrete bodies."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service


ELEMENT = {
    'store': '(vector<T> &$a,int $i,T $v):void { $a[$i]=$v; }',
    'save': '(vector<T> &$a,int $i,T $v):T { return $a[$i]=$v; }',
    'chain': '(vector<T> &$a,int $i,T $x,T $v):T { $j int=$i; return ($a[$j++]=$x)=$v; }',
    'once': '(vector<T> &$a,int $i,T $v):T { $j int=$i; $saved=($a[$j++]=$v); '
            'if ($j!==$i+1) return $a[1]; return $saved; }',
}
INTEGER = {
    'apply': '(vector<T> &$a,int $i,int $v):void { $a[$i]+=$v; }',
    'step': '(vector<T> &$a,int $i):void { $a[$i]++; }',
    'add': '(vector<T> &$a,int $i,int $v):T { return $a[$i]+=$v; }',
    'after': '(vector<T> &$a,int $i):T { return $a[$i]++; }',
    'before': '(vector<T> &$a,int $i):T { return ++$a[$i]; }',
    'again': '(vector<T> &$a,int $i,int $v):T { return ($a[$i]+=$v)++; }',
}
INVALIDATION = {
    'grow': '(vector<T> &$a):int { $a->reserve(64); $a[0]=$a[1]; return 3; }',
    'relocate': '(vector<T> &$a,int $i):T { return ($a[$i]+=GROW($a))++; }',
    'cut': '(vector<T> &$a):int { $a->remove(0); return 4; }',
    'remove': '(vector<T> &$a,int $i):T { return ($a[$i]+=CUT($a))++; }',
}
OWNERS = """
class Group { public vector<Item> $items; }
class Item {
    public int $n=1;
    public ?Group $parent=null;
    public function __destruct() {
        $h=$this->parent;
        if ($h !== null) {
            echo "D",$h->items[0]->n;
            if ($h->items[0]->n===2) {
                $next=new Item();
                $next->n=9;
                $h->items=[$next];
            }
        }
    }
}
function occupied():Group {
    $h=new Group();
    $old=new Item();
    $old->parent=$h;
    $h->items=[$old];
    return $h;
}
"""
LEFT = 'original string stored in vector'
RIGHT = 'replacement string stored in vector'
NEXT = 'subsequent change to the vector'


def declarations(source, prefix, actual, functions):
    direct = actual is not None
    for name, body in functions.items():
        constraint = 'Element' if name in ELEMENT else 'Integer'
        if direct:
            body = re.sub(r'\bT\b', actual, body)
        else:
            body = '<T>' + body.replace(' {', ' where T:' + constraint + ' {', 1)
        for helper in ('grow', 'cut'):
            body = body.replace(helper.upper() + '(', prefix + helper + ('(' if direct else '<T>('))
        source.append(f'function {prefix}{name}{body}')


def program(invalidation, sdk):
    source, expected, controls, failures = [], [], [], []
    functions = INVALIDATION if invalidation else ELEMENT | INTEGER
    declarations(source, 'shared_', None, functions)
    # The native metadata provider has no vector<byte> specialization.
    types = ['int'] if invalidation else ['int', 'int32', 'string'] + (['byte'] if sdk else [])
    for i, actual in enumerate(types):
        direct = f'direct{i}_'
        operations = ELEMENT if actual == 'string' else functions
        declarations(source, direct, actual, operations)
        controls.extend(direct + name for name in operations)
        for mode in ('direct', 'shared'):
            names = {name: direct + name if mode == 'direct' else f'shared_{name}<{actual}>' for name in operations}
            source.append(f'function run_{mode}{i}():void {{')
            if invalidation:
                # The old value precedes the RHS. Reacquire the original index
                # after growth or removal and fail if it no longer exists.
                failures.append((b'2:20:30', b'sequence_index_out_of_range\n'))
                source.append(f"""
$a vector<int>=[10,20,30];
if (cli_argc()==={len(failures)+1}) {{
    try {{ {names['remove']}($a,2); }} finally {{ echo count($a),":",$a[0],":",$a[1]; }}
}}
if (cli_argc()>1) return;
$saved={names['relocate']}($a,0);
echo $saved,":",$a[0],":",$a[1],":",count($a),"|";
$a=[10,20,30];
$old={names['remove']}($a,0);
echo $old,":",$a[0],":",$a[1],":",count($a),"|";
""")
                expected.append('13:14:20:3|14:15:30:2|')
            else:
                x, y, z = (LEFT, RIGHT, NEXT) if actual == 'string' else ('10', '20', '30')
                a, b, v = [json.dumps(s) if actual == 'string' else f'({actual}){s}' for s in (x, y, z)]
                source.append(f'$a vector<{actual}>=[{a},{b}];')
                if actual in ('int32', 'byte'):
                    failures.append((b'10:20', b'integer_cast_out_of_range\n'))
                    source.append(f"""
if (cli_argc()==={len(failures)+1}) {{
    try {{ {names['again']}($a,0,2147483647); }} finally {{ echo (int)$a[0],":",(int)$a[1]; }}
}}
""")
                source.append(f"""
if (cli_argc()>1) return;
$i int=0;
{names['store']}($a,0,$a[0]);
$first={names['save']}($a,$i++,$a[1]);
$second={names['once']}($a,0,{v});
echo $first,":",$second,":",$a[0],":",$a[1],":",$i,"|";
$last={names['chain']}($a,0,{a},{v});
echo $last,":",$a[0],":",$a[1],"|";
""")
                expected.append(f'{y}:{z}:{z}:{y}:1|{z}:{z}:{y}|')
                if actual != 'string':
                    source.append(f"""
{names['apply']}($a,0,3);
{names['step']}($a,0);
$sum={names['add']}($a,0,5);
$old={names['after']}($a,0);
$new={names['before']}($a,0);
$prior={names['again']}($a,0,2);
echo (int)$sum,":",(int)$old,":",(int)$new,":",(int)$prior,":",(int)$a[0],":",(int)$a[1],"|";
""")
                    expected.append('39:39:41:43:44:20|')
            source.append(f'}} run_{mode}{i}();')
    if invalidation:
        # The retiring item sees the incoming item and replaces the whole vector.
        # Neither the stale element nor the old buffer may be written afterward.
        owner_functions = {name: ELEMENT[name] for name in ('store', 'save', 'chain')}
        functions = functions | owner_functions
        controls.extend('direct1_' + name for name in owner_functions)
        source.append(OWNERS)
        declarations(source, 'direct1_', 'Item', owner_functions)
        declarations(source, 'shared_', None, owner_functions)
        for mode in ('direct', 'shared'):
            names = {name: 'direct1_' + name if mode == 'direct' else f'shared_{name}<Item>' for name in owner_functions}
            source.append(f"""
function owner_{mode}():void {{
    if (cli_argc()>1) return;
    $next=new Item();
    $next->n=2;
    $group=occupied();
    {names['store']}($group->items,0,$next);
    echo ":",$group->items[0]->n,"|";

    $group=occupied();
    $saved={names['save']}($group->items,0,$next);
    $next=new Item();
    echo ":",$group->items[0]->n,":",$saved->n,"|";

    $group=occupied();
    $next->n=4;
    $last={names['chain']}($group->items,0,$saved,$next);
    echo ":",$group->items[0]->n,":",$last->n,"|";
}}
owner_{mode}();
""")
            expected.append('D2:9|D2:9:2|D2:4:4|')
    return '\n'.join(source + ['return 8;']), ''.join(expected).encode(), controls, functions, failures


def verify(work, sdk, invalidation):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, expected, controls, functions, failures = program(invalidation, sdk)
    app = work / 'app'
    app.mkdir()
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(source)
    if sdk:
        exe = subprocess.check_output([sdk / 'scpp', 'build', app], text=True).strip()
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        for path in manifest['sources'].values():
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
    else:
        generated = work / 'gen'
        process = service(app, generated)
        try:
            report = invoke(process)
            assert 'error' not in report, report
        finally:
            process.stdin.close()
            process.wait()
        measure(generated, work / 'native', expected)
        exe = work / 'native/program'
        manifest = json.loads((generated / 'manifest.json').read_text())
    for count, (trace, error) in enumerate([(expected, b'')] + failures):
        result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
        observation = (1 if count else 8, trace, error)
        assert (result.returncode, result.stdout, result.stderr) == observation, (count, result)
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    prefix = r'^define [^@\n]+@' if sdk else r'^[^\n{;]+ '
    direct = re.findall(prefix + r'fn_(direct\d+_\w+)\([^\n]*\) \{', text, re.M)
    shared = re.findall(prefix + r'(?:fn_g\.|scpp_g_)shared_(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(prefix + r'fn_Q_\w+_generic_internal_\d+_(shared_\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    assert Counter(direct) == Counter(controls), direct
    assert Counter(shared) == Counter(functions.keys()) and not concrete, (shared, concrete)
    print('LLVM 2' if sdk else 'C++', len(direct), 'direct controls,', len(shared), 'shared vector bodies')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('--invalidation', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-dense-') as tmp:
        verify(Path(tmp), args.sdk, args.invalidation)
