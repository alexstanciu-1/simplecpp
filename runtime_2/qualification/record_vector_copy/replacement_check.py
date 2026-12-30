"""Compare replacement of an existing vector element with native preview."""
import argparse
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
sys.path.insert(0, str(HERE.parent/'boxed_equality'))
from check import Client, run
from rollback import compile_probe, run as run_rollback


ORIGINAL = b'2:original text stored past the inline budget:7|D2D2D5D2'
SUCCESS = b'D2[KD5]5:replacement text stored past the inline budget:9|D5done|D5D5D2'
BOUNDS = (1, b'D2[KD5'+ORIGINAL, b'sequence_index_out_of_range\n')


def verify_rollback(client, out, sanitize):
    work = client.work/'replacement-allocated'
    work.mkdir()
    (work/'gen').symlink_to(out.parent/'.scpp'/client.name/'compiler/generated')
    probe = compile_probe(work, work, sanitize)
    total, output = run_rollback(probe, 0)
    assert output == SUCCESS, output
    before_publication = after_publication = 0
    for ordinal in range(1, total+1):
        reached, output = run_rollback(probe, ordinal)
        assert ordinal <= reached, (ordinal, reached)
        if output.startswith(b'D2[KD5]'):
            assert output == b'D2[KD5]D5D5D2', (ordinal, output)
            after_publication += 1
        elif output.startswith(b'D2[K'):
            assert output in (b'D2[K'+ORIGINAL, b'D2[KD5'+ORIGINAL), (ordinal, output)
            before_publication += 1
        else:
            assert output in (b'', b'D2', b'D5D2', b'D2D5D2'), (ordinal, output)
    assert before_publication >= 2 and after_publication >= 1
    print(f'{client.name}: {total} denials, zero live allocations. {before_publication} failures preserved the original row.', flush=True)


def verify(client, sanitize):
    out, _, _ = client.build('record_replace', (HERE/'replacement.phs').read_text())
    for arguments, expected in (((), (0, SUCCESS, b'')), (('outside',), BOUNDS)):
        result = run(out/'bin/program', *arguments)
        assert (result.returncode, result.stdout, result.stderr) == expected, (client.name, result)
    if not client.native:
        verify_rollback(client, out, sanitize)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    args.work.mkdir()
    for path, name in ((args.preview, 'native'), (args.stage, 'debug'), (args.stage, 'release')):
        verify(Client(path.resolve(), args.work.resolve(), name), args.sanitize)
