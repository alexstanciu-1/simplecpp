"""Measure cooperative wait behavior through native and installed Runtime 2 timers."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import tempfile
import time

import check_installed as installed


DAY = b'86400.000000000'
TAIL = b'0.003000000'
SECOND = b'0.011000000'
REMAINDER = b'0.009000123'
ORIGINAL = b'N1N2FR2TD2D1C[old]caller-finally:37'
REPLACED = b'N1N2FR2TD2D1C[replacement]caller-finally:37'
RETIRED = b'N1N2FD2D1'
HOST_FAILURE = b'runtime_2 cooperative wait failed'
CHECKED = RETIRED + b'C[' + HOST_FAILURE + b']caller-finally:37'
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
    return dict(case=case, args=list(args), status=result.returncode, stdout_hex=result.stdout.hex(),
                stderr_hex=result.stderr.hex(), elapsed_seconds=elapsed)


def execution(product, runs):
    return dict(executable_path=str(product.resolve(strict=True)), executable=hashlib.sha256(product.read_bytes()).hexdigest(), runs=runs)


def check_staged_text(sdk, work, probe):
    project = work / 'text'
    shutil.copytree(installed.ROOT / 'text', project)
    prior = b'retained original destination longer than inline'
    evidence = {}
    for variant, flags in (('debug', ()), ('release', ('--release',))):
        product = installed.installed_build(sdk / 'scpp', project, *flags)
        runs = []
        # Both a saved text success and a saved ordinary Result error are canceled.
        for mode in (0, 1, 3, 4):
            result = installed.run(product, *(['mode'] * mode), env={'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'late'})
            assert (result.stdout, result.stderr) == (
                b'SF'+HOST_FAILURE+b'|'+prior, b'clock_nanosleep:0.001000000\nclock_nanosleep:0.001000000\n'), result
            runs.append(dict(case='late', args=['mode'] * mode, status=result.returncode,
                             stdout_hex=result.stdout.hex(), stderr_hex=result.stderr.hex()))
        evidence['text/' + variant] = execution(product, runs)
    return evidence


def qualify(preview, sdk, work, fail_stop):
    project = work / 'application'
    shutil.copytree(installed.ROOT / 'wait_modes', project)
    native = oracle(preview, project, work)
    probe = work / 'probe.so'
    installed.run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                  project / 'probe.c', '-ldl', '-o', probe)
    native_runs = [observe(native, b'nanosleep', probe, case, args, calls, output,
                           89 if case == 'max' else 0, b'probe limit' if case == 'max' else None)
                   for case, (args, calls, output) in SCENARIOS.items()]
    evidence = {}
    for variant, flags in (('debug', ()), ('release', ('--release',))):
        runtime_2 = installed.installed_build(sdk / 'scpp', project, *flags)
        runs = []
        for case, (args, calls, output) in SCENARIOS.items():
            if case in ('real', 'interrupt'):
                runs.append(observe(runtime_2, b'clock_nanosleep', probe, case, args, calls, output, 0))
            else:
                attempted = {'mixed': [DAY, REMAINDER], 'late': [DAY, TAIL]}.get(case, [DAY])
                runs.append(observe(runtime_2, b'clock_nanosleep', probe, case, args, attempted,
                                    RETIRED if fail_stop else CHECKED, int(fail_stop), HOST_FAILURE if fail_stop else None))
        if not fail_stop:
            runs.append(observe(runtime_2, b'clock_nanosleep', probe, 'first', ('mode',)*3, [b'0.001000000', b'0.002000000'],
                                b'ON2FD2C[' + HOST_FAILURE + b']nested-finally:13P7', 0))
        evidence['application/' + variant] = execution(runtime_2, runs)

    if not fail_stop:
        evidence.update(check_staged_text(sdk, work, probe))
        print('Standalone and nested staged text cancel with a checked wait error and preserve the prior destination.')
    report = dict(native=execution(native, native_runs), installed=evidence, fail_stop=fail_stop,
                  observer=hashlib.sha256(probe.read_bytes()).hexdigest(),
                  observer_source=hashlib.sha256((project / 'probe.c').read_bytes()).hexdigest())
    (work / 'report.json').write_text(json.dumps(report, indent=2, sort_keys=True) + '\n')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path, help='Preview checkout with the native runtime already built')
    parser.add_argument('sdk', type=Path, help='Installed Runtime 2 SDK with cooperative async selected')
    parser.add_argument('--work', type=Path)
    parser.add_argument('--fail-stop', action='store_true', help='Check the previous SDK for comparison')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.sdk.resolve(), args.work.resolve(), args.fail_stop)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-wait-authoritative-') as name:
            qualify(args.preview.resolve(), args.sdk.resolve(), Path(name), args.fail_stop)
