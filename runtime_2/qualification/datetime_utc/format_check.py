"""Qualify the private UTC formatter against a source-free relocated archive."""

from datetime import datetime, timedelta, timezone
import json
import os
from pathlib import Path
import random
import shutil
import subprocess
import sys

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')


def run(args, cwd=work):
    result = subprocess.run(args, cwd=cwd, capture_output=True, timeout=30)
    assert result.returncode == 0 and not result.stderr, result
    return result.stdout


catalog = stage/'runtime_2/module.json'
before = catalog.read_bytes()
published = work/'published'
generation = run([php, stage/'publish_datetime_utc.php', published], cwd=stage).decode().strip()
assert catalog.read_bytes() == before

archive = work/'relocated archive'
shutil.copytree(published, archive)
shutil.rmtree(published)
interface = json.loads((archive/generation/'interface.json').read_text())
assert {file.suffix for file in archive.rglob('*') if file.is_file()} == {'.a', '.json'}
assert set(interface['functions']) == {
    r'datetime\format_iso_utc', r'datetime\parse_iso_utc', r'datetime\format_local', r'datetime\format_local_now',
    r'datetime\parse_common_local',
}
formatter = interface['functions'][r'datetime\format_iso_utc']
assert (formatter['result'], formatter['abi']) == ('string', 'managed-v1')
assert formatter['parameters'] == [dict(name='seconds', mode='value', type='int64')]
assert 'datetime-utc-calendar' in interface['services']
archive_file, = (archive/generation).glob('*.a')
symbols = run(['nm', '-u', archive_file])
assert b' U gmtime_r\n' in symbols and b' U localtime_r\n' in symbols and b'__cxa_' not in symbols

app = work/'app'
app.mkdir()
(app/'module.json').write_text(json.dumps({
    'name': 'utc-format-test', 'sources': ['main.phs'], 'general_api': True,
    'dependencies': {'runtime-datetime-utc': {'path': '../relocated archive'}},
}))
(app/'main.phs').write_text(r'''
$args=cli_arguments();
$seconds int=(int)$args[1];
if (count($args) === 3) {
    $left=datetime\format_iso_utc($seconds);
    $right=datetime\format_iso_utc((int)$args[2]);
    $copy=$left;
    $left[0]=(byte)88;
    $parsed=datetime\parse_iso_utc($right);
    $stamp int=-789;
    take($stamp,$error,$ok)=$parsed;
    if (!$ok) {throw new Exception("UTC parser rejected rendered text");}
    echo $copy,"|",$right,"|",$left,"|",$stamp;
    return 0;
}
$out string="previous";
try {
    $out=datetime\format_iso_utc($seconds);
} finally {
    echo $out;
}
''')

provider = stage/'datetime'
detached = provider.rename(work/'detached source')
try:
    exe = Path(os.fsdecode(run([php, stage/'scpp', 'build', app]).strip()))
finally:
    detached.rename(provider)
manifest = json.loads((app/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
assert [Path(path) for path in manifest['link_inputs']] == [archive_file]
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
linked = run(['nm', '-u', exe])
assert b'gmtime_r' in linked and b'localtime_r' not in linked
dynamic = run(['readelf', '-d', exe], cwd=work).decode()
assert [line.split('[')[-1].split(']')[0] for line in dynamic.splitlines() if 'NEEDED' in line] == ['libc.so.6']

faults = work/'utc-faults.c'
faults.write_text(r'''
#define _POSIX_C_SOURCE 200809L
#include <stdlib.h>
#include <string.h>
#include <time.h>

struct tm *gmtime_r(const time_t *seconds, struct tm *out) {
    (void)seconds;
    const char *fault = getenv("PROBE_UTC_FAULT");
    if (fault == NULL || strcmp(fault, "unreachable") == 0) _Exit(125);
    if (strcmp(fault, "host-null") == 0) return NULL;
    *out = (struct tm){.tm_year=70, .tm_mday=1};
    if (strcmp(fault, "year") == 0) out->tm_year = -1901;
    else if (strcmp(fault, "month") == 0) out->tm_mon = 12;
    else if (strcmp(fault, "day") == 0) out->tm_mday = 0;
    else if (strcmp(fault, "hour") == 0) out->tm_hour = 24;
    else if (strcmp(fault, "minute") == 0) out->tm_min = -1;
    else if (strcmp(fault, "second") == 0) out->tm_sec = 60;
    else _Exit(126);
    return out;
}
''')
hook = work/'utc-faults.so'
run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', faults, '-o', hook])


def observe(args, expected, *, tz='UTC0', fault=None):
    env = {**os.environ, 'TZ': tz, 'LC_ALL': 'C'}
    if fault is not None:
        env.update(LD_PRELOAD=str(hook), PROBE_UTC_FAULT=fault)
    seen = subprocess.run([exe, *map(str, args)], text=True, capture_output=True, env=env, timeout=5)
    assert (seen.returncode, seen.stdout, seen.stderr) == expected, (args, tz, fault, seen, expected)


dates = {
    -62167219200: '0000-01-01T00:00:00Z',
    -62162121600: '0000-02-29T00:00:00Z',
    -2203977600: '1900-02-28T00:00:00Z',
    -86401: '1969-12-30T23:59:59Z',
    -86400: '1969-12-31T00:00:00Z',
    -1: '1969-12-31T23:59:59Z',
    0: '1970-01-01T00:00:00Z',
    1709210096: '2024-02-29T12:34:56Z',
    253402300799: '9999-12-31T23:59:59Z',
}
epoch = datetime(1970, 1, 1, tzinfo=timezone.utc)
rng = random.Random(582)
for _ in range(0 if '--smoke' in sys.argv[2:] else 160):
    stamp = rng.randint(-62135596800, 253402300799)
    dates[stamp] = (epoch + timedelta(seconds=stamp)).isoformat().replace('+00:00', 'Z')
for tz in ('UTC0', 'UTC+11'):
    for stamp, value in dates.items():
        observe([stamp], (0, value, ''), tz=tz)
for stamp in (-2**63, -62167219201, 253402300800, 2**63-1):
    observe([stamp], (1, 'previous', 'datetime UTC year must be in 0000..9999\n'), fault='unreachable')
observe([-1], (1, 'previous', 'datetime value cannot be represented as host calendar time\n'), fault='host-null')
for field in ('year', 'month', 'day', 'hour', 'minute', 'second'):
    observe([0], (1, 'previous', 'datetime host UTC components are outside fixed format\n'), fault=field)
observe([-1, 0], (0, '1969-12-31T23:59:59Z|1970-01-01T00:00:00Z|X969-12-31T23:59:59Z|0', ''))
(app/'main.phs').write_text(r'''
$text string="invalid";
$result=datetime\parse_iso_utc($text);
$original int=17;
take($original,$error,$ok)=$result;
if ($ok || $original!==17 || !$error || $error->get_file()!=="" || $error->get_line()!==0) {return 1;}
echo $error->get_message(),"|";
try {
    datetime\format_iso_utc(-62167219201);
    return 2;
} catch (Exception $failure) {
    if ($failure->get_file()!=="" || $failure->get_line()!==0) {return 3;}
    echo $failure->get_message();
}
''')
assert run([php, stage/'scpp', 'run', app]) == (
    b'expected ISO-8601 UTC value in YYYY-MM-DDTHH:MM:SSZ form|datetime UTC year must be in 0000..9999'
)
(app/'main.phs').write_text(r'''$year = 0;
$month = 0;
$day = 0;
$hour = 0;
$minute = 0;
$second = 0;
echo \datetime_utc_calendar(0, $year, $month, $day, $hour, $minute, $second);
''')
private = subprocess.run([php, stage/'scpp', 'check', app], cwd=work, capture_output=True, timeout=30)
assert private.returncode != 0 and b'datetime_utc_calendar' in private.stderr, private
print(len(dates), 'UTC values in two time zones, four range failures and seven injected host failures passed')
