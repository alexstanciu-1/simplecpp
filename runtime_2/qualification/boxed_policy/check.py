"""Check the installed packed-history PHP boxed member and output policy."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess


HERE = Path(__file__).resolve().parent
PUBLISHED = HERE.parents[2] / 'compiler/tests/compiler_capabilities/standard_collections/boxed_policies.phs'
CASES = (
    ('published', PUBLISHED, (0, b'Array|Object|yes', b'')),
    ('member', HERE / 'member_main.phs', (0, b'3:4:6|read|19:19:5|key|rhs|17:9|key|key|rhs|caught|17', b'')),
    ('holder', HERE / 'holder.phs', (0, b'select|17:4', b'')),
    ('echo', HERE / 'echo.phs', (0, b'[null|false|true|0|Array|Object]', b'')),
    ('interpolation', HERE / 'interpolation.phs', (1, b'[null]|finally', b'boxed_missing_key\n')),
)


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=15)


def observe(program, expected):
    result = run(program)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


def qualify(stage, work, native):
    work.mkdir()
    for name, source, expected in CASES:
        if native is not None:
            observe(native / name, expected)
        project = work / name
        project.mkdir()
        sources = ['main.phs']
        shutil.copyfile(source, project / 'main.phs')
        if name == 'member':
            sources.append('effects.phs')
            shutil.copyfile(HERE / 'effects.phs', project / 'effects.phs')
        (project / 'module.json').write_text(json.dumps({
            'name': name, 'general_api': True, 'sources': sources,
        }))
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            build = run(stage / 'scpp', 'build', *flags, project)
            assert build.returncode == 0 and not build.stderr, build
            program = Path(build.stdout.decode().strip())
            generated = project / '.scpp' / mode / 'compiler' / 'generated'
            manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
            assert manifest['format'] == 'scpp-llvm-text-v1', manifest
            assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
            observe(program, expected)
    print('Published boxed policy and four focused witnesses passed in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, help='Directory containing all five native fixture executables')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
