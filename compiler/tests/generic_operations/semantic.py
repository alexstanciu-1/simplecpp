"""Compare one concrete body with shared and specialized Integer and Element calls."""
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


# Keep the operation identical across routes. T names the concrete provider
# in the first copy and the constrained binder in the other two.
INTEGER = {
    'same': '(T $x,T $y):bool { return $x===$y; }',
    'different': '(T $x,T $y):bool { return $x!==$y; }',
    'order': '(T $x,int $y):int { return ($x-$y)*1000+($y-$x); }',
    'width': '(T $x):int { return ($x+(T)2)+1; }',
    'step': '(T &$n):int { $n+=1; return (int)$n; }',
    'update': '(T &$slot,int $n):void { $slot+=$n; }',
    'implicit': '(int $n):T { return $n; }',
    'explicit': '(int $n):T { return (T)$n; }',
}
ELEMENT = {
    'replace': '(T &$slot,T $next):T { $old=$slot; $slot=$next; return $old; }',
    'save': '(T &$slot,T $next):T { $slot=$next; return $slot; }',
}
ROUTES = ('direct', 'shared', 'special')
TRACE = (b'1:0:0:1|E251748:2|253:3|E241:E242|original value in managed storage:'
         b'replacement value in managed storage:subsequent committed value in managed storage:changed;')


def program():
    source = ['function effect(int $x):int {echo "E"; return $x;}']
    failures, calls = [], []
    for route in ROUTES:
        generic = route != 'direct'
        marker = '#[Specialize]\n' if route == 'special' else ''
        names = {}
        for functions, constraint, actual in [(INTEGER, 'Integer', 'byte'), (ELEMENT, 'Element', 'string')]:
            for name, body in functions.items():
                target = route + '_' + name
                if generic:
                    body = '<T>' + body.replace(' {', ' where T:' + constraint + ' {')
                else:
                    body = body.replace('T', actual)
                source.append(f'{marker}function {target}{body}')
                names[name] = target + (f'<{actual}>' if generic else '')
        for name in ('implicit', 'explicit', 'update'):
            operation = (f'{names[name]}($slot,effect(10))' if name == 'update'
                         else f'$slot={names[name]}(effect(260))')
            failures.append(f'if (cli_argc()==={len(failures)+2}) {{ {operation}; }}')
        calls.append("""
$x byte=255;
$slot byte=250;
$n byte=2;
echo (int){same}($x,$x),":",(int){same}($x,$slot),":",(int){different}($x,$x),":",(int){different}($x,$slot),"|";
echo {order}($x,effect(3)),":",{width}($x),"|";
{update}($slot,{step}($n));
echo (int)$slot,":",(int)$n,"|";
echo (int){implicit}(effect(241)),":",(int){explicit}(effect(242)),"|";
$s="original value in managed storage";
$t="replacement value in managed storage";
$old={replace}($s,$t);
$replacement=$s;
$t="subsequent committed value in managed storage";
$saved={save}($s,$t);
$t="retired";
$s="changed";
echo $old,":",$replacement,":",$saved,":",$s,";";
""".format(**names))
    source.extend(['$slot byte=250;', 'try {', *failures, '} finally { if (cli_argc()>1) echo (int)$slot; }'])
    for i, body in enumerate(calls):
        source.append(f'function run{i}():void {{ {body} }} run{i}();')
    return '\n'.join(source + ['return 8;']), len(failures)


def definitions(text, llvm):
    # A correct trace from accidental specialization is insufficient.
    prefix = r'^define [^@\n]+@' if llvm else r'^[^\n{;]+ '
    symbols = re.findall(prefix + r'(fn_g\.\w+|scpp_g_\w+|fn_Q_\w+)\([^\n]*\) \{', text, re.M)
    algorithms, instances = Counter(), Counter()
    for symbol in symbols:
        if symbol.startswith(('fn_g.', 'scpp_g_')):
            algorithms[symbol.removeprefix('fn_g.').removeprefix('scpp_g_')] += 1
        else:
            match = re.search(r'_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}$', symbol)
            assert match, symbol
            instances[match.group(1)] += 1
    assert algorithms == Counter('shared_' + name for name in INTEGER | ELEMENT), algorithms
    assert instances == Counter('special_' + name for name in INTEGER | ELEMENT), instances


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, failures = program()
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{"name":"app","general_api":true}')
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
        measure(generated, work / 'native', TRACE * len(ROUTES))
        exe = work / 'native/program'
        manifest = json.loads((generated / 'manifest.json').read_text())
    definitions((generated / manifest['sources'][manifest['entry']]).read_text(), sdk is not None)
    for count in range(failures + 1):
        result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
        expected = (1, b'E250', b'integer_cast_out_of_range\n') if count else (8, TRACE * len(ROUTES), b'')
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)
    # A same-type call does not turn two unrelated parameters into one binder.
    invalid = '''function cross<A,B>(A $a,B $b):int where A:Integer,B:Integer {return $a+$b;}
echo cross<byte,byte>((byte)1,(byte)2);
return 8;'''
    for name, marker in [('ordinary', ''), ('specialized', '#[Specialize]\n')]:
        error = check(work / name, sdk, marker + invalid)
        assert 'Unsupported binary operands' in error, error
    print('LLVM 2' if sdk else 'C++', 'concrete, shared and specialized results and failures passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-semantic-') as tmp:
        verify(Path(tmp), args.sdk)
