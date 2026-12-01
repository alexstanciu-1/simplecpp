"""Bind TravelFuse Hotel projections and check selection at each relationship occurrence."""
import csv
import random
from pathlib import Path

here = Path(__file__).resolve().parent
fields = {}
with (here / 'fields.tsv').open() as source:
    for row in csv.DictReader(source, delimiter='\t'):
        fields.setdefault(row['model'], {})[row['field']] = row

def short(name):
    return name.split('\\')[-1]

scalars = dict(string='string', file='string', datetime='string', integer='int',
               int='int', boolean='bool', float='float')
root = r'Omi\Travel\Merch\Hotel'
wide = (here / 'paths.txt').read_text().splitlines()
assert len(set(wide)) == len(wide) == 257

def declaration(name, props):
    lines = [f'class {name} {{']
    for field, prop, t in props:
        if prop['collection'] == '1':
            t = f'vector<{t}>'
        elif prop['type'] in fields:
            t = f'nullable<{t}>'
        lines.append(f'  {field}: {t};')
    return '\n'.join(lines + ['}'])

schema = []
for name, props in fields.items():
    schema.append(declaration(short(name), [(f, p, scalars.get(p['type'], short(p['type'])))
                                            for f, p in props.items()]))

def catalog():
    # Fixed nested catalogs; sample whole root branches to retain realistic subtrees.
    branches = sorted({p.split('.')[0] for p in wide})
    result = [['Name', 'Master.Name'], wide]
    rng = random.Random(417)
    while len(result) < 40:
        subset = set(rng.sample(branches, rng.randrange(3, len(branches))))
        paths = [p for p in wide if p.split('.')[0] in subset]
        if paths not in result:
            result.append(paths)
    return result
