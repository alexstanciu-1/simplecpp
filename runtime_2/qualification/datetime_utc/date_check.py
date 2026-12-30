"""Qualify staged PHP date through the source-free UTC calendar archive."""

import json
import os
from pathlib import Path
import subprocess
import sys
import time

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')
grant = {'runtime': {'modules': ['datetime']}}


def execute(args, *, failure=None, env=None, status=0, stderr=b''):
    seen = subprocess.run(args, cwd=stage, env=env, capture_output=True, timeout=30)
    if failure is not None:
        assert seen.returncode == 1 and not seen.stdout and failure in seen.stderr, seen
    else:
        assert seen.returncode == status and seen.stderr == stderr, seen
    return seen.stdout


def scpp(command, app, failure=None):
    return execute([php, stage/'scpp', command, app], failure=failure)


def project(name, source, *, dependencies=grant, api=False, flavor='phs'):
    app = work/name
    app.mkdir()
    (app/'module.json').write_text(json.dumps({
        'name': name, 'general_api': api, 'dependencies': dependencies,
    }))
    (app/f'main.{flavor}').write_text(source)
    return app


catalog = stage/'runtime_2/module.json'
original = catalog.read_bytes()
execute([php, stage/'publish_datetime_date.php', '--activate'], failure=b'Activate the staged Runtime 2 UTC datetime')
assert catalog.read_bytes() == original
utc_generation = execute([php, stage/'publish_datetime_utc.php', '--activate']).decode().strip()
no_date = project('not-yet', 'echo date("U", 0);')
scpp('check', no_date, b'Unknown function: date')
generation = execute([php, stage/'publish_datetime_date.php', '--activate']).decode().strip()
assert json.loads(catalog.read_text())['modules'] == {
    **json.loads(original)['modules'], 'datetime': 'datetime', 'datetime-date': 'datetime-date',
}
date = stage/'runtime_2/datetime-date'/generation
utc_archive, = (stage/'runtime_2/datetime'/utc_generation).glob('*.a')
archive, = date.glob('*.a')
meta = json.loads((date/'interface.json').read_text())
assert not meta['requires'] and len(meta['archives']) == 1
rows = {
    r'datetime\date_current': (['string'], ['format'], 'managed-v1'),
    r'datetime\date_at': (['string', 'nullable<int64>'], ['format', 'timestamp'], 'ordinary-v2'),
}
assert set(meta['functions']) == set(rows)
for name, (types, labels, abi) in rows.items():
    header = meta['functions'][name]
    assert header['result'] == 'string' and header['abi'] == abi
    assert header['parameters'] == [dict(name=label, mode='readonly_reference', type=kind)
                                    for label, kind in zip(labels, types)]
# Two authored units (date and sampler) plus the three calendar objects.
assert len(execute(['ar', 't', archive]).splitlines()) == 5
symbols = execute(['nm', archive])
assert symbols.count(b' U clock_gettime\n') == 1
assert b'timelib_unixtime2gmt' in symbols and b'timelib_isoweek_from_date' in symbols
assert not any(name in symbols for name in (b'timelib_strtotime', b'timelib_builtin_db', b'timelib_parse_tzfile', b'__cxa_'))

# This is the token/byte corpus from compiler/tests/datetime_native.py.
tokens = ' '.join('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ')
pattern = '"' + tokens + r'|\\Y|\0|\\' + '"'
stamps = ['(-9223372036854775807 - 1)', -62198755200, -1, 0, 951827696, 1071792000, 1071878400,
          1071964800, 1451606400, 1710054000, 1730613600, 253402300800, 9223372036854775807]
frozen = f'function stamp(?int $ts): string {{return date({pattern}, $ts);}}\n'
frozen += ''.join(f'echo stamp({stamp}), "\\n";\n' for stamp in stamps)
frozen += r'''echo date("", 0),"|",date(chr(255).chr(128)."\\\0\\", -1),"\n";'''
reference = execute([php, '-n', '-d', 'date.timezone=UTC', '-r', frozen])
caller = project('frozen-date', frozen + r'''echo date("U"), "\n", date("U", null), "\n", with_arg(null);
function with_arg(?int $ts): string {return date("U", $ts);}
''')
provider = stage/'datetime'
detached = provider.rename(work/'detached source')
try:
    exe = Path(os.fsdecode(scpp('build', caller).strip()))
finally:
    detached.rename(provider)
artifacts = caller/'.scpp/debug/compiler/generated'
manifest = json.loads((artifacts/'llvm-manifest.json').read_text())
assert set(map(Path, manifest['link_inputs'])) == {archive, utc_archive}
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
needed = execute(['readelf', '-d', exe]).decode()
assert [line.split('[')[-1].split(']')[0] for line in needed.splitlines() if 'NEEDED' in line] == ['libc.so.6']
for zone in ('UTC0', 'America/New_York'):
    before = int(time.time())
    raw = execute([exe], env={**os.environ, 'TZ': zone})
    after = int(time.time())
    assert raw.startswith(reference), (zone, raw, reference)
    reads = list(map(int, raw[len(reference):].splitlines()))
    assert len(reads) == 3 and all(min(before, after) <= item <= max(before, after) for item in reads)

unused = Path(os.fsdecode(scpp('build', project('unused', 'echo dt_format_iso_utc(0);', api=True)).strip()))
assert b'timelib_' not in execute(['nm', unused])
assert b'scpp_datetime_date_calendar' not in execute(['nm', unused])

hook = work/'date-hook.c'
hook.write_text(r'''
#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

extern void *__libc_malloc(size_t size);
extern void __libc_free(void *memory);
static int samples, armed, allocations, released;
static void *first;

void *malloc(size_t size) {
    if (armed && ++allocations == 2) {
        armed = 0;
        return NULL;
    }
    void *result = __libc_malloc(size);
    if (armed && allocations == 1) first = result;
    return result;
}

void free(void *memory) {
    if (first != NULL && memory == first) released = 1;
    __libc_free(memory);
}

int clock_gettime(clockid_t clock, struct timespec *sample) {
    const char *mode = getenv("PROBE_DATE_MODE");
    if (clock != CLOCK_REALTIME || ++samples > 3 || mode == NULL) _Exit(120);
    if (strcmp(mode, "failure") == 0) { errno = EIO; return -1; }
    sample->tv_sec = -samples;
    sample->tv_nsec = strcmp(mode, "invalid") == 0 ? -1 : 999999999;
    if (strcmp(mode, "allocation-failure") == 0) armed = 1;
    return 0;
}

__attribute__((destructor))
static void verify(void) {
    const char *mode = getenv("PROBE_DATE_MODE");
    if (samples != (strcmp(mode, "samples") == 0 ? 3 : 1)) _Exit(121);
    if (strcmp(mode, "allocation-failure") == 0 && (allocations != 2 || !released)) _Exit(122);
}
''')
shared = work/'date-hook.so'
execute(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', hook, '-o', shared])

def injected(app, mode, **kwargs):
    exe = Path(os.fsdecode(scpp('build', app).strip()))
    return execute([exe], env={**os.environ, 'LD_PRELOAD': str(shared), 'PROBE_DATE_MODE': mode}, **kwargs)

alias = project('samples', r'''
function forward(?int $stamp): string {return date("U", $stamp);}
function mutate(string &$format): int {$format="changed"; return 0;}
$stamp ?int=null;
$format string="U";
echo date("U"),"|",date("U",null),"|",forward($stamp),"|",date("U",0),"|",date("U",-1),
    "|",date($format,mutate($format)),"|",$format;
''')
assert injected(alias, 'samples') == b'-1|-2|-3|0|-1|0|changed'
caller = project('rollback', r'''
$format= str_repeat("r", 100);
$out string="previous";
try {
    try {$out=date($format);}
    catch (Exception $failure) {echo $failure->get_message(),"|",$failure->get_file(),"|",$failure->get_line(),"|";}
} finally {
    echo $out,"|",strlen($format);
}
''')
assert injected(caller, 'failure') == b'datetime host clock read failed||0|previous|100'
assert injected(caller, 'invalid') == b'datetime host clock sample is invalid||0|previous|100'
assert injected(caller, 'allocation-failure', status=1, stderr=b'allocation_failed\n') == b'previous|100'

for index, (source, flavor, dependencies, message) in enumerate((
        ('date("U", 0)', 'phs', {}, b'Unknown function: date'),
        ('date()', 'phs', grant, b'Argument count mismatch'),
        ('date("U", 0, 0)', 'phs', grant, b'Argument count mismatch'),
        ('date("U", 0)', 'cpp', grant, b'Unknown function: date'),
        ('date("U", 0)', 'py', grant, b'Unknown function: date'),
        ('date("U", 0)', 'js', grant, b'Unknown function: date'),
        (r'datetime\date_at("U", 0)', 'phs', grant, b'Unknown function:'),
        (r'\datetime_date_calendar()', 'phs', grant, b'Unknown function:'),
        ('strtotime("now")', 'phs', grant, b'Unknown function:'),
)):
    ending = chr(10) if flavor == 'py' else ';'
    scpp('check', project(f'closed-{index}', source+ending, dependencies=dependencies, api=True, flavor=flavor), message)

clock_generation = execute([php, stage/'publish_datetime_clock.php', '--activate']).decode().strip()
assert execute([php, stage/'publish_datetime_date.php', '--activate']).decode().strip() == generation
assert json.loads((stage/'runtime_2/datetime-clock/module.json').read_text())['publication'] == clock_generation
assert scpp('run', project('clock-and-date', 'dt_sleep_ms(0); echo date("U", 0);', api=True)) == b'0'
print('Staged PHP date frozen UTC tokens, bytes, optional sampling, C-only linking and rollback passed')
