"""Qualify transactional assignment from a vector into a live record."""
import argparse
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
sys.path.insert(0, str(HERE.parent / 'boxed_equality'))
from check import Client, run
from rollback import compile_probe, run as run_rollback


NEW = b'2source-text-longer-than-inline-storage\0new3'
OLD = b'9prior-text-longer-than-inline-storage\0old8'
SUCCESS = b'D2[K9V' + NEW + b'F' + NEW + b']D2D2D2'
BOUNDS = b'D2[K9F' + OLD + b'D9D2D2'
SAME = b'D2[F' + OLD + b']D9D2D2'


def verify_rollback(client, out):
    work = client.work / 'allocated'
    work.mkdir()
    bundle = out.parent / '.scpp' / client.name / 'compiler/generated'
    (work / 'gen').symlink_to(bundle)
    probe = compile_probe(work, work, sanitize=True)
    total, output = run_rollback(probe, 0)
    assert total >= 2 and output == SUCCESS, (total, output)
    for count in range(1, total + 1):
        reached, output = run_rollback(probe, count)
        assert count == reached
        if count >= total - 1:
            assert output == BOUNDS, (count, output)
    print(f'{client.name}: {total} counted failures left zero live allocations. Both RHS copy failures preserved the destination.')


def verify(client, allocation_rollback):
    source = (HERE / 'assignment.phs').read_text()
    out, _, _ = client.build('record_assignment', source)
    for count, expected in enumerate([
        (0, SUCCESS, b''), (1, BOUNDS, b'sequence_index_out_of_range\n'), (0, SAME, b''),
    ]):
        result = run(out / 'bin/program', *(['x'] * count))
        assert (result.returncode, result.stdout, result.stderr) == expected, (client.name, count, result)
    if not client.native:
        if allocation_rollback:
            verify_rollback(client, out)
        app = out.parent
        flags = ('--release',) if client.name == 'release' else ()
        path = app / 'main.phs'
        path.write_text(source.replace('select_index($same, $index)', 'select_index($same, "bad")'))
        failed = run(client.path / 'scpp', 'build', app, *flags)
        assert failed.returncode == 1, failed
        edited = source.replace('samples: [3, 4]', 'samples: [5, 4]')
        path.write_text(edited)
        recovered = run(client.path / 'scpp', 'build', app, *flags)
        assert recovered.returncode == 0, recovered
        fresh, _, _ = client.build('fresh', edited)
        outcome = SUCCESS.replace(NEW, NEW[:-1] + b'5')
        for binary in (Path(recovered.stdout.decode().strip()), fresh / 'bin/program'):
            result = run(binary)
            assert (result.returncode, result.stdout, result.stderr) == (0, outcome, b''), result
    print(f'{client.name}: completed assignment, bounds rollback and same-slot references match native.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path, help='native preview with build/clang and generated runtime headers')
    parser.add_argument('work', type=Path)
    parser.add_argument('--allocation-rollback', action='store_true')
    args = parser.parse_args()
    args.work.mkdir()
    for path, name in [(args.preview, 'native'), (args.stage, 'debug'), (args.stage, 'release')]:
        verify(Client(path.resolve(), args.work.resolve(), name), args.allocation_rollback)
