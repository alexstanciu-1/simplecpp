"""Replay the published numeric scalar and opaque word cases through the installed launcher."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[3]
sys.path[:0] = [str(ROOT / 'compiler/tests/compiler_capabilities/standard_collections'),
                str(ROOT / 'compiler/tests')]
from numeric import A, B, OPAQUE, arithmetic
from lowered_ir_numeric import verify_numeric


def run(*command):
    return subprocess.run(command, capture_output=True, timeout=15)


def make_project(work, name, source, modules):
    path = work / name
    path.mkdir()
    (path / 'main.phs').write_text(source)
    (path / 'module.json').write_text(json.dumps({
        'name': name, 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': modules}},
    }))
    return path


def build(launcher, project, mode):
    flags = ('--release',) if mode == 'release' else ()
    result = run(launcher, 'build', *flags, project)
    assert result.returncode == 0 and not result.stderr, result
    generated = project / '.scpp' / mode / 'compiler' / 'generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert not list(generated.glob('*.cpp')), generated
    program = Path(result.stdout.decode().strip())
    linked = run('readelf', '-d', program)
    assert linked.returncode == 0 and b'[libc.so.6]' in linked.stdout, linked
    assert b'[libc++.so' not in linked.stdout and b'[libstdc++.so' not in linked.stdout, linked
    return program


def qualify(launcher, work, native_opaque):
    work.mkdir()
    numeric = work / 'numeric'
    shutil.copytree(ROOT / 'compiler/tests/fixtures/lowered_ir/numeric_module', numeric)
    widths = make_project(work, 'widths', arithmetic(), ['numeric'])
    opaque = make_project(work, 'opaque', OPAQUE, ['numeric'])
    text_keys = make_project(work, 'text_keys', '$m hash<int,string> = ["named" => 17]; echo $m["named"];', [])
    expected = f'{B}:{B};{A}:{B};{A}'.encode()
    if native_opaque is not None:
        control = run(native_opaque)
        assert (control.returncode, control.stdout, control.stderr) == (0, expected, b''), control
    for mode in ('debug', 'release'):
        verify_numeric(build(launcher, numeric, mode), numeric, mode)
        for app, stdout in ((widths, b'widths'), (opaque, expected), (text_keys, b'17')):
            result = run(build(launcher, app, mode))
            assert (result.returncode, result.stdout, result.stderr) == (0, stdout, b''), result
    for app, diagnostic in (
        (make_project(work, 'no_numeric', arithmetic(), []), b'requires module runtime-numeric'),
        (make_project(work, 'opaque_add', OPAQUE + 'echo $a + $b;', ['numeric']),
         b'Unsupported binary operands or operator'),
        (make_project(work, 'opaque_integer', OPAQUE + '''
function needs_integer<T>(T $x):int where T:Integer { return (int)$x; }
echo needs_integer<uint64>($a);
''', ['numeric']), b'must satisfy Integer: uint64'),
    ):
        result = run(launcher, 'check', app)
        assert result.returncode == 1 and diagnostic in result.stderr, result
    print('Numeric fixture, five narrow widths and opaque uint64 storage passed in Debug and Release.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-opaque', type=Path)
    args = parser.parse_args()
    native = args.native_opaque.resolve() if args.native_opaque else None
    qualify(args.stage.resolve() / 'scpp', args.work.resolve(), native)
