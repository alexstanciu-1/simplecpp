"""Run the v0.2 release witnesses against one configured candidate on dev002."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import csv
from hashlib import sha256
import json
from pathlib import Path
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
CAPS = HERE.parent
STANDARD = CAPS / 'standard_collections'
ROOT = HERE.parents[3]
TABLE = ROOT / 'specs/planning/v0.2_release/support_v02.tsv'
SDK = ROOT / 'build/clang/standard-sdk'
PYTHON = [sys.executable, '-Bu']


def claims(profile):
    rows = list(csv.DictReader(TABLE.read_text().splitlines(), delimiter='\t'))
    assert len({r['id'] for r in rows}) == len(rows) and rows
    selected = {}
    for row in rows:
        assert row['profile'] in ('core', 'wide') and row['targets'] == 'llvm,cpp', row
        if row['expected'] == 'outside':
            assert row['scope'] in ('experimental', 'deferred') and row['witness'] == '-', row
            continue
        assert row['expected'] == {'supported': 'run', 'unpublished': 'diagnostic',
                                   'restricted': 'diagnostic'}[row['scope']], row
        if row['profile'] == profile:
            selected[row['id']] = row['witness']
    assert selected
    return selected


def gates(args, work):
    workaround = ['--libcxxabi-workaround'] if args.libcxxabi_workaround else []
    wide = args.profile == 'wide'
    for name, modes in [('basic', []), ('access', ['--access']), ('composition', ['--composition']),
                        ('both', ['--composition', '--access'])]:
        yield 'element-' + name, [['php', CAPS / 'element_eligibility/matrix.php', SDK, work / name,
                                   *modes, *(['--wide'] if wide else [])]]
    if not wide:
        config = work / 'host.json'
        selected = json.loads((SDK / 'selection.json').read_text())
        config.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23', '-stdlib=libc++', '-O1'],
                                          sdk=dict(root=str(SDK), sha256=selected['sha256']))))
        yield 'native', [[*PYTHON, ROOT / 'compiler/tests/retention/llvm_independent_host.py', config]]
    yield 'sharing', [[*PYTHON, HERE / 'sharing.py', work / 'sharing']]
    yield 'diagnostics', [['php', ROOT / 'compiler/tests/source_diagnostics.php']]
    if wide:
        yield 'confinement', [['php', CAPS / 'value_storage_incremental.php', work / 'affinity']]
        yield 'composition', [[*PYTHON, HERE / 'composition.py', work / 'matrix', '--jobs', str(args.jobs)]]
        yield 'horizontal', [[*PYTHON, HERE / 'horizontal.py', work / 'horizontal']]
        yield 'differential', [[*PYTHON, STANDARD / 'r01_matrix.py', work, '--independent']]
        yield 'migration', [[*PYTHON, STANDARD / 'r01.py', work],
                            ['strace', '-f', '-qq', '-e', 'execve', '-s', '512', '-o', work / 'consumer.trace',
                             *PYTHON, STANDARD / 'r02.py', work]]
        yield 'edits', [['php', CAPS / 'unified_composition/edits.php', work / (target + mode),
                         target, 'visible', mode] for target in ('cpp', 'llvm') for mode in ('--methods', '--slots', '')]
    else:
        yield 'arity', [[*PYTHON, HERE / 'arity.py']]
        yield 'physical', [[*PYTHON, HERE / 'physical.py', work, '--sanitize', *workaround]]
        yield 'element', [[*PYTHON, CAPS / 'element_eligibility/run.py', work / 'element',
                           '--reuse', '--provider', 'llvm', '--sanitize']]
        yield 'library', [[*PYTHON, HERE / 'sdk.py', work / 'sdk']]
        yield 'lifetime', [[*PYTHON, HERE / 'lifetime.py', work / 'lifetime', '--sanitize', *workaround]]
        yield 'recovery', [[*PYTHON, HERE / 'recovery.py', work / 'recovery']]
        yield 'ordered', [[*PYTHON, HERE / 'ordered.py', work / 'ordered',
                           *(['--previous', args.previous] if args.previous else [])]]


def run(args):
    work = args.work.resolve()
    work.mkdir(parents=True)
    (work / 'affinity').mkdir()
    (work / 'element').mkdir()
    (work / 'element/llvm-release').symlink_to(SDK, target_is_directory=True)
    pin = json.loads((SDK / 'selection.json').read_text())['sha256']
    api = json.loads((SDK / pin / 'interface.json').read_text())
    expected_modules = {'numeric'}
    if args.profile == 'wide':
        expected_modules.update('curl datetime fcgi filesystem io json mysqli process regex ui webview'.split())
    assert set(api['modules']) == expected_modules, api['modules'].keys()
    rows = claims(args.profile)
    commands = dict(gates(args, work))
    assert set(rows.values()) <= commands.keys()
    # G05 requires actual descriptor exports as well as package validation.
    witnesses = {key: [gate] for key, gate in rows.items()}
    if 'G05' in rows:
        witnesses['G05'].append('physical')
    for key in ('E01', 'E02', 'E03', 'E04', 'E05'):
        if key in rows:
            witnesses[key].extend(name for name in commands if name.startswith('element-'))
    report = dict(revision=args.revision, sdk=pin, target=api['target'], modules=sorted(api.get('modules', {})),
                  profile=args.profile, matrix=sha256(TABLE.read_bytes()).hexdigest(), witnesses=witnesses,
                  php=subprocess.check_output(['php', '-r', 'echo PHP_VERSION;'], text=True),
                  clang=subprocess.check_output(['clang++', '--version'], text=True).splitlines()[0],
                  backends=['llvm', 'cpp'], provider='standard', gates={})
    path = work / 'report.json'

    def execute(name):
        start = time.monotonic()
        log = work / (name + '.log')
        with log.open('wb') as stream:
            for cmd in commands[name]:
                status = subprocess.run(cmd, cwd=ROOT, stdout=stream, stderr=subprocess.STDOUT).returncode
                if status:
                    break
        if name == 'migration' and not status:
            invocations = [line for line in (work / 'consumer.trace').read_text().splitlines() if '"-cc1"' in line]
            if not invocations or any('"-x", "ir"' not in line for line in invocations):
                status = 1
        retries = [s for s in log.read_text(errors='replace').splitlines() if 'libc++abi' in s and 'retri' in s]
        return dict(status=status, log=log.name, elapsed=round(time.monotonic()-start, 2), retries=retries)

    def save(name, result):
        print(name, result, flush=True)
        report['gates'][name] = result
        path.write_text(json.dumps(report, indent=2) + '\n')

    # Avoid concurrent writers to a build tree and run the service suite separately.
    separate = {'differential', 'migration'}
    with ThreadPoolExecutor(max_workers=3) as pool:
        pending = {name: pool.submit(execute, name) for name in commands if name not in separate}
        for name, job in pending.items():
            save(name, job.result())
    for name in sorted(commands.keys() & separate):
        save(name, execute(name))
    assert json.loads((SDK / 'selection.json').read_text())['sha256'] == pin
    assert commands.keys() == report['gates'].keys()
    report['passed'] = all(r['status'] == 0 for r in report['gates'].values())
    path.write_text(json.dumps(report, indent=2) + '\n')
    return report['passed']


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('profile', choices=('core', 'wide'))
    parser.add_argument('work', type=Path)
    parser.add_argument('--revision', required=True, help='commit used to stage the checkout')
    parser.add_argument('--jobs', type=int, default=10)
    parser.add_argument('--previous', type=Path)
    parser.add_argument('--libcxxabi-workaround', action='store_true')
    args = parser.parse_args()
    if not __debug__ or args.jobs < 1:
        parser.error('Require assertions and a positive job count')
    sys.exit(0 if run(args) else 1)
