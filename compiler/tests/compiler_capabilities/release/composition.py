"""Run R03's installed generic matrix and cross-flavor witness on a wide SDK."""
import argparse
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
import csv
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys

HERE = Path(__file__).resolve().parent
MATRIX = HERE.parent / 'unified_composition/matrix.php'
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
import compatibility
import cross_source


def matrix(work, jobs):
    probes = work / 'probes'
    probes.mkdir()
    suites = subprocess.check_output(['php', MATRIX, '--list'], text=True).split()
    assert len(set(suites)) == len(suites) == 48

    def prepare(name):
        with (probes / (name + '.log')).open('wb') as log:
            subprocess.run(['php', MATRIX, probes / name, 'compiler', '--verify', '--' + name, '--installed'],
                           stdout=log, stderr=subprocess.STDOUT, check=True)

    with ThreadPoolExecutor(jobs) as pool:
        list(pool.map(prepare, suites))
    outcomes, reasons = Counter(), Counter()
    routes, providers, shared = [], [], 0
    for name in suites:
        with (probes / name / 'results.csv').open() as stream:
            outcomes.update(row[1] for row in csv.reader(stream))
        with (probes / name / 'providers.csv').open() as stream:
            for case, bodies, concrete, projections, why in csv.reader(stream):
                providers.append([name, case, bodies, concrete, projections, why])
                shared += int(bodies)
                if int(concrete):
                    assert len(why.split('|')) == int(concrete) and 'unexplained' not in why
                    reasons.update(why.split('|'))
                    routes.append([name, case, concrete, why])
    # Freeze the observed fallback identities separately from source expectations.
    inventory = ''.join('|'.join(row) + '\n' for row in sorted(routes))
    (work / 'local-routes.txt').write_text(inventory)
    print(outcomes, shared, reasons, flush=True)
    assert outcomes == {'shared': 4484, 'local-collection': 2, 'rejected': 32}
    assert len(providers) == 4486 and shared == 5738
    assert sorted(routes) == [['basic', case, '1', 'authored collection parameter/no summary']
                              for case in ('nested/read', 'vector/project')]
    # Guard the complete installed ABI inventory independently of the native provider's projection oracle.
    abi = ''.join('|'.join(row) + '\n' for row in sorted(providers))
    (work / 'installed-projections.txt').write_text(abi)
    assert hashlib.sha256(abi.encode()).hexdigest() == 'ab4d454b38da71d9fd749b5421087a3027a507679a8ecca945f77d53a935f4ce'
    native = work / 'native'
    subprocess.run([sys.executable, '-B', HERE / 'groups.py', probes, native, '--jobs', str(jobs)], check=True)
    assert len(json.loads((native / 'outcomes.json').read_text())) == 1144
    hooks = Counter()
    for path in native.glob('*/*/llvm/gen/*.ll'):
        hooks.update(re.findall(r'^define [^@\n]*@(g\.(?:copy|drop)\.[^(]+)\(', path.read_text(), re.M))
    print('LLVM physical hook definitions', sum(hooks.values()), 'distinct spellings', len(hooks))
    (work / 'physical-hooks.json').write_text(json.dumps(hooks, sort_keys=True, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--jobs', type=int, default=8)
    args = parser.parse_args()
    work = args.work.resolve()
    work.mkdir()
    sdk = Path.cwd() / 'build/clang/standard-sdk'
    package = sdk / json.loads((sdk / 'selection.json').read_text())['sha256']
    assert __debug__ and package.is_dir()
    for target in ('cpp', 'llvm'):
        result = compatibility.inspect(work / target, 'cross-flavor', Path.cwd(), package, target,
                                       cross_source.prepare, cross_source.oracle, standard=True, independent=True)
        assert result[0] == 'pass', result
    matrix(work, args.jobs)
