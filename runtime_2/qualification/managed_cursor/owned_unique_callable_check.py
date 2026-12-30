"""Qualify an owned callable consuming and returning one exact unique owner."""

import argparse
import json
from pathlib import Path
import re
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('owned_unique_callable.phs')
FAILED_CALL = b'fail 11|D11|unique call failed|dst 17|D17|'
NORMAL = (b'11|D11|', b'D17|commit|dst 11|D11|', FAILED_CALL, FAILED_CALL, b'prior 23|D17|D11|', b'D77|77|')
EDITED = (*(b'edit|' + trace for trace in NORMAL[:5]), NORMAL[5])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    declaration = next(line.strip() for line in frozen.splitlines() if '$take function<unique<CapturedOwner>(unique<CapturedOwner>)>' in line)
    record = frozen[:frozen.index('function check_shared_capture')].replace('echo "D";', 'echo "D", $this->n, "|";')
    (project / 'producer.phs').write_text(
        record + 'function unique_transfer(): function<unique<CapturedOwner>(unique<CapturedOwner>)> {\n    '
        + declaration + '\n    return $take;\n}\n' + SOURCE.with_name('owned_unique_callable_provider.phs').read_text()
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='unique_callable', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['unique_callable/producer.phs']
    caller = units['unique_callable/main.phs']
    header = b'%Q_callable_unique_value_unique = type { ptr }'
    assert header in producer and header in caller
    reader = b'Q_lambda_' + b'unique_transfer'.hex().encode() + b'_0'
    entry = producer.split(b'define internal i64 @fn_' + reader + b'(ptr %out, ptr %p0, ptr %p1)', 1)[1].split(b'\n}', 1)[0]
    assert entry.index(b'load ptr, ptr %p0') < entry.index(b'store ptr null, ptr %p0') < entry.index(b'ptr %out')
    assert b'call void @retain(' not in entry and b'call ptr @malloc(' not in entry
    assert b'_env = type' not in producer
    assert re.search(rb'call i64 %call\.[0-9]+\.target\(ptr %s[0-9]+, ptr %s[0-9]+, ptr %v[0-9]+\)', caller)
    assert b'getelementptr { %control, %r_CapturedOwner }, ptr null' in caller
    assert b'getelementptr %r_CapturedOwner, ptr null' in producer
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

        producer.write_text(original.replace('return $take;\n}', 'echo "edit|"; return $take;\n}', 1))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('$take function', '$note = 1;\n    $take function', 1)
                            .replace('fn($owner) => move($owner);', 'function($owner) use ($note): unique<CapturedOwner> { '
                                     'if ($note === 1) { echo "captured|"; } return move($owner); };', 1))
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
        print(f'{mode}: unique handoff, empty transfer, failure before/after move, and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
