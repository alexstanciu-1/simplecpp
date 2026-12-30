"""Qualify staged PHP microtime through its ordinary Runtime 2 clock archive."""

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


def execute(args, *, failure=None):
    seen = subprocess.run(args, cwd=stage, capture_output=True, timeout=30)
    if failure is not None:
        assert seen.returncode == 1 and not seen.stdout and failure in seen.stderr, seen
    else:
        assert seen.returncode == 0 and not seen.stderr, seen
    return seen.stdout


def project(name, source, *, dependencies=grant, api=False, flavor='phs'):
    app = work/name
    app.mkdir()
    main = f'main.{flavor}'
    (app/'module.json').write_text(json.dumps({
        'name': name, 'general_api': api, 'dependencies': dependencies,
    }))
    (app/main).write_text(source)
    return app


catalog = stage/'runtime_2/module.json'
original = catalog.read_bytes()
app = project('observe', r'''
$out string="previous";
try {
    try {
        $out=local_sample();
    } catch (Exception $failure) {
        echo $failure->get_message(),"|",$failure->get_file(),"|",$failure->get_line(),"|";
    }
} finally {
    echo $out;
}
''')
(app/'relay.phs').write_text('function local_sample():string {return microtime();}')
execute([php, stage/'scpp', 'check', app], failure=b'Unknown submodule: runtime::datetime')
utc_generation = execute([php, stage/'publish_datetime_utc.php', '--activate']).decode().strip()
execute([php, stage/'scpp', 'check', app], failure=b'Unknown function: microtime')
generation = execute([php, stage/'publish_datetime_clock.php', '--activate']).decode().strip()
assert json.loads(catalog.read_text())['modules'] == {
    **json.loads(original)['modules'], 'datetime': 'datetime', 'datetime-clock': 'datetime-clock',
}
clock = stage/'runtime_2/datetime-clock'/generation
interface = json.loads((clock/'interface.json').read_text())
export = interface['functions'][r'datetime\microtime']
assert export['parameters'] == [] and export['result'] == 'string' and export['abi'] == 'managed-v1'
product, = clock.glob('*.a')
utc_product, = (stage/'runtime_2/datetime'/utc_generation).glob('*.a')
symbols = execute(['nm', '-u', product])
assert b' U clock_gettime\n' in symbols and b'__cxa_' not in symbols

provider = stage/'datetime'
assert 'ClockSample' not in json.dumps(interface)
source = provider/'sample.phs'
saved = source.read_text()
published = catalog.read_bytes()
try:
    for old, new, diagnostic in (
        ('public int $seconds;\n\tpublic int $nanos;', 'public int $nanos;\n\tpublic int $seconds;', b'private native output record'),
        ('public int $seconds;', 'public float64 $seconds;', b'public writable signed words'),
        ('data struct ClockSample', 'export data struct ClockSample', b'export requires a checked projection endpoint'),
    ):
        assert saved.count(old) == 1
        source.write_text(saved.replace(old, new))
        execute([php, stage/'publish_datetime_clock.php', '--activate'], failure=diagnostic)
        assert catalog.read_bytes() == published
finally:
    source.write_text(saved)
assert execute([php, stage/'publish_datetime_clock.php', '--activate']).decode().strip() == generation

detached = provider.rename(work/'detached source')
try:
    exe = Path(os.fsdecode(execute([php, stage/'scpp', 'build', app]).strip()))
finally:
    detached.rename(provider)
artifacts = app/'.scpp/debug/compiler/generated'
manifest = json.loads((artifacts/'llvm-manifest.json').read_text())
assert set(map(Path, manifest['link_inputs'])) == {product, utc_product}
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
needed = execute(['readelf', '-d', exe]).decode()
assert [line.split('[')[-1].split(']')[0] for line in needed.splitlines() if 'NEEDED' in line] == ['libc.so.6']

hook = work/'realtime-hook.c'
hook.write_text(r'''
#define _GNU_SOURCE
#include <dlfcn.h>
#include <inttypes.h>
#include <errno.h>
#include <stdlib.h>
#include <string.h>
#include <time.h>

static int samples, armed, allocation_failed;
extern void *__libc_malloc(size_t size);

void *malloc(size_t size) {
    if (armed) {
        armed = 0;
        allocation_failed = 1;
        return NULL;
    }
    return __libc_malloc(size);
}

int clock_gettime(clockid_t clock, struct timespec *sample) {
    const char *mode = getenv("PROBE_MICROTIME");
    if (mode == NULL || clock != CLOCK_REALTIME || ++samples != 1) _Exit(120);
    if (strcmp(mode, "native") == 0) {
        int (*real_read)(clockid_t, struct timespec *) = dlsym(RTLD_NEXT, "clock_gettime");
        if (real_read == NULL) _Exit(121);
        return real_read(clock, sample);
    }
    if (strcmp(mode, "failure") == 0) {
        sample->tv_sec = 99;
        sample->tv_nsec = 123;
        errno = EIO;
        return -1;
    }
    sample->tv_sec = strtoimax(getenv("PROBE_CLOCK_SECONDS"), NULL, 10);
    sample->tv_nsec = strtoimax(getenv("PROBE_CLOCK_NANOS"), NULL, 10);
    if (strcmp(mode, "allocation-failure") == 0) armed = 1;
    return 0;
}

__attribute__((destructor))
static void verify_count(void) {
    if (samples != 1 || (strcmp(getenv("PROBE_MICROTIME"), "allocation-failure") == 0 && !allocation_failed)) _Exit(122);
}
''')
shared = work/'realtime-hook.so'
execute(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', hook, '-o', shared])


def observe(mode, seconds=0, nanos=0, *, status=0, stderr=b''):
    env = {**os.environ, 'LC_ALL': 'C', 'LD_PRELOAD': str(shared), 'PROBE_MICROTIME': mode,
           'PROBE_CLOCK_SECONDS': str(seconds), 'PROBE_CLOCK_NANOS': str(nanos)}
    seen = subprocess.run([exe], capture_output=True, env=env, timeout=5)
    assert seen.returncode == status and seen.stderr == stderr, (mode, seconds, nanos, seen)
    return seen.stdout


before = time.time_ns()//1000
whole = observe('native').decode()
after = time.time_ns()//1000
fraction, epoch = whole.split(' ')
assert len(fraction) == 10 and fraction[:2] == '0.' and fraction[-2:] == '00'
assert min(before, after) <= int(epoch)*1_000_000 + int(fraction[2:8]) <= max(before, after)
for seconds, nanos in (
        (0, 0), (17, 1000), (1, 123_456_789), (-1, 1), (-1, 999_999_999),
        (-86400, 256001), (-(1 << 63), 123), ((1 << 63)-1, 999_999_999),
):
    expected = f'0.{nanos//1000:06}00 {seconds}'
    assert observe('sample', seconds, nanos).decode() == expected
assert observe('failure') == b'datetime host clock read failed||0|previous'
for nanos in (-1, 1_000_000_000):
    assert observe('sample', 0, nanos) == b'datetime host clock sample is invalid||0|previous'
assert observe('allocation-failure', -(1 << 63), 123, status=1, stderr=b'allocation_failed\n') == b'previous'

# Observe the SDK-local destination directly when a failing native call wrote both words.
source = provider/'clock.phs'
saved = source.read_text()
try:
    instrumented = saved[:saved.index('export function microtime()')] + """
export function microtime(): string {
    $sample ClockSample;
    $sample->seconds = 17;
    $sample->nanos = 19;
    try { read_sample($sample, false); }
    catch (\\SystemException $failure) { if ($failure->native_code !== 5) { return "wrong error"; } }
    return (string)$sample->seconds . ":" . (string)$sample->nanos;
}
"""
    # Even another unit in the same archive cannot call the native service directly.
    source.write_text(instrumented.replace('read_sample($sample, false);', r'\scpp\native\time\read_realtime($sample);'))
    execute([php, stage/'publish_datetime_clock.php', '--activate'], failure=b'Unknown function:')
    assert catalog.read_bytes() == published
    source.write_text(instrumented)
    assert execute([php, stage/'publish_datetime_clock.php', '--activate']).decode().strip() != generation
    witness = project('native-rollback', 'echo microtime();')
    exe = Path(os.fsdecode(execute([php, stage/'scpp', 'build', witness]).strip()))
    assert observe('failure') == b'17:19'
finally:
    source.write_text(saved)
    assert execute([php, stage/'publish_datetime_clock.php', '--activate']).decode().strip() == generation

for index, (source, flavor, dependencies, message) in enumerate((
        ('microtime()', 'phs', {}, b'Unknown function: microtime'),
        ('microtime(true)', 'phs', grant, b'Argument count mismatch'),
        ('microtime()', 'cpp', grant, b'Unknown function: microtime'),
        ('microtime()', 'py', grant, b'Unknown function: microtime'),
        ('microtime()', 'js', grant, b'Unknown function: microtime'),
        (r'datetime\microtime()', 'phs', grant, b'Unknown function:'),
        (r'\scpp\native\time\read_realtime()', 'phs', grant, b'Unknown function:'),
        (r'\datetime_realtime_parts()', 'phs', grant, b'Unknown function:'),
)):
    ending = chr(10) if flavor == 'py' else ';'
    denied = project(f'closed-{index}', source+ending, dependencies=dependencies, api=True, flavor=flavor)
    execute([php, stage/'scpp', 'check', denied], failure=message)
print('PHP microtime single-sample, exact signed text, clock failures and allocation rollback passed')
