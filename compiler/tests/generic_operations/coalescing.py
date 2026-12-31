"""Compare coalescing and writable nullable locals across direct, shared and specialized calls."""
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


# The second read exposes the committed carrier separately from the result.
# A present zero must skip both the update and the division by zero.
CASES = {
    'read': ('($n ?? (int)(++$x)/$divisor)', '8:8|707:7|0:0|'),
    # Both quotient operands must use the value captured by the update.
    'remainder': ('($n ?? (85%(int)(++$x))/$divisor)', '5:8|707:7|0:0|'),
    'store': ('($n ??= (int)(++$x)/$divisor)', '808:8|707:7|0:0|'),
    'resume': ('++($n ??= (int)(++$x)/$divisor)', '909:8|808:7|101:0|'),
}
TYPES = ('byte', 'int')
FORMS = ('expression', 'local')


def program():
    source, runs, expected, failures = [], [], [], []
    for route in ROUTES:
        generic = route != 'direct'
        marker = '#[Specialize]\n' if route == 'special' else ''
        for actual in TYPES:
            runner = f'run_{route}_{actual}'
            calls = [f'function {runner}():void {{ $x {actual}=7;']
            success = []
            for name, (expression, trace) in CASES.items():
                for form in FORMS:
                    target = f'{route}_{form}_{name}' if generic else f'{route}_{actual}_{form}_{name}'
                    if not generic or actual == TYPES[0]:
                        args = '(T &$x,bool $full,int $divisor):int'
                        args = '<T>' + args + ' where T:Integer' if generic else args.replace('T', actual)
                        body = '$n ?int=null; if ($full) $n=(int)$x; '
                        body += f'$saved={expression}; return $saved' if form == 'local' else f'return {expression}'
                        source.append(f'{marker}function {target}{args} {{ {body}+100*($n??0); }}')
                    call = target + (f'<{actual}>' if generic else '')
                    failures.append((1, b'8', b'division_by_zero\n'))
                    calls.append(f'if (cli_argc()==={len(failures)+1}) {{ try {{ echo {call}($x,false,0); }}'
                                 ' finally { echo (int)$x; } }')
                    for start, args in [(7, 'false,1'), (7, 'true,0'), (0, 'true,0')]:
                        success.append(f'$x=({actual}){start}; echo {call}($x,{args}),":",(int)$x,"|";')
                    expected.append(trace)
            source.extend(calls + ['if (cli_argc()>1) return;'] + success + ['}'])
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
    names = [f'{form}_{name}' for form in FORMS for name in CASES]
    assert Counter(shared) == Counter('shared_' + name for name in names), shared
    assert Counter(concrete) == Counter('special_' + name for name in names for _ in TYPES), concrete
    print('LLVM 2' if sdk else 'C++', 'coalescing, updates and failed fallbacks passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-coalescing-') as tmp:
        verify(Path(tmp), args.sdk)
