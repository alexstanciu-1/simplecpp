"""Replay published boxed equality on native preview and the selected Runtime 2 SDK."""
import argparse
import json
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[2] / 'compiler/tests/compiler_capabilities/standard_collections'))
from boxed_operations import equality_matrix


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=30)


class Client:
    def __init__(self, path, work, name):
        self.path = path
        self.work = work / name
        self.native = name == 'native'
        self.name = name
        self.work.mkdir()

    def build(self, label, source, suffix='phs', modules=()):
        app = self.work / label
        app.mkdir()
        (app / f'main.{suffix}').write_text(source)
        (app / 'module.json').write_text(json.dumps({
            'name': label, 'sources': [f'main.{suffix}'], 'general_api': True,
            'dependencies': {'runtime': {'modules': list(modules)}},
        }))
        directory = app / 'oracle'
        (directory / 'bin').mkdir(parents=True)
        executable = directory / 'bin/program'
        if self.native:
            facts = self.path / 'build/clang/native-layout/facts.json'
            bundle = app / 'native'
            emitted = run('php8.5', self.path / 'compiler/main.php', 'project', app, facts, bundle,
                          '--native-reference', '--ir-cpp')
            assert emitted.returncode == 0, emitted
            manifest = json.loads((bundle / 'manifest.json').read_text())
            headers = self.path / 'runtime/generated'
            built = run('clang++-18', '-O1', '-std=c++23', '-stdlib=libc++',
                        '-I', headers / 'public', '-I', headers / 'private',
                        *(bundle / p for p in manifest['translation_units']), *manifest['link_inputs'],
                        '-o', executable)
            assert built.returncode == 0, built
        else:
            flags = ('--release',) if self.name == 'release' else ()
            built = run(self.path / 'scpp', 'build', app, *flags)
            assert (built.returncode, built.stderr) == (0, b''), built
            executable.symlink_to(Path(built.stdout.decode().strip()))
            bundle = app / '.scpp' / self.name / 'compiler/generated'
            manifest = json.loads((bundle / 'llvm-manifest.json').read_text())
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
            assert not any(manifest['adapters'].values()) and not list(bundle.rglob('*.cpp'))
        return directory, None, None


def replay_incremental(client, label, suffix, source):
    app = client.work / label
    path = app / f'main.{suffix}'
    flags = ('--release',) if client.name == 'release' else ()
    path.write_text(source.replace('==$y' if suffix == 'phs' else '==y', '==2'))
    rejected = run(client.path / 'scpp', 'build', app, *flags)
    assert rejected.returncode == 1 and b'Boxed operators are unavailable' in rejected.stderr, rejected
    edited = source.replace('==', '!=')
    path.write_text(edited)
    recovered = run(client.path / 'scpp', 'build', app, *flags)
    assert recovered.returncode == 0, recovered
    fresh, _, _ = client.build(label + '-fresh', edited, suffix)
    for binary in (Path(recovered.stdout.decode().strip()), fresh / 'bin/program'):
        result = run(binary)
        assert (result.returncode, result.stdout, result.stderr) == (5, b'', b''), result


def verify(client):
    equality_matrix(client)
    out, _, _ = client.build('edges', (HERE / 'main.phs').read_text())
    for count, expected in enumerate([
        (0, b'Rtrue', b''),
        (1, b'RIItrue', b'boxed_scalar_kind\n'),
        (1, b'RIItrue', b'boxed_scalar_kind\n'),
    ]):
        observed = run(out / 'bin/program', *(['x'] * count))
        assert (observed.returncode, observed.stdout, observed.stderr) == expected, (client.name, observed)
    for suffix, declarations, expression in [
        ('phs', '$x mixed=2; $y mixed=2.0; $a dynamic=3; $b dynamic=1;', '$x==$y && $a!=$b'),
        ('cpp', 'mixed x=2; mixed y=2.0; dynamic a=3; dynamic b=1;', 'x==y && a!=b'),
        ('js', 'let x:mixed=2; let y:mixed=2.0; let a:dynamic=3; let b:dynamic=1;', 'x==y && a!=b'),
    ]:
        label = 'flavor-' + suffix
        source = declarations + f' if ({expression}) {{ return 0; }} return 5;'
        out, _, _ = client.build(label, source, suffix)
        built = run(out / 'bin/program')
        assert (built.returncode, built.stdout, built.stderr) == (0, b'', b''), (client.name, built)
        if not client.native:
            replay_incremental(client, label, suffix, source)
    print(f'{client.name}: 144 published pairs, 3 edge cases and 3 source flavors.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path, help='native preview checkout with build/clang and generated runtime headers')
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    args.work.mkdir()
    for path, name in [(args.preview, 'native'), (args.stage, 'debug'), (args.stage, 'release')]:
        verify(Client(path.resolve(), args.work.resolve(), name))
