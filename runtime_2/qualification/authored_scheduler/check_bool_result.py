"""Qualify direct Boolean completion on an installed cooperative SDK."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_manifest, installed_build, run


OUTCOMES = (b'F|R|C|false', b'F|R|C|true', b'F|R|replacement|C|true') * 2
FIRST = b'clock_nanosleep:0.001000000\n'
SECOND = b'clock_nanosleep:0.002000000\n'


def qualify(sdk, work):
    work.mkdir()
    project = work / 'bool-result'
    shutil.copytree(ROOT / 'bool_result', project)
    launcher = sdk / 'scpp'
    active = sdk / 'compiler/generated/private-cooperative/active'
    pin = active.read_text()
    generation = active.parent / pin.strip()
    receipt = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(receipt).hexdigest() == pin.strip()
    archive = generation / (json.loads(receipt)['archive'] + '.a')
    wait_probe = work / 'wait.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait_probe)

    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        native = installed_build(launcher, project, *flags)
        check_manifest(project, profile, archive, pin, sdk=sdk)
        for i, out in enumerate(OUTCOMES):
            completed = run(native, *(['mode'] * i), env={'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': 'real'})
            assert (completed.stdout, completed.stderr) == (out, FIRST + SECOND), (profile, i, completed)
        for fault, out, waits in (
            ('first', b'runtime_2 cooperative wait failed|C|true', FIRST),
            ('late', b'F|runtime_2 cooperative wait failed|C|true', FIRST + SECOND),
        ):
            completed = run(native, *(['mode'] * 3), env={'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': fault})
            assert (completed.stdout, completed.stderr) == (out, waits), (profile, fault, completed)

        unsupported = work / f'unsupported-{profile}'
        unsupported.mkdir()
        (unsupported / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs"]}\n')
        examples = (
            ('async function wrapped():result<bool> {return false;}', b'Unpublished async result'),
            ('async function optional():?bool {return false;}', b'Unpublished async result'),
            ('async function falseable():result_or_false<bool> {return false;}',
             b'Boolean payload overlaps the result sentinel. Use result<bool>'),
        )
        for example, diagnostic in examples:
            (unsupported / 'main.phs').write_text(example + '\n')
            denial = run(launcher, 'build', unsupported, *flags, expected=1)
            assert not denial.stdout and diagnostic in denial.stderr, denial
        print(profile, 'six Boolean results, two wait failures, three wrapper denials', pin.strip(), archive.stem)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve())
