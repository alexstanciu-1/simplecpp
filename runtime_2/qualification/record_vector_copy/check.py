"""Compare the lexical lifetime of an authored record copied from a vector."""
import argparse
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
sys.path.insert(0, str(HERE.parent / 'boxed_equality'))
from check import Client, run
from rollback import compile_probe, run as run_rollback


BODY = b'K2:owned-counted-text-longer-than-inline\0end:3|D2F'
SUCCESS = b'D2[' + BODY * 2 + b']D2D2'
BOUNDS = (1, b'D2[KFD2D2', b'sequence_index_out_of_range\n')


def verify_rollback(client, out):
    work = client.work / 'allocated'
    work.mkdir()
    bundle = out.parent / '.scpp' / client.name / 'compiler/generated'
    (work / 'gen').symlink_to(bundle)
    probe = compile_probe(work, work, sanitize=True)
    total, output = run_rollback(probe, 0)
    assert total >= 4 and output == SUCCESS, (total, output)
    for count in range(1, total + 1):
        reached, output = run_rollback(probe, count)
        assert count == reached
        if count in (total - 3, total - 2):
            assert output == BOUNDS[1], (count, output)
        if count >= total - 1:
            assert output == b'D2[' + BODY + b'KFD2D2', (count, output)
    print(f'{client.name}: {total} counted failures with zero live allocations. Failed copies have no authored drop.')


def verify(client, allocation_rollback):
    source = (HERE / 'main.phs').read_text()
    out, _, _ = client.build('record_copy', source)
    for arguments, expected in [((), (0, SUCCESS, b'')), (('outside',), BOUNDS)]:
        result = run(out / 'bin/program', *arguments)
        assert (result.returncode, result.stdout, result.stderr) == expected, (client.name, result)
    if not client.native:
        if allocation_rollback:
            verify_rollback(client, out)
        app = out.parent
        flags = ('--release',) if client.name == 'release' else ()
        path = app / 'main.phs'
        path.write_text(source.replace('key_once($index)', 'key_once("invalid")'))
        failed = run(client.path / 'scpp', 'build', app, *flags)
        assert failed.returncode == 1, failed
        edited = source.replace('samples: [3, 4]', 'samples: [5, 4]')
        path.write_text(edited)
        recovered = run(client.path / 'scpp', 'build', app, *flags)
        assert recovered.returncode == 0, recovered
        fresh, _, _ = client.build('fresh', edited)
        for binary in (Path(recovered.stdout.decode().strip()), fresh / 'bin/program'):
            result = run(binary)
            assert (result.returncode, result.stdout, result.stderr) == (0, SUCCESS.replace(b':3|', b':5|'), b''), result
    print(f'{client.name}: vector copies match native success and checked lookup failure.', flush=True)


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
