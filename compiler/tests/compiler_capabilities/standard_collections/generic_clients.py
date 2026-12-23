"""Replay existing generic clients across production and installed SDKs. Run with WORK --jobs 3."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import subprocess
import tempfile

from census import configurations
from implicit_collections import check
from run import ENV, TARGETS, TESTS


def programs():
    for name in ('borrowing', 'composed_generics', 'generic_collections', 'shared_generics',
                 'shared_vectors', 'unified_callbacks', 'unified_collections', 'unified_generics'):
        folder = TESTS.parent / name
        manifest = json.loads((folder/'module.json').read_text())
        modules = manifest.get('dependencies', {}).get('runtime', {}).get('modules', [])
        helpers = [(p, (folder/p).read_text()) for p in manifest['sources'] if p != 'main.phs']
        result = {'unified_callbacks': '04falsetrue|736false3|12|43|11|12:12|3true', 'borrowing': 'released'}
        yield name, 'phs', (folder/'main.phs').read_text(), helpers, modules, 0, result.get(name, '')
        if name == 'shared_vectors':
            for key in ('transfer', 'mutate', 'parameters', 'compose', 'integer', 'locals', 'capture_rows'):
                extra = folder/(key + '.inc')
                ops = [('ops.phs', extra.read_text())] if extra.exists() else helpers
                if key == 'capture_rows':
                    ops = []
                yield key, 'phs', (folder/(key + '.phs')).read_text(), ops, ['regex'] if key == 'capture_rows' else modules, 0, ''


def checked_failures(base):
    program = base/'integer/bin/program'
    checks = [
        ('65530', 'integer_cast_out_of_range'), ('65530', 'integer_cast_out_of_range'),
        ('24', 'division_by_zero'), ('24', 'modulo_by_zero'), ('25', 'division_by_zero'),
        ('4', 'integer_cast_out_of_range'), ('25', 'sequence_index_out_of_range'),
    ]
    for count, (value, error) in enumerate(checks, 1):
        p = subprocess.run([program, *(['x'] * count)], capture_output=True, env=ENV, timeout=10)
        assert (p.returncode, p.stdout, p.stderr) == (1, value.encode(), (error + '\n').encode()), (program, count, p)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--jobs', type=int, default=3, choices=range(1, 5))
    parser.add_argument('--only', action='append')
    args = parser.parse_args()
    work = args.work.resolve(strict=True)
    trial = Path(tempfile.mkdtemp(prefix='generic-clients-', dir=work))
    print(trial, flush=True)
    cases = [case for case in programs() if not args.only or case[0] in args.only]
    if not cases or args.only and set(args.only) - {case[0] for case in cases}:
        parser.error('Unknown case')
    with ThreadPoolExecutor(args.jobs) as pool:
        tasks = [pool.submit(check, trial, cases, mode, target, sdk)
                 for mode, sdk in configurations(trial, work) for target in TARGETS]
        if sum(task.result() for task in tasks):
            raise SystemExit(1)
    if any(case[0] == 'integer' for case in cases):
        for mode in ('production', *TARGETS):
            for target in TARGETS:
                checked_failures(trial/f'{mode}-{target}')
