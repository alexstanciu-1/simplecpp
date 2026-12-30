"""Replay existing R01 carrier and collection oracles through the installed launcher."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[2]
TESTS = ROOT/'compiler/tests'
FIXTURES = TESTS/'fixtures/lowered_ir'
ERROR_ORACLES = ('boxed_result_extraction', 'string_result_dispatch',
                 'nullable_float_updates', 'braced_interpolation', 'falseable_mixed', 'error_exits')

sys.path.insert(0, str(TESTS))
from collection_place_cases import outcomes


def project(work, case):
    app = work/case
    shutil.copytree(FIXTURES/case, app)
    if not (app/'module.json').exists():
        sources = sorted(source.name for source in app.glob('*.phs'))
        (app/'module.json').write_text(json.dumps({
            'name': 'app', 'entry': 'main.phs', 'general_api': True, 'sources': sources,
        }))
    return app


def build(sdk, app, mode, flags):
    result = subprocess.run([sdk/'scpp', 'build', *flags, app], capture_output=True, timeout=15)
    assert (result.returncode, result.stderr) == (0, b''), result
    bundle = app/'.scpp'/mode/'compiler/generated/llvm-manifest.json'
    receipt = json.loads(bundle.read_text())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    return Path(result.stdout.decode().strip())


def verify(sdk, work):
    work.mkdir()
    applications = {name: project(work, name) for name in (*ERROR_ORACLES, 'nullable_collection_places')}
    for mode, flags in (('debug', []), ('release', ['--release'])):
        for case in ERROR_ORACLES:
            program = build(sdk, applications[case], mode, flags)
            subprocess.run([sys.executable, '-B', TESTS/'lowered_ir_errors.py',
                            '--case', case, '--check-program', program], check=True, timeout=15)
        program = build(sdk, applications['nullable_collection_places'], mode, flags)
        expected = outcomes(installed=True)
        for count, trace in enumerate(expected):
            result = subprocess.run([program, *(['arg']*count)], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == trace, (mode, count, result)
        print(f'{mode}: {len(ERROR_ORACLES)} carrier and unwind fixtures and all {len(expected)} nullable-place outcomes passed.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
