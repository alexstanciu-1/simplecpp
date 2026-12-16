"""Run from the audited checkout with its generated compiler and configured runtime."""
from pathlib import Path
import collections
import csv
import json
import re
import subprocess
import sys

ROOT = Path.cwd()
MATRIX = ROOT / 'specs/planning/compiler_capabilities/phs-conformance-matrix'
HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(MATRIX))
from run_probe import NULL_CAST, compare, read_table, verify_owner_observations, verified_expectations


def observe(cases):
    proc = subprocess.run(['php', MATRIX / 'observe.php', ROOT], input=json.dumps(cases),
                          text=True, stdout=subprocess.PIPE, check=True, timeout=120)
    observations = [json.loads(row) for row in proc.stdout.splitlines()]
    assert [r['case_id'] for r in observations] == [c['case_id'] for c in cases]
    return observations


def write(name, rows):
    with (HERE / name).open('w', newline='') as out:
        fields = [key for key in rows[0] if key != 'case_id'] + ['case_id']
        writer = csv.DictWriter(out, fields, delimiter='\t', lineterminator='\n')
        writer.writeheader()
        writer.writerows(rows)


def matrix():
    verified_expectations()
    cases = [c for c in read_table(MATRIX / 'cases-expected.tsv') if c['source']
             and not re.search(r'\b(vector|hash|mixed|dynamic)\b|<T>', c['source'])]
    owners = [dict(c, inspect='') for c in read_table(MATRIX / 'owner-source-cases.tsv')]
    results = observe(cases + owners)
    verify_owner_observations(owners, results[len(cases):])
    write('owners.tsv', [dict(case_id=o['case_id'], expected=c['expected_stage'],
                              **{k:o.get(k,'') for k in ('parse','symbols','prepare','lower','cpp','llvm','message')})
                         for c,o in zip(owners,results[len(cases):],strict=True)])
    rows = []
    for case, obs in zip(cases, results):
        if case['case_id'] == NULL_CAST:
            case.update(expected_stage='runtime', expected_type='string')
        verdict = compare(case, obs, set())
        if verdict.startswith('unexpected'):
            print(case['case_id'], verdict, obs.get('message', obs.get('prepared_facts')))
        rows.append(dict(case_id=case['case_id'], verdict=verdict,
                         **{k: obs.get(k, '') for k in ('parse','symbols','prepare','lower','cpp','llvm')}))
    assert len(rows) == 1679 and all(r['verdict'] in {'expected-rejection','admission-and-emission-match',
                                                       'emitted-runtime-unverified'} for r in rows)
    write('stages.tsv', rows)
    print(collections.Counter(r['verdict'] for r in rows), len(owners), 'owner probes matched')


if __name__ == '__main__':
    matrix()
