"""Qualify an escaping Boolean callable with one by-value weak capture."""

import argparse
import json
from pathlib import Path
import re
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('watch_later.phs')
NORMAL = (b'DO', b'live|Dexpired|', b'Dunopened|', b'prior 23|true|D', b'Dexpired|empty|')
EDITED = (b'edit|DO', b'edit|live|Dexpired|', b'edit|Dunopened|', b'edit|edit|edit|prior 23|true|D', NORMAL[4])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(
        frozen[:frozen.index('function check_shared_capture')]
        + frozen[frozen.index('function watch_later'):frozen.index('function echo_observer')]
        + SOURCE.with_name('watch_later_observer.phs').read_text()
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='watch_later', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, expected):
    for arguments, trace in enumerate(expected):
        result = subprocess.run([program, *(['arg'] * arguments)], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, trace, b''), result
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['watch_later/producer.phs']
    caller = units['watch_later/main.phs']
    query = b'Q_lambda_' + b'watch_later'.hex().encode() + b'_0'
    header = b'%Q_callable_i64_ = type { ptr }'
    assert header in producer and header in caller
    assert b'%' + query + b'_env = type { %Q_callable_i64_, ptr }' in producer
    factory = producer.split(b'define i64 @fn_watch_later(', 1)[1].split(b'\n}', 1)[0]
    assert factory.count(b'call void @retain.weak(') == 1
    assert re.search(rb'(%[\w.]+) = load ptr, ptr %p0\n  call void @retain\.weak\(ptr \1\)', factory)
    finish = producer.split(b'define internal void @finish.' + query + b'_env(', 1)[1].split(b'\n}', 1)[0]
    assert finish.count(b'call void @release.weak(') == 1
    invoke = producer.split(b'define internal { i64, i64 } @fn_' + query + b'(', 1)[1].split(b'\n}', 1)[0]
    assert invoke.count(b'@lock.weak(') == 1 and b'call void @release(' in invoke
    call_site = producer.split(b'define { i64, i64 } @fn_check_owned_capture(', 1)[1].split(b'\n}', 1)[0]
    assert re.search(rb'call void @retain\(ptr (%[\w.]+)\)\n  store ptr \1, ptr (%s[0-9]+)\n  '
                     rb'(%[\w.]+) = load ptr, ptr \2.*?getelementptr %control, ptr \3, i32 1\n'
                     rb'[^\n]*getelementptr %Q_callable_i64_', call_site, re.DOTALL)
    assert b'declare i64 @fn_watch_later(' in caller
    return units


def check(sdk, work):
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    work.mkdir()
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        project = work / mode
        stage(project)
        command = [sdk / 'scpp', 'build', *flags]
        program = Path(run(*command, project).decode().strip())
        witness(program, NORMAL)
        original_units = inspect(project, mode)
        original_product = program.read_bytes()
        producer = project / 'producer.phs'
        original = producer.read_text()

        producer.write_text(original.replace('return fn() => lock($watch) !== null;', 'echo "edit|"; return fn() => lock($watch) !== null;'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('return fn() => lock($watch) !== null;', '$other = $watch;\n    return fn() => $other->is_empty() || lock($watch) !== null;'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Unavailable runtime service: closures' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, EDITED)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, NORMAL)
        assert restored.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), NORMAL)
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: weak capture, invocation, empty/expired identity, cleanup and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
