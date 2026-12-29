"""Qualify the installed compact string/boolean result, including denied acquisitions."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from rollback import compile_probe, run as inject


HEAP = b'A heap-backed text payload.\0end'
STATES = (
    b'Ffalse|true|false|false|false|prior|falsey\n'
    b'Ffalse|false|true|true|false|prior|truthy\n'
    b'Ftrue|false|false||true||falsey\n'
    + b''.join(b'Ftrue|false|false|' + text + b'|true|' + text + b'|truthy\n'
               for text in (b'a\0b', b'1234567890123456789012', b'12345678901234567890123', HEAP))
)


def run(*args, expected=0, **options):
    child = subprocess.run(args, capture_output=True, timeout=20, **options)
    assert child.returncode == expected, child
    return child


def application(work, name, source):
    project = work / name
    project.mkdir()
    manifest = dict(name=name, sources=['main.phs', 'provider.phs'])
    (project / 'module.json').write_text(json.dumps(manifest) + '\n')
    shutil.copyfile(HERE / source, project / 'main.phs')
    shutil.copyfile(HERE / 'provider.phs', project / 'provider.phs')
    return project


def qualify(stage, work, native):
    work.mkdir()
    launcher = stage / 'scpp'
    states = application(work, 'states', 'main.phs')
    rollback = application(work, 'rollback', 'rollback.phs')
    environment = os.environ | {'ASAN_OPTIONS': 'halt_on_error=1:detect_leaks=0'}

    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        for project, output in [(states, STATES), (rollback, HEAP)]:
            built = run(launcher, 'build', project, *flags)
            assert not built.stderr, built
            executable = Path(os.fsdecode(built.stdout.strip()))
            observed = run(executable)
            assert (observed.stdout, observed.stderr) == (output, b''), observed
            generated = project / f'.scpp/{profile}/compiler/generated'
            manifest = json.loads((generated / 'llvm-manifest.json').read_text())
            assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), manifest
            assert not any(manifest['adapters'].values()), manifest
            for source in ('main.phs', 'provider.phs'):
                unit = generated / manifest['sources'][f'{project.name}/{source}']
                ir = unit.read_text()
                assert '%ir_bool_text = type { [3 x i64] }' in ir, unit
                assert 'getelementptr i8, ptr %slot, i64 23' in ir, unit
                assert 'icmp ne i8 %state, 254' in ir and 'icmp ne i8 %state, 255' in ir, unit
                assert not run('opt-18', '-passes=verify', '-disable-output', unit).stderr

        state_probe = work / f'states-probe-{profile}'
        state_probe.mkdir()
        (state_probe / 'gen').symlink_to(states / f'.scpp/{profile}/compiler/generated', target_is_directory=True)
        executable = compile_probe(state_probe, state_probe, True)
        # Each of the two heap rows acquires for the produced string, take and scalar cast.
        # Both sentinels and every inline row are allocation-free.
        assert inject(executable, 0, environment) == (6, STATES)

        probe = work / f'probe-{profile}'
        probe.mkdir()
        (probe / 'gen').symlink_to(rollback / f'.scpp/{profile}/compiler/generated', target_is_directory=True)
        executable = compile_probe(probe, probe, True)
        assert inject(executable, 0, environment) == (2, HEAP)
        for failure in (1, 2):
            assert inject(executable, failure, environment)[1] == b'old'
        print(f'{profile}: creation and take each acquire one block. Both denials preserve the old text and release every owner.')

    (states / 'main.phs').write_text('$value=select_text(0); echo $value ?? "fallback";\n')
    failure = run(launcher, 'check', states, expected=1)
    assert b'Coalescing requires' in failure.stderr, failure

    if native is not None:
        observed = run(native)
        assert (observed.stdout, observed.stderr) == (STATES, b''), observed
    print('Compact string boolean results passed in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
