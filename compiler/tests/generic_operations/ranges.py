"""Check binding-time Integer ranges on shared, forwarded and explicitly specialized calls."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service


SOURCE = Path(__file__).with_suffix('.phs').read_text()
VALID = """
$b byte=1; $s int8=2;
echo (int)large<byte>($b),":",(int)outer<byte>($b),":",(int)typed<byte>($b),":",
    (int)direct<byte>($b),":",(int)nested<byte>($b),":",control<int8>($s),":",(int)local<byte>($b),":",(int)second<int8,byte>($s,$b);
return 8;
"""
EXPECTED = b'200:200:200:200:201:202:200:200'


def execute(work, sdk):
    app = work / 'app'
    app.mkdir()
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    (app / 'main.phs').write_text(SOURCE + VALID)
    if sdk:
        run = subprocess.run([sdk / 'scpp', 'run', app], capture_output=True)
        assert (run.returncode, run.stdout, run.stderr) == (8, EXPECTED, b''), run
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
        measure(generated, work / 'native', EXPECTED)
        manifest = json.loads((generated / 'manifest.json').read_text())
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    prefix = r'^define [^@\n]+@' if sdk else r'^[^\n{;]+ '
    symbols = re.findall(prefix + r'(fn_g\.\w+|scpp_g_\w+|fn_Q_\w+)\([^\n]*\) \{', text, re.M)
    algorithms = Counter(s.removeprefix('fn_g.').removeprefix('scpp_g_') for s in symbols if not s.startswith('fn_Q_'))
    assert algorithms == Counter('large relay outer typed direct nested control second'.split()), algorithms
    instance, = [s for s in symbols if s.startswith('fn_Q_')]
    assert '_generic_internal_5_local_internal_64_' in instance, instance


def verify(work, sdk):
    os.environ.update(XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    execute(work, sdk)
    edits = work / 'edits'
    edits.mkdir()
    command = [os.getenv('PHP_EXECUTABLE', 'php'), Path(__file__).with_suffix('.php'), edits]
    if sdk:
        command.append(sdk)
    subprocess.run(command, check=True)
    print('LLVM 2' if sdk else 'C++', 'shared Integer ranges and concrete rejection passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-ranges-') as tmp:
        verify(Path(tmp), args.sdk)
