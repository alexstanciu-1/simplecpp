"""Replay private cooperative vector results through an installed launcher."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import struct

from check_installed import ROOT, check_manifest, installed_build, run


PREVIOUS = b'heap-backed prior vector destination|'
DELIVERED = b'return a long managed string from a suspended function|'
WAIT_FAILURE = b'runtime_2 cooperative wait failed|'
TICK = b'clock_nanosleep:0.001000000\n'
RELAY = b'clock_nanosleep:0.002000000\n'
REPORT = struct.Struct('@NNN')
NORMAL = (
    (b'F|R|C|' + DELIVERED, TICK * 2 + RELAY),
    (b'F|R|replacement|C|' + PREVIOUS, TICK * 2 + RELAY),
    (b'4|2|', TICK * 4),
    (b'C|' + DELIVERED, TICK * 2),
    (b'rollback|C|' + PREVIOUS, TICK * 2),
    (b'F|R|C|' + DELIVERED, TICK * 2 + RELAY),
    (b'4|2|', TICK * 4),
)


def check_vector_results(sdk, work):
    work.mkdir()
    project = work / 'vector-results'
    shutil.copytree(ROOT / 'vector_results', project)
    launcher = sdk / 'scpp'
    active = sdk / 'compiler/generated/private-cooperative/active'
    pin = active.read_text()
    generation = active.parent / pin.strip()
    receipt = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(receipt).hexdigest() == pin.strip()
    archive = generation / (json.loads(receipt)['archive'] + '.a')
    wait_probe = work / 'wait.so'
    allocations = work / 'allocations.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait_probe)
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'vector_inputs' / 'allocation.c', '-o', allocations)
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        native = installed_build(launcher, project, *flags)
        check_manifest(project, profile, archive, pin, sdk=sdk)
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', run('readelf', '-d', native).stdout) == [b'libc.so.6']

        def observe(mode, status=0, fault='real', denied=None):
            environment = {'LD_PRELOAD': f'{allocations}:{wait_probe}', 'SCPP_WAIT_MODE': fault}
            if denied is not None:
                environment['SCPP_VECTOR_ALLOC_AT'] = str(denied)
            result = run(native, *(['mode'] * mode), expected=status, env=environment)
            actual = result.stderr[:-REPORT.size]
            calls, lost, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert calls > 0 and live == 0 and bool(lost) == (denied is not None), (profile, mode, result)
            return calls, result.stdout, actual

        for mode, expected in enumerate(NORMAL):
            assert observe(mode)[1:] == expected, (profile, mode)
        for mode, fault, status, prefix, waits in (
            (3, 'first', 0, b'', TICK), (3, 'late', 0, b'', TICK * 2),
            (5, 'late', 0, b'', TICK * 2), (5, 'third', 0, b'F|', TICK * 2 + RELAY),
            (0, 'third', 1, b'F|', TICK * 2 + RELAY),
        ):
            result = observe(mode, status=status, fault=fault)[1:]
            expected = (prefix, waits + b'runtime_2 cooperative wait failed\n') if status else (
                prefix + WAIT_FAILURE + b'C|' + PREVIOUS, waits)
            assert result == expected, (profile, mode, fault, result)

        denied_counts = []
        # The printed prior value distinguishes failure before the protected call
        # from failure after publication, such as a later copy while printing.
        for mode in (0, 2, 3):
            total = observe(mode)[0]
            kept_prior = 0
            for ordinal in range(1, total + 1):
                _, stdout, stderr = observe(mode, status=1, denied=ordinal)
                assert stderr.endswith(b'allocation_failed\n') and DELIVERED not in stdout, (profile, mode, ordinal, stdout, stderr)
                if stdout.endswith(b'C|' + PREVIOUS):
                    kept_prior += 1
            if mode != 2:
                assert kept_prior > 0
            denied_counts.append((total, kept_prior))

        negative = work / f'unsupported-{profile}'
        negative.mkdir()
        (negative / 'module.json').write_text('{"entry":"main.phs","sources":["main.phs"]}\n')
        examples = (
            'async function test_kind():vector<bool> {return [true];}',
            'async function test_kind():result<vector<string>> {return ["x"];}',
            'async function test_kind():hash<bool,int> {return [5=>true];}',
        )
        for example in examples:
            (negative / 'main.phs').write_text(example + '\n')
            denial = run(launcher, 'build', negative, *flags, expected=1)
            assert not denial.stdout and b'Unpublished async result' in denial.stderr, denial
        print(profile, 'seven normal, five wait fault and three denied types',
              'allocation denials/with prior', denied_counts, 'scheduler', pin.strip(), archive.stem)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check_vector_results(args.sdk.resolve(), args.work.resolve())
