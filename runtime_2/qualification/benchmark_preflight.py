"""Bind a benchmark run to the reviewed candidate and terminal qualification."""

import argparse
import csv
import json
from pathlib import Path
import subprocess

from distribution import authored_payload, release_notices
from support_replay import HERE, PIN, TABLE, VARIANTS, compiler_inputs, digest, git, member, stage_info, support_rows
from switch_rehearsal import tree, tree_identity


def passed_status(run, phase):
    status = run / f'{phase}.status'
    if status.read_text().strip() != '0':
        raise ValueError(f'The {phase} phase did not pass: {status}')
    return digest(status)


def passed_gates(run, phase, required):
    status = run / f'{phase}-status.tsv'
    with status.open() as stream:
        reader = csv.DictReader(stream, delimiter='\t')
        rows = list(reader)
    names = {row.get('gate') for row in rows}
    if (reader.fieldnames != ['gate', 'exit'] or len(names) != len(rows) or not required <= names
            or any(row.get('exit') != '0' for row in rows)):
        raise ValueError(f'The {phase} gate list contains failures or omits required evidence: {status}')
    return digest(status)


def verified_report(run, revision, report_sha, checkout):
    path = run / 'installed-evidence/full-support/report.json'
    sidecar = path.with_suffix('.sha256')
    if digest(path) != report_sha or sidecar.read_text().split() != [report_sha, path.name]:
        raise ValueError('The installed report does not match the reviewed SHA-256')
    report = json.loads(path.read_bytes())
    if report['format'] != 'runtime-2-support-replay-v1' or report['revision'] != revision or report['oracle_checkout'] != checkout:
        raise ValueError('Candidate or qualification checkout differs from the installed report')
    rows, _ = support_rows()
    if (report['table'] != digest(TABLE) or report['rows'].keys() != rows.keys()
            or any(record['state'] != 'passed' or record['gaps'] for record in report['rows'].values())
            or not all(report[key] is True for key in ('qualification_passed', 'selected_complete', 'stage_inputs_unchanged'))):
        raise ValueError('The reviewed candidate needs a complete passing installed support replay')
    hosted = report['hosted_requests']
    if (report['composition_jobs'] != 24 or report['composition_filters'] or report['requested_variants'] != list(VARIANTS)
            or report['requested_sanitizer'] is not True or not hosted['display']
            or set(hosted['services']) != {'curl', 'mysqli', 'fcgi'}):
        raise ValueError('The support receipt lacks the 24-job composition run, both modes, sanitizers or hosted fixtures')
    if not report['runner'] or any(digest(member(HERE, name)) != pin for name, pin in report['runner'].items()):
        raise ValueError('The qualification runner files differ from the installed report')
    return report


def verify(run, revision, report_sha):
    checkout = git('rev-parse', 'HEAD')
    product = run / 'product'
    actual = subprocess.check_output(['git', '-C', product, 'rev-parse', 'HEAD'], text=True).strip()
    dirty = subprocess.check_output(['git', '-C', product, 'status', '--porcelain', '--untracked-files=no'])
    if revision != actual or dirty:
        raise ValueError('The tested product checkout differs from the reviewed revision')
    phase_hashes = {phase: passed_status(run, phase) for phase in ('alpha', 'default', 'p01', 'installed', 'post-installed')}
    gate_hashes = {
        'default': passed_gates(run, 'default', {'default-configure', 'default-build', 'default-ctest'}),
        'installed': passed_gates(run, 'installed', {'full-installed-support'}),
        'post-installed': passed_gates(run, 'post-installed', {'r05-frontend-isolation'}),
    }
    report = verified_report(run, revision, report_sha, checkout)
    attestation_path = run / 'stage-attestation.json'
    attestation = json.loads(attestation_path.read_bytes())
    if (attestation.get('format') != 'runtime-2-frozen-receivers-v1'
            or attestation['product'] != revision or attestation['oracle_checkout'] != checkout
            or attestation['stages'] != report['sdks'] or set(attestation['archives']) != {'core', 'wide'}):
        raise ValueError('The extracted stage attestation differs from the passing replay')
    inputs = compiler_inputs(revision)
    object_format = git('rev-parse', '--show-object-format')
    for profile in ('core', 'wide'):
        sdk = run / 'installed' / f'{profile.title()} SDK' / 'simplecpp'
        stage = stage_info(sdk, profile, inputs, object_format)
        if stage != report['sdks'][profile]:
            raise ValueError(f'The current {profile} SDK differs from the passing replay')
        archive = attestation['archives'][profile]
        if (not PIN.fullmatch(archive['sha256']) or tree_identity(tree(sdk)) != archive['tree_sha256']
                or authored_payload(sdk, revision) != archive['authored_inputs']
                or release_notices(sdk, dict(profile=profile, revision=revision, stage=stage)) != archive['release_notices']):
            raise ValueError(f'The current {profile} SDK contents differ from the frozen receiver')
    return dict(revision=revision, oracle_checkout=checkout, support_sha256=report_sha,
                stages=report['sdks'], stage_attestation=digest(attestation_path),
                archive_sha256={profile: archive['sha256'] for profile, archive in attestation['archives'].items()},
                status_files=phase_hashes, gate_files=gate_hashes)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('run', type=Path, help='dev002 qualification work root')
    parser.add_argument('--revision', required=True, help='reviewed full candidate commit')
    parser.add_argument('--support-sha256', required=True, help='reviewed full support report SHA-256')
    args = parser.parse_args()
    try:
        receipt = verify(args.run.resolve(), args.revision, args.support_sha256)
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        parser.exit(1, f'{error}\n')
    print(json.dumps(receipt, indent=2, sort_keys=True))


if __name__ == '__main__':
    main()
