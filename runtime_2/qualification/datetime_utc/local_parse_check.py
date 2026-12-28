"""Qualify dt_parse in a fresh staged launcher. Add --native to compare the preview parser."""

from hashlib import sha256
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[2]
stage, work = map(lambda value: Path(value).resolve(), sys.argv[1:3])
work.mkdir()
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
catalog = stage/'runtime_2/module.json'
original = json.loads(catalog.read_bytes())
grant = {'runtime': {'modules': ['datetime']}}


def execute(*args, expected=0, failure=None, extra_env=None):
    seen = subprocess.run(args, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=30)
    assert seen.returncode == expected, (args, seen)
    if failure is not None:
        assert not seen.stdout and failure in seen.stderr, (args, seen)
    else:
        assert not seen.stderr, (args, seen)
    return seen.stdout


def project(name, source, *, dependencies=grant, api=True):
    app = work/name
    app.mkdir()
    (app/'module.json').write_text(json.dumps({
        'name':name, 'sources':['main.phs'], 'general_api':api, 'dependencies':dependencies,
    }))
    (app/'main.phs').write_text(source)
    return app


app = project('parse', r'''
$args = cli_arguments();
for ($i = 1; $i < count($args); ++$i) {
    $source string = $args[$i];
    if ($source === "--embedded-nul") { $source = "1970-01-0\0"; }
    $value int = -777;
    take($value, $error, $ok) = dt_parse($source);
    if ($ok) {
        if ($error) {return 1;}
        echo $value, "\n";
    } else {
        if (!$error || $error->get_file() !== "" || $error->get_line() !== 0 || $value !== -777) {return 2;}
        echo $error->get_message(), "|", $value, "|", $error->get_line(), "\n";
    }
    if ($args[$i] !== $source && $args[$i] !== "--embedded-nul") {return 3;}
}
''')
assert 'datetime' not in original['modules']
launch = stage/'scpp'
execute(launch, 'check', app, expected=1, failure=b'Unknown submodule: runtime::datetime')
generation = execute(php, stage/'publish_datetime_utc.php', '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == {**original, 'modules':{**original['modules'], 'datetime':'datetime'}}
package = stage/'runtime_2/datetime'
metadata_path = package/generation/'interface.json'
metadata = json.loads(metadata_path.read_bytes())
assert sha256(metadata_path.read_bytes()).hexdigest() == generation
row = metadata['functions'][r'datetime\parse_common_local']
assert (row['result'], row['abi'], row['parameters']) == (
    'result<int64>', 'ordinary-v2', [dict(name='text', mode='readonly_reference', type='string')])
digest, = metadata['archives']
archive = package/generation/(digest+'.a')
assert sha256(archive.read_bytes()).hexdigest() == digest
print('datetime generation', generation, digest, flush=True)

no_grant = project('no-grant', 'dt_parse("1970-01-01");', dependencies={})
no_general = project('no-general', 'dt_parse("1970-01-01");', api=False)
bad_arity = project('bad-arity', 'dt_parse("1970-01-01", 0);')
private = project('private-role', r'\datetime_mktime();')
for denied, diagnostic in ((no_grant, b'Unknown function: dt_parse'),
                           (no_general, b'Unknown function: dt_parse'),
                           (bad_arity, b'Argument count mismatch'),
                           (private, br'Unknown function: \datetime_mktime')):
    execute(launch, 'check', denied, expected=1, failure=diagnostic)

reference = None
if '--native' in sys.argv[3:]:
    reference = work/'preview-parser'
    native = repo/'runtime/src/datetime'
    execute('clang++', '-std=c++23', '-stdlib=libc++', '-O1', '-I', native,
            here/'local_parse_reference.cpp', native/'datetime.cpp', '-o', reference)

def errors(*messages):
    return b''.join(message.encode() + b'|-777|0\n' for message in messages)

valid = ('1970-01-01', '2024-03-10 02:30:00', '2024-11-03T01:30:00', '1970-01-01T00:00:00Z')
cases = [
    ('UTC0', valid + ('1969-12-31 23:59:59', '0000-01-01', '2000-02-29'),
     b'0\n1710037800\n1730597400\n0\n-1\n-62167219200\n951782400\n'),
    ('UTC+11', valid, b'39600\n1710077400\n1730637000\n0\n'),
    ('EST5EDT,M3.2.0/2,M11.1.0/2', valid, b'18000\n1710055800\n1730615400\n0\n'),
    ('UTC0', ('', '1970/01/01', '1970-01-01T00:00:00z', '1970-01-01 00:00:00Z',
              '1900-02-29', '2000-13-40', '2000-00-01', '2000-01-01T00:00:60', '--embedded-nul', '2000-01-01X00:00:00'),
     errors('unsupported datetime format', 'unsupported datetime format', 'unsupported datetime format',
            'expected ISO-8601 UTC value in YYYY-MM-DDTHH:MM:SSZ form', 'datetime day is out of range',
            'datetime month is out of range', 'datetime month is out of range',
            'datetime time component is out of range', 'datetime value contains a non-numeric component',
            'unsupported datetime format')),
]
host_cases = [
    ('positive', '2000-01-01', b'946684800\n'),
    ('epoch-minus-one', '1969-12-31 23:59:59', b'-1\n'),
    ('normalize', '2000-01-01', b'-1\n'),
    ('mismatch', '2000-01-01', errors('datetime value cannot be represented as local time')),
    ('roundtrip-fail', '1969-12-31 23:59:59', errors('datetime value cannot be represented as local time')),
    ('no-host', '1970-01-01T00:00:00Z', b'0\n'),
    ('no-host', '2000-02-30', errors('datetime day is out of range')),
]
source = stage/'datetime'
detached = source.rename(work/'detached authoring source')
try:
    with tempfile.TemporaryDirectory(prefix='scpp-parse-hook-') as interposer:
        hook = Path(interposer)/'capture.so'
        execute('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
                here/'local_parse_hook.c', '-o', hook)
        if reference is not None:
            for zone, arguments, expected in cases:
                assert execute(reference, *arguments, extra_env={'TZ':zone}) == expected, (zone, arguments)
            for mode, value, expected in host_cases:
                profile = {'LD_PRELOAD':str(hook), 'TZ':'UTC0', 'PROBE_LOCAL_PARSE':mode}
                assert execute(reference, value, extra_env=profile) == expected, (mode, value)
        for build_mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(execute(launch, 'build', *flags, app).strip()))
            manifest = json.loads((app/'.scpp'/build_mode/'compiler'/'generated'/'llvm-manifest.json').read_text())
            assert list(map(Path, manifest['link_inputs'])) == [archive], manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            dynamic = execute('readelf', '-d', exe)
            assert [line.split(b'[')[-1].split(b']')[0] for line in dynamic.splitlines() if b'NEEDED' in line] == [b'libc.so.6']
            imports = execute('nm', '-u', exe)
            assert b'mktime' in imports and b'localtime_r' in imports and b'gmtime_r' not in imports and b'clock_gettime' not in imports
            for zone, arguments, expected in cases:
                actual = execute(launch, 'run', *flags, app, '--', *arguments, extra_env={'TZ':zone})
                assert actual == expected, (build_mode, zone, actual, expected)
            for mode, value, expected in host_cases:
                profile = {'LD_PRELOAD':str(hook), 'TZ':'UTC0', 'PROBE_LOCAL_PARSE':mode}
                actual = execute(exe, value, extra_env=profile)
                assert actual == expected, (build_mode, mode, actual)
    contents = archive.read_bytes()
    try:
        archive.unlink()
        execute(launch, 'run', app, expected=1, failure=b'Missing or stale archive for runtime-datetime-utc')
        archive.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
        execute(launch, 'run', '--release', app, expected=1, failure=b'Missing or stale archive for runtime-datetime-utc')
    finally:
        archive.write_bytes(contents)
    assert execute(launch, 'run', app, '--', '1970-01-01', extra_env={'TZ':'UTC0'}) == b'0\n'
finally:
    detached.rename(source)

print('dt_parse exact local and UTC forms, TZ, host failure and normalized -1', flush=True)
