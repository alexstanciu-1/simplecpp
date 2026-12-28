"""Qualify explicit Runtime 2 catalog activation for the two fixed UTC operations."""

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
archive = stage/'runtime_2/datetime'
module = archive/'module.json'
grant = {'runtime': {'modules': ['datetime']}}


def execute(args, *, failure=None):
    seen = subprocess.run([php, *args], cwd=stage, capture_output=True, timeout=30)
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
numeric = project('no-numeric', '$width int16=8; echo $width;', dependencies={})
check(numeric, failure=b'Type int16 requires module runtime-numeric')

generation = activate()
assert json.loads(catalog.read_text())['modules']['datetime'] == 'datetime'
selected = module.read_bytes()
assert json.loads(selected)['publication'] == generation
metadata_path = archive/generation/'interface.json'
metadata = json.loads(metadata_path.read_text())
assert len(metadata['functions']) == 2 and len(metadata['archives']) == 1
product = archive/generation/(metadata['archives'][0] + '.a')
expected = (b'8|1969-12-31T23:59:59Z|-1|expected ISO-8601 UTC value in YYYY-MM-DDTHH:MM:SSZ form|'
            b'datetime UTC year must be in 0000..9999')
assert execute([stage/'scpp', 'run', caller]) == expected
assert activate() == generation and module.read_bytes() == selected
check(disabled, failure=b'Unknown function: dt_format_iso_utc')
check(numeric, failure=b'Type int16 requires module runtime-numeric')
manifest = json.loads((caller/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
assert [Path(path) for path in manifest['link_inputs']] == [product]
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))

for flavor in ('cpp', 'phs', 'js', 'py'):
    source = 'dt_parse_iso_utc(dt_format_iso_utc(-1))\nreturn 0\n' if flavor == 'py' else (
        'dt_parse_iso_utc(dt_format_iso_utc(-1));\nreturn 0;\n')
    for api in (False, True):
        app = project(f'utc-{flavor}-{int(api)}', source, api=api, flavor=flavor)
        if api or flavor == 'cpp':
            assert not execute([stage/'scpp', 'run', app])
        else:
            check(app, failure=b'Unknown function: dt_parse_iso_utc')

for index, (expression, diagnostic) in enumerate((
        (r'datetime\parse_iso_utc("invalid")', br'datetime\parse_iso_utc'),
        (r'datetime\format_iso_utc(0)', br'datetime\format_iso_utc'),
        (r'\utc_failure("invalid")', br'\utc_failure'),
        (r'\datetime_utc_calendar()', br'\datetime_utc_calendar'),
        ('dt_now()', b'dt_now'),
        ('dt_format("Y", 0)', b'dt_format'),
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
metadata['functions'][r'datetime\format_iso_utc']['parameters'][0]['name'] = 'other'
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
print('UTC catalog activation, four source flavors, numeric dependency, origin and archive recovery passed')
