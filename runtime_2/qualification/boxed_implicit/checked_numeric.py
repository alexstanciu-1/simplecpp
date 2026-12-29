"""Qualify checked boxed float and narrow-word extraction on a packed-history SDK."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess

here = Path(__file__).resolve().parent
repo = here.parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('previous', type=Path, help='packed-history SDK before checked float and narrow extraction')
parser.add_argument('work', type=Path)
parser.add_argument('native_float', type=Path, help='native preview executable of the unchanged boxed_float_extraction fixture')
parser.add_argument('native_narrow', type=Path, help='native preview executable of checked_narrow.phs with runtime::numeric')
args = parser.parse_args()
stage, previous, work = (getattr(args, name).resolve() for name in ('stage', 'previous', 'work'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
float_source = repo/'compiler/tests/fixtures/lowered_ir/boxed_float_extraction/main.phs'


def project(name, modules, fixture):
    path = work/name
    path.mkdir()
    config = {'name': name.replace('-', '_'), 'sources':['main.phs'], 'general_api':True,
              'dependencies':{'runtime':{'modules':modules}}}
    (path/'module.json').write_text(json.dumps(config))
    shutil.copyfile(fixture, path/'main.phs')
    return path


def run(*command):
    result = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=15)
    return result.returncode, result.stdout, result.stderr


floating = project('checked-float', [], float_source)
narrow = project('checked-narrow', ['numeric'], here/'checked_narrow.phs')
for app, diagnostic in ((floating, b'Unsupported boxed conversion to float64'),
                        (narrow, b'Unsupported boxed conversion to int16')):
    result = run(previous/'scpp', 'check', app)
    assert result[0] == 1 and diagnostic in result[2], result

denied = project('denied', ['numeric'], here/'checked_narrow.phs')
for source, diagnostic in (
    ('$kept int16 = 1; $value mixed = 2; $kept = $value;', b'Unsupported boxed conversion to int16'),
    ('$value dynamic = 1; $kept uint64 = $value;', b'Unsupported boxed conversion to uint64'),
):
    (denied/'main.phs').write_text(source)
    result = run(stage/'scpp', 'check', denied)
    assert result[0] == 1 and diagnostic in result[2], result

boxed_kind = (1, b'', b'boxed_scalar_kind\n')
out_of_range = (1, b'', b'integer_cast_out_of_range\n')
for app, native, expected in (
    (floating, args.native_float.resolve(), [(0, b'1.25|-0|0|null|null|null|null|5', b''),
                                             (1, b'7.5', boxed_kind[2])]),
    (narrow, args.native_narrow.resolve(), [
        (0, b'-32768:32767:-32768:1:713|-128:255:-2147483648:65535:4294967295:0', b''),
        (1, b'1:-71', out_of_range[2]), boxed_kind, out_of_range, out_of_range,
        boxed_kind, out_of_range, out_of_range, out_of_range,
    ]),
):
    cases = [(['wrong-kind'] * index, result) for index, result in enumerate(expected)]
    for arguments, outcome in cases:
        seen = run(native, *arguments)
        assert seen == outcome, (app, arguments, seen, outcome)
    for mode in ('debug', 'release'):
        options = ('--release',) if mode == 'release' else ()
        code, stdout, stderr = run(stage/'scpp', 'build', *options, app)
        assert (code, stderr) == (0, b''), (code, stdout, stderr)
        executable = Path(os.fsdecode(stdout.strip()))
        generated = app/'.scpp'/mode/'compiler'/'generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
        assert not list(generated.rglob('*.cpp'))
        code, linked, stderr = run('readelf', '-d', executable)
        assert (code, stderr) == (0, b'') and b'libc.so.6' in linked
        assert b'libstdc++' not in linked and b'libc++' not in linked
        for arguments, outcome in cases:
            seen = run(executable, *arguments)
            assert seen == outcome, (mode, app, arguments, seen, outcome)
    print(f'{app.name}: {len(cases)} native-matched cases each in installed Debug and Release.')
