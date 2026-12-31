"""Compare keyed reads, replacement and coalescing across direct, shared and specialized calls."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service
from semantic import ROUTES


OPERATIONS = {
    'read': '(const hash<V,K> &$a,K $k):V { return $a[$k]; }',
    'present': '(const hash<V,K> &$a,K $k):bool { return $a->has($k); }',
    'put': '(hash<V,K> &$a,K $k,V $v):void { $a[$k]=$v; }',
    'save': '(hash<V,K> &$a,K $k,V $v):V { return $a[$k]=$v; }',
    'local': '(hash<V,K> &$a,K $k,V $v):V { $copy=($a[$k]=$v); return $copy; }',
    'lookup': '(const hash<V,K> &$a,K $k,V $v):V { return $a[$k]??$v; }',
    'insert': '(hash<V,K> &$a,K $k,V $v):V { if (!$a->has($k)) $a[$k]=$v; return $a[$k]; }',
    'copy': '(hash<V,K> &$a,K $k,K $src):V { return $a[$k]=$a[$src]; }',
    'lazy': '(const hash<V,K> &$a,K $k,K $fallback):V { return $a[$k]??$a[$fallback]; }',
}
TYPES = [
    ('int', 'string', r'"a\0key"', r'"a\0other"', '0', '21', '33'),
    ('string', 'int', '1', '9', '""', '"first managed value in storage"', '"second managed value in storage"'),
]


# Releasing the last owner observes the published value and writes the same key.
OWNERS = '''class Bucket {
    public hash<Item,string> $items;
}
class Item {
    public int $n=1;
    public ?Bucket $parent=null;
    public function __destruct() {
        $owner=$this->parent;
        if ($owner!==null) {
            echo "D",$owner->items["k"]->n;
            $last=new Item();
            $last->n=9;
            $owner->items["k"]=$last;
        }
    }
}
function init():Bucket {
    $b=new Bucket();
    $old=new Item();
    $old->parent=$b;
    $b->items["k"]=$old;
    return $b;
}
'''
REENTRY = ('put', 'save', 'local')
OPTIONAL = ('lookup', 'lazy', 'read', 'put', 'present')
KEYS = [('string', '"null"', '"zero"', '"missing"', '"full"'), ('int', '1', '2', '3', '4')]


def program(reserved_text=False):
    source, runs, expected, failures = [OWNERS], [], [], []
    for route in ROUTES:
        generic = route != 'direct'
        for i, (value, key, hit, miss, zero, first, second) in enumerate(TYPES):
            names = {}
            for name, body in OPERATIONS.items():
                target = f'{route}_{name}' if generic else f'{route}{i}_{name}'
                names[name] = target + (f'<{value},{key}>' if generic else '')
                if generic and i:
                    continue
                if generic:
                    body = '<V,K>' + body.replace(' {', ' where K:HashKey {')
                else:
                    body = body.replace('V', value).replace('K', key)
                if route == 'special':
                    source.append('#[Specialize]')
                source.append(f'function {target}{body}')
            runner = f'run_{route}{i}'
            source.append(f'function {runner}():void {{ $a hash<{value},{key}> = [{hit}=>{zero}];')
            missing = [f'{names["copy"]}($a,{hit},{miss})', f'{names["read"]}($a,{miss})',
                       f'{names["lazy"]}($a,{miss},{miss})']
            for call in missing:
                failures.append((1, ('1:' + zero.strip('"')).encode(), b'hash_missing_key\n'))
                source.append(f'if (cli_argc()==={len(failures)+1}) {{ try {{ echo {call}; }}'
                              f' finally {{ echo count($a),":",$a[{hit}]; }} }}')
            # The missing fallback key must never be read on a hit. Misses cannot insert.
            source.append("""
if (cli_argc()>1) return;
echo (int){present}($a,{hit}),":",(int){present}($a,{miss}),":",{lazy}($a,{hit},{miss}),":",
    {lookup}($a,{miss},{first}),":",count($a),"|";
{put}($a,{hit},{first});
$old={read}($a,{hit});
$saved={save}($a,{miss},$a[{hit}]);
$local={local}($a,{hit},{second});
{put}($a,{miss},$a[{hit}]);
echo $old,":",$saved,":",$local,":",{lookup}($a,{miss},{zero}),":",count($a),"|";
$a->clear();
echo {insert}($a,{miss},{first}),":",{insert}($a,{miss},{second}),":",{copy}($a,{hit},{miss}),":",count($a),"|";
}}
""".format(hit=hit, miss=miss, first=first, second=second, zero=zero, **names))
            runs.append(f'{runner}();')
            a, b, z = (s.strip('"') for s in (first, second, zero))
            expected.append(f'1:0:{z}:{a}:1|{a}:{a}:{b}:{b}:2|{a}:{a}:{a}:2|')
        for name in REENTRY:
            target = f'{route}_{name}<Item,string>' if generic else f'direct_owner_{name}'
            if not generic:
                body = OPERATIONS[name].replace('V', 'Item').replace('K', 'string')
                source.append(f'function {target}{body}')
            call = f'{target}($b->items,"k",$n)'
            save = f'$saved={call};' if name != 'put' else f'{call}; $saved=$n;'
            source.append(f'''function reentry_{route}_{name}():void {{
    $b=init(); $n=new Item(); $n->n=2;
    {save}
    echo ":",$b->items["k"]->n,":",$saved->n,"|";
}}''')
            runs.append(f'if (cli_argc()===1) reentry_{route}_{name}();')
            expected.append('D2:9:2|')
        # Key membership and payload presence are independent. A stored zero
        # must skip even a fallback that would throw, and misses never insert.
        for key, empty, zero, miss, full in KEYS:
            names = {}
            for name in OPTIONAL:
                target = f'{route}_{name}<?int,{key}>' if generic else f'direct_{key}_optional_{name}'
                if not generic:
                    body = OPERATIONS[name].replace('V', '?int').replace('K', key)
                    source.append(f'function {target}{body}')
                names[name] = target
            runner = f'optional_{route}_{key}'
            failures.append((1, b'3', b'coalesce_selected_branch_has_no_usable_value_domain\n'))
            source.append("""
function {runner}():void {{
    $a hash<?int,{key}> = [{empty}=>null,{zero}=>0,{full}=>24];
    if (cli_argc()==={failure}) {{ try {{ echo {lazy}($a,{miss},{empty})??9; }} finally {{ echo count($a); }} }}
    if (cli_argc()>1) return;
    echo (int){present}($a,{empty}),(int){present}($a,{miss}),":",
        {read}($a,{empty})??9,":",{lookup}($a,{empty},7)??9,":",
        {lookup}($a,{miss},8)??9,":",{lookup}($a,{zero},7)??9,":",
        {lazy}($a,{zero},{miss})??9,":",{lazy}($a,{empty},{full})??9,":",
        {lazy}($a,{miss},{full})??9,":",count($a),"|";
    {put}($a,{empty},0);
    echo {lookup}($a,{empty},7)??9,":";
    {put}($a,{empty},null);
    echo {lookup}($a,{empty},7)??9,":",count($a),"|";
}}
""".format(failure=len(failures)+1, runner=runner, key=key, empty=empty, zero=zero, miss=miss, full=full, **names))
            runs.append(f'{runner}();')
            expected.append('10:9:7:8:0:0:24:24:3|0:7:3|')
        # Reordering the value binder in a relay must forward its own presence
        # operation, independently of the hash policy of the first binder.
        if route == 'shared':
            source.append("""function shared_relay<K,V>(const hash<V,K> &$a,K $k,V $v):V where K:HashKey {
    return shared_lookup<V,K>($a,$k,$v);
}""")
            target = 'shared_relay<string,?bool>'
        elif generic:
            target = 'special_lookup<?bool,string>'
        else:
            target = 'direct_optional_bool'
            body = OPERATIONS['lookup'].replace('V', '?bool').replace('K', 'string')
            source.append(f'function {target}{body}')
        source.append(f'''function flags_{route}():void {{
    $a hash<?bool,string> = ["k"=>null,"z"=>false];
    echo {target}($a,"k",true)??false,":",{target}($a,"z",true)??true,":",{target}($a,"m",true)??false,"|";
}}''')
        runs.append(f'if (cli_argc()===1) flags_{route}();')
        expected.append('true:false:true|')
        if reserved_text:
            # The SDK reserves an absence tag inside the text slot. A selected
            # heap string must survive replacement of the original table entry.
            target = f'{route}_lookup<?string,string>' if generic else 'direct_optional_text'
            if not generic:
                body = OPERATIONS['lookup'].replace('V', '?string').replace('K', 'string')
                source.append(f'function {target}{body}')
            failures.append((1, b'3', b'coalesce_selected_branch_has_no_usable_value_domain\n'))
            source.append(f'''function text_{route}():void {{
    $a hash<?string,string> = ["k"=>null,"z"=>"","f"=>"old retained row stored on heap"];
    if (cli_argc()==={len(failures)+1}) {{
        try {{ echo {target}($a,"k",null)??"none"; }} finally {{ echo count($a); }}
    }}
    if (cli_argc()>1) return;
    $fallback ?string="fallback stored on heap very long";
    $saved={target}($a,"f",$fallback);
    $a["f"]=null;
    echo {target}($a,"k",$fallback)??"none",":",{target}($a,"z",$fallback)??"none",":",
        $saved??"none",":",{target}($a,"m",$fallback)??"none","|";
}}''')
            runs.append(f'text_{route}();')
            expected.append('fallback stored on heap very long::old retained row stored on heap:fallback stored on heap very long|')
    return '\n'.join(source + runs + ['return 8;']), ''.join(expected).encode(), failures


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    check = ['php', Path(__file__).with_name('keyed_presence.php')]
    subprocess.run(check + ([sdk] if sdk else []), check=True)
    source, expected, failures = program(reserved_text=sdk is not None)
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
    for argc, observation in enumerate([(8, expected, b'')] + failures):
        run = subprocess.run([exe, *(['arg'] * argc)], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == observation, (argc, run, observation)
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    shared = re.findall(r'^(?:define i64 @fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    assert Counter(shared) == Counter('shared_' + name for name in (*OPERATIONS, 'relay')), shared
    special = ['special_' + name for name in OPERATIONS for _ in TYPES] + ['special_' + name for name in REENTRY]
    special += ['special_' + name for name in OPTIONAL for _ in KEYS] + ['special_lookup']
    if sdk:
        special.append('special_lookup')
    assert Counter(concrete) == Counter(special), concrete
    if sdk:
        assert all('@physical.presence_' + kind in text for kind in ('word', 'always', 'text'))
    else:
        assert 'g_policy_hash_optional_word' in text and 'g_policy_hash_string_optional_word' in text
    print('LLVM 2' if sdk else 'C++', 'keyed reads, writes and lazy fallback passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-keyed-') as tmp:
        verify(Path(tmp), args.sdk)
