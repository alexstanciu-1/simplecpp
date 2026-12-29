"""Check physical scalar vector grants and named workers with multiple grants."""

import argparse
import json
from pathlib import Path
import shutil

from check import FIXTURE, run


NAMED = ((0, b'1|truetruetrue|truefalsetrue', b''),)
SCALARS = (
    (0, b'1:7:17|falsetruefalse|truefalsetrue|-27:17:-33|255', b''),
    (1, b'91:92:93|falsefalsefalse|truetruetrue|-1024:17:-33|255', b'Overlapping read and write segments\n'),
    (0, b'2:1:2|truetruetrue|falsefalsefalse|-1024:17:-33|255', b''),
)


def verify(binary, cases):
    for wait in ('active', 'sleep'):
        for mode, expected in enumerate(cases):
            seen = run([binary, *(['arg'] * mode)], env={'SCPP_MT_WAIT': wait}, check=False)
            assert (seen.returncode, seen.stdout, seen.stderr) == expected, (wait, mode, seen)


def qualify(stage, work, native):
    work.mkdir()
    sdk = Path(shutil.copytree(stage, work / 'relocated worker SDK', symlinks=True))
    if native is not None:
        verify(native, NAMED)
    launcher = sdk / 'scpp'
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'retired worker sources')
    for name, cases in [('vector_named_grants', NAMED), ('scalar_vector_grants', SCALARS)]:
        app = work / name
        app.mkdir()
        (app / 'module.json').write_text(json.dumps({
            'name': name, 'entry': 'main.phs', 'sources': ['main.phs', 'worker.phs'],
            'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}},
        }))
        shutil.copyfile(FIXTURE / (name + '.phs'), app / 'main.phs')
        shutil.copyfile(FIXTURE / 'scalar_vector_workers.phs', app / 'worker.phs')
        for mode, flags in [('debug', []), ('release', ['--release'])]:
            binary = Path(run([launcher, 'build', *flags, app]).stdout.decode().strip())
            generated = app / '.scpp' / mode / 'compiler/generated'
            manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            archives = manifest['link_inputs']
            workers = [Path(path).parent.name for path in archives if Path(path).parent.parent.name == 'worker-probe']
            assert workers == [pin], manifest
            ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
            assert ('@submit.segment.batch.' in ir) == (cases == SCALARS), name
            verify(binary, cases)
    print(f'Vector grants verified in both modes and wait policies with {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
