"""Qualify an owned Boolean callable with one by-value weak argument."""

import argparse
import json
from pathlib import Path
import re
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('stored_weak_predicate.phs')
NORMAL = (b'live|Dexpired|empty|', b'argument|selected|D', b'prior 23|live|D', b'prior 23|clearer|D')
FAILURE = (*NORMAL[:2], b'predicate failed|prior 17|live|D')


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    declaration = next(line.strip() for line in frozen.splitlines() if '$live function<bool(weak<CapturedOwner>)>' in line)
    (project / 'producer.phs').write_text(
        frozen[:frozen.index('function check_shared_capture')]
        + 'function weak_predicate(): function<bool(weak<CapturedOwner>)> {\n    ' + declaration + '\n    return $live;\n}\n'
        + SOURCE.with_name('stored_weak_predicate_provider.phs').read_text()
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='weak_predicate', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['weak_predicate/producer.phs']
    caller = units['weak_predicate/main.phs']
    header = b'%Q_callable_i64_value_weak = type { ptr }'
    assert header in producer and header in caller
    reader = b'Q_lambda_' + b'weak_predicate'.hex().encode() + b'_0'
    clearer = b'Q_lambda_' + b'weak_clearer'.hex().encode() + b'_0'
    for entry in (reader, clearer):
        assert b'define internal { i64, i64 } @fn_' + entry + b'(ptr %p0, ptr %p1)' in producer
    assert b'_env = type' not in producer
    assert re.search(rb'call \{ i64, i64 \} %call\.[0-9]+\.target\(ptr %s[0-9]+, ptr %v[0-9]+\)', caller)
    assert b'call void @retain.weak(' in caller and b'call void @release.weak(' in caller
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

        producer.write_text(original.replace('return $observer->is_empty();', 'throw new Exception("predicate failed");'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, FAILURE)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('$live function', '$extra weak<CapturedOwner>;\n    $live function')
                            .replace('fn($observer) => lock($observer) !== null;', 'fn($observer) => $extra->is_empty() && lock($observer) !== null;'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Unavailable runtime service: closures' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, FAILURE)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, NORMAL)
        assert restored.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), NORMAL)
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: weak argument staging, isolated clear, callee failure and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
