"""Qualify installed JSON decode for a scalar inline root with authored cleanup."""

import argparse
import json
from pathlib import Path
import shutil

from inline_vector_check import build, compile_probe, inject, observe, reader_archive, run


PRIOR = b'previous heap label beyond inline space'
INCOMING = b'incoming heap label beyond inline space'
DROP_PRIOR = b'drop:' + PRIOR + b':82|'
DROP_INCOMING = b'drop:' + INCOMING + b':9|'
KEEP = b'prior:' + PRIOR + b'|' + DROP_PRIOR
ACCEPTED = b'accepted:' + INCOMING + b':9:1|'
ERROR = b': byte 68 at $["id"]: expected number'
CASES = (
    (0, DROP_PRIOR + b'mode:0|' + DROP_INCOMING + ACCEPTED + DROP_INCOMING + KEEP, b''),
    (0, DROP_PRIOR + b'mode:1|prior:' + PRIOR + b'|' + ERROR + b'|' + DROP_PRIOR, b''),
    (0, DROP_PRIOR + b'mode:2|' + ACCEPTED + DROP_INCOMING + KEEP, b''),
    (1, DROP_PRIOR + b'mode:3|' + KEEP, b'inline-root.json' + ERROR + b'\n'),
)


def allocations(app, work, generated, providers):
    work.mkdir()
    link = app / 'gen'
    link.symlink_to(generated)
    try:
        binary = compile_probe(app, work, True, providers)
        count, stdout = inject(binary, 0)
        assert stdout == CASES[0][1] and count > 0, (count, stdout)
        before_publication = DROP_PRIOR + b'mode:0|'
        after_publication = before_publication + DROP_INCOMING
        retirements = {before_publication + KEEP, after_publication + KEEP}
        observed = set()
        prior_preserved = 0
        for ordinal in range(1, count + 1):
            reached, stdout = inject(binary, ordinal)
            assert reached == ordinal, (ordinal, reached)
            if b'mode:0|' in stdout:
                assert stdout in retirements, (ordinal, stdout)
                prior_preserved += 1
                observed.add(stdout)
            else:
                assert stdout in (b'', DROP_PRIOR, DROP_PRIOR * 2), (ordinal, stdout)
        assert observed == retirements, observed
        print(f'{work.name}: {count} allocation denials, {prior_preserved} prior values observed, zero live blocks.')
    finally:
        link.unlink()


def verify(stage, work, native, sanitize):
    app = work / 'app'
    app.mkdir(parents=True)
    sources = ['main.phs', 'row.phs']
    for source in sources:
        shutil.copyfile(Path(__file__).parent / 'inline_root' / source, app / source)
    (app / 'module.json').write_text(json.dumps({
        'name': 'inline_root', 'sources': sources, 'general_api': True,
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    if native is not None:
        observe(native, CASES)
    archive = reader_archive(stage)
    providers = sorted((stage / 'json-reader-build/library-llvm').glob('*.ll'))
    for mode in ('debug', 'release'):
        binary, generated = build(stage, app, mode, archive)
        observe(binary, CASES)
        if sanitize:
            assert providers
            allocations(app, work / mode, generated, providers)
        print(f'{mode}: result and pull-reader delivery, checked rollback, and authored cleanup matched.')

    schema = app / 'row.phs'
    schema.write_text(schema.read_text().replace('public bool $flag', 'public readonly vector<int> $extra; public bool $flag'))
    denied = run(stage / 'scpp', 'check', app)
    assert denied.returncode == 1 and b'JSON tree decoding cannot defer authored child cleanup' in denied.stderr, denied


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    options = parser.parse_args()
    verify(options.stage.resolve(), options.work.resolve(), options.native, options.sanitize)
