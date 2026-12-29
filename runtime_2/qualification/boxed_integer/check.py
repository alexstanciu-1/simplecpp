"""Compare installed boxed integer operators with native and qualify archive admission."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess


HERE = Path(__file__).resolve().parent
FIXTURE = HERE.parents[2] / 'compiler/tests/fixtures/lowered_ir/boxed_integer_operators/main.phs'
EXPECTED = (
    (0, b'RLR28:LR2:275281-8:275281-8', b''),
    *((1, b'LR', b'boxed_scalar_kind\n'),) * 2,
    *((1, b'LR', b'shift_count_out_of_range\n'),) * 4,
    *((1, b'L', b'boxed_expected_integer\n'),) * 2,
)
PEERS = ((0, b'3:3:5:B3:16|R-2', b''), (1, b'3:3:5:B3:16|R71', b'shift_count_out_of_range\n'))
SERVICE = 'boxed-integer-complement-v1'


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=15)


def successful_path(result):
    assert result.returncode == 0 and not result.stderr, result
    return Path(result.stdout.decode().strip())


def project(work, name, source, **config):
    app = work / name
    app.mkdir()
    (app / 'main.phs').write_text(source)
    (app / 'module.json').write_text(json.dumps({
        'name': name, 'general_api': True, 'sources': ['main.phs'], **config,
    }))
    return app


def observe(program, expected):
    for count, result in enumerate(expected):
        seen = run(program, *(['arg'] * count))
        assert (seen.returncode, seen.stdout, seen.stderr) == result, (count, seen)


def qualify(stage, previous, work, native, native_peers):
    work.mkdir()
    observe(native, EXPECTED)
    observe(native_peers, PEERS)
    launcher = stage / 'scpp'
    published = project(work, 'boxed_integer', FIXTURE.read_text())
    peers = project(work, 'boxed_peers', (HERE / 'peers.phs').read_text(),
                    dependencies={'runtime': {'modules': ['numeric']}})
    provider = project(work, 'boxed_unary', 'export function invert_word(mixed $word): int { return ~$word; }\n',
                       kind='library')
    package = successful_path(run(launcher, 'build', provider))
    detached = work / 'detached'
    shutil.copytree(package, detached)
    provider.rename(work / 'retired-source')
    pin = json.loads((detached / 'module.json').read_text())['publication']
    header = json.loads((detached / pin / 'interface.json').read_text())
    assert SERVICE in header['services'], header
    archive = detached / pin / (header['archives'][0] + '.a')
    assert archive.is_file(), archive
    consumer = project(work, 'unary_consumer', '''
$value mixed = 7;
$invalid mixed = false;
$prior = invert_word($value);
try { $prior = invert_word($invalid); }
finally { echo $prior; }
''', dependencies={'boxed_unary': {'path': str(detached)}})
    denied = run(previous / 'scpp', 'build', consumer)
    assert denied.returncode == 1 and SERVICE.encode() in denied.stderr, denied
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        for app, cases, links in (
            (published, EXPECTED, []), (peers, PEERS, []),
            (consumer, ((1, b'-8', b'boxed_expected_integer\n'),), header['archives']),
        ):
            program = successful_path(run(launcher, 'build', *flags, app))
            manifest_path = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
            manifest = json.loads(manifest_path.read_bytes())
            assert manifest['format'] == 'scpp-llvm-text-v1', manifest
            actual = [Path(path).stem for path in manifest['link_inputs']]
            assert set(links) <= set(actual), manifest
            if links:
                assert str(archive) in manifest['link_inputs'], manifest
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            observe(program, cases)
    print(f'11 native cases in Debug and Release. Detached complement service verified at {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('stage', 'previous', 'work', 'native', 'native_peers'):
        parser.add_argument(name, type=Path)
    qualify(*(path.resolve() for path in vars(parser.parse_args()).values()))
