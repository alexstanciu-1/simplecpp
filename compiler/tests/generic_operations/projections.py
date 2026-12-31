"""Nested Element projections through dense slots and copied hash entries."""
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


# Keep an untouched sibling before the leaf to expose any zero-offset assumptions.
DENSE = {
    'read': '(const vector<Cell<T>> &$a,int $i):T { return $a[$i]->value; }',
    'write': '(vector<Cell<T>> &$a,int $i,T $n):T { return $a[$i]->value=$n; }',
    'stored': '(vector<Cell<T>> &$a,int $i,T $n):T { $a[$i]->value=$n; return $a[$i]->value; }',
}
# Hash reads deliver a copy. Replacement must commit the edited row explicitly.
KEYED = {
    'lookup': '(const hash<Cell<T>,K> &$a,K $k):T { return $a[$k]->value; }',
    'replace': '(hash<Cell<T>,K> &$a,K $k,T $n):T { $c=$a[$k]; $c->value=$n; $a[$k]=$c; return $a[$k]->value; }',
}
TYPES = [('int', 'string', '"abc"', '11', '22'),
         ('bool', 'int', '19', 'false', 'true'),
         ('int8', 'int', '18', '-5', '29'),
         ('string', 'int', '17', '"original managed value in a row"', '"changed managed value in a row"')]


# The second field moves with the substituted prefix. Leave a live sibling on each side.
DYNAMIC = """
data struct Pair<T> { public T $left; public T $right; public int $guard; }
function choose<T>(const vector<Pair<T>> &$v,bool $left):T { return $left ? $v[0]->left : $v[0]->right; }
function forwarded<T>(bool $left,const vector<Pair<T>> &$v):T { return choose<T>($v,$left); }
function change<T>(vector<Pair<T>> &$v,T $n):T { return $v[0]->right=$n; }
"""
# Defaults before and after the binder are acquired after the explicit named operands.
DEFAULTS = """
data struct Defaults<T> where T:Copyable {
    public int $source_id=7;
    public T $value;
    public string $label="default string retained after return";
    public int $revision=9;
}
function with_defaults<T>(T $x):Defaults<T> where T:Copyable {
    $out Defaults<T>={value:$x};
    return $out;
}
function overridden<T>(T $x):Defaults<T> where T:Copyable {
    return {revision:42,value:$x,source_id:3};
}
$a=with_defaults<int>(81);
$b=overridden<string>("payload");
echo $a->source_id,":",$a->value,":",$a->label,":",$a->revision,"|";
echo $b->source_id,":",$b->value,":",$b->label,":",$b->revision;
"""
NEGATIVE = """
data struct Box<T> where T:Copyable { public T $value; }
function invalid<T>(const vector<Box<T>> &$v):int where T:Copyable { return count($v); }
return 8;
"""


def program():
    source = ['data struct Cell<T> { public int $tag; public T $value; }',
              'function indexOnce():int {echo "I"; return 1;}']
    calls, expected = [], []
    for route in ROUTES:
        generic = route != 'direct'
        marker = '#[Specialize]\n' if route == 'special' else ''
        for actual, key, index, first, second in TYPES:
            runner = f'run_{route}_{actual}'
            names = {}
            for name, body in (DENSE | KEYED).items():
                target = f'{route}_{name}' if generic else f'{route}_{actual}_{name}'
                if generic:
                    binder = '<T,K>' if name in KEYED else '<T>'
                    names[name] = target + binder.replace('T', actual).replace('K', key)
                    if actual != TYPES[0][0]:
                        continue
                    if name in KEYED:
                        body = body.replace(' {', ' where K:HashKey {')
                    body = binder + body
                else:
                    body = body.replace('T', actual).replace('K', key)
                    names[name] = target
                source.append(f'{marker}function {target}{body}')
            source.append(f"""
function {runner}():void {{
    $a Cell<{actual}>={{tag:3,value:{first}}};
    $b Cell<{actual}>={{tag:7,value:{second}}};
    $v vector<Cell<{actual}>> = [$a,$b];
    $h hash<Cell<{actual}>,{key}> = [{index}=>$b];
    $before={names['read']}($v,indexOnce());
    $saved={names['write']}($v,indexOnce(),$a->value);
    $after={names['stored']}($v,indexOnce(),$b->value);
    $old={names['lookup']}($h,{index});
    $new={names['replace']}($h,{index},$a->value);
    echo $v[0]->value,":",$v[1]->value,":",$v[1]->tag,":",$h[{index}]->value,":",$h[{index}]->tag,"|";
    $v->clear();
    $h->clear();
    echo $before,":",$saved,":",$after,":",$old,":",$new,"|";
}}""")
            calls.append(f'{runner}();')
            a, b = first.strip('"'), second.strip('"')
            expected.append(f'III{a}:{b}:7:{a}:7|{b}:{a}:{b}:{b}:{a}|')
    source.append(DYNAMIC)
    for actual, _, _, first, second in TYPES:
        source.append(f"""
function pair_{actual}():void {{
    $p Pair<{actual}>={{left:{first},right:{second},guard:93}};
    $pairs vector<Pair<{actual}>> = [$p];
    echo forwarded<{actual}>(true,$pairs),":",forwarded<{actual}>(false,$pairs),":",change<{actual}>($pairs,{first}),":";
    echo $pairs[0]->left,":",$pairs[0]->right,":",$pairs[0]->guard,"|";
}}""")
        calls.append(f'pair_{actual}();')
        a, b = first.strip('"'), second.strip('"')
        expected.append(f'{a}:{b}:{a}:{a}:{a}:93|')
    calls.append(DEFAULTS)
    expected.append('7:81:default string retained after return:9|3:payload:default string retained after return:42')
    return '\n'.join(source + calls + ['return 8;']), ''.join(expected).encode()


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, expected = program()
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"name":"app","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}')
    (app / 'main.phs').write_text(source)
    if sdk:
        run = subprocess.run([sdk / 'scpp', 'run', app], capture_output=True)
        assert (run.returncode, run.stdout, run.stderr) == (8, expected, b''), run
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
        manifest = json.loads((generated / 'manifest.json').read_text())
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    shared = re.findall(r'^(?:define [^@\n]+@fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    names = DENSE | KEYED
    assert Counter(shared) == Counter('shared_' + name for name in names) + Counter(['choose', 'forwarded', 'change', 'with_defaults', 'overridden']), shared
    explicit = Counter('special_' + name for name in names for _ in TYPES)
    assert Counter(concrete) == explicit, concrete

    (app / 'main.phs').write_text(NEGATIVE)
    if sdk:
        run = subprocess.run([sdk / 'scpp', 'build', app], capture_output=True, text=True)
        assert run.returncode != 0, run
        error = run.stderr
    else:
        process = service(app, work / 'negative')
        try:
            error = invoke(process).get('error', '')
        finally:
            process.stdin.close()
            process.wait()
    assert 'must satisfy' in error and 'Element' in error and 'Box<T>' in error, error
    print('LLVM 2' if sdk else 'C++', len(shared), 'shared projected bodies,', explicit.total(),
          'explicit specializations, no implicit instances')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-projections-') as tmp:
        verify(Path(tmp), args.sdk)
