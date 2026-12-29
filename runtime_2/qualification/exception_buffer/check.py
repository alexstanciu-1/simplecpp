"""Qualify exact-root Exception range geometry and lifetime in installed LLVM 2."""

import argparse
import re
from pathlib import Path
import sys


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback
from support_replay import Context, ROOT, write_json


PRODUCER = (HERE / 'producer.phs').read_bytes()
REFERENCE = 'compiler/tests/compiler_capabilities/element_eligibility/budget.phs'
MODES = ('debug', 'release')


def project(ctx, name, main, producer=True):
    files = {'main.phs': main}
    if producer:
        files['producer.phs'] = PRODUCER
    return ctx.app(name, files, dict(name=name, entry='main.phs', general_api=True, sources=list(files),
                                    dependencies={'runtime': {'modules': ['numeric']}}))


def check_budget(ctx, results, mode):
    source = """
$a buffer<Problem,127>;
$b buffer<Problem,128>;
$c buffer<Problem,255>;
$d buffer<?Exception,255>;
$e buffer<Exception,255>;
$wide buffer<Problem,254,64>;
$previous_optional_limit buffer<?Exception,128>;
echo $a->capacity(),":",$b->capacity(),":",$c->capacity(),":",$d->capacity(),":",$e->capacity(),":",
    $wide->capacity(),":",$previous_optional_limit->capacity();
"""
    app = project(ctx, mode + '-budget', source)
    budget = ctx.execute('inline-exception-budget', 'core', mode, app,
                         [([], 0, b'127:128:255:255:255:254:128', b'')], reference=REFERENCE)
    assert budget['state'] == 'observed', budget
    generated = app / '.scpp' / mode / 'compiler/generated'
    ir = '\n'.join(path.read_text() for path in generated.glob('llvm-*.ll'))
    words = [int(size) for size in re.findall(r'alloca \[(\d+) x i64\]', ir)]
    assert 128 in words and words.count(129) >= 2 and words.count(256) >= 4, words
    results.append(budget)
    for label, specialization in [('record', 'Problem,256'), ('optional', '?Exception,256'),
                                  ('required', 'Exception,256'), ('wide', 'Problem,255,64')]:
        app = project(ctx, mode + '-over-' + label, f'$over buffer<{specialization}>;')
        rejected = ctx.reject('inline-exception-budget-exceeded', 'core', mode, app,
                              'Inline buffer exceeds local storage budget', reference=REFERENCE)
        assert rejected['state'] == 'observed', rejected
        results.append(rejected)


def check_lifetime(ctx, results, mode, sanitize):
    trace = b'erase|D28|finally|17|reset|D17|done'
    app = project(ctx, mode + '-lifetime', (HERE / 'lifetime.phs').read_bytes())
    original = 'compiler/tests/compiler_capabilities/element_eligibility/exceptions.phs'
    result = ctx.execute('strong-element-lifetime', 'core', mode, app, [([], 0, trace, b'')], reference=original)
    assert result['state'] == 'observed', result
    results.append(result)

    success = b'grow|copy|2:incoming'
    app = project(ctx, mode + '-rollback', (HERE / 'rollback.phs').read_bytes())
    result = ctx.execute('grow-copy-rollback', 'core', mode, app, [([], 0, success, b'')],
                         reference=str((HERE / 'rollback.phs').relative_to(ROOT)))
    assert result['state'] == 'observed', result
    audit = ctx.current / (mode + '-allocator')
    audit.mkdir()
    (audit / 'gen').symlink_to(app / '.scpp' / mode / 'compiler/generated')
    probe = rollback.compile_probe(audit, audit, sanitize)
    count, output = rollback.run(probe, 0)
    assert output == success
    failed = [rollback.run(probe, ordinal)[1] for ordinal in range(1, count + 1)]
    assert set(failed) == {b'', b'grow|1:1:incoming|', b'grow|copy|1:1:old|'}, failed
    result.update(allocation_requests=count, denied_ordinals=len(failed),
                  denial_outputs=[trace.decode() for trace in failed], zero_live_blocks=True)
    results.append(result)
    print(f'{mode}: compact 255/256 and wide 254/255 budget boundaries matched. '
          f'{count} allocation denials preserved the live ranges and left zero live blocks.', flush=True)


if __name__ == '__main__':
    assert __debug__
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--timeout', type=int, default=60)
    args = parser.parse_args()
    args.work.mkdir()
    ctx = Context(args, args.work.resolve(), {'core': args.stage.resolve()}, {})
    ctx.current = ctx.work
    results = []
    for mode in MODES:
        check_budget(ctx, results, mode)
        check_lifetime(ctx, results, mode, args.sanitize)
    write_json(ctx.work / 'report.json', results)
