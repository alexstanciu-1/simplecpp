"""Run focused PHP-flavor probes against an isolated compiler checkout."""
import argparse
import csv
import json
import os
from pathlib import Path
import re
import subprocess

from build_comparison import PHASES, compare, verified_expectations

HERE = Path(__file__).resolve().parent
STRING_CAPABILITIES = {'C03', 'K11', 'K13', 'K14', 'K15', 'K12', 'F08', 'T11',
                       'D10', 'D11', 'D12', 'D13', 'T08', 'T09', 'T10'}
STRING_TERMS = re.compile(
    r'''string|text|interpolat|concatenat|bytewise|utf-8|utf8|charset|formatter|formatting|binary bytes|borrowed bytes|decimal[ _-](?:parse|text)|json|regex|html|builder|strlen|substr|to_string|from_string|["']''',
    re.IGNORECASE,
)
STRING_FIELDS = ('left', 'right', 'context', 'operation', 'expected_type', 'expected_obligation', 'contract', 'source')
NULL_CAST = 'CONV.cast.null.string'
NATIVE_BACKENDS = ('cpp', 'llvm')
OUTCOME_FIELDS = ('stdout_hex', 'stderr_hex', 'exit')


def read_table(path):
    with path.open(newline='') as source:
        return list(csv.DictReader(source, delimiter="\t"))


def string_runtime_cases(cases):
    by_id = {case['case_id']: case for case in cases}
    oracles = read_table(HERE / 'string-runtime-expected.tsv')
    witnesses = []
    for oracle in oracles:
        case = by_id[oracle['case_id']]
        if case['case_id'] == NULL_CAST:
            # The current canonical scalar text contract admits an explicit null cast.
            assert case['expected_stage'] == 'reject-prepare'
            case = {**case, 'expected_stage': 'runtime', 'expected_type': 'string'}
        assert case['expected_stage'] == 'runtime'
        witnesses.append({**case, **oracle})
    assert len(witnesses) == len({row['case_id'] for row in witnesses}) == 20
    return witnesses


def pick(group, cases):
    if group == 'owners':
        probes = read_table(HERE / 'owner-source-cases.tsv')
        parents = {case['case_id'] for case in cases if case['expected_stage'] == 'contract-only'}
        ids = {probe['case_id'] for probe in probes}
        assert len(probes) == len(ids) and all(case_id.rsplit('.', 1)[0] in parents for case_id in ids)
        return [{**probe, 'inspect': ''} for probe in probes]
    if group == "focused":
        ids = set((HERE/"focused-cases.txt").read_text().splitlines())
        result = [c for c in cases if c["case_id"] in ids or (
            c["kind"] == "witness" and c["source"] and c["expected_stage"] != "runtime")]
        assert ids <= {c["case_id"] for c in result}
        return result
    if group == "witness-runtime":
        return [c for c in cases if c["kind"] == "witness" and c["expected_stage"] == "runtime"]
    if group == 'strings':
        return [
            c for c in cases if c['source'] and (
                c['capability'] in STRING_CAPABILITIES or any(STRING_TERMS.search(c[key]) for key in STRING_FIELDS)
            )
        ]
    return [c for c in cases if c["source"]]


def verify_owner_observations(cases, observations):
    failures = []
    for case, observation in zip(cases, observations, strict=True):
        expected = case['expected_stage']
        phases = {phase: 'ok' for phase in PHASES[:4]}
        if expected == 'emit':
            phases.update(dict.fromkeys(NATIVE_BACKENDS, 'emitted'))
        else:
            rejected = expected.removeprefix('reject-')
            phases = {phase: phases[phase] for phase in PHASES[:PHASES.index(rejected)]}
            phases[rejected] = 'diagnostic'
        actual = {phase: observation[phase] for phase in PHASES if phase in observation}
        if actual != phases or case['expected_diagnostic'] not in observation.get('message', ''):
            failures.append(case['case_id'])
    if failures:
        raise SystemExit('Owner source probe mismatches: ' + ', '.join(failures))


def write_string_comparison(output, cases, observations, witnesses, runtime_evidence):
    oracles = {case['case_id']: case for case in witnesses}
    native = read_table(runtime_evidence)
    if sorted(row['case_id'] for row in native) != sorted(oracles):
        raise ValueError('Native evidence must cover each string runtime witness exactly once')
    for row in native:
        oracle = oracles[row['case_id']]
        if row['verdict'] != 'runtime-witness' or any(
            row[f'{backend}_{field}'] != oracle[field]
            for backend in NATIVE_BACKENDS
            for field in OUTCOME_FIELDS
        ):
            raise ValueError(f'Native evidence differs from the runtime oracle for {row["case_id"]}')
    rows = []
    for case, observation in zip(cases, observations, strict=True):
        case_id = case['case_id']
        expected = oracles.get(case_id, case)
        verdict = compare(expected, observation, oracles)
        rows.append((case_id, verdict, *(observation.get(phase, '-') for phase in PHASES)))
    with output.open('w', newline='') as target:
        writer = csv.writer(target, delimiter='\t', lineterminator='\n')
        writer.writerow(('case_id', 'verdict', *PHASES))
        writer.writerows(rows)
    accepted = {'expected-rejection', 'admission-and-emission-match', 'runtime-witness'}
    failures = [f'{case_id} ({verdict})' for case_id, verdict, *_ in rows if verdict not in accepted]
    if failures:
        raise SystemExit('String replay mismatches: ' + ', '.join(failures))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("snapshot", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("--group", required=True, choices=["focused", "witness-runtime", "full", "strings", "owners"])
    parser.add_argument('--runtime-evidence', type=Path)
    args = parser.parse_args()
    if (args.group == 'strings') != (args.runtime_evidence is not None):
        parser.error('--runtime-evidence is required for the strings group and applies only to that group')
    all_cases = read_table(HERE / 'cases-expected.tsv')
    cases = pick(args.group, all_cases)
    if args.group == 'strings':
        verified_expectations()
        witnesses = string_runtime_cases(all_cases)
        assert len(cases) == 799 and {c['case_id'] for c in witnesses} <= {c['case_id'] for c in cases}
    proc = subprocess.run(
        ["php", str(HERE / "observe.php"), str(args.snapshot.resolve())],
        cwd=args.snapshot, input=json.dumps(cases), text=True, capture_output=True, check=True,
        env={**os.environ, "XDEBUG_MODE": "off"}, timeout=30,
    )
    observations = [json.loads(line) for line in proc.stdout.splitlines()]
    assert [o["case_id"] for o in observations] == [c["case_id"] for c in cases]
    if args.group == 'strings':
        write_string_comparison(args.output, cases, observations, witnesses, args.runtime_evidence)
    else:
        args.output.write_text("".join(json.dumps(o, ensure_ascii=False) + "\n" for o in observations))
        if args.group == 'owners':
            verify_owner_observations(cases, observations)
    if proc.stderr:
        args.output.with_suffix(".stderr").write_text(proc.stderr)
    print(f"{len(observations)} {args.group} source observations")


if __name__ == "__main__":
    main()
