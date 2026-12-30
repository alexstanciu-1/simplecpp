"""Check direct and projected buffer assignment, private rollback and ordinary removal."""
import argparse
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
sys.path.insert(0, str(HERE.parent / 'boxed_equality'))
from check import Client, run
from rollback import compile_probe, run as run_rollback


SUCCESS = b'[ABD2]D2CD2ED2D2D9D2'
# One original row until A, then two copied rows. Truncation at B retires one.
# A denied replacement keeps every live row and silently discards only scratch.
ROLLBACK = (b'[D9D2D2D9D2', b'[AD2D2D2D2D9D2', b'[ABD2D2D2D2D9D2', b'[ABD2D2D2D2D2D9D2')


def verify(client, sanitize):
    out, _, _ = client.build('record_ranges', (HERE / 'range.phs').read_text())
    result = run(out / 'bin/program')
    assert (result.returncode, result.stdout, result.stderr) == (0, SUCCESS, b''), result
    if client.name != 'debug':
        return
    bundle = out.parent / '.scpp' / client.name / 'compiler/generated'
    ir = b''.join(unit.read_bytes() for unit in bundle.glob('llvm-*.ll'))
    assert b'@fn_g.transfer(ptr @physical.' in ir and b'@projected.stage(' in ir, 'Expected a projected range'
    audit = client.work / 'allocated'
    audit.mkdir()
    (audit / 'gen').symlink_to(bundle)
    probe = compile_probe(audit, audit, sanitize)
    total, output = run_rollback(probe, 0)
    assert output == SUCCESS, output
    failures = [run_rollback(probe, ordinal)[1] for ordinal in range(1, total + 1)]
    active = [trace for trace in failures if trace.startswith(b'[')]
    assert set(active) == set(ROLLBACK), active
    assert all(active.count(trace) >= 2 for trace in ROLLBACK), active
    print(f'{total} allocation denials preserved live rows and released all storage.')


def verify_nested(client, sanitize):
    source = (HERE / 'nested_range.phs').read_text()
    # The displaced owner's row retires on success. A denied copy leaves all five
    # source-level rows alive and must never retire a row in either private copy.
    success = b'[D5]' + b'D5' * 6
    rollback = b'[' + b'D5' * 5
    for label, policy in [('compact', 'buffer<Row>'), ('wide', 'buffer<Row,0,64>'), ('inline', 'buffer<Row,1>')]:
        out, _, _ = client.build('nested_' + label, source.replace('buffer<Row>', policy))
        result = run(out / 'bin/program')
        assert (result.returncode, result.stdout, result.stderr) == (0, success, b''), (label, result)
        if client.name != 'debug':
            continue
        audit = client.work / ('allocated_' + label)
        audit.mkdir()
        (audit / 'gen').symlink_to(out.parent / '.scpp' / client.name / 'compiler/generated')
        probe = compile_probe(audit, audit, sanitize)
        total, output = run_rollback(probe, 0)
        assert output == success, (label, output)
        failures = [run_rollback(probe, ordinal)[1] for ordinal in range(1, total + 1)]
        active = [trace for trace in failures if trace.startswith(b'[')]
        assert len(active) >= 4 and set(active) == {rollback}, (label, active)
        print(f'{label} nested owner passed {total} allocation denials including {len(active)} during transfer.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    args.work.mkdir()
    for mode in ('debug', 'release'):
        client = Client(args.stage.resolve(), args.work.resolve(), mode)
        verify(client, args.sanitize)
        verify_nested(client, args.sanitize)
