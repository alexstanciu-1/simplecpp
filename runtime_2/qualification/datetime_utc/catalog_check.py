"""Qualify the installed Runtime 2 fixed UTC and host-local calendar roles."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import rollback

stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')
catalog = stage/'runtime_2/module.json'
archive = stage/'runtime_2/datetime'
module = archive/'module.json'
grant = {'runtime': {'modules': ['datetime']}}


def execute(args, *, failure=None, env=None):
    seen = subprocess.run([php, *args], cwd=stage, env=env, capture_output=True, timeout=30)
    if failure is not None:
        assert seen.returncode == 1 and not seen.stdout and failure in seen.stderr, seen
    else:
        assert seen.returncode == 0 and not seen.stderr, seen
    return seen.stdout


def project(name, source, *, dependencies=grant, api=True, flavor='phs'):
    app = work/name
    app.mkdir()
    main = f'main.{flavor}'
    (app/'module.json').write_text(json.dumps({
        'name': name, 'sources': [main], 'general_api': api, 'dependencies': dependencies,
    }))
    (app/main).write_text(source)
    return app


def check(app, *, failure=None):
    execute([stage/'scpp', 'check', app], failure=failure)


def activate():
    return execute([stage/'publish_datetime_utc.php', '--activate']).decode().strip()


assert 'datetime' not in json.loads(catalog.read_text())['modules']
caller = project('utc-consumer', r'''
$width int16=8;
$iso=dt_format_iso_utc(-1);
$out int=17;
take($out,$error,$ok)=dt_parse_iso_utc($iso);
if (!$ok || $out!==-1) {return 1;}
echo $width,"|",$iso,"|",$out,"|";
take($out,$error,$ok)=dt_parse_iso_utc("invalid");
if ($ok || $out!==-1 || !$error || $error->get_file()!=="" || $error->get_line()!==0) {return 2;}
echo $error->get_message(),"|";
try {
    $iso=dt_format_iso_utc(-62167219201);
    return 3;
} catch (Exception $failure) {
    if ($failure->get_file()!=="" || $failure->get_line()!==0 || $iso!=="1969-12-31T23:59:59Z") {return 4;}
    echo $failure->get_message();
}
''')
check(caller, failure=b'Unknown submodule: runtime::datetime')
disabled = project('no-datetime', 'echo dt_format_iso_utc(0);', dependencies={'runtime': {'modules': ['numeric']}})
check(disabled, failure=b'Unknown function: dt_format_iso_utc')
local_disabled = project('no-local-datetime', 'dt_format("Y", 0);', dependencies={})
check(local_disabled, failure=b'Unknown function: dt_format')
numeric = project('no-numeric', '$width int16=8; echo $width;', dependencies={})
check(numeric, failure=b'Type int16 requires module runtime-numeric')

generation = activate()
assert json.loads(catalog.read_text())['modules']['datetime'] == 'datetime'
selected = module.read_bytes()
assert json.loads(selected)['publication'] == generation
metadata_path = archive/generation/'interface.json'
metadata = json.loads(metadata_path.read_text())
assert set(metadata['functions']) == {
    r'datetime\parse_iso_utc', r'datetime\format_iso_utc', r'datetime\format_local', r'datetime\format_local_now',
    r'datetime\parse_common_local',
}
assert len(metadata['archives']) == 1 and 'datetime-local-calendar' in metadata['services']
local_role = metadata['functions'][r'datetime\format_local']
assert (local_role['result'], local_role['abi']) == ('string', 'managed-v1')
assert local_role['parameters'] == [
    dict(name='format', mode='readonly_reference', type='string'),
    dict(name='seconds', mode='value', type='int64'),
]
product = archive/generation/(metadata['archives'][0] + '.a')
expected = (b'8|1969-12-31T23:59:59Z|-1|expected ISO-8601 UTC value in YYYY-MM-DDTHH:MM:SSZ form|'
            b'datetime UTC year must be in 0000..9999')
assert execute([stage/'scpp', 'run', caller]) == expected
assert activate() == generation and module.read_bytes() == selected
check(disabled, failure=b'Unknown function: dt_format_iso_utc')
check(numeric, failure=b'Type int16 requires module runtime-numeric')
check(local_disabled, failure=b'Unknown function: dt_format')
manifest = json.loads((caller/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
assert [Path(path) for path in manifest['link_inputs']] == [product]
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))

# Independently frozen POSIX zones exercise fixed offsets and both sides of DST transitions.
local = project('local-consumer', r'''
function mutate(string &$pattern): int {$pattern="changed"; return 0;}
$pattern string = "Y y m n d j H G i s U|\\Y|Q\0Y\\";
$owned = dt_format($pattern, 0);
$pattern[0] = (byte)88;
$snapshot string = "U";
echo $owned, "|", dt_format($snapshot, mutate($snapshot)), "|", $snapshot, "|", dt_format("", 0), "\n";
$stamps vector<int> = [1710053999,1710054000,1730613599,1730613600];
foreach ($stamps as $stamp) {echo dt_format("Y-m-d H:i:s", $stamp), "\n";}
''')
local_exe = Path(os.fsdecode(execute([stage/'scpp', 'build', local]).strip()))
utc_exe = Path(os.fsdecode(execute([stage/'scpp', 'build', caller]).strip()))
for exe, expected_symbol, absent_symbol in ((local_exe, b'localtime_r', b'gmtime_r'),
                                              (utc_exe, b'gmtime_r', b'localtime_r')):
    symbols = subprocess.check_output(['nm', '-u', exe])
    assert expected_symbol in symbols and absent_symbol not in symbols, symbols
local_manifest = json.loads((local/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
assert [Path(path) for path in local_manifest['link_inputs']] == [product]
assert not any(local_manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
wall_readings = {
    'UTC0': (b'1970 70 01 1 01 1 00 0 00 00 0|Y|Q\0001970\\',
             b'2024-03-10 06:59:59\n2024-03-10 07:00:00\n2024-11-03 05:59:59\n2024-11-03 06:00:00\n'),
    'UTC+11': (b'1969 69 12 12 31 31 13 13 00 00 0|Y|Q\0001969\\',
               b'2024-03-09 19:59:59\n2024-03-09 20:00:00\n2024-11-02 18:59:59\n2024-11-02 19:00:00\n'),
    'EST5EDT,M3.2.0/2,M11.1.0/2': (b'1969 69 12 12 31 31 19 19 00 00 0|Y|Q\0001969\\',
                                  b'2024-03-10 01:59:59\n2024-03-10 03:00:00\n2024-11-03 01:59:59\n2024-11-03 01:00:00\n'),
}
for zone, (rendered, transitions) in wall_readings.items():
    seen = execute([stage/'scpp', 'run', local], env={**os.environ, 'TZ': zone, 'LC_ALL': 'C'})
    assert seen == rendered + b'|0|changed|\n' + transitions, (zone, seen)

bounds = project('local-bounds', r'''
echo dt_format("Y|y|U", -62198755200), "|", dt_format("Y", 253402300800), "|", dt_format("U", -1), "|";
$out string="previous";
try {
    try {$out=dt_format("", 9223372036854775807);}
    catch (Exception $failure) {echo $failure->get_message(), "|", $failure->get_file(), "|", $failure->get_line(), "|";}
} finally {
    echo $out;
}
''')
assert execute([stage/'scpp', 'run', bounds], env={**os.environ, 'TZ': 'UTC0'}) == (
    b'00-1|-1|-62198755200|10000|-1|datetime value cannot be represented as host calendar time||0|previous'
)

# Recompile only the archive's actual members and launcher IR for per-request
# allocation injection. The long output forces allocation after entering try.
allocation = project('local-allocation', r'''
$pattern string="YYYYYYYYYYYYYYYYYY";
$out string="previous";
try {$out=dt_format($pattern, 0);}
finally {echo $out, "|", $pattern;}
''')
allocation_exe = Path(os.fsdecode(execute([stage/'scpp', 'build', allocation]).strip()))
probe = work/'local-allocation-probe'
probe.mkdir()
artifacts = allocation/'.scpp/debug/compiler/generated'
(probe/'gen').symlink_to(artifacts, target_is_directory=True)
capture = subprocess.check_output(['ar', 't', product], text=True)
members = [stage/'datetime-build/library-llvm'/Path(name).with_suffix('.ll') for name in capture.splitlines()]
# Include the shared private sampling unit in allocation replay.
assert len(members) == 6 and all(member.is_file() for member in members)
counted = rollback.compile_probe(probe, probe, '--sanitize' in sys.argv[2:], provider_units=members)
base_env = dict(os.environ, TZ='UTC0')
normal = subprocess.run([allocation_exe], env=base_env, capture_output=True, check=True, timeout=5)
total, complete = rollback.run(counted, 0, environment=base_env)
assert total > 1 and not normal.stderr and complete == normal.stdout == b'1970'*18 + b'|YYYYYYYYYYYYYYYYYY'
for nth in range(1, total+1):
    _, restored = rollback.run(counted, nth, environment=base_env)
    assert restored == b'previous|YYYYYYYYYYYYYYYYYY', (nth, restored)
print(total, 'counted local format allocation failures preserved the destination and pattern', flush=True)

for flavor in ('cpp', 'phs', 'js', 'py'):
    ending = '\n' if flavor == 'py' else ';\n'
    source = ending.join(('dt_format("Y", 0)', 'dt_parse_iso_utc(dt_format_iso_utc(-1))', 'return 0', ''))
    for api in (False, True):
        app = project(f'utc-{flavor}-{int(api)}', source, api=api, flavor=flavor)
        if api or flavor == 'cpp':
            assert not execute([stage/'scpp', 'run', app])
        else:
            check(app, failure=b'Unknown function: dt_format')

for index, (expression, diagnostic) in enumerate((
        (r'datetime\parse_iso_utc("invalid")', br'datetime\parse_iso_utc'),
        (r'datetime\format_iso_utc(0)', br'datetime\format_iso_utc'),
        (r'\utc_failure("invalid")', br'\utc_failure'),
        (r'\datetime_utc_calendar()', br'\datetime_utc_calendar'),
        (r'\datetime_local_calendar()', br'\datetime_local_calendar'),
        (r'datetime\format_local("Y", 0)', br'datetime\format_local'),
        ('dt_now()', b'dt_now'),
        (r'datetime\format_local_now("Y")', br'datetime\format_local_now'),
        (r'\datetime_realtime_parts()', br'\datetime_realtime_parts'),
        (r'datetime\parse_common_local("1970-01-01")', br'datetime\parse_common_local'),
        (r'\datetime_mktime()', br'\datetime_mktime'),
        ('strtotime("today")', b'strtotime'),
)):
    check(project(f'closed-{index}', f'{expression};'), failure=b'Unknown function: ' + diagnostic)

other_catalog = work/'other-runtime'
other_catalog.mkdir()
(other_catalog/'module.json').write_text(json.dumps({'name': 'runtime', 'modules': {'datetime': 'datetime'}}))
shutil.copytree(archive, other_catalog/'datetime')
other_grant = {'runtime': {'path': str(other_catalog), 'modules': ['datetime']}}
check(project('other-catalog', 'dt_format_iso_utc(0);', dependencies=other_grant),
      failure=b'runtime_2 supports ordinary scalar libraries only')

# This row is an otherwise-valid archive declaration with the wrong source label.
# Its content address changes, so generic package integrity succeeds before role verification rejects it.
metadata['functions'][r'datetime\format_local']['parameters'][0]['name'] = 'other'
changed = json.dumps(metadata).encode()
incompatible = sha256(changed).hexdigest()
bad = archive/incompatible
bad.mkdir()
(bad/'interface.json').write_bytes(changed)
shutil.copy2(product, bad/product.name)
module.write_text(json.dumps({**json.loads(selected), 'publication': incompatible}))
check(caller, failure=b'Incompatible Runtime 2 UTC datetime exports')
assert activate() == generation

module.unlink()
check(caller, failure=b'Missing module manifest')
assert activate() == generation
assert execute([stage/'scpp', 'run', caller]) == expected

for damage in ('missing', 'damaged'):
    if damage == 'missing':
        product.unlink()
    else:
        product.write_bytes(b'damaged archive')
    check(caller, failure=b'Missing or stale archive for runtime-datetime-utc')
    assert activate() == generation
    assert execute([stage/'scpp', 'run', caller]) == expected
print('UTC and local catalog activation, four source flavors, numeric dependency, origin and archive recovery passed')
