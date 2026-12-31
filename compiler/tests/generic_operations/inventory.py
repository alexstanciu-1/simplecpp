"""Reconcile the G01 observation sites by scope and reason, independent of line drift."""
import csv
from pathlib import Path
import re

compiler = Path(__file__).resolve().parents[2]
inventory = compiler.parent / 'specs/planning/generic_operations_inventory.tsv'
with inventory.open() as stream:
    rows = list(csv.DictReader(stream, delimiter='\t'))
assert rows and all(all(row.values()) and (compiler / row['file']).is_file() for row in rows)
# Inspect static consumers too. A removed declaration must retire its ledger entry.
for row in rows:
    if row['route'] != 'static':
        continue
    owner, method = row['scope'].split('::')
    source = (compiler / row['file']).read_text()
    declaration = re.search(r'^(?:final |abstract )?(?:class|trait|enum) ' + re.escape(owner) + r'\b', source, re.M)
    assert declaration, row['scope']
    body = source[declaration.start():].split('\n}', 1)[0]
    assert re.search(r'function\s+' + re.escape(method) + r'\s*\(', body), row['scope']

registered = {(row['file'], row['scope'], row['route'], row['reason']) for row in rows if row['route'] != 'static'}

# One conditional event may report multiple reasons. The route and reason
# literals are the only quoted fields before the compiler source location.
events = re.compile(r'Generic_Routes::(record|decline|unavailable)\(([^;]*?),\s*__METHOD__,\s*__LINE__(?:, \$context)?\)')
observed = set()
for file in (compiler / '04_analyze/prepare').glob('*.php'):
    source = file.read_text()
    if 'Generic_Routes::' not in source:
        continue
    sites = list(events.finditer(source))
    assert len(sites) == source.count('Generic_Routes::') - source.count('Generic_Routes::attempt(') - source.count('Generic_Routes::failure('), file
    for site in sites:
        prefix = source[:site.start()]
        owner = re.findall(r'^(?:final )?class (\w+)', prefix, re.M)[-1]
        method = re.findall(r'^\s*(?:public|private|protected) (?:static )?function (\w+)\(', prefix, re.M)[-1]
        fields = re.findall(r"'([a-z_.0-9]+)'", site[2])
        route = fields.pop(0) if site[1] == 'record' else 'declined'
        assert fields, site[0]
        for reason in fields:
            observed.add((file.relative_to(compiler).as_posix(), f'{owner}::{method}', route, reason))

assert not observed - registered, ('unclassified', observed - registered)
assert not registered - observed, ('retired', registered - observed)
print(len(observed), 'generic route reasons accounted for')
