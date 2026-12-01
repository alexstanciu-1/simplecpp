"""Bind TravelFuse Hotel projections and check selection at each relationship occurrence."""
import csv
import json
from pathlib import Path
import subprocess
import tempfile

here = Path(__file__).resolve().parent
binder = here.parent / 'invoice/model_save/scale/bind.php'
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

def bind(spellings):
    source = ['return Hotel::{' + ','.join(paths) + '};' for paths in spellings]
    with tempfile.TemporaryDirectory() as directory:
        model = Path(directory) / 'hotel.js'
        model.write_text('\n'.join(schema + ['return 0;']))
        return json.loads(subprocess.check_output(['php', binder, model, 'paths'], input=json.dumps(source), text=True))

def walk_plan(cls, prefix, masks):
    yield prefix
    for name, prop in fields[cls].items():
        word, bit = divmod(int(prop['ordinal']), 64)
        if masks.get((prefix, word), 0) & (1 << bit):
            path = f'{prefix}.{name}' if prefix else name
            if prop['type'] in fields:
                yield from walk_plan(prop['type'], path, masks)
            else:
                yield path

if __name__ == '__main__':
    cases = [['Name', 'Master.Name'], [p for p in wide if p.startswith('TourOperatorsInstances.')], wide]
    spellings = [[*case] for case in cases] + [list(reversed(wide)) + [wide[0]]]
    result = bind(spellings)
    for paths, bound in zip(spellings, result, strict=True):
        masks = {}
        expected = {''}
        for path in paths:
            cls, prefix = root, ''
            for field in path.split('.'):
                prop = fields[cls][field]
                word, bit = divmod(int(prop['ordinal']), 64)
                key = prefix, word
                masks[key] = masks.get(key, 0) | (1 << bit)
                prefix = f'{prefix}.{field}' if prefix else field
                expected.add(prefix)
                cls = prop['type']
        actual = list(walk_plan(root, '', masks))
        assert actual == bound['paths'] and set(actual) == expected
    assert result[-1] == result[-2]
    assert max(m for (prefix,m) in masks if prefix == '') >= 1
    print(f'Hotel selector projections passed: {len(wide)} explicit paths, {len(fields)} models, '
          f'{len(result[-1]["paths"])-1} selected field occurrences.')
