"""Qualify the current local formatter through a fresh initialized staged launcher."""

from hashlib import sha256
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
stage, work = map(lambda value: Path(value).resolve(), sys.argv[1:])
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


app = project('now', r'''
function make_pattern(string &$source, bool $fail): string {
    echo "P|";
    $source = "Y-m-d H:i:s / U";
    if ($fail) {throw new Exception("pattern failure");}
    return $source . "\0\\U\\";
}
$pattern string = "old";
$result string = "previous";
$args = cli_arguments();
try {
    $result = dt_format_now(make_pattern($pattern, count($args) === 2));
    echo "result|";
} catch (Exception $failure) {
    echo "caught:", $failure->get_message(), "|";
    if ($failure->get_message() !== "pattern failure"
        && ($failure->get_file() !== "" || $failure->get_line() !== 0)) { return 7; }
} finally {
    echo "finally:", $result, "|", $pattern, "\n";
}
''')
assert 'datetime' not in original['modules']
launch = stage/'scpp'
execute(launch, 'check', app, expected=1, failure=b'Unknown submodule: runtime::datetime')
generation = execute(php, stage/'publish_datetime_utc.php', '--activate').decode().strip()
catalog_after = json.loads(catalog.read_bytes())
assert catalog_after == {**original, 'modules':{**original['modules'], 'datetime':'datetime'}}
package = stage/'runtime_2/datetime'
metadata_path = package/generation/'interface.json'
metadata = json.loads(metadata_path.read_bytes())
assert sha256(metadata_path.read_bytes()).hexdigest() == generation
row = metadata['functions'][r'datetime\format_local_now']
assert (row['result'], row['abi'], row['parameters']) == (
    'string', 'managed-v1', [dict(name='format', mode='readonly_reference', type='string')])
digest, = metadata['archives']
archive = package/generation/(digest+'.a')
assert sha256(archive.read_bytes()).hexdigest() == digest
assert 'datetime-clock' in metadata['services'] and 'datetime-local-calendar' in metadata['services']
print('datetime generation', generation, digest, flush=True)

no_grant = project('no-grant', 'echo dt_format_now("Y");', dependencies={})
no_general = project('no-general', 'echo dt_format_now("Y");', api=False)
bad_arity = project('bad-arity', 'echo dt_format_now("Y", 0);')
private = project('private-role', r'\datetime_realtime_parts();')
for denied, diagnostic in ((no_grant, b'Unknown function: dt_format_now'),
                           (no_general, b'Unknown function: dt_format_now'),
                           (bad_arity, b'Argument count mismatch'),
                           (private, br'Unknown function: \datetime_realtime_parts')):
    execute(launch, 'check', denied, expected=1, failure=diagnostic)

source = stage/'datetime'
detached = source.rename(work/'detached authoring source')
try:
    with tempfile.TemporaryDirectory(prefix='scpp-now-hook-') as interposer:
        hook = Path(interposer)/'capture.so'
        execute('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
                here/'local_now_hook.c', '-o', hook)
        cases = [
            ('sample', 'UTC0', (), b'P|C|L|result|finally:1969-12-31 23:59:59 / -1\0U\\'),
            ('sample', 'UTC+11', (), b'P|C|L|result|finally:1969-12-31 12:59:59 / -1\0U\\'),
            ('spring', 'EST5EDT,M3.2.0/2,M11.1.0/2', (), b'P|C|L|result|finally:2024-03-10 03:00:00 / 1710054000\0U\\'),
            ('pattern-fail', 'UTC0', ('fail',), b'P|caught:pattern failure|finally:previous'),
            ('clock-fail', 'UTC0', (), b'P|C|caught:datetime host clock read failed|finally:previous'),
            ('invalid', 'UTC0', (), b'P|C|caught:datetime host clock sample is invalid|finally:previous'),
            ('calendar-fail', 'UTC0', (), b'P|C|L|caught:datetime value cannot be represented as host calendar time|finally:previous'),
        ]
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(execute(launch, 'build', *flags, app).strip()))
            manifest = json.loads((app/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json').read_text())
            assert list(map(Path, manifest['link_inputs'])) == [archive], manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            dynamic = execute('readelf', '-d', exe)
            assert [line.split(b'[')[-1].split(b']')[0] for line in dynamic.splitlines() if b'NEEDED' in line] == [b'libc.so.6']
            imports = execute('nm', '-u', exe)
            assert b'clock_gettime' in imports and b'localtime_r' in imports and b'gmtime_r' not in imports
            for sample, zone, arguments, expected in cases:
                actual = execute(exe, *arguments, extra_env={'LD_PRELOAD':str(hook), 'TZ':zone,
                                                              'PROBE_DATETIME_NOW':sample})
                assert actual == expected + b'|Y-m-d H:i:s / U\n', (mode, sample, zone, actual)

    contents = archive.read_bytes()
    try:
        archive.unlink()
        execute(launch, 'run', app, expected=1, failure=b'Missing or stale archive for runtime-datetime-utc')
        archive.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
        execute(launch, 'run', '--release', app, expected=1, failure=b'Missing or stale archive for runtime-datetime-utc')
    finally:
        archive.write_bytes(contents)
    assert execute(launch, 'run', app).startswith(b'P|result|finally:')
finally:
    detached.rename(source)

utc = project('utc-isolated', 'echo dt_format_iso_utc(-1), "|", dt_format("U", 0);')
assert execute(launch, 'run', utc) == b'1969-12-31T23:59:59Z|0'
clock = execute(php, stage/'publish_datetime_clock.php', '--activate').decode().strip()
date = execute(php, stage/'publish_datetime_date.php', '--activate').decode().strip()
combined = project('all-roles', r'''
$now=dt_now();
echo dt_format_now("\\Q"), "|", date("Y", 0), "|", $now > 0, "|", strlen(microtime()) > 12;
''')
assert execute(launch, 'run', combined) == b'Q|1970|true|true'
print('datetime-clock', clock, 'datetime-date', date, flush=True)
print('dt_format_now pattern, clock and conversion order, failures, detached artifacts and adjacent roles')
