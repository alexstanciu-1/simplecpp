"""Qualify typed scalar snapshots across the installed worker entry paths."""

import argparse
import json
from pathlib import Path
import re
import shutil

from check import FIXTURE, run


OUTCOMES = (
    (0, b'USBFTF|262:23', b''),
    (0, b'FT|13', b''),
    (0, b'FSBFSB|10:21', b''),
    (1, b'FT|777:10', b'Overlapping read and write segments\n'),
)


def verify(program, wait):
    for ordinal, expected in enumerate(OUTCOMES):
        result = run([program, *(['arg'] * ordinal)], check=False, env={'SCPP_MT_WAIT': wait})
        assert (result.returncode, result.stdout, result.stderr) == expected, (wait, ordinal, result)


def qualify(stage, work, native):
    work.mkdir()
    sdk = Path(shutil.copytree(stage, work / 'relocated worker SDK', symlinks=True))
    app = work / 'consumer'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({
        'name': 'worker-values', 'entry': 'main.phs', 'sources': ['main.phs', 'inputs.phs'],
        'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    shutil.copyfile(FIXTURE / 'scalar_values.phs', app / 'main.phs')
    shutil.copyfile(FIXTURE / 'scalar_values_inputs.phs', app / 'inputs.phs')
    if native is not None:
        for wait in ('sleep', 'active'):
            verify(native, wait)

    launch = sdk / 'scpp'
    run(['php8.5', sdk / 'publish_text.php'])
    denial = run([launch, 'check', app], check=False)
    assert denial.returncode == 1 and b'Caller job value binding requires int' in denial.stderr, denial
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'retired worker sources')
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        program = Path(run([launch, 'build', *flags, app]).stdout.decode().strip())
        generated = app / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        archive, = map(Path, manifest['link_inputs'])
        assert archive.parent.name == pin, manifest
        linked = run(['readelf', '-d', program]).stdout
        assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', linked) == [b'libc.so.6'], linked
        for wait in ('sleep', 'active'):
            verify(program, wait)
    print(f'Fixed, repeated and caller-executed scalar snapshots passed with worker publication {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
