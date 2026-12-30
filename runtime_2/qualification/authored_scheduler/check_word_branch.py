"""Qualify direct integer awaits in short-circuit branch predicates."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil

from check_installed import REPO, ROOT, check_manifest, installed_build, run


OUTCOMES = (b'L|R|F|17', b'L|F|99', b'L|left failed|F|17', b'L|R|right failed|F|17', b'L|R|F|99', b'L|F|17')
FIRST = b'clock_nanosleep:0.001000000\n'
SECOND = b'clock_nanosleep:0.002000000\n'
ORIGINAL_TRACE = b'DDDCDFGDDDFGDDX'


def qualify(sdk, work):
    work.mkdir()
    project = work / 'word-branch'
    shutil.copytree(ROOT / 'word_branch', project)

    original = work / 'original-owner'
    original.mkdir()
    shutil.copyfile(project / 'module.json', original / 'module.json')
    source = (REPO / 'compiler/tests/compiler_capabilities/managed_field_writes.phs').read_text()
    start, stop = source.index('struct AsyncOwned {'), source.index('$first ManagedField =')
    (original / 'producer.phs').write_text(source[start:stop])
    (original / 'main.phs').write_text('return await check_async_owner_inputs();\n')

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
            waits = FIRST + SECOND if i in (0, 3, 4) else FIRST
            assert (completed.stdout, completed.stderr) == (out, waits), (profile, i, completed)
        original_product = installed_build(launcher, original, *flags)
        check_manifest(original, profile, archive, pin, sdk=sdk)
        completed = run(original_product)
        assert (completed.stdout, completed.stderr) == (ORIGINAL_TRACE, b''), (profile, completed)

        unsupported = work / f'unsupported-{profile}'
        unsupported.mkdir()
        (unsupported / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs"]}\n')
        examples = (
            'async function word():int {return 1;} async function test():void {echo await word() !== 1;}',
            'async function word():int {return 1;} async function test(int $n):void {if (await word() !== $n) {echo "yes";}}',
            'async function word():bool {return true;} async function test():void {if (await word() !== 1) {echo "yes";}}',
        )
        for example in examples:
            (unsupported / 'main.phs').write_text(example + '\n')
            denial = run(launcher, 'build', unsupported, *flags, expected=1)
            assert not denial.stdout and b'This compiler version does not support await in this expression' in denial.stderr, denial
        print(profile, 'six traces, original owner-input block, and three outside-shape denials', pin.strip(), archive.stem)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve())
