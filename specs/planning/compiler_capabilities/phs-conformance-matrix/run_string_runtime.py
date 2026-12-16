"""Reproduce the 20 runtime witnesses from the string-related matrix replay."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import csv
import json
import os
from pathlib import Path
import subprocess
import tempfile

from run_probe import (
    HERE, NATIVE_BACKENDS, NULL_CAST, OUTCOME_FIELDS, read_table, string_runtime_cases, verified_expectations,
)


RESULT_FIELDS = ('case_id', 'verdict', *(f'{mode}_{field}' for mode in NATIVE_BACKENDS for field in OUTCOME_FIELDS))
QUICK_CASES = {NULL_CAST, 'T03.embedded-byte', 'O06.identity-effects', 'K11.string-byte', 'K13.echo-null', 'B08.entry-early'}


def prepare_app(work, cases):
    sources = ['main.phs']
    entry = []
    for argc, case in enumerate(cases, 1):
        source = case['source']
        if case['case_id'] == 'B08.entry-early':
            # Exercise the actual process exit boundary for the entry-return case.
            entry.append(f'if (cli_argc() === {argc}) {{ {source} }}')
            continue
        # Isolate identical helper names while keeping the archived body intact.
        name = f'witness_{argc}.phs'
        sources.append(name)
        # A witness with rooted references already owns its namespace.
        if not source.lstrip().startswith('namespace '):
            source = f'namespace Witness{argc};\n{source}'
        (work / name).write_text(source + '\n')
        entry.append(f'if (cli_argc() === {argc}) {{ require "{name}"; return 0; }}')
    (work / 'main.phs').write_text('\n'.join([*entry, 'return 127;']))
    manifest = work / 'module.json'
    manifest.write_text(json.dumps({'entry': 'main.phs', 'sources': sources}))
    return manifest


def run(command, **options):
    return subprocess.run(command, env={**os.environ, 'XDEBUG_MODE': 'off'}, timeout=90, **options)


def run_backend(args, cases, work, mode):
    root = args.snapshot
    units = sorted(work.rglob('*.cpp'))
    if mode == 'llvm':
        for unit in sorted(work.rglob('*.ll')):
            run([args.opt, '-passes=verify', '-disable-output', unit], check=True)
            units.append(unit)
        native = root / 'compiler/05_backend/emit_llvm/native'
        units.extend(native / file for file in ('entry.cpp', 'cleanup.cpp'))
        if not args.quick:
            units.extend(native / file for file in ('boxed.cpp', 'errors.cpp', 'owners.cpp', 'hashes.cpp'))

    executable = work / 'app'
    run([args.clang, '-O0', '-std=c++23', '-stdlib=libc++', '-Wno-override-module', '-I', root / 'runtime/generated/public',
         *units, args.archive, '-o', executable], check=True)
    results = []
    for argc, case in enumerate(cases, 1):
        process = run([executable, *(['arg'] * (argc - 1))], capture_output=True)
        exit_code, stdout_hex, stderr_hex = str(process.returncode), process.stdout.hex(), process.stderr.hex()
        observed = {'exit': exit_code, 'stdout_hex': stdout_hex, 'stderr_hex': stderr_hex}
        expected = {key: case[key] for key in observed}
        if observed != expected:
            raise RuntimeError(f'{mode} {case["case_id"]}: expected {expected}, observed {observed}')
        results.append(observed)
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('snapshot', type=Path)
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++')
    parser.add_argument('--opt', default='opt-18')
    parser.add_argument('--archive', type=Path)
    parser.add_argument('--evidence', type=Path)
    parser.add_argument('--quick', action='store_true')
    args = parser.parse_args()
    args.snapshot = args.snapshot.resolve()
    args.archive = (args.archive or args.snapshot / 'build/clang/libscpp_runtime.a').resolve()
    if args.quick and args.evidence:
        parser.error('Only a full witness run can publish matrix evidence')
    verified_expectations()
    witnesses = string_runtime_cases(read_table(HERE / 'cases-expected.tsv'))
    if args.quick:
        # The full case set is grouped into one app per backend and still exceeded
        # three seconds in isolation on dev002. Retain exact-byte, order and exit
        # assertions in the default suite and run all witnesses on demand.
        witnesses = [case for case in witnesses if case['case_id'] in QUICK_CASES]
        assert len(witnesses) == len(QUICK_CASES)
    with tempfile.TemporaryDirectory(prefix='scpp-string-runtime-') as tmp:
        manifest = prepare_app(Path(tmp), witnesses)
        # Both lowerings read and update the same manifest cache.
        for mode in NATIVE_BACKENDS:
            run([args.php, args.snapshot / 'compiler/tools/lowered_ir.php', mode, manifest, Path(tmp) / mode],
                cwd=args.snapshot, check=True, stdout=subprocess.DEVNULL)
        with ThreadPoolExecutor(max_workers=len(NATIVE_BACKENDS)) as pool:
            results = list(pool.map(lambda mode: run_backend(args, witnesses, Path(tmp) / mode, mode), NATIVE_BACKENDS))
    if args.evidence:
        with args.evidence.open('w', newline='') as output:
            writer = csv.DictWriter(output, RESULT_FIELDS, delimiter='\t', lineterminator='\n')
            writer.writeheader()
            for case, cpp, llvm in zip(witnesses, *results, strict=True):
                writer.writerow({
                    'case_id': case['case_id'],
                    'verdict': 'runtime-witness',
                    **{f'cpp_{key}': value for key, value in cpp.items()},
                    **{f'llvm_{key}': value for key, value in llvm.items()},
                })
    print(f'{len(witnesses)} runtime witnesses passed on C++ and LLVM')


if __name__ == '__main__':
    main()
