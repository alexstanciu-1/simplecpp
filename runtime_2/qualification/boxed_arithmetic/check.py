"""Compare installed boxed arithmetic and text addition with native preview."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess


HERE = Path(__file__).resolve().parent
TRACE = b'0:0.25|-68:74|81:1:1:0.75|M10:20|'
NUMERIC = (
    (0, TRACE + b'71', b''),
    (1, TRACE + b'R71', b'boxed_scalar_kind\n'),
    (1, TRACE + b'R71', b'division_by_zero\n'),
    (1, TRACE + b'R71', b'modulo_by_zero\n'),
)
TEXT = ((0, b'a counted text longer than inline storage\0heap-side suffix|changed|prefix\0tail', b''),)


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=15)


def verify(binary, cases):
    for count, expected in enumerate(cases):
        seen = run(binary, *(['arg'] * count))
        assert (seen.returncode, seen.stdout, seen.stderr) == expected, (count, seen)


def qualify(stage, work, native):
    work.mkdir()
    launcher = stage / 'scpp'
    for name, sources, cases in (
        ('php', ['numeric.phs', 'peer.phs'], NUMERIC),
        ('cpp', ['text.cpp'], TEXT),
        ('js', ['text.js'], TEXT),
    ):
        verify(native / ('native-' + name), cases)
        project = work / name
        project.mkdir()
        for source in sources:
            shutil.copyfile(HERE / source, project / source)
        (project / 'module.json').write_text(json.dumps({
            'name': 'boxed_' + name, 'entry': sources[0], 'general_api': True, 'sources': sources,
            'dependencies': {'runtime': {'modules': ['numeric']}},
        }))
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            build = run(launcher, 'build', *flags, project)
            assert (build.returncode, build.stderr) == (0, b''), build
            manifest_path = project / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
            manifest = json.loads(manifest_path.read_bytes())
            assert manifest['format'] == 'scpp-llvm-text-v1', manifest
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            verify(Path(build.stdout.decode().strip()), cases)

    denied = work / 'negative'
    denied.mkdir()
    (denied / 'module.json').write_text('{"name":"negative","sources":["main.phs"]}')
    for source in ('$x mixed=2; $y dynamic=3; $sum=$x+$y;', '$x mixed=2; $sum=$x+"text";',
                   '$x mixed=2; $power=$x**2.5;'):
        (denied / 'main.phs').write_text(source)
        rejected = run(launcher, 'check', denied)
        assert rejected.returncode == 1 and b'Boxed operators are unavailable' in rejected.stderr, rejected
    print('Boxed arithmetic and text addition match six native traces in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('stage', 'work', 'native'):
        parser.add_argument(name, type=Path)
    qualify(*(path.resolve() for path in vars(parser.parse_args()).values()))
