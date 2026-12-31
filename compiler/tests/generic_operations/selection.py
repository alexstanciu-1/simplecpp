"""Compare selected Element and Integer reads, writes and continuations against concrete calls."""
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


# Keep the selector observable and the final source borrowed. A continuation
# must retain the selected destination while reading the source after the first write.
EXPRESSIONS = {
    'read': 'match ($n) { 0 => $a, 1 => $b, default => $v }',
    'arm': 'match ($n) { 0 => ($a=$v), default => ($b=$v) }',
    'choose': '(($n===0 ? $a : $b)=$v)',
    'write': '((match ($n) { 0 => $a, default => $b })=$v)',
    'once': '((match ($i++) { 0 => $a, default => $b })=$v)',
    'again': '(($a=$b)=$v)',
    'resume': '((($n===0 ? $a : $b)=$v)=$b)',
}
TYPES = {
    'int': ('11', '22', '33'),
    'string': ('left string in managed storage', 'right string in managed storage', 'new string in managed storage'),
}


def declare(source, route, i, actual, constraint, bodies):
    prefix = f'{route}{i}_' if route == 'direct' else route + '_'
    names = {}
    for name, body in bodies.items():
        target = prefix + name
        names[name] = target if route == 'direct' else target + f'<{actual}>'
        if i and route != 'direct':
            continue
        if route == 'direct':
            body = body.replace('T', actual)
        else:
            body = '<T>' + body.replace(' {', f' where T:{constraint} {{', 1)
        if route == 'special':
            source.append('#[Specialize]')
        source.append(f'function {target}{body}')
    return names


def program():
    source, expected = [], []
    args = '(int $n,T &$a,T &$b,const T &$v):T'
    bodies = {name: f'{args} {{ return {expression}; }}' for name, expression in EXPRESSIONS.items()}
    # The other slot holds a distinct sentinel if the subject ran twice.
    bodies['once'] = (f"{args} {{ $i int=$n; $saved={EXPRESSIONS['once']}; "
                      "if ($i!==$n+1) return $n===0 ? $b : $a; return $saved; }")
    for route in ROUTES:
        for i, (actual, values) in enumerate(TYPES.items()):
            names = declare(source, route, i, actual, 'Element', bodies)
            source.append(f'function run_{route}{i}():void {{')
            a, b, v = values
            x, y, z = [json.dumps(s) if actual == 'string' else s for s in values]
            source.append(f'$n int=0; $a {actual}={x}; $b {actual}={y}; $v {actual}={z};')
            # Invoke both arms and the default. Overwrite the sources before
            # reading the returned snapshots, including the borrowed default.
            source.append(f"""
$left={names['read']}($n++,$a,$b,$v);
$right={names['read']}($n++,$a,$b,$v);
$other={names['read']}($n++,$a,$b,$v);
$a={z}; $b={x}; $v={y};
echo $left,":",$right,":",$other,":",$n,"|";
""")
            expected.append(f'{a}:{b}:{v}:3|')
            for name in ('arm', 'choose', 'write', 'once'):
                source.append(f"""
$n=0; $a={x}; $b={y}; $v={z};
$first={names[name]}($n++,$a,$b,$v);
echo $a,":",$b,":",$n,"|";
$v={x};
$second={names[name]}($n++,$a,$b,$v);
echo $first,":",$second,":",$a,":",$b,":",$n,"|";
""")
                expected.append(f'{v}:{b}:1|{v}:{a}:{v}:{a}:2|')
            source.append(f"""
$n=0; $a={x}; $b={y}; $v={z};
$alias={names['again']}($n,$a,$b,$a);
echo $alias,":",$a,":",$b,"|";
$a={x};
$one={names['resume']}($n++,$a,$b,$v);
echo $a,":",$b,":",$n,"|";
$two={names['resume']}($n++,$a,$b,$v);
echo $one,":",$two,":",$a,":",$b,":",$n,"|";
}}
run_{route}{i}();
""")
            expected.append(f'{b}:{b}:{b}|{b}:{b}:1|{b}:{v}:{b}:{v}:2|')
    return '\n'.join(source + ['return 8;']), ''.join(expected).encode()


INTEGER = {
    'chosen': '(int $n,T &$x,T &$y,int $v):T { $i int=$n; $old=(($i++===0 ? $x : $y)+=$v)++; '
              'if ($i!==$n+1) return $x; return $old; }',
    'replace': '(T &$x,T $v):T { return ($x=$v)++; }',
    'checked': '(T &$x,int $v):T { return ($x=(T)$v)++; }',
    'compound': '(T &$x,int $v):T { return ($x+=$v)++; }',
    'commit': '(T &$x,T &$y,int $v):T { return (($x=$y)+=$v)++; }',
}
WIDTHS = ('int8', 'byte')


def integer_program():
    source = ['function effect(int $v):int { echo "E"; return $v; }']
    expected, failures = [], []
    for route in ROUTES:
        for i, actual in enumerate(WIDTHS):
            names = declare(source, route, i, actual, 'Integer', INTEGER)
            source.append(f'function run_{route}{i}():void {{ $x {actual}=10; $y {actual}=20;')
            # Failure stops the outer increment. In commit the first write has
            # already succeeded, and only the failing compound remains unpublished.
            for name, args in [('chosen', '0,$x,$y'), ('chosen', '1,$x,$y'), ('checked', '$x'),
                               ('compound', '$x'), ('commit', '$x,$y')]:
                failures.append(b'E20:20' if name == 'commit' else b'E10:20')
                source.append(f'if (cli_argc()==={len(failures)+1}) {{ try {{ {names[name]}({args},effect(300)); }} '
                              'finally { echo (int)$x,":",(int)$y; } }')
            source.append('if (cli_argc()>1) return;')
            for name, args in [('chosen', '0,$x,$y,effect(3)'), ('chosen', '1,$x,$y,effect(5)'),
                               ('replace', '$x,$y'), ('checked', '$x,effect(30)'),
                               ('compound', '$x,effect(6)'), ('commit', '$x,$y,effect(2)')]:
                source.append(f'$saved={names[name]}({args}); echo (int)$saved,":",(int)$x,":",(int)$y,"|";')
            all_bits = -1 if actual == 'int8' else 255
            source.append(f'$y=({actual}){all_bits}; $saved={names["replace"]}($x,$y); echo (int)$saved,":",(int)$x,"|";')
            source.append(f'}} run_{route}{i}();')
            expected.append(b'E13:14:20|E25:14:26|26:27:26|E30:31:26|E37:38:26|E28:29:26|' + f'{all_bits}:0|'.encode())
    return '\n'.join(source + ['return 8;']), b''.join(expected), failures


def verify(work, sdk, integer):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    if integer:
        source, expected, failures = integer_program()
        functions, types = INTEGER, WIDTHS
    else:
        source, expected = program()
        functions, types, failures = EXPRESSIONS, TYPES, []
    app = work / 'app'
    app.mkdir()
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(source)
    if sdk:
        exe = subprocess.check_output([sdk / 'scpp', 'build', app], text=True).strip()
        run = subprocess.run([exe], capture_output=True, timeout=5)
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
        exe = work / 'native/program'
    for count, trace in enumerate(failures, 1):
        run = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (1, trace, b'integer_cast_out_of_range\n'), (count, run)
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    prefix = r'^define [^@\n]+@' if sdk else r'^[^\n{;]+ '
    controls = re.findall(prefix + r'fn_(direct\d+_\w+)\([^\n]*\) \{', text, re.M)
    assert Counter(controls) == Counter(f'direct{i}_{name}' for i in range(len(types)) for name in functions), controls
    shared = re.findall(r'^(?:define i64 @fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    assert Counter(shared) == Counter('shared_' + name for name in functions), shared
    assert Counter(concrete) == Counter('special_' + name for name in functions for _ in types), concrete
    print('LLVM 2' if sdk else 'C++', 'Integer' if integer else 'Element', 'selection, effects and assignment continuations passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('--integer', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-selection-') as tmp:
        verify(Path(tmp), args.sdk, args.integer)
