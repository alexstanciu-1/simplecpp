"""Qualify retained field receivers during direct cooperative suspension."""

import argparse
import hashlib
import json
from pathlib import Path
import runpy
import shutil

from check_installed import REPO, ROOT, check_manifest, installed_build, run


CAPABILITIES = REPO / 'compiler/tests/compiler_capabilities'
FIRST = b'clock_nanosleep:0.001000000\n'
SECOND = b'clock_nanosleep:0.002000000\n'
OLD_TEXT = b'DA=heap-backed original field|'
TEXT_TAIL = b'true|replacement|true|DB=replacement|'
OWNER_START = b'N2|N3|N1|S|'
OWNER_TAIL = b'true|2|true|D2=2|'
WAIT_FAILURE = b'runtime_2 cooperative wait failed|'
NORMAL = (
    b'S|R|DA=a heap-backed delivered string with counted\0tail|' + TEXT_TAIL,
    b'S|R|' + OLD_TEXT + b'producer failed|' + TEXT_TAIL,
    OWNER_START + b'R|Y|D1=3|' + OWNER_TAIL,
    OWNER_START + b'R|N9|D1=9|' + OWNER_TAIL,
    OWNER_START + b'R|D1=1|producer failed|' + OWNER_TAIL,
)


def qualify(sdk, work):
    work.mkdir()
    project = work / 'fields'
    shutil.copytree(ROOT / 'field_stores', project)
    frozen = work / 'managed_field_writes'
    frozen.mkdir()
    spec = runpy.run_path(str(CAPABILITIES / 'run.py'))
    spec['stage_fixture']('managed_field_writes', frozen)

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
    verifier = shutil.which('opt-18')
    assert verifier, 'Expected opt-18 to check resumed field addressing'

    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        native = installed_build(launcher, project, *flags)
        original = installed_build(launcher, frozen, *flags)
        check_manifest(project, profile, archive, pin, sdk=sdk)
        generated = frozen / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert manifest['format'] == 'scpp-llvm-text-v1' and manifest['private_cooperative_pin'] == pin
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        assert not any(manifest['adapters'].values()) and str(archive) in manifest['link_inputs']
        for original_unit in generated.glob('*.ll'):
            run(verifier, '-passes=verify', '-disable-output', original_unit)

        cases = [(0, 0, spec['SUCCESS_OUTPUT']['managed_field_writes'], b'')]
        cases.extend((i, 1, out, err) for i, out, err in spec['RUNTIME_FAILURES']['managed_field_writes'])
        for i, status, stdout, stderr in cases:
            completed = run(original, *(['mode'] * i), expected=status)
            assert (completed.stdout, completed.stderr) == (stdout, stderr), (profile, i, completed)
        for i, out in enumerate(NORMAL):
            completed = run(native, *(['mode'] * i), env={'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': 'real'})
            assert (completed.stdout, completed.stderr) == (out, FIRST + SECOND), (profile, i, completed)
        for i, fault, waits, out in (
            (0, 'first', FIRST, b'S|' + WAIT_FAILURE + b'false|replacement|false|' + OLD_TEXT + b'DB=replacement|'),
            (0, 'late', FIRST + SECOND, b'S|R|' + OLD_TEXT + WAIT_FAILURE + TEXT_TAIL),
            (2, 'first', FIRST, OWNER_START + WAIT_FAILURE + b'false|2|false|D1=1|D2=2|'),
            (2, 'late', FIRST + SECOND, OWNER_START + b'R|D1=1|' + WAIT_FAILURE + OWNER_TAIL),
        ):
            completed = run(native, *(['mode'] * i), env={'LD_PRELOAD': str(wait_probe), 'SCPP_WAIT_MODE': fault})
            assert (completed.stdout, completed.stderr) == (out, waits), (profile, i, fault, completed)

        unsupported = work / f'unsupported-{profile}'
        unsupported.mkdir()
        (unsupported / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs"]}\n')
        examples = (
            '''class Item { public int $n = 1; }
async function word():int {return 1;}
async function write(Item $target):void { $target->n = await word(); }''',
            '''struct Item { public ?string $label = null; }
async function text():string {return "hello";}
async function write():void { $item unique<Item> = new Item(); $item->label = await text(); }''',
        )
        for example in examples:
            (unsupported / 'main.phs').write_text(example + '\n')
            denial = run(launcher, 'build', unsupported, *flags, expected=1)
            assert not denial.stdout and b'This compiler version does not support an awaited value assigned directly to' in denial.stderr, denial
        print(profile, 'full frozen fixture, five lifetime controls, four host wait failures and two outside-shape denials',
              pin.strip(), archive.stem)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve())
