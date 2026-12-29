"""Qualify installed binary64 power through the ordinary compiler and linker."""

import argparse
import json
from pathlib import Path
import shutil

from check import build, make_project, run


HERE = Path(__file__).resolve().parent
CASES = (
    ([], (0, b'2|0.0625|3|LI-1|1|-1|-0|nan|-inf|W9', b'')),
    (['fail'], (1, b'LR|retained:7', b'division_by_zero\n')),
    (['fail', 'compound'], (1, b'I|retained:0', b'division_by_zero\n')),
)


def observe(executable, args, expected):
    result = run(executable, *args)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


def build_with_math(launcher, project, mode, expected, archive=None):
    executable = build(launcher, project, mode)
    generated = project / '.scpp' / mode / 'compiler' / 'generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert manifest.get('runtime_numeric_power_math', False) == expected, manifest
    assert (b'[libm.so.6]' in run('readelf', '-d', executable).stdout) == expected
    if archive is not None:
        assert str(archive) in manifest['link_inputs'], manifest
        assert not any('declare double @pow(' in path.read_text() for path in generated.glob('llvm-*.ll'))
    elif expected:
        assert any('declare double @pow(double, double)' in path.read_text() for path in generated.glob('llvm-*.ll'))
    return executable


def detach(launcher, work):
    provider = make_project(work, 'power_provider', '''
export function detached_power(int $base, int $exponent): int { return (int)(((float)$base) ** $exponent); }
''', [])
    manifest = provider / 'module.json'
    manifest.write_text(json.dumps(json.loads(manifest.read_text()) | {'kind': 'library'}))
    published = run(launcher, 'build', provider)
    assert published.returncode == 0 and not published.stderr, published
    package = Path(shutil.copytree(Path(published.stdout.decode().strip()), work / 'detached-power'))
    generation = package / json.loads((package / 'module.json').read_text())['publication']
    interface = json.loads((generation / 'interface.json').read_text())
    assert 'binary64-power' in interface['services'], interface
    archives = [generation / (digest + '.a') for digest in interface['archives']]
    power_archive = [archive for archive in archives if b' U pow' in run('nm', '-u', archive).stdout]
    assert len(power_archive) == 1, archives
    provider.rename(work / 'parked-power-provider')
    return package, power_archive[0]


def qualify(launcher, work, native):
    work.mkdir()
    power = make_project(work, 'power', (HERE / 'power.phs').read_text(), ['numeric'])
    plain = make_project(work, 'plain',
                         'echo stable_hash_string_u64("A\\0B"), "|", 2 ** 7;', ['numeric'])
    if native:
        for arguments, expected in CASES:
            observe(native, arguments, expected)

    package, archive = detach(launcher, work)
    client = make_project(work, 'archive_power', 'echo detached_power(-1, 9007199254740993);', [])
    metadata = client / 'module.json'
    metadata.write_text(json.dumps(json.loads(metadata.read_text()) | {
        'dependencies': {'power_provider': {'path': str(package)}},
    }))

    for mode in ('debug', 'release'):
        executable = build_with_math(launcher, power, mode, True)
        for arguments, expected in CASES:
            observe(executable, arguments, expected)
        observe(build_with_math(launcher, plain, mode, False), [], (0, b'18087187388830272498|128', b''))
        observe(build_with_math(launcher, client, mode, True, archive), [], (0, b'-1', b''))
        print(f'{mode} installed binary64 power, rollback, and detached link verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, help='Native preview executable of power.phs')
    args = parser.parse_args()
    qualify(args.stage.resolve() / 'scpp', args.work.resolve(), args.native.resolve() if args.native else None)
