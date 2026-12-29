"""Exercise compact text and Boolean results through the installed cooperative scheduler."""

import argparse
import json
from pathlib import Path
import shutil

from check import HERE, run


PRIOR = b'prior heap-backed destination string'
OUTCOMES = (
    b'F|false|true|false|' + PRIOR,
    b'F|true|false|false|' + PRIOR,
    b'F|false|false|true|' + b'A\0B' * 24,
    b'F|replacement|' + PRIOR,
)


def observe(program):
    for mode, expected in enumerate(OUTCOMES):
        result = run(program, *(['mode'] * mode))
        assert (result.stdout, result.stderr) == (expected, b''), result


def verify(sdk, work, native):
    work.mkdir()
    sources = ['main.phs', 'producer.phs']
    for source, fixture in zip(sources, ('async_main.phs', 'async_provider.phs'), strict=True):
        shutil.copyfile(HERE / fixture, work / source)
    (work / 'module.json').write_text(json.dumps({'name': 'async-bool-text', 'sources': sources}))
    pin = (sdk / 'compiler/generated/private-cooperative/active').read_text()
    if native is not None:
        observe(native)
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        built = run(sdk / 'scpp', 'build', work, *flags)
        assert not built.stderr, built
        observe(Path(built.stdout.decode().strip()))
        generated = work / f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert manifest['private_cooperative_pin'] == pin
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values())
        for source in sources:
            unit = generated / manifest['sources'][f'async-bool-text/{source}']
            assert '%ir_bool_text = type { [3 x i64] }' in unit.read_text()
            run('opt-18', '-passes=verify', '-disable-output', unit)
        print(f'{mode}: both sentinels, heap delivery, and replacement after suspension passed.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
