"""Qualify checked boxed Boolean extraction and the published conversion prefix."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import sys

here = Path(__file__).resolve().parent
repo = here.parents[2]
sys.path.insert(0, str(repo/'compiler/tests/compiler_capabilities/standard_collections'))
from boxed_conversions import program

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('previous', type=Path, help='packed-history SDK before Boolean extraction')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path, help='native preview executable of boolean.phs')
parser.add_argument('native_prefix', type=Path, help='native preview executable of the generated conversion prefix')
args = parser.parse_args()
stage, previous, work = (getattr(args, name).resolve() for name in ('stage', 'previous', 'work'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')


def project(name, source, modules=()):
    app = work/name
    app.mkdir()
    manifest = {'name':name, 'sources':['main.phs'], 'general_api':True,
                'dependencies':{'runtime':{'modules':list(modules)}}}
    (app/'module.json').write_text(json.dumps(manifest))
    (app/'main.phs').write_text(source)
    return app


def run(*command):
    result = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=15)
    return result.returncode, result.stdout, result.stderr


boolean = project('checked_boxed_bool', (here/'boolean.phs').read_text())
full_source = program()
full = project('published_boxed_conversions', full_source, ('numeric',))
prefix, boundary, _ = full_source.partition('$optional ?int16 = $short;')
assert boundary
prefix = project('published_boolean_prefix', prefix + '''
echo (int)to_box($short), (int)to_narrow($peer), take_narrow($back), (int)$as_word,
     (int)$as_byte, (int)$record["k"];
return 0;
''', ('numeric',))

code, _, stderr = run(previous/'scpp', 'check', boolean)
assert code == 1 and b'Unsupported boxed conversion to bool_t' in stderr, stderr
code, _, stderr = run(stage/'scpp', 'check', full)
assert code == 1 and b'Boxing a carrier requires a box carrier-input provider' in stderr, stderr

boolean_cases = [
    (0, b'zero|minimum|signed-zero|fraction|bool|infinity|nan|assignment|absence', b''),
    (1, b'1|true', b'boxed_scalar_kind\n'),
] + [(1, b'0|true', b'boxed_scalar_kind\n')] * 7
prefix_cases = [
    (0, b'-71-71-71-41-71', b''),
    (1, b'1:8', b'integer_cast_out_of_range\n'),
    (1, b'', b'boxed_scalar_kind\n'),
    (1, b'13', b'boxed_container_family_conversion\n'),
]
for app, native, expected in ((boolean, args.native, boolean_cases), (prefix, args.native_prefix, prefix_cases)):
    for count, outcome in enumerate(expected):
        seen = run(native.resolve(), *(['x'] * count))
        assert seen == outcome, (app, count, seen, outcome)
    for mode in ('debug', 'release'):
        options = ('--release',) if mode == 'release' else ()
        code, stdout, stderr = run(stage/'scpp', 'build', *options, app)
        assert (code, stderr) == (0, b''), (app, mode, code, stdout, stderr)
        binary = Path(os.fsdecode(stdout.strip()))
        generated = app/'.scpp'/mode/'compiler'/'generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
        assert not list(generated.rglob('*.cpp'))
        code, linked, stderr = run('readelf', '-d', binary)
        assert (code, stderr) == (0, b'') and b'libc.so.6' in linked
        assert b'libstdc++' not in linked and b'libc++' not in linked
        for count, outcome in enumerate(expected):
            seen = run(binary, *(['x'] * count))
            assert seen == outcome, (app, mode, count, seen, outcome)
    print(f'{app.name}: {len(expected)} native-matched cases each in installed Debug and Release.')
