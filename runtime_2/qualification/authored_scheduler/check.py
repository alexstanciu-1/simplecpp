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
    assert data['services'] == ['datetime-sleep', 'storage:i64'], data
    rows = data['functions']
    expected = {
        'timer_ready': (['value'], 'bool'),
        'arm_timer': (['reference', 'reference', 'value', 'value'], 'bool'),
        'queue_child': (['reference', 'reference', 'value', 'value'], 'bool'),
        'complete': (['reference', 'value', 'reference', 'reference', 'reference', 'value', 'value'], 'bool'),
        'take_terminal': (['reference', 'reference', 'reference'], 'bool'),
        'drive': (['value', 'reference', 'reference', 'reference'], 'int64'),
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
    assert re.findall(rb'\bU (\w+)', dependencies) == [b'clock_nanosleep', b'scpp_r2_word_resume'], dependencies
    adapter = work / 'adapter.ll'
    template = (ROOT / 'adapter.ll.in').read_text()
    adapter.write_text(re.sub(r'@authored_(\w+)', lambda match: '@' + symbols[match[1]], template))
    handles = work / 'handles.ll'
    handles.write_text((WORDS / 'handles.ll').read_text().replace('@scpp_r2_word_resume', '@probe_frame_resume'))
    return archive, adapter, handles, symbols


def compile_executable(path, flags, units, adapter, handles, archive):
    run(['clang', *flags, '-Wno-override-module', '-fvisibility=hidden', '-fuse-ld=lld',
         *units, handles, adapter, ROOT / 'audit.c', archive, '-Wl,--exclude-libs,ALL',
         '-Wl,--wrap=free,--wrap=clock_nanosleep', '-o', path])
    dependencies = run(['readelf', '-d', path]).stdout
    assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
    symbols = run(['readelf', '--dyn-syms', '--wide', path]).stdout
    assert b'scpp_r2_word_' not in symbols and b'fn_Q_export' not in symbols


def check_extra(stage, work, archive, adapter, handles):
    project = work / 'timers'
    shutil.copytree(ROOT / 'timers', project)
    emitted = run(['php8.5', WORDS / 'emit.php', stage, project, work / 'timers-ir'])
    manifest_path = Path(emitted.stdout.decode().strip())
    manifest = json.loads(manifest_path.read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings', 'link_inputs'))
    program = work / 'extra-timers'
    compile_executable(program, ['-O1'], [manifest_path.parent / f for f in manifest['sources'].values()], adapter, handles, archive)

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
    check_wait_error(work, archive, symbols)
    reject(stage, work / 'protected', b'Unavailable in runtime_2: cooperative-word-frames')
    print('Nested waits, split timers, EINTR restart, permanent host failure state, and ordinary launcher denial passed.')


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
