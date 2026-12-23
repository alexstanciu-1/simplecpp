"""Differential replay of the authored default and explicit native reference on a twelve-module build."""
from concurrent.futures import ThreadPoolExecutor
import argparse
import json
from pathlib import Path
import sys
import tempfile

import compatibility
import fixture_controls
import fixture_runtime
import service_clients
from run import ROOT, TARGETS


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--independent', action='store_true', help='Probe stricter R02 publication requirements')
    parser.add_argument('--ordered-hash', action='store_true')
    args = parser.parse_args()
    if not __debug__:
        raise RuntimeError('Assertions required')
    root = ROOT / 'build/clang' / ('ordered-hash-sdk' if args.ordered_hash else 'standard-sdk')
    sdk = root / json.loads((root / 'selection.json').read_text())['sha256']
    trial = Path(tempfile.mkdtemp(dir=args.work, prefix='matrix-'))
    print(trial, flush=True)
    cases = [(name, fixture_runtime.prepare, fixture_runtime.oracle) for name in fixture_runtime.CASES]
    cases += [(name, fixture_controls.prepare, fixture_controls.observe) for name in fixture_controls.CASES]
    cases += [(name, service_clients.stage, service_clients.verify) for name in ('curl', 'mysqli', 'fcgi')]
    assert len({name for name, *_ in cases}) == len(cases)
    errors = 0
    with ThreadPoolExecutor(max_workers=8) as pool, (trial / 'results.jsonl').open('w') as stream:
        pending = {}
        for name, stage, oracle in cases:
            rows = {}
            for mode, package in [('reference', None), ('standard', sdk)]:
                for target in TARGETS:
                    tag = mode + '-' + target
                    rows[tag] = pool.submit(compatibility.inspect, trial/tag/name, name, ROOT, package,
                                            target, stage, oracle, standard=package is not None and not args.ordered_hash,
                                            independent=args.independent)
            pending[name] = rows
        for name, jobs in pending.items():
            rows = {key: job.result() for key, job in jobs.items()}
            ref = rows['reference-cpp']
            passed = ref[0] == 'pass' and all(row == ref for row in rows.values())
            errors += int(not passed)
            print(json.dumps(dict(name=name, rows=rows, passed=passed)), file=stream, flush=True)
            print(name, 'passed' if passed else 'FAILED', flush=True)
    print(len(cases), 'projects;', errors, 'failures')
    return bool(errors)


if __name__ == '__main__':
    sys.exit(main())
