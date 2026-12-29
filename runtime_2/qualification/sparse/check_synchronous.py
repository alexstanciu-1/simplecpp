"""Check ordinary synchronous foreach through the installed sparse source provider."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import sys

from check import HERE, invoke
from check_cursor import function, verify_ir
from check_detached import build
from check_installed import installed, replaced, verify_links

sys.path.insert(0, str(HERE.parent))
import rollback

EXPECTED = (
    (0, b'MD[1:11]D[5:15]DP|88H', b''),
    (0, b'[0:10]MD[1:88]DLH', b''),
    (0, b'[0:10]MDLH', b''),
    (1, b'[10]DDF10H', b'integer_cast_out_of_range\n'),
    (0, b'[0:10]DLH', b''),
    (0, b'[0:10]RDLH', b''),
    (0, b'M[0:10]D[1:88]DCH', b''),
    (0, b'M[0:10]DCH', b''),
    (0, b'R[0:10]DCH', b''),
)
PROFILES = (('debug', ()), ('release', ('--release',)))


def observe(program, outcomes=EXPECTED):
    for count, expected in enumerate(outcomes):
        run = invoke(program, *(['mode'] * count))
        assert (run.returncode, run.stdout, run.stderr) == expected, (count, run)


def check_artifacts(stage, generated, pin):
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['private_sparse_cursor_pin'] == pin, receipt
    verify_links(stage, receipt)
    ir = {}
    for key in ('synchronous_sparse/main.phs', 'synchronous_sparse/walk.phs', f'runtime-sparse-cursor/{pin}/table.phs'):
        filename = receipt['sources'][key]
        content = (generated / filename).read_bytes()
        assert hashlib.sha256(content).hexdigest() == receipt['artifacts'][filename], key
        ir[key] = content.decode()
    walk = ir['synchronous_sparse/walk.phs']
    for name in ('print_snapshot', 'print_live', 'print_const', 'checked_live'):
        sparse = function(walk, '@fn_' + name)
        selection, read = sparse.split('_next_live(', 1)
        bounds = read.split('_value_at(', 1)[0]
        assert 'icmp slt i64' in selection, name
        assert 'icmp sgt i64' in bounds and bounds.count('icmp sle i64') == 2, name
        assert '_iteration_capacity(' in bounds, name
        assert ('_key_at(' in bounds) == (name != 'checked_live'), name
        assert 'cursor.' not in sparse, name
    verify_ir(walk, ir[f'runtime-sparse-cursor/{pin}/table.phs'], kinds=())


def check_allocations(app, generated, work, provider_units=()):
    link = app / 'gen'
    link.symlink_to(generated)
    environment = dict(os.environ, ASAN_OPTIONS='halt_on_error=1:detect_leaks=0')
    try:
        for mode, option in ((0, None), (1, 'live')):
            audit = work / ('faults-' + str(mode))
            audit.mkdir(parents=True)
            observed = rollback.compile_probe(app, audit, True, provider_units=provider_units, subject_argument=option)
            count, output = rollback.run(observed, 0, environment)
            assert output == EXPECTED[mode][1] and count > 0, (mode, count, output)
            for ordinal in range(1, count + 1):
                reached, _ = rollback.run(observed, ordinal, environment)
                assert reached == ordinal, (ordinal, reached)
            print(f'case {mode}: {count} allocation denials with zero outstanding allocations')
    finally:
        link.unlink()


def verify(stage, work, natives, sanitize):
    provider, pin = installed(stage)
    app = work / 'app'
    shutil.copytree(HERE / 'synchronous', app)
    (app / 'module.json').write_text(json.dumps({
        'name': 'synchronous_sparse', 'general_api': True, 'sources': ['main.phs', 'walk.phs'],
        'dependencies': {'runtime': {'modules': ['numeric', 'sparse-cursor']}},
    }))
    for native in natives:
        observe(native)

    saved = {}
    for mode, flags in PROFILES:
        program = build(stage, app, flags)
        observe(program)
        generated = app / '.scpp' / mode / 'compiler/generated'
        check_artifacts(stage, generated, pin)
        libraries = invoke('readelf', '-d', program)
        assert libraries.returncode == 0
        assert libraries.stdout.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries.stdout
        manifest = generated / 'llvm-manifest.json'
        saved[mode] = (program, program.read_bytes(), manifest, manifest.read_bytes())
        if sanitize:
            check_allocations(app, generated, work / mode)
        print(f'{mode}: {len(EXPECTED)} ordinary sparse outcomes matched at {pin}', flush=True)

    source = provider.parent / pin / 'table.phs'
    with replaced(source, source.read_bytes() + b'\n// edited outside publication\n'):
        for mode, flags in PROFILES:
            result = invoke(stage / 'scpp', 'build', app, *flags)
            assert result.returncode == 1 and b'Damaged Runtime 2 sparse cursor source' in result.stderr, result
            program, binary, manifest, receipt = saved[mode]
            assert program.read_bytes() == binary and manifest.read_bytes() == receipt, mode
            observe(program)

    walk = app / 'walk.phs'
    original = walk.read_bytes()
    fresh = work / 'fresh'
    shutil.copytree(app, fresh, ignore=shutil.ignore_patterns('.scpp', 'build'))
    for statement in (b'$view->iteration_capacity();', b'$view->remove(0);'):
        edited = original.replace(b'foreach ($view', statement + b'\n        foreach ($view')
        with replaced(walk, edited):
            for mode, flags in PROFILES:
                result = invoke(stage / 'scpp', 'build', app, *flags)
                assert result.returncode == 1 and b'Cannot write through read-only reference: view' in result.stderr, result
                program, binary, manifest, receipt = saved[mode]
                assert program.read_bytes() == binary and manifest.read_bytes() == receipt, mode
                observe(program)
    with replaced(walk, original.replace(b'echo "D";', b'echo "E";')):
        edited = tuple((code, out.replace(b'D', b'E'), err) for code, out, err in EXPECTED)
        observe(build(stage, app), edited)
    for mode, flags in PROFILES:
        program = build(stage, app, flags)
        observe(program)
        observe(build(stage, fresh, flags))
        check_artifacts(stage, app / '.scpp' / mode / 'compiler/generated', pin)
    print('Provider damage preserved both warm products. Source edits and clean recovery matched.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), [p.resolve() for p in args.native], args.sanitize)
