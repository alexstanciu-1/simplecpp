"""Qualify an owned callable returning its original writable unique slot."""

import argparse
import json
from pathlib import Path
import re
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('owned_unique_reference.phs')
NORMAL = (b'10|21|D21|D10|', b'D9|31|21|D21|D31|', b'19|D19|', b'fail|reference failed|prior 17|9|21|D21|D9|')
EDITED = (*(b'edit|' + trace for trace in NORMAL[:3]), NORMAL[3])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    start = frozen.index('function &stored_owner_slot(')
    after = frozen.index('\n}', start) + len('\n}')
    record = frozen[:frozen.index('function check_shared_capture')].replace('echo "D";', 'echo "D", $this->n, "|";')
    (project / 'producer.phs').write_text(record + frozen[start:after] + '\n\n'
                                         + SOURCE.with_name('owned_unique_reference_provider.phs').read_text())
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='unique_reference', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['unique_reference/producer.phs']
    caller = units['unique_reference/main.phs']
    header = b'%Q_callable_unique_place_unique_ref_0 = type { ptr }'
    assert header in caller
    assert b'define { ptr, i64 } @fn_stored_owner_slot(ptr %p0)' in producer
    assert b'declare { ptr, i64 } @fn_stored_owner_slot(ptr %p0)' in caller
    assert re.search(rb'call \{ ptr, i64 \} %call\.[0-9]+\.target\(ptr %s[0-9]+, ptr %v[0-9]+\)', caller)
    spill = rb'(%v[0-9]+) = extractvalue \{ ptr, i64 \} %call\.[0-9]+, 0\n  store ptr \1, ptr (%s[0-9]+)'
    spills = re.findall(spill + rb'.*?(%v[0-9]+) = load ptr, ptr \2', caller, re.DOTALL)
    assert len(spills) == 3
    for pointer, address, reloaded in spills:
        assert address + b' = alloca ptr, align 8' in caller
        for operand in (pointer, address, reloaded):
            assert b'@retain(ptr ' + operand + b')' not in caller
            assert b'@release(ptr ' + operand + b')' not in caller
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

        producer.write_text(original.replace('    return $owner;', '    echo "edit|"; return $owner;', 1))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('    return $owner;', '    $local unique<CapturedOwner> = new CapturedOwner();\n'
                                              '    return $local;', 1))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Reference return must originate in its writable parameter' in failed.stderr, failed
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
        print(f'{mode}: stable origin, alias reassignment, throwing target, and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
