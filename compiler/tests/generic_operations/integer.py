"""Run focused G05 operations against concrete, shared and specialized Integer functions."""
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
from shifts import SHIFTS, SHIFT_FAILURES


# Interpret the same eight bits (0xf3) as signed and unsigned. The two
# expected traces are independent of compiler output and C++ promotions.
TYPES = ('int8', 'byte')
CASES = {
    'shifts': SHIFTS,
    'extras': ("""
function zero():T { $x T; return $x; }
function power(T $x,T $y):int { return $x**$y; }
function base(T $x,int $y):int { return $x**$y; }
function exponent(int $x,T $y):int { return $x**$y; }
""", """
echo (int)zero(),":",power($y,$y),":",base($x,2),":",exponent(2,$y),"|";
""", ('0:3125:169:32|', '0:3125:59049:32|')),
    'arithmetic': ("""
function initialize(int $v):T { $copy T=$v; return $copy; }
function plus(T $x):T { return +$x; }
function minus(T $x):T { return -$x; }
function invert(T $x):T { return ~$x; }
function bits(T $x,T $mask):T { return ($x & $mask) | ($x ^ $mask); }
function left(T $x,int $mask):int { return $x ^ $mask; }
function right(int $mask,T $x):int { return $mask & $x; }
function quotient(T $x,T $y):T { return $x/$y; }
function residue(T $x,T $y):T { return $x%$y; }
""", """
echo (int)initialize((int)$x),":",(int)plus($x),":",(int)minus($x),":",(int)invert($x),":",(int)bits($x,$y);
echo ":",left($x,256),":",right(511,$x),":",(int)quotient($x,$y),":",(int)residue($x,$y),"|";
""", ('-13:-13:13:12:-9:-269:499:-2:-3|', '243:243:13:12:247:499:243:48:3|')),
    'predicates': ("""
function equal(T $x,T $y):bool { return $x==$y; }
function different(T $x,int $y):bool { return $x!=$y; }
function less(T $x,T $y):bool { return $x<$y; }
function atmost(T $x,int $y):bool { return $x<=$y; }
function greater(int $y,T $x):bool { return $y>$x; }
function atleast(T $x,T $y):bool { return $x>=$y; }
function compare(T $x,T $y):int { return $x<=>$y; }
function truth(T $x):bool { if ($x) return true; return false; }
function negate(T $x):bool { return !$x; }
""", """
echo (int)equal($x,$x),(int)equal($x,$y),(int)different($x,-13),(int)less($x,$y);
echo (int)atmost($x,5),(int)greater(5,$x),(int)atleast($x,$y),":",compare($x,$y),":",compare($x,$x);
echo ":",(int)truth($x),(int)truth($zero),(int)negate($x),(int)negate($zero),"|";
""", ('1001110:-1:0:1001|', '1010001:1:0:1001|')),
    'updates': ("""
function private_step(T $x):T { $x++; return $x; }
function before(T &$x):T { return ++$x; }
function after(T &$x):T { return $x++; }
function down(T &$x):T { return --$x; }
function previous(T &$x):T { return $x--; }
function combine(T &$x,T $mask):void { $x&=$mask; $x|=(T)8; $x^=(T)3; }
""", """
echo (int)private_step($top),":",(int)$top,":",(int)before($top),":",(int)$top,":",(int)after($top),":",(int)$top;
echo ":",(int)down($top),":",(int)$top,":",(int)previous($top),":",(int)$top;
combine($x,$y);
echo ":",(int)$x,"|";
""", ('0:-1:0:0:0:1:0:0:0:-1:10|', '0:255:0:0:0:1:0:0:0:255:10|')),
    'failures': ("""
function divide(T &$x,int $y):void { $x/=$y; }
function remainder(T &$x,int $y):void { $x%=$y; }
function narrow(T &$x,int $y):void { $x=(T)$y; }
function widen(T &$x,int $y):void { $x+=$y; }
""", """
divide($x,2);
remainder($x,5);
narrow($x,7);
widen($x,3);
echo (int)$x,"|";
""", ('10|', '10|')),
}
FAILURES = [('divide', 0, 'division_by_zero'), ('remainder', 0, 'modulo_by_zero'),
            ('narrow', 256, 'integer_cast_out_of_range'), ('widen', 300, 'integer_cast_out_of_range')]


def program(case):
    model, calls, traces = CASES[case]
    names = re.findall(r'function (\w+)\(', model)
    source = ['function effect(int $n):int {echo "E"; return $n;}']
    runs, failures = [], []
    for route in ROUTES:
        for i, actual in enumerate(TYPES):
            suffix = route + '_' + actual
            generic = route != 'direct'
            prefix = (route if generic else suffix) + '_'
            target = '<' + actual + '>' if generic else ''
            if not generic or i == 0:
                body = model.replace('function ', 'function ' + prefix)
                if generic:
                    body = re.sub(r'(function \w+)\(', r'\1<T>(', body).replace(' {', ' where T:Integer {')
                    if route == 'special':
                        body = body.replace('function ', '#[Specialize]\nfunction ')
                else:
                    body = body.replace('T', actual)
                source.append(body)
            body = re.sub(r'\b(' + '|'.join(names) + r')\(', lambda m: prefix + m[1] + target + '(', calls.replace('(T)', f'({actual})'))
            start, top = (-13, -1) if i == 0 else (243, 255)
            source.append(f'function run_{suffix}():void {{ $x {actual}={start}; $y {actual}=5; '
                          f'$zero {actual}=0; $top {actual}={top};')
            if case in ('failures', 'shifts'):
                for name, value, reason in (SHIFT_FAILURES if case == 'shifts' else FAILURES):
                    failures.append((f'E{start}'.encode(), (reason + '\n').encode()))
                    source.append(f'if (cli_argc()==={len(failures)+1}) {{ try {{ '
                                  f'{prefix}{name}{target}($x,effect({value})); }} finally {{ echo (int)$x; }} }}')
                source.append('if (cli_argc()>1) return;')
            source.append(body + '}')
            runs.append(f'run_{suffix}();')
    return '\n'.join(source + runs + ['return 8;']), names, ''.join(traces).encode() * len(ROUTES), failures


def verify(work, sdk, case):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    source, names, expected, failures = program(case)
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
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    shared = re.findall(r'^(?:define i64 @fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    assert Counter(shared) == Counter('shared_' + name for name in names), shared
    assert Counter(concrete) == Counter('special_' + name for name in names for _ in TYPES), concrete
    for argc, observation in enumerate([(8, expected, b'')] + [(1, out, err) for out, err in failures]):
        result = subprocess.run([exe, *(['arg'] * argc)], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == observation, (argc, result, observation)
    print('LLVM 2' if sdk else 'C++', case, 'passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('case', choices=CASES)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-integer-') as tmp:
        verify(Path(tmp), args.sdk, args.case)
