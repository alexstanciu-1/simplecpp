"""Instrument successful installed clients from fixture_runtime and fixture_controls.

Pass the Trial directories printed by those drivers. Reuse emitted code and
module link inputs while compiling with the matching WORK/san publications.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import tempfile

import fixture_controls
import fixture_runtime
from run import Client, TARGETS


def exception_retry(program):
    # The driver may exercise successful calls and native throws in the same
    # binary. Run every invocation strictly, retry only this host library bug.
    wrapper = program.with_name('exception-retry')
    wrapper.write_text(r"""#!/usr/bin/env python3
import os
from pathlib import Path
import re
import subprocess
import sys
exe = Path(sys.argv[0]).with_name('program')
cmd = [exe, *sys.argv[1:]]
first = subprocess.run(cmd, capture_output=True)
if first.returncode == 1 and b'AddressSanitizer: alloc-dealloc-mismatch (operator new vs free)' in first.stderr:
    if re.search(rb'#1 [^\n]*std::\w+::~\w+\(\) [^\n]*libc\+\+abi.so.1', first.stderr):
        with exe.with_name('retries').open('ab') as log:
            log.write(first.stderr)
        env = dict(os.environ, ASAN_OPTIONS=os.environ['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0')
        os.execve(exe, cmd, env)
sys.stdout.buffer.write(first.stdout)
sys.stderr.buffer.write(first.stderr)
sys.exit(first.returncode)
""")
    wrapper.chmod(0o700)
    return wrapper


def instrument(trial, row, pair):
    name = row['name']
    base = trial/pair/name
    provider, target = pair.split('-')
    config = json.loads((base/'toolchain.json').read_text())
    root = Path(config['sdk']['root'])
    sdk = root/config['sdk']['sha256']
    report = json.loads((base/'build.log').read_text())
    manifest = json.loads(Path(report['manifest']).read_text())
    inputs = [Path(p).resolve() for p in manifest['link_inputs']]
    assert inputs and all(path.is_relative_to(sdk) for path in inputs)
    folder = trial.parent/'san'/('sdk-' + provider)
    published = folder/(folder/'current').read_text().strip()
    if name in fixture_controls.CASES:
        observe = fixture_controls.observe
    else:
        assert name in fixture_runtime.CASES
        observe = fixture_runtime.oracle
    with tempfile.TemporaryDirectory(dir=base) as scratch:
        out = Path(scratch)
        (out/'gen').symlink_to(base/'gen', target_is_directory=True)
        client = Client(out, trial/'isolated', sdk, target)
        program = client.instrument(out, inputs, published)
        if args.libcxxabi_workaround:
            program = exception_retry(program)
        result = observe(name, program, out/'run')
        retries = program.with_name('retries')
        if retries.exists():
            count = retries.read_bytes().count(b'ERROR: AddressSanitizer:')
            print('libc++abi', name, pair, count, flush=True)
        assert result == row['rows'][pair][1], (name, pair, result)


def verify(task):
    trial, row, pair = task
    try:
        instrument(*task)
    except (AssertionError, OSError, RuntimeError) as error:
        print(json.dumps([row['name'], pair, str(error)[:2500]]), flush=True)
        return False
    return True


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('trials', nargs='+', type=Path)
    parser.add_argument('--jobs', type=int, default=2, choices=range(1,5))
    parser.add_argument('--only', action='append')
    parser.add_argument('--target', choices=TARGETS)
    parser.add_argument('--libcxxabi-workaround', action='store_true')
    args = parser.parse_args()
    tasks = []
    for trial in args.trials:
        for line in (trial/'results.jsonl').read_text().splitlines():
            row = json.loads(line)
            if args.only and row['name'] not in args.only:
                continue
            for provider in TARGETS:
                for target in TARGETS:
                    if args.target and args.target != target:
                        continue
                    pair = provider + '-' + target
                    assert pair in row['passed']
                    tasks.append((trial.resolve(), row, pair))
    assert tasks
    with ThreadPoolExecutor(max_workers=args.jobs) as pool:
        passed = 0
        for i, ok in enumerate(pool.map(verify, tasks), 1):
            passed += ok
            if i % 20 == 0 or i == len(tasks):
                print(passed, 'passed of', i, 'checked,', len(tasks), 'total', flush=True)
        raise SystemExit(int(passed != len(tasks)))
