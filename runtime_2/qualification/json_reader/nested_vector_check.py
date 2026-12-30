"""Qualify installed class-owned vectors of rows with nested authored cleanup."""
import argparse
import json
from pathlib import Path
import shutil

from inline_vector_check import DENIAL, build, compile_probe, inject, reader_archive, run


HERE = Path(__file__).resolve().parent
ROWS = tuple(
    f'C{index}:{name} heap-backed staging label|'.encode()
    for index, name in enumerate(('first', 'second', 'third', 'fourth'), 1)
)
PRIOR = b'C17:prior heap-backed staging label|'
KEPT = b'count:1:8|' + PRIOR
SUCCESS = b'count:4:9|' + b''.join(reversed(ROWS)) + PRIOR
PREFIX = b''.join(reversed(ROWS[:3]))
ERROR = b': byte 220 at $["rows"][2]["after"]: expected number'
CASES = (
    (0, SUCCESS, b''),
    (0, PREFIX + ERROR + b'|' + KEPT, b''),
    (1, PREFIX + KEPT, b'nested-rows.json' + ERROR + b'\n'),
)


def allocations(app, work, generated, providers):
    work.mkdir()
    link = app / 'gen'
    link.symlink_to(generated)
    try:
        binary = compile_probe(app, work, True, providers)
        total, stdout = inject(binary, 0)
        assert stdout == SUCCESS and total > 0, (total, stdout)
        prefixes = {b''.join(reversed(ROWS[:n])) + KEPT for n in range(len(ROWS) + 1)}
        seen = set()
        for nth in range(1, total + 1):
            reached, stdout = inject(binary, nth)
            assert reached == nth, (nth, reached)
            if stdout in prefixes:
                seen.add(stdout)
            else:
                assert stdout in (b'', PRIOR), (nth, stdout)
        assert seen == prefixes, seen
    finally:
        link.unlink()
    print(f'{work.name}: {total} denials, zero live blocks, all staged row prefixes released once.')


def verify(stage, work, previous=None, sanitize=False):
    work.mkdir()
    app = work / 'nested-vector'
    app.mkdir()
    shutil.copyfile(HERE / 'inline_cleanup/nested_vector.phs', app / 'main.phs')
    (app / 'module.json').write_text(json.dumps({
        'name': 'nested_rows', 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    if previous:
        result = run(previous / 'scpp', 'check', app)
        assert result.returncode == 1 and DENIAL in result.stderr, result
    archive = reader_archive(stage)
    providers = sorted((stage / 'json-reader-build/library-llvm').glob('*.ll'))
    for mode in ('debug', 'release'):
        binary, generated = build(stage, app, mode, archive)
        for arguments, expected in enumerate(CASES):
            result = run(binary, *(['arg'] * arguments))
            assert (result.returncode, result.stdout, result.stderr) == expected, (arguments, result)
        if sanitize:
            assert providers
            allocations(app, work / mode, generated, providers)
        print(f'{mode}: four completed rows, late partial row rollback, and pull-reader unwind passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path, help='staged SDK after publishing the pull reader')
    parser.add_argument('work', type=Path)
    parser.add_argument('--previous-stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(),
           args.previous_stage.resolve() if args.previous_stage else None, args.sanitize)
