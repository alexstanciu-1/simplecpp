"""Compare Integer compound expressions with statement forms, including failed writes."""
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


# An expression and the corresponding statement form must expose the same committed value.
CASES = {
    'add': ('T', 'return ($x+=$n);', '$x+=$n; return $x;'),
    'cast': ('int', 'return (int)($x+=$n);', '$x+=$n; return (int)$x;'),
    'call': ('T', 'return KEEP($x+=$n);', '$x+=$n; return KEEP($x);'),
    'branch': ('T', 'return $flag ? ($x+=$n) : ($x-=$n);',
               'if ($flag) $x+=$n; else $x-=$n; return $x;'),
    'nested': ('int', 'return ($x+=$n)*2;', '$x+=$n; return $x*2;'),
    'snapshot': ('int', 'return (int)($x+=$n)+(int)($x+=1);',
                 '$saved=($x+=$n); $x+=1; return (int)$saved+(int)$x;'),
    'step': ('T', 'return ($x+=$y++);', '$x+=$y++; return $x;'),
    'divide': ('T', 'return ($x/=$n);', '$x/=$n; return $x;'),
}
TYPES = {'int8': -12, 'byte': 240}
FORMS = ('expression', 'local')


def declarations(prefix, actual, special):
    binder, constraint = ('', '') if actual else ('<T>', ' where T:Integer')
    marker = '#[Specialize]\n' if special else ''
    result = [f'{marker}function {prefix}keep{binder}(T $x):T{constraint} {{ return $x; }}']
    for name, (out, *bodies) in CASES.items():
        tail = 'T &$y' if name == 'step' else 'int $n,bool $flag' if name == 'branch' else 'int $n'
        for form, body in zip(FORMS, bodies):
            target = f'{prefix}{form}_{name}{binder}'
            body = body.replace('KEEP', prefix + 'keep' + binder)
            result.append(f'{marker}function {target}(T &$x,{tail}):{out}{constraint} {{ {body} }}')
    source = '\n'.join(result)
    return source.replace('T', actual) if actual else source


def program():
    source = ['function effect(int $n):int { echo "E"; return $n; }']
    runs, expected, failures = [], [], []
    for route in ROUTES:
        generic = route != 'direct'
        if generic:
            source.append(declarations(route + '_', None, route == 'special'))
        for actual, start in TYPES.items():
            label = f'{route}_{actual}'
            prefix = (route if generic else label) + '_'
            suffix = f'<{actual}>' if generic else ''
            if not generic:
                source.append(declarations(prefix, actual, False))
            for form in FORMS:
                runner = f'run_{label}_{form}'
                source.append(f'function {runner}():void {{ $x {actual}={start}; $y {actual}=3;')
                for name, arg, reason in [('call', 300, 'integer_cast_out_of_range'), ('divide', 0, 'division_by_zero')]:
                    target = f'{prefix}{form}_{name}{suffix}'
                    failures.append((1, f'E{start}'.encode(), (reason + '\n').encode()))
                    source.append(f'if (cli_argc()==={len(failures)+1}) {{ try {{ echo (int){target}($x,effect({arg})); }}'
                                  ' finally { echo (int)$x; } }')
                source.append('if (cli_argc()>1) return;')
                step = 3
                for name, alternate in [(case, False) for case in CASES] + [('branch', True)]:
                    # The repeated branch takes the other arm. The postfix RHS must occur exactly once.
                    target = f'{prefix}{form}_{name}{suffix}'
                    args = '$y' if name == 'step' else 'effect(3)'
                    if name == 'branch':
                        args += ',false' if alternate else ',true'
                    source.append(f'$x=({actual}){start}; echo (int){target}($x,{args}),":",(int)$x,":",(int)$y,"|";')
                    slot = start // 3 if name == 'divide' else start + (-3 if alternate else 3)
                    result = slot * 2 if name == 'nested' else slot
                    if name == 'snapshot':
                        result, slot = slot + (slot + 1), slot + 1
                    if name == 'step':
                        step += 1
                    expected.append(('' if name == 'step' else 'E') + f'{result}:{slot}:{step}|')
                # Even when both references name one slot, the compound observes its pre-RHS value.
                target = f'{prefix}{form}_step{suffix}'
                source.append(f'$x=({actual}){start}; echo (int){target}($x,$x),":",(int)$x,"|";')
                doubled = -24 if actual == 'int8' else 224
                expected.append(f'{doubled}:{doubled}|')
                source.append('}')
                runs.append(f'{runner}();')
    return '\n'.join(source + runs + ['return 8;']), ''.join(expected).encode(), failures


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, expected, failures = program()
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
    names = ['keep'] + [f'{form}_{name}' for form in FORMS for name in CASES]
    assert Counter(shared) == Counter('shared_' + name for name in names), shared
    assert Counter(concrete) == Counter('special_' + name for name in names for _ in TYPES), concrete
    print('LLVM 2' if sdk else 'C++', 'Integer compound composition and failed writes passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-composition-') as tmp:
        verify(Path(tmp), args.sdk)
