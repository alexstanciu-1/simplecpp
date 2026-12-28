"""Qualify the optional Runtime 2 clocks through the trusted staged datetime catalog."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')
catalog = stage/'runtime_2/module.json'
utc = stage/'runtime_2/datetime'
clock = stage/'runtime_2/datetime-clock'
grant = {'runtime': {'modules': ['datetime']}}


def execute(args, *, failure=None, env=None):
    seen = subprocess.run(args, cwd=stage, env=env, capture_output=True, timeout=30)
    if failure is not None:
        assert seen.returncode == 1 and not seen.stdout and failure in seen.stderr, seen
    else:
        assert seen.returncode == 0 and not seen.stderr, seen
    return seen.stdout


def scpp(command, app, failure=None):
    return execute([php, stage/'scpp', command, app], failure=failure)


def project(name, source, *, dependencies=grant, api=True, flavor='phs'):
    app = work/name
    app.mkdir()
    main = f'main.{flavor}'
    (app/'module.json').write_text(json.dumps({
        'name': name, 'sources': [main], 'general_api': api, 'dependencies': dependencies,
    }))
    (app/main).write_text(source)
    return app


def install(package, *, failure=None):
    return execute([php, stage/f'publish_datetime_{package}.php', '--activate'], failure=failure).decode().strip()


original = catalog.read_bytes()
install('clock', failure=b'Activate the staged Runtime 2 UTC datetime archive before installing clocks')
assert catalog.read_bytes() == original and not clock.exists()
clock_only = project('clock-only', 'echo dt_now();')
utc_only = project('utc-only', 'echo dt_format_iso_utc(-1);')
php_time = project('php-time', 'echo time();', api=False)
scpp('check', clock_only, b'Unknown submodule: runtime::datetime')
utc_generation = install('utc')
assert scpp('run', utc_only) == b'1969-12-31T23:59:59Z'
scpp('check', clock_only, b'Unknown function: dt_now')
scpp('check', php_time, b'Unknown function: time')
scpp('check', project('utc-without-sleep', 'dt_sleep_ms(0);'), b'Unknown function: dt_sleep_ms')

generation = install('clock')
selected = json.loads(catalog.read_text())
assert selected['modules'] == {**json.loads(original)['modules'], 'datetime': 'datetime', 'datetime-clock': 'datetime-clock'}
assert install('clock') == generation

caller = project('coexistence', r'''
$width int16=8;
$time int=time();
$seconds int=dt_now();
$millis int=dt_now_ms();
$ticks int=dt_monotonic_ms();
$micros uint64=dt_monotonic_us();
$nanos uint64=dt_monotonic_ns();
echo $width,"|",$time,"|",$seconds,"|",$millis,"|",$ticks,"|",$micros,"|",$nanos,"|";
$stamp int=17;
take($stamp,$error,$ok)=dt_parse_iso_utc(dt_format_iso_utc(-1));
if (!$ok || $stamp!==-1) {return 1;}
echo $stamp;
''')
exe = Path(os.fsdecode(scpp('build', caller).strip()))
artifacts = caller/'.scpp/debug/compiler/generated'
manifest = json.loads((artifacts/'llvm-manifest.json').read_text())
clock_archive, = (clock/generation).glob('*.a')
utc_archive, = (utc/utc_generation).glob('*.a')
assert set(map(Path, manifest['link_inputs'])) == {utc_archive, clock_archive}
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
needed = execute(['readelf', '-d', exe]).decode()
assert [line.split('[')[-1].split(']')[0] for line in needed.splitlines() if 'NEEDED' in line] == ['libc.so.6']
metadata_path = clock/generation/'interface.json'
metadata = json.loads(metadata_path.read_text())
seconds_symbol = metadata['functions'][r'datetime\now_unix_seconds']['symbol']
ir = ''.join(path.read_text() for path in artifacts.glob('llvm-*.ll'))
assert ir.count(f'call {{ i64, i64 }} @{seconds_symbol}()') == 2

hook = work/'clock-hook.c'
hook.write_text(r'''
#define _POSIX_C_SOURCE 200809L
#include <stdlib.h>
#include <time.h>

static int seen;

int clock_gettime(clockid_t clock, struct timespec *sample) {
    static const time_t seconds[] = {-1, -2, -2, 1, 18446744073709L, 18446744073L};
    static const long nanos[] = {999999999, 123, 1, 234567890, 551615999, 709551615};
    if (seen >= 6 || clock != (seen < 3 ? CLOCK_REALTIME : CLOCK_MONOTONIC)) _Exit(120);
    sample->tv_sec = seconds[seen];
    sample->tv_nsec = nanos[seen++];
    return 0;
}

__attribute__((destructor))
static void verify_count(void) {
    if (seen != 6) _Exit(121);
}
''')
shared = work/'clock-hook.so'
execute(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', hook, '-o', shared])
assert execute([exe], env={**os.environ, 'LD_PRELOAD': str(shared)}) == (
    b'8|-1|-2|-1999|1234|18446744073709551615|18446744073709551615|-1'
)

general_calls = ('dt_now()', 'dt_now_ms()', 'dt_monotonic_ms()', 'dt_monotonic_us()', 'dt_monotonic_ns()', 'dt_sleep_ms(0)')
for flavor in ('cpp', 'phs', 'js', 'py'):
    ending = '\n' if flavor == 'py' else ';\n'
    for api in (False, True):
        general = project(f'general-{flavor}-{int(api)}', ending.join((*general_calls, 'return 0')) + ending,
                          flavor=flavor, api=api)
        php_alias = project(f'alias-{flavor}-{int(api)}', f'time(){ending}return 0{ending}', flavor=flavor, api=api)
        if api or flavor == 'cpp':
            assert not scpp('run', general)
        else:
            scpp('check', general, b'Unknown function: dt_now')
        if flavor == 'phs':
            assert not scpp('run', php_alias)
        else:
            scpp('check', php_alias, b'Unknown function: time')

for index, source in enumerate(('time(1)', 'dt_now(1)', 'dt_monotonic_us(1)')):
    scpp('check', project(f'arity-{index}', f'{source};'), b'Argument count mismatch')
for index, source in enumerate((
        r'\datetime_clock_monotonic_nanos($status)', r'\datetime_clock_failure("failure")',
        r'datetime\now_unix_seconds()', 'date("Y")', 'strtotime("today")',
        'dt_format_now("Y")', 'dt_parse("today")',
)):
    scpp('check', project(f'closed-{index}', f'$status=0;\n{source};'), b'Unknown function:')

for name, dependencies in (
        ('numeric-only', {'runtime': {'modules': ['numeric']}}),
        ('extension-only', {'runtime': {'modules': ['datetime-clock']}}),
        ('ordinary-import', {'runtime-datetime-clock': {'path': str(clock)}}),
):
    scpp('check', project(name, 'time(); dt_now();', dependencies=dependencies), b'Unknown function: time')

# A valid ordinary signed result is an incompatible clock publication for this role.
selected_clock = clock/'module.json'
metadata['functions'][r'datetime\monotonic_nanos']['result'] = 'int64'
del metadata['functions'][r'datetime\monotonic_nanos']['abi']
changed = json.dumps(metadata).encode()
incorrect = sha256(changed).hexdigest()
bad = clock/incorrect
bad.mkdir()
(bad/'interface.json').write_bytes(changed)
shutil.copy2(clock_archive, bad/clock_archive.name)
selected_clock.write_text(json.dumps({**json.loads(selected_clock.read_text()), 'publication': incorrect}))
scpp('check', caller, b'Incompatible Runtime 2 datetime clock exports')
assert install('clock') == generation

selected_clock.unlink()
scpp('check', caller, b'Missing module manifest')
assert install('clock') == generation
clock_archive.unlink()
scpp('check', caller, b'Missing or stale archive for runtime-datetime-clock')
assert install('clock') == generation
clock_archive.write_bytes(b'damaged clock archive')
scpp('check', utc_only, b'Missing or stale archive for runtime-datetime-clock')
assert install('clock') == generation
utc_archive.write_bytes(b'damaged UTC archive')
scpp('check', caller, b'Missing or stale archive for runtime-datetime-utc')
install('clock', failure=b'Missing or stale archive for runtime-datetime-utc')
assert install('utc') == utc_generation
assert json.loads(catalog.read_text()) == selected
assert scpp('run', utc_only) == b'1969-12-31T23:59:59Z'
assert scpp('build', caller).strip() == os.fsencode(exe)
# Installing default fields must leave the clock publisher's private scalar
# build independent of the catalog defaults and preserve all provider pins.
fields = stage/'runtime_2/fields'
fields_generation = execute([php, stage/'publish_fields.php']).decode().strip()
with_fields = catalog.read_bytes()
clock_interface = metadata_path.read_bytes()
assert install('clock') == generation
assert catalog.read_bytes() == with_fields and metadata_path.read_bytes() == clock_interface
assert json.loads((fields/'module.json').read_text())['publication'] == fields_generation
assert json.loads((utc/'module.json').read_text())['publication'] == utc_generation
assert json.loads(clock_interface)['requires'] == {}
both = project('datetime-and-default-fields', r'''
$parts=explode(",", "a,b");
$sample=microtime();
$ticks uint64=dt_monotonic_ns();
dt_sleep_ms(0);
if (count($parts)!==2 || strlen($sample)<12) {return 1;}
echo $parts[0],"|",dt_format_iso_utc(-1);
''')
assert scpp('run', both) == b'a|1969-12-31T23:59:59Z'
print('Clock catalog, flavors, PHP time identity, UTC coexistence and independent archive recovery passed')
