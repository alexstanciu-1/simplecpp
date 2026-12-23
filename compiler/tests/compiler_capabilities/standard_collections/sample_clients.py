"""Cross-build application samples with the twelve-module SDK. Use WORK from compatibility.py.

Run service-dependent programs without arguments, only through their usage paths.
The larger applications are correctness checks. Run one native build at a time.
"""
import json
import shutil
import subprocess

from compatibility import QOS, main
from run import ENV, ROOT

SAMPLES = ROOT / 'samples'
USAGE = {
    'preference-client': 'URL JSON',
    'preferences-api': 'SOCKET [--once]',
    'ticket-report': 'SOCKET STATE...',
}
PROGRAMS = {name: QOS / name for name in USAGE}
VARIANTS = ('checked-count', 'query-states')
PROGRAMS.update({name: QOS / 'ticket-report' for name in VARIANTS})
PROGRAMS.update({size: SAMPLES / 'capability-benchmarks' / size for size in ('small', 'medium', 'large')})
PROGRAMS.update({name: SAMPLES / name for name in ('shared-route-50k', 'my-try-simple')})


def stage(name, source):
    source.mkdir()
    parent = PROGRAMS[name]
    if name in VARIANTS:
        (source / 'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["mysqli"]}}}')
        shutil.copyfile(parent / (name + '.phs'), source / 'main.phs')
        return
    manifest = parent / 'module.json'
    shutil.copyfile(manifest, source / 'module.json')
    for unit in json.loads(manifest.read_text())['sources']:
        (source / unit).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(parent / unit, source / unit)


def verify(name, program, folder):
    folder.mkdir()
    if name in USAGE:
        code, stdout = 2, f'usage: {name} {USAGE[name]}\n'
    elif name in VARIANTS:
        code, stdout = 2, ''
    elif name == 'my-try-simple':
        code, stdout = 8, 'my-try-simple: OK\n'
    else:
        expected = json.loads((PROGRAMS[name] / 'expected.json').read_text())
        code, stdout = expected['exit'], expected['stdout']
    result = subprocess.run([program], cwd=folder, env=ENV, capture_output=True, timeout=15)
    assert (result.returncode, result.stdout, result.stderr) == (code, stdout.encode(), b''), (name, result)
    return code


if __name__ == '__main__':
    main(PROGRAMS, stage, verify, __doc__)
