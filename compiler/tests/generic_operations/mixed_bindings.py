"""Check closed and forwarded Integer descriptors on individual shared LLVM 2 calls."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory


SOURCE = """
function child<A,B>(A $a,B $b):int where A:Integer,B:Integer {return (int)$a-(int)$b;}
function mixed<T>(T $x):int where T:Integer {return child<T,int>($x,5);}
function swapped<T>(T $x):int where T:Integer {return child<int,T>(5,$x);}
function repeated<T>(T $x,T $y):int where T:Integer {return child<T,T>($x,$y);}
function outer<T>(T $x):int where T:Integer {return mixed<T>($x);}
function fixed<T>(const T &$x):int where T:Integer {return child<int,int>(5,2);}
function reverse<A,B>(A $a,B $b):int where A:Integer,B:Integer {return child<B,A>($b,$a);}
$a byte=243;
$b int8=-13;
echo mixed<byte>($a),":",swapped<int8>($b),":",repeated<byte>($a,(byte)3),":",
    outer<int8>($b),":",fixed<byte>($a),":",reverse<byte,int8>($a,$b);
return 8;
"""
EXPECTED = b'238:18:240:-18:3:-256'
WORD = '@physical.integer.8.8.-9223372036854775808.9223372036854775807'


def check_bindings(ir):
    names = re.findall(r'function (\w+)<', SOURCE)
    symbols = re.findall(r'^define [^@\n]+@([^ (]+)\(', ir, re.M)
    algorithms = Counter(s for s in symbols if s.startswith('fn_g.') or '_generic_internal_' in s)
    if algorithms != Counter('fn_g.' + name for name in names):
        raise AssertionError(f'Expected one shared definition per declaration, got {algorithms}')

    functions = re.findall(r'^define i64 @fn_g\.(\w+)\(([^)]*)\) \{(.*?)^\}', ir, re.M | re.S)
    bodies = {}
    for name, signature, body in functions:
        # The closed word must stay local even when reached through another shared function.
        slots = signature.split('ptr %p0', 1)[0]
        expected = 'ptr %d0, ptr %d1, ' if name in ('child', 'reverse') else 'ptr %d0, '
        if slots != expected and not (name == 'fixed' and not slots):
            raise AssertionError(f'Unexpected descriptor parameters for {name}({signature})')
        bodies[name] = body

    for caller, callee, slots in (
        ('mixed', 'child', ['%d0', WORD]),
        ('swapped', 'child', [WORD, '%d0']),
        ('repeated', 'child', ['%d0', '%d0']),
        ('outer', 'mixed', ['%d0']),
        ('fixed', 'child', [WORD, WORD]),
        ('reverse', 'child', ['%d1', '%d0']),
    ):
        arguments = ', '.join('ptr ' + slot for slot in slots)
        call = f'call i64 @fn_g.{callee}({arguments},'
        if bodies[caller].count(call) != 1:
            raise AssertionError(f'Expected {call} in {caller}, got {bodies[caller]}')


def verify(app, sdk):
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(SOURCE)
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    run = subprocess.run([sdk / 'scpp', 'run', app], env=env, capture_output=True, timeout=60)
    if (run.returncode, run.stdout, run.stderr) != (8, EXPECTED, b''):
        raise AssertionError(run)
    generated = app / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    units = []
    for path in manifest['sources'].values():
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
        units.append((generated / path).read_text())
    check_bindings('\n'.join(units))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--edits', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='mixed-bindings-') as tmp:
        if args.edits:
            subprocess.run(['php', Path(__file__).with_name('mixed_edits.php'), tmp, args.sdk.resolve()],
                           check=True, env=dict(os.environ, XDEBUG_MODE='off'))
            for path in (Path(tmp) / 'resident').glob('*.ll'):
                subprocess.run(['opt-18', '-passes=verify', '-disable-output', path], check=True)
        else:
            verify(Path(tmp), args.sdk.resolve())
    print('LLVM 2 mixed, repeated, reversed and transitive shared bindings passed')
