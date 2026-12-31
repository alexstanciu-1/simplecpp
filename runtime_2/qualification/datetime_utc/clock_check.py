"""Qualify the private Runtime 2 clocks through a relocated archive."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')


def host(command):
    result = subprocess.run(command, cwd=stage, capture_output=True, timeout=30)
    assert result.returncode == 0 and not result.stderr, result
    return result.stdout


catalog = stage/'runtime_2/module.json'
before = catalog.read_bytes()
published = work/'published'
generation = host([php, stage/'publish_datetime_clock.php', published]).decode().strip()
assert catalog.read_bytes() == before
archive = published.rename(work/'relocated archive')
interface = json.loads((archive/generation/'interface.json').read_text())
operations = {
    r'datetime\now_unix_seconds': 'int64',
    r'datetime\now_unix_millis': 'int64',
    r'datetime\monotonic_millis': 'int64',
    r'datetime\monotonic_micros': 'uint64',
    r'datetime\monotonic_nanos': 'uint64',
    r'datetime\sleep_millis': 'void',
    r'datetime\microtime': 'string',
}
assert set(interface['functions']) == set(operations)
for name, type_name in operations.items():
    header = interface['functions'][name]
    inputs = [dict(name='millis', mode='value', type='int64')] if type_name == 'void' else []
    assert header['parameters'] == inputs and header['result'] == type_name
    abi = {'uint64': 'ordinary-v2', 'void': 'ordinary-v2', 'string': 'managed-v1'}
    assert header.get('abi') == abi.get(type_name)
assert 'datetime-clock' in interface['services']
assert {path.suffix for path in archive.rglob('*') if path.is_file()} == {'.a', '.json'}
archive_file, = (archive/generation).glob('*.a')
symbols = host(['nm', '-u', archive_file])
assert b' U clock_gettime\n' in symbols and b'__divti3' not in symbols and b'__cxa_' not in symbols

app = work/'app'
app.mkdir()
(app/'module.json').write_text(json.dumps({
    'name': 'clock-qualification', 'sources': ['main.phs', 'relay.phs'], 'general_api': True,
    'dependencies': {'runtime': {'modules': ['numeric']}, 'runtime-datetime-clock': {'path': '../relocated archive'}},
}))
(app/'relay.phs').write_text(r'''
function relay_signed(int $selector): int {
    if ($selector === 0) {return datetime\now_unix_seconds();}
    if ($selector === 1) {return datetime\now_unix_millis();}
    return datetime\monotonic_millis();
}
function relay_unsigned(int $selector): uint64 {
    if ($selector === 3) {return datetime\monotonic_micros();}
    return datetime\monotonic_nanos();
}
''')
(app/'main.phs').write_text(r'''
function signed_sample(int $selector): void {
    $out int = 17;
    try {$out = relay_signed($selector);}
    catch (Exception $failure) {
        echo $out,"|",$failure->get_message(),"|",$failure->get_file(),"|",$failure->get_line();
        return;
    }
    echo $out;
}
function unsigned_sample(int $selector): void {
    $out uint64 = stable_hash_string_u64("abc");
    try {$out = relay_unsigned($selector);}
    catch (Exception $failure) {
        echo $out,"|",$failure->get_message(),"|",$failure->get_file(),"|",$failure->get_line();
        return;
    }
    echo $out;
}
$args=cli_arguments();
$selector int = (int)$args[1];
if ($selector < 3) {signed_sample($selector);}
else {unsigned_sample($selector);}
''')
provider = stage/'datetime'
detached = provider.rename(work/'detached source')
try:
    exe = Path(os.fsdecode(host([php, stage/'scpp', 'build', app]).strip()))
finally:
    detached.rename(provider)
manifest = json.loads((app/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
assert [Path(path) for path in manifest['link_inputs']] == [archive_file]
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
needed = host(['readelf', '-d', exe]).decode()
assert [line.split('[')[-1].split(']')[0] for line in needed.splitlines() if 'NEEDED' in line] == ['libc.so.6']

hook = work/'clock-hook.c'
hook.write_text(r'''
#define _GNU_SOURCE
#include <dlfcn.h>
#include <inttypes.h>
#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static int samples;

int clock_gettime(clockid_t clock, struct timespec *sample) {
    const char *mode = getenv("PROBE_CLOCK_MODE");
    const char *which = getenv("PROBE_CLOCK_ID");
    if (mode == NULL || which == NULL || clock != atoi(which) || ++samples != 1) _Exit(120);
    if (strcmp(mode, "native") == 0) {
        int (*real_read)(clockid_t, struct timespec *) = dlsym(RTLD_NEXT, "clock_gettime");
        if (real_read == NULL) _Exit(121);
        return real_read(clock, sample);
    }
    if (strcmp(mode, "failure") == 0) { errno = EIO; return -1; }
    sample->tv_sec = strtoimax(getenv("PROBE_CLOCK_SECONDS"), NULL, 10);
    sample->tv_nsec = strtoimax(getenv("PROBE_CLOCK_NANOS"), NULL, 10);
    return 0;
}

__attribute__((destructor))
static void verify_count(void) {
    if (samples != 1) _Exit(122);
}
''')
shared = work/'clock-hook.so'
host(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', hook, '-o', shared])


def observe(operation, mode, seconds=0, nanos=0):
    env = {**os.environ, 'LC_ALL': 'C', 'LD_PRELOAD': str(shared), 'PROBE_CLOCK_MODE': mode,
           'PROBE_CLOCK_ID': str(int(operation >= 2)), 'PROBE_CLOCK_SECONDS': str(seconds),
           'PROBE_CLOCK_NANOS': str(nanos)}
    seen = subprocess.run([exe, str(operation)], text=True, capture_output=True, env=env, timeout=5)
    assert seen.returncode == 0 and not seen.stderr, (operation, mode, seconds, nanos, seen)
    return seen.stdout


tick_divisors = (1_000_000_000, 1_000_000, 1_000_000, 1_000, 1)
for operation, divisor in enumerate(tick_divisors):
    reference = time.monotonic_ns if operation >= 2 else time.time_ns
    lower = reference()//divisor
    native = int(observe(operation, 'native'))
    upper = reference()//divisor
    assert min(lower, upper) <= native <= max(lower, upper), (operation, lower, native, upper)

signed_min, signed_max, unsigned_max = -(1 << 63), (1 << 63)-1, (1 << 64)-1
old_unsigned = '16654208175385433931'
count = 0


def check(operation, seconds, nanos, mode='sample'):
    global count
    old = old_unsigned if operation >= 3 else '17'
    if mode == 'failure':
        expected = f'{old}|datetime host clock read failed||0'
    elif not 0 <= nanos < 1_000_000_000:
        expected = f'{old}|datetime host clock sample is invalid||0'
    else:
        duration = seconds*1_000_000_000+nanos
        divisor = tick_divisors[operation]
        result = -((-duration)//divisor) if operation != 0 and duration < 0 else duration//divisor
        low, high = (0, unsigned_max) if operation >= 3 else (signed_min, signed_max)
        expected = str(result) if low <= result <= high else f'{old}|datetime duration is outside target range||0'
    assert observe(operation, mode, seconds, nanos) == expected, (operation, seconds, nanos, mode, expected)
    count += 1


for operation, divisor in enumerate(tick_divisors):
    check(operation, 0, 0, 'failure')
    for seconds, nanos in ((0, 0), (-1, 999_999_999), (-2, 1), (12, 123_456_789), (0, -1), (0, 1_000_000_000)):
        check(operation, seconds, nanos)
    low, high = (0, unsigned_max) if operation >= 3 else (signed_min, signed_max)
    for result in (low-1, low, low+1, high-1, high, high+1, (1 << 63)-1, 1 << 63):
        seconds, nanos = divmod(result*divisor, 1_000_000_000)
        for adjustment in (0, divisor-1):
            if signed_min <= seconds <= signed_max:
                check(operation, seconds, nanos+adjustment)

for source, message in (
        (r'\datetime_clock_monotonic_nanos($status);', b'datetime_clock_monotonic_nanos'),
        (r'\datetime_clock_failure("failure");', b'datetime_clock_failure'),
        ('dt_now();', b'dt_now'),
):
    (app/'main.phs').write_text('$status=0;\n' + source)
    denied = subprocess.run([php, stage/'scpp', 'check', app], cwd=stage, capture_output=True, timeout=30)
    assert denied.returncode == 1 and b'Unknown function:' in denied.stderr and message in denied.stderr, denied

narrow = work/'unsigned-input'
narrow.mkdir()
(narrow/'module.json').write_text(json.dumps({
    'name': 'unsigned-input', 'kind': 'library', 'sources': ['provider.phs'],
    'dependencies': {'runtime': {'modules': ['numeric']}},
}))
(narrow/'provider.phs').write_text('export function relay_unsigned(uint64 $value): uint64 {return $value;}')
denied = subprocess.run([php, stage/'scpp', 'build', narrow], cwd=stage, capture_output=True, timeout=30)
assert denied.returncode == 1 and b'Unsupported export parameter' in denied.stderr, denied

print('Five single-sample Linux clocks and', count, 'relocated archive conversion and failure checks passed')
