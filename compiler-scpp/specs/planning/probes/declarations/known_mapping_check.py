"""Reconcile the frozen review with the latest type_inventory.py output."""
from collections import Counter
import csv
from pathlib import Path

here = Path(__file__).resolve().parent


def read(name):
    with (here / name).open() as stream:
        return list(csv.DictReader(stream, delimiter='\t'))


def key(row):
    return row['file'], row['kind'], row['symbol']


frozen = read('known_slots_add99a5d2.tsv')
current = {key(row): row for row in read('type_slots.tsv')}
exceptions = read('known_mapping_exceptions.tsv')
reviewed = {row['id']: row for row in exceptions}
assert len({key(row) for row in frozen}) == len({row['id'] for row in frozen}) == len(frozen) == 669
assert len(reviewed) == len(exceptions)
outcomes = Counter()
for row in frozen:
    fact = current[key(row)]
    if fact['status'] == 'verified':
        assert row['id'] not in reviewed, row
        outcomes['verified'] += 1
    else:
        disposition = reviewed.pop(row['id'])
        assert disposition['symbol'] == row['symbol'] and disposition['evidence'], row
        outcomes[disposition['disposition']] += 1
assert not reviewed, reviewed
for status, count in outcomes.most_common():
    print(f'{count:3}  {status}')
