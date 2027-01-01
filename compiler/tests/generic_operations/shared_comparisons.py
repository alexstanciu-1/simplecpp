"""Compare ordinary, shared and explicitly specialized PHS programs with a Runtime 2 SDK."""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory

from shared_cases import CASES

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from writable_projections import verify_ir


def definitions(folder, case):
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    # Helpers such as id<T> can also be shared. Only count the probe under test.
    symbols = []
    for path in manifest['sources'].values():
        ir = (generated / path).read_text()
        symbols.extend(re.findall(r'^define [^@\n]+@([^ (]+)\(', ir, re.M))
    specialized = r'fn_Q_\w+_generic_internal_5_probe_internal_64_[a-f0-9]{64}'
    counts = (symbols.count('fn_g.probe'), sum(bool(re.fullmatch(specialized, s)) for s in symbols))
    expected = (case.shared_count, case.specialized_count)
    if counts != expected:
        raise AssertionError(f'Expected shared/specialized {expected}, got {counts} in {symbols}')


def check(folder, sdk, case):
    module = dict(name='app', general_api=True)
    if case.extra_module:
        module['dependencies'] = {'runtime': {'modules': [case.extra_module.removeprefix('runtime-')]}}
    (folder / 'module.json').write_text(json.dumps(module))
    (folder / 'main.phs').write_text(case.source)
    result = subprocess.run([sdk / 'scpp', 'run', folder], capture_output=True, timeout=60)
    if case.reason is not None:
        required = [case.reason]
        if case.reason.startswith(('element.', 'binding.')):
            subject = 'descriptor' if case.reason.startswith('binding.') else 'shared implementation'
            required = [f'Unavailable {subject} for probe<T=int64>', f'({case.reason} at ']
        matched = any(all(part.encode() in line for part in required) for line in result.stderr.splitlines())
        if result.returncode != 1 or result.stdout or not matched:
            raise AssertionError(f'Expected rejection containing {required!r}, got {result}')
        return
    if (result.returncode, result.stdout, result.stderr) != (8, case.output.encode(), b''):
        raise AssertionError(f'Expected output {case.output!r} and exit 8, got {result}')
    verify_ir(folder)
    definitions(folder, case)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path, help='Staged Runtime 2 SDK directory')
    parser.add_argument('--group', choices=sorted({case.group for case in CASES}))
    parser.add_argument('--case', help='Exact case name within the selection')
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    selected = [case for case in CASES
                if (args.group is None or case.group == args.group)
                and (args.case is None or case.name == args.case)
                and (args.mode is None or case.mode == args.mode)]
    if not selected:
        parser.error('No matching comparison programs')
    for case in selected:
        print(case.group, case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-comparison-') as tmp:
            check(Path(tmp), args.sdk.resolve(), case)
    print(f'{len(selected)} LLVM 2 comparison programs passed')


if __name__ == '__main__':
    main()
