"""Compare installed implicit boxed extraction and null observation with native preview."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('previous', type=Path, help='packed-history SDK before implicit extraction')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path, help='native preview executable of main.phs')
args = parser.parse_args()
stage, previous, work, native = (getattr(args, name).resolve() for name in ('stage', 'previous', 'work', 'native'))
work.mkdir()
app = work/'implicit'
shutil.copytree(here, app, ignore=shutil.ignore_patterns('*.py', '__pycache__'))
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')


def run(*command):
    result = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=15)
    return result.returncode, result.stdout, result.stderr


old = run(previous/'scpp', 'check', app)
assert old[0] == 1 and b'Unsupported boxed conversion to int64' in old[2], old
not_admitted = work/'unsupported'
not_admitted.mkdir()
shutil.copyfile(here/'module.json', not_admitted/'module.json')
source = not_admitted/'main.phs'
source.write_text('function accept_reference(bool &$slot): void {} $value dynamic = true; accept_reference($value);')
result = run(stage/'scpp', 'check', not_admitted)
assert result[0] == 1 and b'Reference argument requires exact' in result[2], result
source.write_text('$value dynamic = null; echo $value == null;')
result = run(stage/'scpp', 'check', not_admitted)
assert result[0] == 1 and b'Boxed operators are unavailable' in result[2], result

checks = {
    'ok':(0, b'typed|assignment|binary|null|miss|once', b''),
    'typed-overflow':(1, b'prior', b'integer_cast_out_of_range\n'),
}
for kind in ('int-miss', 'int-float', 'int-bool', 'float-int', 'float-null', 'text-int',
             'text-miss', 'typed-text', 'typed-float-text', 'typed-container'):
    checks[kind] = (1, b'prior', b'boxed_scalar_kind\n')
for case, expected in checks.items():
    seen = run(native, case)
    assert seen == expected, (case, expected, seen)
for name in ('debug', 'release'):
    options = ('--release',) if name == 'release' else ()
    code, stdout, stderr = run(stage/'scpp', 'build', *options, app)
    assert (code, stderr) == (0, b''), (code, stdout, stderr)
    executable = Path(os.fsdecode(stdout.strip()))
    generated = app/'.scpp'/name/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not list(generated.rglob('*.cpp'))
    linked = run('readelf', '-d', executable)
    assert b'libc.so.6' in linked[1] and b'libstdc++' not in linked[1] and b'libc++' not in linked[1], linked
    for case, expected in checks.items():
        seen = run(executable, case)
        assert seen == expected, (name, case, expected, seen)

print(f'{len(checks)} native-matched cases each in installed Debug and Release.')
