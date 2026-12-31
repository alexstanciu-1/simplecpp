"""Publish the Windows datetime modules and replay installed numeric and calendar cases."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


ROOT = Path(__file__).resolve().parents[4]
sys.path.insert(0, str(ROOT / 'runtime_2/qualification/numeric_transport'))
from power_check import CASES
from numeric import A, B, OPAQUE, arithmetic
from lowered_ir_numeric import verify_numeric


def php(script, *args):
    return subprocess.check_output(['php', '-n', script, *args], timeout=120).strip()


def project(path, module, source):
    path.mkdir()
    (path / 'main.phs').write_text(source, encoding='utf-8')
    (path / 'module.json').write_text(json.dumps({
        'name': path.name, 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': [module]}},
    }))


def check(sdk, work):
    numeric = work / 'numeric'
    shutil.copytree(ROOT / 'compiler/tests/fixtures/lowered_ir/numeric_module', numeric)
    widths = work / 'widths'
    project(widths, 'numeric', arithmetic())
    opaque = work / 'opaque'
    project(opaque, 'numeric', OPAQUE)
    power = work / 'power'
    project(power, 'numeric', (ROOT / 'runtime_2/qualification/numeric_transport/power.phs').read_text())
    calendar = work / 'calendar'
    project(calendar, 'datetime', '''echo dt_format_iso_utc(-62162121600), "|", dt_format_iso_utc(-1), "|", dt_format_iso_utc(253402300799);
echo "|", date("Y-m-d H:i:s", -1), "|", dt_format("Y-m-d H:i:s", 1704110400);
$stamp int = -777;
take($stamp, $error, $valid) = dt_parse("2024-01-01 12:00:00");
if (!$valid) return 1;
echo "|", $stamp;
take($stamp, $ok) = strtotime("2024-07-01 12:00:00 America/New_York", 0);
if (!$ok) return 2;
echo "|", $stamp;
if (dt_now() <= 0 || strlen(microtime()) < 12) return 3;
return 0;''')
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        def build(app):
            return Path(os.fsdecode(php(sdk / 'scpp', 'build', *flags, app)))
        verify_numeric(build(numeric), numeric, profile)
        for app, output in [(widths, b'widths'), (opaque, f'{B}:{B};{A}:{B};{A}'.encode())]:
            result = subprocess.run([build(app)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, output, b''), result
        print(f'{profile} passed 15 numeric outcomes, widths and opaque words', flush=True)
        executable = build(power)
        for args, expected in CASES:
            result = subprocess.run([executable, *args], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, result
        print(f'{profile} passed power and rollback', flush=True)
        executable = build(calendar)
        for zone, hour, stamp in [('UTC0', '12', 1704110400), ('EST5EDT', '07', 1704128400)]:
            expected = ('0000-02-29T00:00:00Z|1969-12-31T23:59:59Z|9999-12-31T23:59:59Z|'
                        f'1969-12-31 23:59:59|2024-01-01 {hour}:00:00|{stamp}|1719849600').encode()
            result = subprocess.run([executable], env=dict(os.environ, TZ=zone), capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
        print(f'{profile} passed calendar, clock, local time, date and strtotime', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 2:
        raise SystemExit('Use Windows Python with an isolated staged SDK after text publication')
    sdk = Path(sys.argv[1]).resolve()
    for module in ('utc', 'clock', 'date', 'strtotime'):
        php(sdk / f'publish_datetime_{module}.php', '--activate')
    with tempfile.TemporaryDirectory() as work:
        check(sdk, Path(work))
