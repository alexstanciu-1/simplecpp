"""Replay the private word frames using the separately authored scheduler archive."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import sys
import tempfile

ROOT = Path(__file__).resolve().parent
WORDS = ROOT.parent / 'cooperative_words'
sys.path.insert(0, str(WORDS))
from check import SCENARIOS, emit, reject, run, verify


def publish(stage, work):
    result = run(['php8.5', ROOT / 'publish.php', stage, work / 'scheduler'])
    interface = Path(result.stdout.decode().strip())
    data = json.loads(interface.read_text())
    assert data['module'] == 'runtime-cooperative-scheduler-probe', data
    assert data['services'] == ['authored-derived-exception', 'authored-result-string', 'authored-root-result',
                                'authored-root-throw', 'canonical-string', 'datetime-sleep', 'storage:i64', 'storage:u8'], data
    rows = data['functions']
    expected = {
        'timer_ready': (['value'], 'bool'),
        'arm_timer': (['reference', 'reference', 'value', 'value'], 'bool'),
        'queue_child': (['reference', 'reference', 'value', 'value'], 'bool'),
        'complete': (['reference', 'value', 'reference', 'reference', 'reference', 'value', 'value'], 'bool'),
        'take_terminal': (['reference', 'reference', 'reference'], 'bool'),
        'drive': (['value', 'reference', 'reference', 'reference', 'reference'], 'int64'),
        'wait_failure': (['value'], 'bool'),
    }
    assert len(rows) == len(expected), rows
    symbols = {}
    for name, (modes, result) in expected.items():
        row = rows['cooperative_scheduler\\' + name]
        assert row['result'] == result and row['abi'] == 'ordinary-v2', row
        assert [(part['mode'], part['type']) for part in row['parameters']] == [(mode, 'int64') for mode in modes]
        assert re.fullmatch(r'fn_Q_export_[0-9a-f]+_[0-9a-f]+', row['symbol'])
        symbols[name] = row['symbol']

    archive, = [interface.parent / (name + '.a') for name in data['archives']]
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    dependencies = run(['nm', '--undefined-only', archive]).stdout
    exports = run(['nm', '--defined-only', archive]).stdout
    external = set(re.findall(rb'\bU ([\w.]+)', dependencies)) - set(re.findall(rb'\bT ([\w.]+)', exports))
    text = json.loads((stage / 'compiler/generated/text.json').read_text())
    assert external == {b'clock_nanosleep', b'scpp_r2_word_resume', b'_Exit', b'free', b'malloc', b'memcpy',
                        text['roles']['append_text']['name'].encode()}, external
    adapter = work / 'adapter.ll'
    template = (ROOT / 'adapter.ll.in').read_text()
    adapter.write_text(re.sub(r'@authored_(\w+)', lambda match: '@' + symbols[match[1]], template))
    handles = work / 'handles.ll'
    handles.write_text((WORDS / 'handles.ll').read_text().replace('@scpp_r2_word_resume', '@probe_frame_resume'))
    return archive, adapter, handles, symbols


def compile_executable(path, flags, units, adapter, handles, archive):
    verifier = shutil.which('opt-18') or shutil.which('opt')
    assert verifier, 'Expected LLVM opt to check direct-frame SSA'
    for unit in (*units, adapter, handles):
        source = unit.read_text()
        assert 'llvm.coro.' not in source and 'presplitcoroutine' not in source
        run([verifier, '-passes=verify', '-disable-output', unit])
    run(['clang', *flags, '-Wno-override-module', '-fvisibility=hidden', '-fuse-ld=lld',
         *units, handles, adapter, ROOT / 'audit.c', archive, '-Wl,--exclude-libs,ALL',
         '-Wl,--wrap=malloc,--wrap=free,--wrap=clock_nanosleep', '-o', path])
    dependencies = run(['readelf', '-d', path]).stdout
    assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
    symbols = run(['readelf', '--dyn-syms', '--wide', path]).stdout
    assert b'scpp_r2_word_' not in symbols and b'fn_Q_export' not in symbols


def emit_extra(stage, work, name):
    project = work / name
    shutil.copytree(ROOT / name, project)
    emitted = run(['php8.5', WORDS / 'emit.php', stage, project, work / (name + '-ir')])
    manifest_path = Path(emitted.stdout.decode().strip())
    manifest = json.loads(manifest_path.read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings', 'link_inputs'))
    return [manifest_path.parent / f for f in manifest['sources'].values()]


def check_extra(stage, work, archive, adapter, handles):
    program = work / 'extra-timers'
    compile_executable(program, ['-O1'], emit_extra(stage, work, 'timers'), adapter, handles, archive)

    result = run([program], env={'SCPP_SCHEDULER_HOST_TEST': 'ok'})
    assert result.stdout == b'SR17', result
    assert re.findall(rb'^request=(.*)$', result.stderr, re.M) == [b'86400.000000000', b'0.001000000'], result
    assert b'attempts=1 acquired=1 read=1 retired=1' in result.stderr

    result = run([program, 'nested'], env={'SCPP_SCHEDULER_HOST_TEST': 'interrupted'})
    assert result.stdout == b'OIJMP2', result
    assert re.findall(rb'^request=(.*)$', result.stderr, re.M) == [b'0.001000000', b'0.001000000', b'0.002000000'], result
    assert result.stderr.count(b'drive enter') == result.stderr.count(b'drive leave') == 2, result
    assert result.stderr.count(b'timer armed') == 2 and result.stderr.count(b'resume enter') == 4, result
    assert len(set(re.findall(rb'tid=([0-9]+)', result.stderr))) == 1, result
    assert b'attempts=2 acquired=2 read=2 retired=2' in result.stderr


def check_managed(stage, work, archive, adapter, handles):
    outputs = (
        b'N1N2F00R00D1V2[10]D2',
        b'N1N2F00R00D2C[replacement]V1[01]D1',
        b'N1N2F00R00D1V2[10]D2',
        b'N1N2F00R00D2C[replacement]V1[01]D1',
        b'N2F2R2D2C[original]|41',
        b'N2F2R2D2C[replacement]|41',
    )
    acquired = (3, 6, 4, 7, 5, 8)
    recoveries = {
        (1, 3): b'N1F00R00C[replacement]V1[00]D1',
        (3, 4): b'N1F00R00C[replacement]V1[00]D1',
        (5, 2): outputs[5],
        (5, 3): outputs[5],
        (5, 4): outputs[5],
    }
    units = emit_extra(stage, work, 'managed')
    producer = next(unit.read_text() for unit in units if '@fn_produce_value.resume(' in unit.read_text())
    assert '%r2.task.frame.produce_value = type' in producer
    assert 'define internal void @fn_produce_value.destroy(' in producer
    assert 'store i32 1, ptr %task.active' in producer
    for opt in ('-O1', '-O2'):
        program = work / ('managed' + opt)
        compile_executable(program, [opt], units, adapter, handles, archive)
        for mode, (output, total) in enumerate(zip(outputs, acquired, strict=True)):
            args = [program, *(['mode'] * mode)]
            result = run(args)
            assert result.stdout == output, result
            assert b'heap attempts=%d acquired=%d retired=%d' % (total, total, total) in result.stderr, result
            for denial in range(1, total + 1):
                env = {'SCPP_WORD_HEAP_FAIL_AT': str(denial)}
                result = run(args, env=env, check=False)
                recovery = recoveries.get((mode, denial))
                if recovery is not None:
                    assert (result.returncode, result.stdout) == (0, recovery), result
                else:
                    assert result.returncode == 1 and b'allocation_failed' in result.stderr.splitlines(), result
                    assert b'V2' not in result.stdout, result
                attempts, live, retired = map(int, re.search(rb'heap attempts=(\d+) acquired=(\d+) retired=(\d+)', result.stderr).groups())
                assert attempts >= denial and live == retired, result


def check_word_result(stage, work, archive, adapter, handles):
    outputs = (
        b'FRV[returned]|41', b'FRC[escaping]|41',
        b'FRV[returned]|41', b'FRC[escaping]|41',
        b'FRV7T|7', b'FRV7T|7',
    )
    acquired = (4, 4, 5, 5, 1, 2)
    observed_errors = (0, 1, 0, 2, 0, 0)
    units = emit_extra(stage, work, 'word_result')
    producer = next(unit.read_text() for unit in units if '@fn_produce_result.resume(' in unit.read_text())
    assert 'define hidden ptr @fn_produce_result(ptr %out, i64 %p0)' in producer
    assert re.search(r'store \{i64, i64\} %exit\.\d+, ptr %out', producer)
    for opt in ('-O1', '-O2'):
        program = work / ('word-result' + opt)
        compile_executable(program, [opt], units, adapter, handles, archive)
        for mode, (output, total, reads) in enumerate(zip(outputs, acquired, observed_errors, strict=True)):
            args = [program, *(['mode'] * mode)]
            result = run(args)
            assert result.stdout == output, result
            assert b'heap attempts=%d acquired=%d retired=%d' % (total, total, total) in result.stderr, result
            assert result.stderr.count(b'read tagged failure') == reads, result
            for denial in range(1, total + 1):
                env = {'SCPP_WORD_HEAP_FAIL_AT': str(denial)}
                result = run(args, env=env, check=False)
                assert result.returncode == 1 and b'allocation_failed' in result.stderr.splitlines(), result
                assert b'V[' not in result.stdout and b'C[' not in result.stdout and b'V7' not in result.stdout, result
                _, live, retired = map(int, re.search(rb'heap attempts=(\d+) acquired=(\d+) retired=(\d+)', result.stderr).groups())
                assert live == retired, result
        for mode, frames in ((0, 1), (1, 1), (2, 2), (3, 2)):
            result = run([program, *(['mode'] * mode)], env={'SCPP_SCHEDULER_HOST_TEST': 'error'}, check=False)
            assert (result.returncode, result.stdout) == (0, b'FC[runtime_2 cooperative wait failed]|41'), result
            assert b'acquired=%d read=0 retired=%d' % (frames, frames) in result.stderr, result
        # Deny each acquisition while creating the typed wait failure after frame retirement.
        for denial in (5, 6, 7, 8):
            result = run([program], env={'SCPP_SCHEDULER_HOST_TEST': 'error',
                                        'SCPP_WORD_HEAP_FAIL_AT': str(denial)}, check=False)
            assert (result.returncode, result.stdout) == (1, b'F'), result
            assert b'allocation_failed' in result.stderr.splitlines(), result
            assert b'acquired=1 read=0 retired=1' in result.stderr, result


def check_full_managed_fixture(stage, work, archive, adapter, handles):
    source_digests = {
        'main.phs': '12d2cc66ecb00b672234083e2c8556083ad3e433177d2691f4ea3c93ca33679b',
        'module.json': '14fbba01711ae0b2e52c2ff836b44e3205e81ba9fa1718c93b990d977122ffb4',
        'producer.phs': '9667f9e609beba5f2e48bce3ce9f67d1e1b055749416b89666a5ac6f6b6a7ebe',
    }
    for file, digest in source_digests.items():
        assert hashlib.sha256((ROOT / 'full' / file).read_bytes()).hexdigest() == digest
    success = b'N1N2F00R00D1V2[10]D2|11'
    replaced = b'N1N2F00R00D2C[replacement]V1[01]D1|11'
    returned = b'FRV[returned]|41'
    escaped = b'FRC[escaping]|41'
    outputs = (success, replaced, success, replaced, returned, escaped, returned, escaped)
    frame_counts = (2, 2, 1, 1, 2, 2, 1, 1)
    units = emit_extra(stage, work, 'full')
    for opt in ('-O1', '-O2'):
        program = work / ('full-managed' + opt)
        compile_executable(program, [opt], units, adapter, handles, archive)
        for mode, (output, frames) in enumerate(zip(outputs, frame_counts, strict=True)):
            args = [program, *(['mode'] * mode)]
            result = run(args)
            assert result.stdout == output, result
            assert b'acquired=%d read=%d retired=%d' % (frames, frames, frames) in result.stderr, result
            if mode in (0, 4):
                result = run(args, env={'SCPP_WORD_FRAME_FAIL_AT': '1'}, check=False)
                assert (result.returncode, result.stdout) == (1, b''), result
                assert b'allocation_failed' in result.stderr.splitlines(), result
                assert b'attempts=1 acquired=0 read=0 retired=0' in result.stderr, result


def check_retirement(stage, work, archive, adapter, handles):
    program = work / 'retirement-test'
    compile_executable(program, ['-O1'], emit_extra(stage, work, 'retirement'), adapter, handles, archive)
    for count, args, expected in ((1, [], b'N2FD2'), (2, ['parent'], b'N1N2FD2D1')):
        result = run([program, *args], env={'SCPP_SCHEDULER_HOST_TEST': 'error'}, check=False)
        assert (result.returncode, result.stdout) == (1, expected), result
        assert b'abandoned=%d' % count in result.stderr, result
        assert b'acquired=%d read=0 retired=%d' % (count, count) in result.stderr, result
        assert b'runtime_2 cooperative wait failed' in result.stderr, result


def qualify(stage, work):
    archive, adapter, handles, symbols = publish(stage, work)
    for case, scenarios in SCENARIOS.items():
        units = list(emit(stage, work, case))
        for opt in ('-O1', '-O2'):
            executable = work / (case + opt)
            compile_executable(executable, [opt], units, adapter, handles, archive)
            for scenario in scenarios:
                verify(executable, scenario)
            print(case, opt, 'passed with authored scheduler', flush=True)
    check_extra(stage, work, archive, adapter, handles)
    check_managed(stage, work, archive, adapter, handles)
    check_word_result(stage, work, archive, adapter, handles)
    check_full_managed_fixture(stage, work, archive, adapter, handles)
    check_retirement(stage, work, archive, adapter, handles)
    check_wait_error(work, archive, symbols)
    reject(stage, work / 'protected', b'Unavailable in runtime_2: cooperative-word-frames')
    print('Full managed fixture, 108 heap denials, nested waits, and focused host failure retirement passed.')


def check_wait_error(work, archive, symbols):
    source = work / 'wait-error.c'
    template = (ROOT / 'wait_error.c.in').read_text()
    source.write_text(re.sub(r'authored_(\w+)', lambda match: symbols[match[1]], template))
    executable = work / 'wait-error'
    run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-O1', source, archive,
         '-Wl,--wrap=clock_nanosleep', '-o', executable])
    result = run([executable])
    assert result.stdout == b'pending frame 41, remaining 86400000, completions 0\n', result
    result = run([executable, 'max-delay'])
    assert result.stdout == b'pending frame 41, remaining 9223372036768375807, completions 0\n', result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.stage.resolve(), args.work.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-authored-scheduler-') as temporary:
            qualify(args.stage.resolve(), Path(temporary))
