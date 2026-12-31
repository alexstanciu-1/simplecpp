"""Qualify the staged Runtime 2 sleep role with native and injected host waits."""

import json
import os
from pathlib import Path
import subprocess
import sys

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')


def run(args, *, failure=None, env=None, timeout=30):
    seen = subprocess.run(args, cwd=stage, env=env, capture_output=True, timeout=timeout)
    if failure is not None:
        assert seen.returncode == 1 and failure in seen.stderr, seen
    else:
        assert seen.returncode == 0 and not seen.stderr, seen
    return seen.stdout


run([php, stage/'publish_datetime_utc.php', '--activate'])
root = stage/'runtime_2/datetime-clock'
generation = run([php, stage/'publish_datetime_clock.php', '--activate']).decode().strip()
interface = json.loads((root/generation/'interface.json').read_text())
sleep = interface['functions'][r'datetime\sleep_millis']
assert sleep['parameters'] == [dict(name='millis', mode='value', type='int64')]
assert sleep['result'] == 'void' and sleep['abi'] == 'ordinary-v2'
assert 'datetime-sleep' in interface['services']
archive, = (root/generation).glob('*.a')
symbols = run(['nm', '-u', archive])
assert b' U clock_nanosleep\n' in symbols and b'__cxa_' not in symbols

app = work/'sleep'
app.mkdir()
(app/'module.json').write_text(json.dumps({
    'name': 'staged-sleep', 'sources': ['main.phs', 'relay.phs'], 'general_api': True,
    'dependencies': {'runtime': {'modules': ['datetime']}},
}))
(app/'relay.phs').write_text(r'''
function relay_sleep(int $millis): void {
    dt_sleep_ms($millis);
}
''')
(app/'main.phs').write_text(r'''
$args=cli_arguments();
$millis int=(int)$args[1];
echo "before|";
try {
    relay_sleep($millis);
    echo "after";
} catch (SystemException $failure) {
    if ($failure->domain !== SystemErrorDomain::Posix) { return 1; }
    echo $failure->get_message(),"|",$failure->get_file(),"|",$failure->get_line(),"|",$failure->native_code;
    if ($failure->status === SystemStatus::InvalidArgument) { echo "|invalid"; }
    else if ($failure->status === SystemStatus::IoError) { echo "|io"; }
    else { return 2; }
} catch (Exception $failure) {
    echo $failure->get_message(),"|",$failure->get_file(),"|",$failure->get_line();
}
''')
exe = Path(os.fsdecode(run([php, stage/'scpp', 'build', app]).strip()))
utc_generation = json.loads((stage/'runtime_2/datetime/module.json').read_text())['publication']
utc_archive, = (stage/'runtime_2/datetime'/utc_generation).glob('*.a')
artifacts = app/'.scpp/debug/compiler/generated'
manifest = json.loads((artifacts/'llvm-manifest.json').read_text())
assert set(map(Path, manifest['link_inputs'])) == {utc_archive, archive}
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
ir = ''.join(path.read_text() for path in artifacts.glob('llvm-*.ll'))
assert f"call i64 @{sleep['symbol']}(i64 " in ir
needed = run(['readelf', '-d', exe]).decode()
assert [line.split('[')[-1].split(']')[0] for line in needed.splitlines() if 'NEEDED' in line] == ['libc.so.6']

hook = work/'sleep-hook.c'
hook.write_text(r'''
#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <time.h>

static FILE *plan;

__attribute__((constructor))
static void open_plan(void) {
    const char *path = getenv("PROBE_SLEEP_PLAN");
    if (path == NULL || (plan = fopen(path, "r")) == NULL) _Exit(120);
}

int clock_nanosleep(clockid_t clock, int flags, const struct timespec *request, struct timespec *remaining) {
    long seconds, nanos, left_seconds, left_nanos;
    int status;
    if (clock != CLOCK_MONOTONIC || flags != 0 || request == remaining
        || fscanf(plan, "%ld %ld %d %ld %ld", &seconds, &nanos, &status, &left_seconds, &left_nanos) != 5
        || request->tv_sec != seconds || request->tv_nsec != nanos) _Exit(121);
    if (status == -1) {
        int (*real_sleep)(clockid_t, int, const struct timespec *, struct timespec *) = dlsym(RTLD_NEXT, "clock_nanosleep");
        struct timespec before, after;
        if (real_sleep == NULL || clock_gettime(CLOCK_MONOTONIC, &before) != 0) _Exit(122);
        status = real_sleep(clock, flags, request, remaining);
        if (status != 0 || clock_gettime(CLOCK_MONOTONIC, &after) != 0) _Exit(123);
        int64_t elapsed = (after.tv_sec - before.tv_sec) * INT64_C(1000000000) + after.tv_nsec - before.tv_nsec;
        if (elapsed < seconds * INT64_C(1000000000) + nanos) _Exit(124);
    }
    if (status == 4) {
        remaining->tv_sec = left_seconds;
        remaining->tv_nsec = left_nanos;
    }
    errno = EACCES;  // clock_nanosleep returns its error directly.
    return status;
}

__attribute__((destructor))
static void verify_plan(void) {
    long unconsumed;
    if (fscanf(plan, "%ld", &unconsumed) != EOF) _Exit(125);
    fclose(plan);
}
''')
shared = work/'sleep-hook.so'
run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', hook, '-o', shared])
plan = work/'plan'


def observe(millis, rows, *, failed=False, native=b""):
    plan.write_text(''.join(' '.join(map(str, row))+'\n' for row in rows))
    env = {**os.environ, 'LC_ALL': 'C', 'LD_PRELOAD': str(shared), 'PROBE_SLEEP_PLAN': str(plan)}
    assert run([exe, str(millis)], env=env, timeout=3) == (
        b'before|datetime host sleep failed||0' + native if failed else b'before|after'
    ), (millis, rows)


day = (86400, 0, 0, 0, 0)
observe(0, [])
observe(-1, [])
observe(-(1 << 63), [])
observe(3, [(0, 3_000_000, -1, 0, 0)])
observe(86_400_000, [day])
observe(86_400_000, [(86400, 0, 4, 86400, 0), day])
observe(86_400_001, [day, (0, 1_000_000, 0, 0, 0)])
observe(2*86_400_000+1_250, [day, day, (1, 250_000_000, 0, 0, 0)])
observe(86_400_005, [(86400, 0, 4, 86399, 937_500_000), (86399, 937_500_000, 4, 0, 500_000),
                    (0, 500_000, 0, 0, 0), (0, 5_000_000, 0, 0, 0)])
observe(1, [(0, 1_000_000, 4, 0, 0), (0, 0, 0, 0, 0)])
observe((1 << 63)-1, [day, day, (86400, 0, 22, 0, 0)], failed=True, native=b"|22|invalid")
observe(1, [(0, 1_000_000, 4, 0, 900), (0, 900, 5, 0, 0)], failed=True, native=b"|5|io")
for seconds, nanos in ((-1, 0), (0, -1), (0, 1_000_000_000), (86400, 1), (86401, 0)):
    observe(1, [(0, 1_000_000, 4, seconds, nanos)], failed=True)

exe = Path(os.fsdecode(run([php, stage/'scpp', 'build', app, '--release']).strip()))
observe(1, [(0, 1_000_000, 4, 0, 900), (0, 900, 5, 0, 0)], failed=True, native=b"|5|io")
observe(1, [(0, 1_000_000, 4, 0, 1_000_000_000)], failed=True)

ordinary = work/'ordinary-void'
ordinary.mkdir()
(ordinary/'module.json').write_text(json.dumps({
    'name': 'ordinary-void', 'kind': 'library', 'sources': ['sleep.phs'],
}))
(ordinary/'sleep.phs').write_text(r'namespace datetime; export function sleep_millis(int $millis): void {}')
run([php, stage/'scpp', 'build', ordinary], failure=b'Unsupported export')

(ordinary/'module.json').write_text(json.dumps({
    'name': 'runtime-datetime-clock', 'kind': 'library', 'sources': ['sleep.phs'],
}))
(ordinary/'sleep.phs').write_text(r'namespace datetime; export function sleep_millis(int &$millis): void {}')
run([php, stage/'scpp', 'build', ordinary], failure=b'Unsupported export')

(app/'main.phs').write_text(r'\datetime_sleep_chunk(0);')
run([php, stage/'scpp', 'check', app], failure=b'Unknown function:')
print('Staged void sleep, native timing, precise chunking, EINTR restart and bounded failure controls passed')
