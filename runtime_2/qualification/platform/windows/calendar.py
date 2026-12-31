"""Run native calendar and numeric checks from a Windows VS development prompt."""

from pathlib import Path
import os
import subprocess
import sys
import tempfile


def verify(sdk, work, extra):
    here = Path(__file__).resolve().parent
    provider = here.parents[2] / 'platform/windows'
    clang = ['clang', '--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2']
    strict = ['-std=c17', '-Wall', '-Wextra', '-Werror']
    subprocess.run([*clang, *strict, '-fsyntax-only', provider / 'utc_abi.c', sdk / 'datetime/clock_abi.c'],
                   cwd=work, check=True)
    objects = []
    for source in ('timelib/utc.cpp', 'timelib/dow.cpp', 'date_calendar.c', 'timelib/parse_date.c',
                   'timelib/parse_posix.c', 'timelib/parse_tz.c', 'timelib/timelib.c',
                   'timelib/tm2unixtime.c', 'timelib/unixtime2tm.c', 'strtotime_bridge.c'):
        flags = strict if source.endswith(('.cpp', '_calendar.c', '_bridge.c')) else [
            '-std=gnu17', '-DHAVE_STRTOLL=1', '-D_CRT_NONSTDC_NO_WARNINGS']
        ir = work / (Path(source).name + '.ll')
        subprocess.run([*clang, '-x', 'c', *flags, '-O1', '-fvisibility=hidden', '-S', '-emit-llvm',
                        sdk / 'datetime' / source, '-o', ir], check=True, cwd=work)
        objects.append(ir.with_suffix('.o'))
        subprocess.run([*clang, '-O1', '-c', ir, '-o', objects[-1]], check=True, cwd=work)
    for adapter in [provider / 'calendar.c', *extra]:
        program = work / 'calendar.exe'
        subprocess.run([*clang, *strict, '-O2', '-fuse-ld=lld', here / 'calendar_check.c', adapter,
                        *objects, '-o', program], check=True, cwd=work)
        for zone, west in [('UTC0', '0'), ('EST5EDT', '5')]:
            subprocess.run([program, west], check=True, cwd=work, env=dict(os.environ, TZ=zone), timeout=10)


if __name__ == '__main__':
    if sys.platform != 'win32' or len(sys.argv) not in (2, 3):
        raise SystemExit('Use Windows Python with a staged SDK and optional cross-built calendar.o')
    with tempfile.TemporaryDirectory() as work:
        verify(Path(sys.argv[1]).resolve(), Path(work), [Path(arg).resolve() for arg in sys.argv[2:]])
