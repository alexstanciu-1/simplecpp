"""Qualify staged PHP strtotime. Add --native to compare the bundled preview backend."""

from hashlib import sha256
import json
import os
import shutil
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


def project(name, source, *, dependencies=grant, api=False, flavor='phs'):
    app = work/name
    app.mkdir()
    main = f'main.{flavor}'
    (app/'module.json').write_text(json.dumps({
        'name':name, 'sources':[main], 'general_api':api, 'dependencies':dependencies,
    }))
    (app/main).write_text(source)
    return app


def dynamic_libraries(exe):
    dynamic = execute('readelf', '-d', exe)
    return {line.split(b'[')[-1].split(b']')[0] for line in dynamic.splitlines() if b'NEEDED' in line}


app = project('strtotime', r'''
function selected(string $text, string $kind, int $base): result_or_false<int> {
    if ($kind === "omit") {return strtotime($text);}
    if ($kind === "null") {return strtotime($text, null);}
    return strtotime($text, $base);
}
$args = cli_arguments();
$text string = $args[1];
if ($text === "{NUL}") {$text = "1970-01-01\0garbage";}
if ($text === "{leading-NUL}") {$text = "\0" . "1970-01-01";}
$base int = (int)$args[3];
$seconds int = -777;
try {
    take($seconds, $ok) = selected($text, $args[2], $base);
    echo $ok, "|", $seconds;
} catch (Exception $failure) {
    echo $failure->get_message(), "|", $failure->get_file(), "|", $failure->get_line(), "|", $seconds;
}
''', api=True)
assert 'datetime' not in original['modules']
launch = stage/'scpp'
publisher = stage/'publish_datetime_strtotime.php'
execute(launch, 'check', app, expected=1, failure=b'Unknown submodule: runtime::datetime')
execute(php, publisher, '--activate', expected=1, failure=b'Activate the staged Runtime 2 UTC datetime archive')
utc_generation = execute(php, stage/'publish_datetime_utc.php', '--activate').decode().strip()
execute(launch, 'check', app, expected=1, failure=b'Unknown function: strtotime')
generation = execute(php, publisher, '--activate').decode().strip()
catalog_after = json.loads(catalog.read_bytes())
assert catalog_after == {**original, 'modules':{**original['modules'], 'datetime':'datetime',
                                               'datetime-strtotime':'datetime-strtotime'}}
package = stage/'runtime_2/datetime-strtotime'
metadata_path = package/generation/'interface.json'
metadata = json.loads(metadata_path.read_bytes())
assert sha256(metadata_path.read_bytes()).hexdigest() == generation
row = metadata['functions'][r'datetime\strtotime_at']
assert (row['result'], row['abi'], row['parameters']) == (
    'result_or_false<int64>', 'ordinary-v2', [dict(name='datetime', mode='readonly_reference', type='string'),
                                           dict(name='base_timestamp', mode='readonly_reference', type='nullable<int64>')])
assert set(metadata['functions']) == {r'datetime\strtotime_at', r'datetime\strtotime_current'}
digest, = metadata['archives']
archive = package/generation/(digest+'.a')
assert sha256(archive.read_bytes()).hexdigest() == digest
notice = package/generation/'LICENSE.timelib.rst'
assert notice.read_bytes() == (stage/'datetime/timelib/LICENSE.rst').read_bytes()
utc_archive, = (stage/'runtime_2/datetime'/utc_generation).glob('*.a')
assert 'datetime-strtotime-companion' in metadata['services']
print('datetime-strtotime', generation, digest, flush=True)

no_grant = project('no-grant', 'echo strtotime("now");', dependencies={})
no_php = project('no-php', 'strtotime("now");', api=True, flavor='cpp')
bad_arity = project('bad-arity', 'strtotime("now", 0, 0);')
private = project('private-role', r'\datetime_strtotime_native();')
no_base = project('extension-only', 'strtotime("now");',
                  dependencies={'runtime':{'modules':['datetime-strtotime']}})
for denied, diagnostic in ((no_grant, b'Unknown function: strtotime'),
                           (no_php, b'Unknown function: strtotime'),
                           (bad_arity, b'Argument count mismatch'),
                           (private, br'Unknown function: \datetime_strtotime_native'),
                           (no_base, b'Unknown function: strtotime')):
    execute(launch, 'check', denied, expected=1, failure=diagnostic)
plain_php = project('php-alias', '$value int = -777; take($value,$ok)=strtotime("now", 0); echo $ok,"|",$value;')
assert execute(launch, 'run', plain_php) == b'true|0'

reference = None
if '--native' in sys.argv[3:]:
    reference = work/'preview-strtotime'
    native = repo/'runtime/src/datetime'
    units = ['utc.cpp', 'dow.cpp', 'parse_date.c', 'parse_posix.c', 'parse_tz.c',
             'timelib.c', 'tm2unixtime.c', 'unixtime2tm.c']
    objects = []
    for name in units:
        object_file = work/(name + '.o')
        execute('clang', '-x', 'c', '-std=gnu17', '-DHAVE_STRTOLL=1', '-O1', '-c', native/'timelib'/name, '-o', object_file)
        objects.append(object_file)
    execute('clang++', '-std=c++23', '-stdlib=libc++', '-O1', '-I', native,
            here/'strtotime_reference.cpp', native/'php_strtotime.cpp', native/'datetime.cpp',
            *objects, '-o', reference)
    lifetime = work/'timelib-lifetime'
    wrapped = ('timelib_time_ctor', 'timelib_time_dtor', 'timelib_parse_tzfile', 'timelib_tzinfo_dtor',
               'timelib_strtotime', 'timelib_error_container_dtor', 'timelib_date_to_int')
    execute('clang', '-std=gnu17', '-Wall', '-Wextra', '-Werror', '-I', native, '-I', native/'timelib',
            here/'strtotime_lifetime.c', repo/'runtime_2/datetime/strtotime_bridge.c', *objects,
            '-Wl,' + ','.join('--wrap=' + name for name in wrapped), '-lm', '-o', lifetime)
    assert execute(lifetime).startswith(b'50 balanced operations')

cases = [
    ('1970-01-01 00:00:00 UTC', 'present', '0', b'true|0'),
    ('+1 day', 'present', '-1', b'true|86399'),
    ('+1 day', 'present', '0', b'true|86400'),
    ('now', 'omit', '0', b'true|-1'),
    ('now', 'null', '0', b'true|-1'),
    ('', 'omit', '0', b'false|-777'),
    ('this is not a date', 'null', '0', b'false|-777'),
    ('2024-02-31', 'present', '0', b'true|1709337600'),
    ('2024-01-01T10:20:30.123456Z', 'present', '0', b'true|1704104430'),
    ('2024-01-01 11:00:00 +05:30', 'present', '0', b'true|1704087000'),
    ('2024-07-01 12:00:00 America/New_York', 'present', '0', b'true|1719849600'),
    ('2024-07-01 12:00:00 EST', 'present', '0', b'true|1719853200'),
    ('2024-07-01 12:00:00 Umbra/Unknown', 'present', '0', b'false|-777'),
    ('{NUL}', 'present', '0', b'false|-777'),
    ('{leading-NUL}', 'present', '0', b'true|0'),
]
source = stage/'datetime'
detached = source.rename(work/'detached authoring source')
try:
    with tempfile.TemporaryDirectory(prefix='scpp-strtotime-hook-') as interposer:
        hook = Path(interposer)/'capture.so'
        execute('clang', '-std=c17', '-D_POSIX_C_SOURCE=200809L', '-Wall', '-Wextra', '-Werror',
                '-fPIC', '-shared', here/'strtotime_clock_hook.c', '-o', hook)
        if reference is not None:
            for text, kind, base, expected in cases:
                profile = {'LD_PRELOAD':str(hook), 'TZ':'UTC+11',
                           'PROBE_STRTOTIME_CLOCK':'none' if kind == 'present' else 'sample'}
                actual = execute(reference, text, kind, base, extra_env=profile)
                assert actual == expected, (text, kind, base, actual, expected)
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(execute(launch, 'build', *flags, app).strip()))
            manifest = json.loads((app/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json').read_text())
            assert set(map(Path, manifest['link_inputs'])) == {archive, utc_archive}, manifest
            assert manifest['runtime_strtotime_math'] is True
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            assert dynamic_libraries(exe) == {b'libm.so.6', b'libc.so.6'}
            imports = execute('nm', '-u', exe)
            assert b'pow@' in imports and b'gmtime_r' not in imports and b'localtime_r' not in imports
            for text, kind, base, expected in cases:
                profile = {'LD_PRELOAD':str(hook), 'TZ':'UTC+11',
                           'PROBE_STRTOTIME_CLOCK':'none' if kind == 'present' else 'sample'}
                actual = execute(exe, text, kind, base, extra_env=profile)
                assert actual == expected, (mode, text, kind, base, actual, expected)
            assert execute(exe, 'now', 'omit', '0', extra_env={
                'LD_PRELOAD':str(hook), 'PROBE_STRTOTIME_CLOCK':'failure'
            }) == b'datetime host clock read failed||0|-777'
            assert execute(launch, 'run', *flags, app, '--', 'now', 'present', '0') == b'true|0'

    contents = archive.read_bytes()
    try:
        archive.unlink()
        execute(launch, 'run', app, '--', 'now', 'present', '0', expected=1,
                failure=b'Missing or stale archive for runtime-datetime-strtotime')
        archive.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
        execute(launch, 'run', '--release', app, '--', 'now', 'present', '0', expected=1,
                failure=b'Missing or stale archive for runtime-datetime-strtotime')
    finally:
        archive.write_bytes(contents)
    assert execute(launch, 'run', app, '--', 'now', 'present', '0') == b'true|0'
finally:
    detached.rename(source)

utc = project('utc-without-math', 'echo dt_format_iso_utc(-1);', api=True)
assert execute(launch, 'run', utc) == b'1969-12-31T23:59:59Z'
utc_exe = Path(os.fsdecode(execute(launch, 'build', utc).strip()))
assert dynamic_libraries(utc_exe) == {b'libc.so.6'}

clock = execute(php, stage/'publish_datetime_clock.php', '--activate').decode().strip()
date = execute(php, stage/'publish_datetime_date.php', '--activate').decode().strip()
combined = project('all-roles', r'''
$stamp int = -777;
take($stamp,$ok) = strtotime("now", 0);
$parsed int = -777;
take($parsed,$error,$valid) = dt_parse("1970-01-01T00:00:00Z");
if (!$ok || $stamp !== 0 || !$valid || $error || $parsed !== 0 || dt_now() <= 0) return 1;
echo date("Y", 0), "|", dt_format_iso_utc($stamp), "|", dt_format_now("\\Q");
''', api=True)
assert execute(launch, 'run', combined) == b'1970|1970-01-01T00:00:00Z|Q'
assert dynamic_libraries(Path(os.fsdecode(execute(launch, 'build', combined).strip()))) == {b'libm.so.6', b'libc.so.6'}

# A copied ordinary archive keeps the verified dependency without granting PHP's catalog alias.
copied = work/'detached strtotime archive'
shutil.copytree(package, copied)
detached_app = project('ordinary', r'''
$input string = "1970-01-01";
$base ?int = 0;
$value int = -777;
take($value, $ok) = datetime\strtotime_at($input, $base);
echo $ok, "|", $value;
''', dependencies={'runtime-datetime-strtotime':{'path':str(copied)}})
assert execute(launch, 'run', detached_app) == b'true|0'
ordinary_exe = Path(os.fsdecode(execute(launch, 'build', detached_app).strip()))
assert dynamic_libraries(ordinary_exe) == {b'libm.so.6', b'libc.so.6'}
assert (copied/generation/'LICENSE.timelib.rst').read_bytes() == notice.read_bytes()
unknown_alias = project('ordinary-no-alias', 'strtotime("now");',
                        dependencies={'runtime-datetime-strtotime':{'path':str(copied)}})
execute(launch, 'check', unknown_alias, expected=1, failure=b'Unknown function: strtotime')

untrusted = project('untrusted-link', 'return 0;', dependencies={})
untrusted_config = untrusted/'module.json'
untrusted_config.write_text(json.dumps({**json.loads(untrusted_config.read_bytes()), 'link_flags':['-lm']}))
execute(launch, 'check', untrusted, expected=1, failure=b'link_flags')

relay = project('relay-parser',
                'export function relay(const string &$input): result_or_false<int> {return strtotime($input, 0);}')
relay_config = relay/'module.json'
relay_config.write_text(json.dumps({**json.loads(relay_config.read_bytes()), 'kind':'library'}))
relay_published = Path(os.fsdecode(execute(launch, 'build', relay).strip()))
relay_detached = work/'detached relay archive'
shutil.copytree(relay_published, relay_detached)
relay_pin = json.loads((relay_detached/'module.json').read_bytes())['publication']
assert (relay_detached/relay_pin/'LICENSE.timelib.rst').read_bytes() == notice.read_bytes()
transitive = project('transitive', r'''
$input string = "1970-01-01";
$value int = -777;
take($value,$ok) = relay($input);
echo $ok,"|",$value;
''', dependencies={'relay-parser':{'path':str(relay_detached)}})
assert execute(launch, 'run', transitive) == b'true|0'
exe = Path(os.fsdecode(execute(launch, 'build', transitive).strip()))
assert dynamic_libraries(exe) == {b'libm.so.6', b'libc.so.6'}

print('datetime', utc_generation, 'clock', clock, 'date', date, flush=True)
print('strtotime base sampling, native normalization and zones, exact bytes and selected dynamic dependency')
