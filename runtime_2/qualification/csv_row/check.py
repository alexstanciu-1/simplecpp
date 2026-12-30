"""Qualify the private CSV formatter against a fresh staged Runtime 2 compiler.

Run from the checkout after publishing the staged metadata and text archive:
    python3 -B runtime_2/qualification/csv_row/check.py SITE WORK
"""

from pathlib import Path
import hashlib
import json
import os
import random
import shutil
import subprocess
import sys

here = Path(__file__).resolve().parent
repo = here.parents[2]
site, root = (Path(arg).resolve() for arg in sys.argv[1:])
root.mkdir()
env = dict(os.environ, XDEBUG_MODE='off')
php = os.getenv('PHP', 'php8.5')
catalog = site/'runtime_2/module.json'
original_catalog = catalog.read_bytes()


def invoke(*args):
    return subprocess.run([php, *args], cwd=site, env=env, capture_output=True, timeout=30)


def succeeded(result):
    assert result.returncode == 0 and not result.stderr, result
    return result.stdout


source = root/'source'
source.mkdir()
(source/'module.json').write_text(json.dumps(dict(name='runtime-fields', kind='library', sources=['fields.phs', 'csv_format.phs'])))
shutil.copyfile(repo/'runtime_2/fields/write.phs', source/'fields.phs')
shutil.copyfile(repo/'runtime_2/fields/csv_format.phs', source/'csv_format.phs')
output = root/'archive'
published = Path(succeeded(invoke(here/'publish.php', site, source, root/'build', output)).decode().strip())
generation = published.parent.name
relocated = root/'relocated formatter'
output.rename(relocated)
shutil.rmtree(source)
shutil.rmtree(root/'build')
interface = relocated/generation/'interface.json'
metadata = json.loads(interface.read_text())
assert hashlib.sha256(interface.read_bytes()).hexdigest() == generation
archive, = [interface.parent/(digest+'.a') for digest in metadata['archives']]
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
assert {file.suffix for file in relocated.rglob('*') if file.is_file()} == {'.a', '.json'}
symbols = ('csv_row', 'csv_row_separator', 'csv_row_enclosure', 'csv_row_escape', 'csv_row_full')
assert set(metadata['functions']) == {f'fields\\{symbol}' for symbol in symbols}
for arity, symbol in enumerate(symbols, 1):
    row = metadata['functions'][f'fields\\{symbol}']
    assert row['result'] == 'string' and row['abi'] == 'managed-v1'
    assert [p['type'] for p in row['parameters']] == ['vector<string>'] + ['string'] * (arity-1)
    assert all(p['mode'] == 'readonly_reference' for p in row['parameters'])


def project(name, program, *, attach=True):
    path = root/name
    path.mkdir()
    dependencies = {'runtime-fields': {'path': '../'+relocated.name}} if attach else {}
    (path/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs'], dependencies=dependencies,
                                                    general_api=True)))
    (path/'main.phs').write_text(program)
    return path


def launch(name, program):
    path = project(name, program)
    stdout = succeeded(invoke(site/'scpp', 'run', path))
    manifest = json.loads((path/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)]
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    return stdout


def literal(value):
    safe = {0:r'\0', 9:r'\t', 10:r'\n', 13:r'\r', 34:r'\"', 92:r'\\'}
    if value == b'x'*17000:
        return 'str_repeat("x",17000)'
    parts = []
    part = ''
    for c in value:
        if c in safe or 32 <= c <= 126 and c != 36:
            part += safe.get(c, chr(c))
        else:
            if part:
                parts.append('"'+part+'"')
                part = ''
            parts.append(f'chr({c})')
    if part:
        parts.append('"'+part+'"')
    return ' . '.join(parts) or '""'

def render(rows):
    chunks = []
    for i, (fields, controls) in enumerate(rows):
        chunks.append(f'$row{i} vector<string> = [' + ','.join(map(literal, fields)) + '];')
        for j, control in enumerate(controls):
            chunks.append(f'$c{i}_{j} string = {literal(control)};')
        args = ','.join([f'$row{i}',*(f'$c{i}_{j}' for j in range(len(controls)))])
        chunks.append(f'echo fields\\{symbols[len(controls)]}({args});')
    return '\n'.join(chunks) + '\n'

rows = [
    ([b'left;right',b'a\x00b'],[b';']),
    ([b'a,b',b'c'],[]),
    ([b'a;b',b"it's"],[b';',b"'"]),
    ([b"a'b",b'c'],[b';',b"'",b'']),
    ([b'q',b'r'],[b':',b"'",b'',b'\r\n']),
    ([b's',b't'],[b':',b"'",b'',b'']),
    ([],[]),
    ([],[b',',b'q',b'',b'']),
    ([b'',b'a b',b'a\tb',b'a\rb',b'a\nb',b'\v',b'\f'],[]),
    ([b'aqqb',b'qq'],[b',',b'q',b'q',b'\0']),
    ([b'!!q',b'!q',b'q',b'!!'],[b',',b'q',b'!']),
    ([b'aqqb',b'qq'],[b',',b'q',b'',b'\n']),
    ([b'a;b',b'cd'],[b';',b'q']),
]
frozen = b"\"left;right\";a\0b\n\"a,b\",c\n'a;b';'it''s'\n'a''b';c\nq:r\r\ns:t\n"
frozen += b',\"a b\",\"a\tb\",\"a\rb\",\"a\nb\",\v,\f\nqaqqbq,qqqq\0q!!qq,q!qq,qqqq,q!!q\nqaqqqqbq,qqqqqq\nqa;bq;cd\n'
assert launch('frozen_rows',render(rows)) == frozen
print('13 frozen preview rows, all five arities, exact output bytes')

def oracle(fields, controls):
    sep, enc, esc, eol = (controls + [b',',b'"',b'\\',b'\n'][len(controls):])
    special = set(b' \t\r\n'+sep+enc+esc)
    def quote(field):
        if special.isdisjoint(field):
            return field
        encoded = bytearray(enc)
        for i, value in enumerate(field):
            item = bytes([value])
            if item == enc and enc != esc and (not i or field[i-1:i] != esc):
                encoded.extend(enc)
            encoded.append(value)
        encoded.extend(enc)
        return encoded
    return sep.join(map(quote, fields)) + eol
rng = random.Random(20261230)
alphabet = bytes([0,9,10,11,12,13,32,34,36,39,44,59,92,113,127,128,255])
more = [([bytes(range(256)),b'x'*17000]+[b'' for _ in range(3)],[b'\0',b'\xff',b'\x80',b'\0\xff']),
        ([b'\xff',b''],[b',',b'"',b'',b'']),
        ([b'abc']*48,[b',',b'"',b'',b'\x00'])]
for _ in range(40):
    fields = [rng.choices(alphabet,k=rng.randrange(24)) for _ in range(rng.randrange(6))]
    controls = [bytes([rng.choice(alphabet)]),bytes([rng.choice(alphabet)]),
                bytes(rng.choices(alphabet,k=rng.randrange(2))),
                bytes(rng.choices(alphabet,k=rng.randrange(4)))]
    more.append(([bytes(field) for field in fields],controls[:rng.randrange(5)]))
extended = b''.join(oracle(*row) for row in more)
assert launch('extended_rows',render(more)) == extended
print(f'{len(more)} independent-oracle rows, {len(extended)} expected bytes including large growth and all 256 byte values')
guard = project('guards', (here/'rollback.phs').read_text())
prior = b'old.' * 16
for values, expected in [
    (('', '', 'xx'), 'CSV separator must be one byte'),
    (('é', '', 'xx'), 'CSV separator must be one byte'),
    ((',', '', 'xx'), 'CSV enclosure must be one byte'),
    ((',', 'QQ', 'xx'), 'CSV enclosure must be one byte'),
    ((',', 'Q', 'é'), 'CSV escape must be empty or one byte'),
]:
    run = invoke(site/'scpp', 'run', guard, '--', *values)
    assert (run.returncode, run.stdout, run.stderr) == (1, b'1234|'+prior+b'|'+prior, expected.encode()+b'\n'), run
print('Five ordered guard cases preserved the heap destination and alias through finally')

without_archive = project('unbound', '$values vector<string> = []; echo fields\\csv_row($values);', attach=False)
run = invoke(site/'scpp', 'run', without_archive)
assert run.returncode == 1 and b'Unknown function: fields\\csv_row' in run.stderr, run
assert catalog.read_bytes() == original_catalog
