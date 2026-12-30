"""Qualify decoded inline authored fields inside recursively owned records."""
import argparse
import json
from pathlib import Path
import shutil

from inline_vector_check import build, compile_probe, inject, reader_archive, run


HERE = Path(__file__).resolve().parent
OLD = b'drop:prior root text beyond inline storage|'
ROOT = b'drop:incoming root text beyond inline storage|'
CHILD = b'drop:incoming nested text beyond inline storage|'
BAD = b'drop:second completed nested child|drop:first completed root child|'
ERROR = b': byte 125 at $["end"]: expected number'
SUCCESS = b'mode:0|new:3:2|selected:3|' + CHILD + ROOT + OLD
CASES = (
    (0, SUCCESS, b''),
    (0, b'mode:1|' + BAD + b'error:' + ERROR + b'|prior:9|' + OLD, b''),
    (1, b'mode:2|' + BAD + b'prior:9|' + OLD, b'recursive.json' + ERROR + b'\n'),
)


def observe(binary, stock_native=False):
    for arguments, (status, stdout, stderr) in enumerate(CASES):
        if stock_native:
            marker = f'mode:{arguments}|'.encode()
            assert stdout.startswith(marker)
            # Stock native retires the moved-from private input after the nested owner factory succeeds.
            stdout = marker + b'drop:|' + stdout[len(marker):]
        result = run(binary, *(['arg'] * arguments))
        assert (result.returncode, result.stdout, result.stderr) == (status, stdout, stderr), (arguments, result)


def allocations(app, work, generated, providers):
    work.mkdir()
    link = app / 'gen'
    link.symlink_to(generated)
    try:
        binary = compile_probe(app, work, True, providers)
        total, stdout = inject(binary, 0)
        assert stdout == SUCCESS and total > 0, (total, stdout)
        prefixes = {b'mode:0|' + prefix + b'selected:9|' + OLD for prefix in (b'', ROOT, CHILD + ROOT)}
        seen = set()
        for nth in range(1, total + 1):
            reached, stdout = inject(binary, nth)
            assert reached == nth, (nth, reached)
            if stdout in prefixes:
                seen.add(stdout)
            else:
                assert stdout in (b'', OLD), (nth, stdout)
        assert seen == prefixes, seen
    finally:
        link.unlink()
    print(f'{work.name}: {total} denials, zero live blocks, every completed child retired once and prior retained.')


def verify(stage, work, previous=None, native=None, sanitize=False):
    work.mkdir()
    app = work / 'recursive-cleanup'
    app.mkdir()
    sources = {
        'main.phs': 'authored_cleanup.phs',
        'records.phs': 'authored_cleanup_records.phs',
    }
    for target, source in sources.items():
        shutil.copyfile(HERE / 'recursive_decode' / source, app / target)
    (app / 'module.json').write_text(json.dumps({
        'name': 'recursive_cleanup', 'sources': list(sources), 'general_api': True,
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    if previous:
        result = run(previous / 'scpp', 'check', app)
        assert result.returncode == 1 and b'recursive JSON decoding does not support inline authored child cleanup' in result.stderr, result
    if native:
        observe(native, stock_native=True)
        print('Stock native emitted one extra moved-from drop in each mode.')
    archive = reader_archive(stage)
    providers = sorted((stage / 'json-reader-build/library-llvm').glob('*.ll'))
    for mode in ('debug', 'release'):
        binary, generated = build(stage, app, mode, archive)
        observe(binary)
        if sanitize:
            assert providers
            allocations(app, work / mode, generated, providers)
        print(f'{mode}: success, late checked rollback, and pull-reader unwind through the installed reader.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path, help='staged SDK after publishing the pull reader')
    parser.add_argument('work', type=Path)
    parser.add_argument('--previous-stage', type=Path)
    parser.add_argument('--native', type=Path, help='stock preview executable built from these two sources')
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(),
           args.previous_stage.resolve() if args.previous_stage else None,
           args.native.resolve() if args.native else None, args.sanitize)
