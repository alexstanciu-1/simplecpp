"""Qualify the original H03 cooperative hash producers and lifetime controls."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import struct

from check_installed import REPO, ROOT, check_manifest, installed_build, run


SOURCE = REPO / 'compiler/tests/compiler_capabilities'
FIXTURE = ROOT / 'hash_results'
TICK = b'clock_nanosleep:0.001000000\n'
RELAY = b'clock_nanosleep:0.002000000\n'
REPORT = struct.Struct('@NNN')
WAIT_FAILURE = b'runtime_2 cooperative wait failed|'
WORD_PRIOR = b'5:30;2:7;|1:9;'
WORD_RESULT = b'5:30;2:7;|5:32;2:7;7:40;'
TEXT_PRIOR = b'old key with enough bytes to require ownership:old value with enough bytes to require ownership;'
TEXT_RESULT = (b'k:a long managed string for the table;'
               b'heap-backed text key containing counted \0 bytes:heap-backed text value containing counted \0 bytes;')
NORMAL = (
    b'F|R|C|' + WORD_RESULT, b'F|R|replacement|C|' + WORD_PRIOR,
    b'F|R|C|' + TEXT_RESULT, b'F|R|replacement|C|' + TEXT_PRIOR,
)


def prepare(project, producer, consumer):
    project.mkdir()
    (project / 'module.json').write_text(json.dumps(dict(
        name=project.name, entry='main.phs', general_api=True, sources=['main.phs', 'producer.phs'],
        dependencies={'runtime': {'modules': ['numeric']}},
    )))
    (project / 'main.phs').write_text(consumer)
    (project / 'producer.phs').write_text(producer)


def qualify(sdk, work):
    work.mkdir()
    launcher = sdk / 'scpp'
    source = (SOURCE / 'async_delivery_provider.phs').read_text()
    consumer = (SOURCE / 'async_delivery.phs').read_text()
    # Keep the original collection composition and its exit checks.
    transport = work / 'original-transport'
    prepare(transport, source[source.index('async function list_int('):],
            consumer[consumer.index('async function transport('):])
    controls = work / 'cooperative-hash-results'
    prepare(controls, source[source.index('async function int_table('):] + (FIXTURE / 'controls.phs').read_text(),
            (FIXTURE / 'main.phs').read_text())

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
        original = installed_build(launcher, transport, *flags)
        completed = run(original)
        assert not completed.stdout and not completed.stderr, completed
        check_manifest(transport, profile, archive, pin, sdk=sdk)
        native = installed_build(launcher, controls, *flags)
        check_manifest(controls, profile, archive, pin, sdk=sdk)
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', run('readelf', '-d', native).stdout) == [b'libc.so.6']

        def observe(mode, status=0, fault='real', denied=None):
            environment = {'LD_PRELOAD': f'{allocations}:{wait_probe}', 'SCPP_WAIT_MODE': fault}
            if denied is not None:
                environment['SCPP_VECTOR_ALLOC_AT'] = str(denied)
            result = run(native, *(['mode'] * mode), expected=status, env=environment)
            counts = result.stderr[-REPORT.size:]
            calls, lost, live = REPORT.unpack(counts)
            assert calls > 0 and live == 0 and bool(lost) == (denied is not None), (profile, mode, result)
            return calls, result.stdout, result.stderr[:-REPORT.size]

        for mode, stdout in enumerate(NORMAL[:2] * 2 + NORMAL[2:] * 2):
            assert observe(mode)[1:] == (stdout, TICK * 2 + RELAY), (profile, mode)
        for mode, fault, status, prefix, waits in (
            (2, 'late', 0, b'', TICK * 2), (2, 'third', 0, b'F|', TICK * 2 + RELAY),
            (6, 'third', 0, b'F|', TICK * 2 + RELAY), (4, 'third', 1, b'F|', TICK * 2 + RELAY),
        ):
            result = observe(mode, status=status, fault=fault)[1:]
            prior = WORD_PRIOR if mode == 2 else TEXT_PRIOR
            expected = (prefix, waits + b'runtime_2 cooperative wait failed\n') if status else (
                prefix + WAIT_FAILURE + b'C|' + prior, waits)
            assert result == expected, (profile, mode, fault, result)

        denied_counts = []
        for mode, prior in ((0, WORD_PRIOR), (2, WORD_PRIOR), (4, TEXT_PRIOR), (6, TEXT_PRIOR)):
            total = observe(mode)[0]
            kept_prior = 0
            for ordinal in range(1, total + 1):
                _, stdout, stderr = observe(mode, status=1, denied=ordinal)
                assert stderr.endswith(b'allocation_failed\n'), (profile, mode, ordinal, stdout, stderr)
                if stdout.endswith(b'C|' + prior):
                    kept_prior += 1
            assert kept_prior > 0
            denied_counts.append((total, kept_prior))

        negative = work / f'unsupported-{profile}'
        prepare(negative, '', '')
        examples = (
            ('async function test_kind():hash<bool,int> {return [5=>true];}', b'Unpublished async result'),
            ('async function test_kind(const hash<int,int> &$value):int {return 1;}',
             b'Async parameters require a supported owned by-value type'),
            ('async function test_kind():result_or_false<hash<string,string>> {return ["x"=>"y"];}',
             b'Unpublished async result'),
        )
        for example, diagnostic in examples:
            (negative / 'main.phs').write_text(example + '\n')
            denial = run(launcher, 'build', negative, *flags, expected=1)
            assert not denial.stdout and diagnostic in denial.stderr, denial
        print(profile, 'original transport, eight controls, four wait failures and three denials',
              'allocation denials/with prior', denied_counts, 'scheduler', pin.strip(), archive.stem)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve())
