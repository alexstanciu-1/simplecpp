"""Qualify the authored UTC parser through source and relocated Runtime 2 archives."""

from datetime import datetime, timezone
import json
import os
from pathlib import Path
import random
import shutil
import subprocess
import sys

repo = Path(__file__).resolve().parents[3]
stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
php = os.getenv('PHP', 'php8.5')
command = [php, stage/'scpp']


def run(args, *, binary=False):
    result = subprocess.run(args if binary else [*command, *args], cwd=work, capture_output=True, timeout=30)
    assert result.returncode == 0 and not result.stderr, result
    return result.stdout


provider = work/'source'
shutil.copytree(repo/'runtime_2/datetime', provider)
app = work/'app'
app.mkdir()


def select(path):
    (app/'module.json').write_text(json.dumps({
        'name': 'utc-test', 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime-datetime-utc': {'path': path}},
    }))


(app/'main.phs').write_text(r'''
function observe(const string &$value):void {
    $result=datetime\parse_iso_utc($value);
    $stamp int=123;
    take($stamp,$error,$ok)=$result;
    if ($ok) {echo $stamp;}
    else {echo $stamp,"|",$error->get_message();}
}
$args=cli_arguments();
if (count($args) === 2) {
    $value string=$args[1];
    observe($value);
} else {
    $example string="2024-02-29T12:34:56Z";
    for ($i=0;$i<20;++$i) {
        $prefix=substr($example,0,$i);
        $suffix=substr($example,$i+1,19-$i);
        $bad=$prefix."\0".$suffix;
        observe($bad);echo "\n";
    }
}
''')
select('../source')
assert run(['run', app, '--', '1970-01-01T00:00:00Z']) == b'0'

archive = work/'relocated archive'
archive.mkdir()
published = Path(os.fsdecode(run(['build', provider]).strip()))
selection = json.loads((published/'module.json').read_text())
generation = selection['publication']
shutil.copy2(published/'module.json', archive/'module.json')
shutil.copytree(published/generation, archive/generation)
interface = json.loads((archive/generation/'interface.json').read_text())
export, = interface['functions'].values()
assert set(interface['functions']) == {r'datetime\parse_iso_utc'}
assert export['parameters'] == [dict(name='text', mode='readonly_reference', type='string')]
assert export['result'] == 'result<int64>' and export['abi'] == 'ordinary-v2'
assert {file.suffix for file in archive.rglob('*') if file.is_file()} == {'.a', '.json'}
provider.rename(work/'detached source')
select('../relocated archive')
exe = Path(os.fsdecode(run(['build', app]).strip()))
manifest = json.loads((app/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
assert len(manifest['link_inputs']) == 1
assert Path(manifest['link_inputs'][0]).is_relative_to(archive)
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
assert not list(app.rglob('*.cpp'))
dynamic = run(['readelf', '-d', exe], binary=True).decode()
assert [line.split('[')[-1].split(']')[0] for line in dynamic.splitlines() if 'NEEDED' in line] == ['libc.so.6']

dates = {
    '0000-01-01T00:00:00Z': -62167219200,
    '0000-02-29T00:00:00Z': -62162121600,
    '1969-12-31T23:59:59Z': -1,
    '1970-01-01T00:00:00Z': 0,
    '9999-12-31T23:59:59Z': 253402300799,
}
rng = random.Random(582)
epoch = datetime(1970, 1, 1, tzinfo=timezone.utc)
for _ in range(160):
    stamp = datetime(rng.randint(1, 9999), rng.randint(1, 12), rng.randint(1, 28),
                     rng.randrange(24), rng.randrange(60), rng.randrange(60), tzinfo=timezone.utc)
    delta = stamp - epoch
    dates[stamp.isoformat().replace('+00:00', 'Z')] = delta.days * 86400 + delta.seconds
for value, expected in dates.items():
    assert run([exe, value], binary=True) == str(expected).encode(), value

shape = b'expected ISO-8601 UTC value in YYYY-MM-DDTHH:MM:SSZ form'
digits = b'datetime value contains a non-numeric component'
for bad, expected in {
    '': shape,
    '2024-01-01T00:00:00z': shape,
    '202x-01-01T00:00:00Z': digits,
    '2024-00-01T00:00:00Z': b'datetime month is out of range',
    '1900-02-29T00:00:00Z': b'datetime day is out of range',
    '2024-01-01T00:00:60Z': b'datetime time component is out of range',
}.items():
    assert run([exe, bad], binary=True) == b'123|' + expected, bad
observed = run([exe], binary=True).splitlines()
assert observed == [b'123|' + (shape if i in (4, 7, 10, 13, 16, 19) else digits)
                    for i in range(20)], observed
print(len(dates), 'UTC values and all 20 embedded NUL positions passed through the relocated archive')
