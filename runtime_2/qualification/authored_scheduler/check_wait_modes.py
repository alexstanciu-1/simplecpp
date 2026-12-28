"""Measure cooperative wait behavior through native and installed Runtime 2 timers."""
import argparse
from pathlib import Path
import shutil
import tempfile
import time

import check_installed as installed


DAY = b'86400.000000000'
TAIL = b'0.003000000'
SECOND = b'0.011000000'
REMAINDER = b'0.009000123'
ORIGINAL = b'N1N2FR2TD2D1C[old]caller-finally'
REPLACED = b'N1N2FR2TD2D1C[replacement]caller-finally'
RETIRED = b'N1N2FD2D1'
HOST_FAILURE = b'runtime_2 cooperative wait failed'
SCENARIOS = {
    'real': ((), [b'0.037000000', SECOND], ORIGINAL),
    'interrupt': (('mode',), [DAY, REMAINDER, b'0.004000456', TAIL, SECOND], REPLACED),
    'mixed': (('mode',), [DAY, REMAINDER, TAIL, SECOND], REPLACED),
    'late': (('mode',), [DAY, TAIL, SECOND], REPLACED),
    'error': (('mode',), [DAY, TAIL, SECOND], REPLACED),
    'max': (('mode', 'max'), [DAY] * 5, b'N1N2F'),
}


def oracle(preview, project, work):
    archive = preview / 'build/clang/libscpp_runtime.a'
    if not archive.is_file():
        raise FileNotFoundError(f'Expected the built preview runtime archive at {archive}')
    emitted = work / 'preview-ir'
    installed.run('php8.5', preview / 'compiler/tools/lowered_ir.php', 'cpp', project / 'module.json', emitted)
    product = work / 'preview'
    units = sorted((emitted / 'wait_modes').glob('*.cpp'))
    assert len(units) == 2, units
    installed.run('clang++-18', '-O0', '-std=c++23', '-stdlib=libc++', '-I',
                  preview / 'runtime/generated/public', *units, archive, '-o', product)
    return product


def observe(program, endpoint, probe, case, args, expected_calls, expected_output, expected_status,
            final_trace=None):
    before = time.monotonic()
    result = installed.run(program, *args, expected=expected_status,
                           env={'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': case})
    elapsed = time.monotonic() - before
    trace = [endpoint+b':'+request for request in expected_calls]
    if final_trace:
        trace.append(final_trace)
    assert (result.stdout, result.stderr.splitlines()) == (expected_output, trace), (case, result)
    if case == 'real':
        assert elapsed >= 0.045, elapsed
    print(program.name, case, result.returncode, result.stdout.decode(), ', '.join(x.decode() for x in trace), flush=True)


def qualify(preview, sdk, work):
    project = work / 'application'
    shutil.copytree(installed.ROOT / 'wait_modes', project)
    native = oracle(preview, project, work)
    runtime_2 = installed.installed_build(sdk / 'scpp', project)
    probe = work / 'probe.so'
    installed.run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                  project / 'probe.c', '-ldl', '-o', probe)
    for case, (args, calls, output) in SCENARIOS.items():
        observe(native, b'nanosleep', probe, case, args, calls, output,
                89 if case == 'max' else 0, b'probe limit' if case == 'max' else None)
        if case in ('real', 'interrupt'):
            observe(runtime_2, b'clock_nanosleep', probe, case, args, calls, output, 0)
        else:
            attempted = {'mixed': [DAY, REMAINDER], 'late': [DAY, TAIL]}.get(case, [DAY])
            observe(runtime_2, b'clock_nanosleep', probe, case, args, attempted, RETIRED, 1, HOST_FAILURE)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path, help='Preview checkout with the native runtime already built')
    parser.add_argument('sdk', type=Path, help='Installed Runtime 2 SDK with cooperative async selected')
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.sdk.resolve(), args.work.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-wait-authoritative-') as name:
            qualify(args.preview.resolve(), args.sdk.resolve(), Path(name))
