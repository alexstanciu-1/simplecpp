"""Compare published inline-record worker cases with the native C++ reference."""
import argparse
import json
from pathlib import Path
import shutil
import sys

from check import FIXTURE, run

ROOT = FIXTURE.parents[2]
sys.path.insert(0, str(ROOT / 'compiler/tests'))
from mt_segments_native import MAIN, MIXED_BATCH, sources_for

CASES = (
    ('parallel_segments', 47),
    ('parallel_numeric', 18),
    ('point_relay', 1),
)
PROFILES = (('debug', []), ('release', ['--release']))


def fixture(app, name):
    app.mkdir()
    if name == 'point_relay':
        # Keep the published Point worker, its caller and relay unchanged.
        point_setup = MAIN.split('$out = dispatch', 1)[0]
        read_case = MAIN[MAIN.index('$r = read_batch'):]
        relay = MIXED_BATCH[MIXED_BATCH.index('function read_first'):MIXED_BATCH.index('function check_snapshots')]
        sources = {
            'main.phs': point_setup + '$fresh vector<int> = [1,2,3,4];\n' + read_case,
            'worker.phs': relay,
            'point.phs': sources_for('php')['point.phs'],
        }
        for filename, contents in sources.items():
            (app / filename).write_text(contents)
    else:
        directory = ROOT / 'compiler/tests/fixtures/lowered_ir' / name
        sources = sorted(source.name for source in directory.glob('*.phs'))
        for filename in sources:
            shutil.copyfile(directory / filename, app / filename)
    manifest = app / 'module.json'
    manifest.write_text(json.dumps({
        'name': name, 'entry': 'main.phs', 'sources': list(sources), 'general_api': True,
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    return manifest


def native_build(checkout, archive, clang, manifest, output):
    generated = output / 'generated'
    run(['php8.5', checkout / 'compiler/tools/lowered_ir.php', 'cpp', manifest, generated])
    units = sorted(generated.rglob('*.cpp'))
    assert units, generated
    program = output / 'program'
    run([clang, '-O1', '-std=c++23', '-stdlib=libc++', '-pthread',
         '-I', checkout / 'runtime/generated/public', *units,
         checkout / 'compiler/05_backend/emit_llvm/native/parallel.cpp', archive, '-o', program])
    return program


def installed_build(stage, app, pin, mode, flags):
    result = run([stage / 'scpp', 'build', app, *flags])
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), manifest
    pins = [Path(path).parent.name for path in manifest['link_inputs']
            if Path(path).parent.parent.name == 'worker-probe']
    assert pins == [pin], manifest
    return Path(result.stdout.decode().strip())


def transcript(program, arguments, wait):
    result = run([program, *arguments], check=False, env={'SCPP_MT_WAIT': wait})
    return result.returncode, result.stdout, result.stderr


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'relocated worker SDK', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached worker sources')

    comparisons = 0
    for name, count in CASES:
        app = work / name
        manifest = fixture(app, name)
        native = native_build(checkout, archive, clang, manifest, work / ('native-' + name))
        programs = {
            mode: installed_build(sdk, app, pin, mode, flags)
            for mode, flags in PROFILES
        }
        for wait in ('active', 'sleep'):
            for argc in range(count):
                arguments = ['arg'] * argc
                expected = transcript(native, arguments, wait)
                assert expected[0] in (0, 1), (name, wait, argc, expected)
                for mode, program in programs.items():
                    actual = transcript(program, arguments, wait)
                    assert actual == expected, (name, mode, wait, argc, expected, actual)
                    comparisons += 1
        print(f'{name}: {count} native outcomes matched in both profiles and wait policies', flush=True)
    print(f'{comparisons} installed comparisons passed with worker provider {pin}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, default=ROOT)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(),
            args.native_archive.resolve(), args.clang)
