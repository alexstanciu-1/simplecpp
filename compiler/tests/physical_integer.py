"""On dev002 pass a standalone Runtime 2 stage with metadata and text published.
Optionally pass build/clang/runtime2-sdk/current to exercise the installed launcher too.
The installed defaults themselves require shared collection bodies.
"""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

from strings_native import prove


def observe(program):
    # The RHS increments the counter even when conversion or division fails.
    bounds = b'integer_cast_out_of_range\n'
    expected = [(8, b'253|3|54|25398|2', b'')]
    expected.extend((1, b'250|9', error) for error in (bounds, bounds, b'division_by_zero\n', bounds))
    for count, wanted in enumerate(expected):
        run = subprocess.run([program, *(['arg'] * count)], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == wanted, (program, count, run, wanted)


def runtime_program(sdk, work, route, installed=False):
    work.mkdir()
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    app = shutil.copytree(Path(__file__).resolve().with_name('physical_integer'), work / 'app')
    if route == 'concrete':
        source = app / 'main.phs'
        source.write_text(re.sub(r'^function (\w+)<', r'#[Specialize] function \1<', source.read_text(), flags=re.M))
    if installed:
        executable = subprocess.check_output([sdk / 'scpp', 'build', app], cwd=work, env=env, text=True).strip()
        generated = app / '.scpp/debug/compiler/generated'
    else:
        config = work / 'config.json'
        config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O1'])))
        generated = work / 'gen'
        report = json.loads(subprocess.check_output([
            'php', sdk / 'compiler/main.php', 'build', app, sdk / 'compiler/metadata/linux-x86_64.json',
            generated, work / 'bin', config, '--ir-llvm'], cwd=work, env=env))
        assert not report['native']['cpp_objects']
        executable = report['native']['executable']
    bundle = json.loads((generated / 'llvm-manifest.json').read_text())
    assert not any(bundle[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    ir = (generated / bundle['sources'][bundle['entry']]).read_text()
    bodies = sorted(re.findall(r'^define i64 @fn_g\.(\w+)\(', ir, re.M))
    expected = ['apply', 'combine', 'divide', 'mixed_width', 'narrow', 'step']
    assert bodies == ([] if route == 'concrete' else expected), bodies
    return Path(executable)


def verify(sdk, work, installed):
    routes = ('concrete', 'shared')
    prove(work, 'physical_integer.php', check_copy=False, cases=routes)
    for route in routes:
        observe(work / route / 'program')
        observe(runtime_program(sdk, work / ('llvm-' + route), route))
        print(route, 'C++ and Runtime 2 integer operations passed')
    if installed:
        observe(runtime_program(installed, work / 'installed', 'shared', installed=True))
        print('Installed Runtime 2 shared integer operations passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='physical-integer-') as directory:
        verify(Path(sys.argv[1]).resolve(), Path(directory), Path(sys.argv[2]).resolve() if len(sys.argv) > 2 else None)
