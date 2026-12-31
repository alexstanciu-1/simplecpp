"""Check callback forwarding, signature adapters and lexical captures."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service
from policy import check
from semantic import ROUTES


BORROWS = [('byte', '241', '2'), ('int16', '-513', '1'), ('float', '6.75', '1.5')]


def program():
    source = ['function fail(int &$n):int { ++$n; throw new Exception("stop"); }',
              'function increment(int &$n):int { echo "R"; return ++$n; }',
              'function step(int $n):int { echo $n; return $n+1; }']
    for actual, _, change in BORROWS:
        source.append(f'function bump_{actual}({actual} &$x):int {{ $x+={change}; return (int)$x; }}')
    calls = []
    for route in ROUTES:
        generic = route != 'direct'
        marker = '#[Specialize]\n' if route == 'special' else ''
        for name, params, body in [
            ('apply', '<A,B>(A $n,callback<B,A> $op):B', 'return $op($n);'),
            ('relay', '<B,A>(A $n,callback<B,A> $op):B', f'return {route}_apply<A,B>($n,$op);'),
            ('edit', '<A,B>(A &$n,callback<B,A&> $op):B', 'return $op($n);'),
            ('twice', '<B,A>(A $n,callback<A,A> $op):A where A:Integer', 'return $op($op((A)($n+1)));'),
            ('sum', '<A>(A $n,callback<int,A> $op):int', '$saved=$op($n); return $saved+$op($n);'),
            ('keep', '<A>(A $n):A', 'return $n;'),
            ('save', '<A>(A $n,callback<A,A> $op):A', f'$saved=$op($n); return {route}_keep<A>($op($saved));'),
        ]:
            if not generic:
                params = params[params.index('('):].split(' where')[0].replace('A', 'int').replace('B', 'int')
                body = body.replace('<A,B>', '').replace('<A>', '').replace('(A)', '(int)')
            source.append(f'{marker}function {route}_{name}{params} {{ {body} }}')
        pair = '<int,int>' if generic else ''
        one = '<int>' if generic else ''
        calls.append(f'''
$n=3;
$local_{route}=fn(int $x):int=>$x+1;
echo {route}_relay{pair}($n,fn($x)=>$x+1),{route}_relay{pair}($n,$local_{route}),"|";
echo {route}_edit{pair}($n,increment(...)),":",$n,"|";
echo {route}_twice{pair}($n,step(...)),":",{route}_save{one}($n,step(...)),"|";
try {{ echo {route}_edit{pair}($n,fail(...)); }} catch (Exception $e) {{ echo "E",$n,"|"; }}
$snapshot_{route}=fn():int=>{route}_apply{pair}($n,fn($x)=>$x+1);
$n=90;
echo $snapshot_{route}(),":",{route}_sum{one}($n,step(...)),";";
''')
        for actual, start, _ in BORROWS:
            target = f'{route}_edit<{actual},int>' if generic else f'direct_edit_{actual}'
            if not generic:
                source.append(f'function {target}({actual} &$x,callback<int,{actual}&> $op):int {{return $op($x);}}')
            var = f'$input_{route}_{actual}'
            calls.append(f'{var} {actual}={start}; echo {target}({var},bump_{actual}(...)),":",(int){var},"|";')
    calls.append('''echo shared_relay<int,byte>((byte)249,fn($n)=>(int)$n+10),":",
    shared_relay<byte,byte>((byte)243,fn($n)=>$n);''')
    return '\n'.join(source + calls + ['return 8;']), b'44|R4:4|567:456|E5|6:9090182;243:243|-512:-512|8:8|' * len(ROUTES) + b'259:243'


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, expected = program()
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})))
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
    run = subprocess.run([exe], capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (8, expected, b''), (run, expected)
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    shared = re.findall(r'^(?:define i64 @fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    names = ('apply', 'relay', 'edit', 'twice', 'sum', 'keep', 'save')
    assert Counter(shared) == Counter('shared_' + name for name in names), shared
    controls = ['special_' + name for name in names] + ['special_edit'] * len(BORROWS)
    assert Counter(concrete) == Counter(controls), concrete
    for form, call in [('inline', 'echo apply<int>(3,fn($n)=>$n+$x);'),
                       ('local', '$op=fn(int $n):int=>$n+$x; echo apply<int>(3,$op);')]:
        case = 'function apply<T>(T $x,callback<T,T> $op):T { return $op($x); } $x=1;' + call
        message = check(work / form, sdk, case)
        assert 'Typed callbacks require a capture-free callable' in message, message
    print('LLVM 2' if sdk else 'C++', 'callback forwarding and captures passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-callbacks-') as tmp:
        verify(Path(tmp), args.sdk)
