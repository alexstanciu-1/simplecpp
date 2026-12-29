"""Qualify compact nullable-text buffers through the ordinary installed launcher."""

import argparse
import json
from pathlib import Path
import re
import subprocess
import sys


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback
from support_replay import Context, ROOT, compiler_inputs, digest, git, stage_info, write_json


BUDGET = ROOT / 'compiler/tests/compiler_capabilities/element_eligibility/budget.phs'
PEER = (HERE / 'peer.phs').read_bytes()
LONG = b'long nullable text with an embedded\0and retained tail'
START = b'128:4|N|S:|S:' + LONG + b'|S:x\0z'
DIRECT = b'initial|' + START + b'|edited|130:3|S:|S:|S:' + LONG + b'|reset|128:0|kept|' + START
GENERIC = b'S:|S:' + LONG + b'|128:3|S:' + LONG + b'|S:|S:' + LONG
PRIOR = b'armed|128:2|S:old|S:|output|S:prior'
MODES = ('debug', 'release')


def project(ctx, name, main, **peers):
    files = {'main.phs': main, **peers}
    manifest = dict(name=name, entry='main.phs', general_api=True, sources=list(files))
    return ctx.app(name, files, manifest)


def source_unit(app, mode, source):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    return (generated / manifest['sources'][f'{app.name}/{source}']).read_text()


def execute(ctx, profile, mode, app, oracle, stdout):
    return ctx.execute(app.name, profile, mode, app, [([], 0, stdout, b'')],
                       reference=str(oracle.relative_to(ROOT)))


def direct_cases(ctx, profile, mode):
    budget = project(ctx, mode + '-original-budget', BUDGET.read_bytes())
    original = execute(ctx, profile, mode, budget, BUDGET, b'budget')

    capacity = project(ctx, mode + '-inline-capacity', '$rows buffer<?string,255>; echo $rows->capacity();')
    supported = execute(ctx, profile, mode, capacity, BUDGET, b'255')
    if supported['state'] == 'observed':
        ir = source_unit(capacity, mode, 'main.phs')
        supported['owner_uses_2048_bytes'] = bool(re.search(r'alloca \[256 x i64\], align 8', ir))
        if not supported['owner_uses_2048_bytes']:
            supported.update(state='failed', reason='Expected a 2048-byte compact inline owner')
    excess = project(ctx, mode + '-over-budget', '$rows buffer<?string,256>;')
    rejected = ctx.reject(excess.name, profile, mode, excess, 'Inline buffer exceeds local storage budget',
                          reference=str(BUDGET.relative_to(ROOT)))

    run = project(ctx, mode + '-range-lifetime', (HERE / 'main.phs').read_bytes(), **{'peer.phs': PEER})
    observed = execute(ctx, profile, mode, run, HERE / 'main.phs', DIRECT)
    if observed['state'] == 'observed':
        ir = source_unit(run, mode, 'main.phs') + source_unit(run, mode, 'peer.phs')
        observed['owner_uses_1032_bytes'] = bool(re.search(r'alloca \[129 x i64\], align 8', ir))
        if not observed['owner_uses_1032_bytes']:
            observed.update(state='failed', reason='Expected a 1032-byte compact inline owner')
    return [original, supported, rejected, observed]


def guarded_cases(ctx, profile, mode, sanitize):
    template = (HERE / 'rollback.phs').read_text()
    results = []
    for name, operation, minimum_denials in (
        ('copy', 'update_rows($target, $source);', 1),
        ('pack', '$target->replace_initialized(0, $incoming);', 2),
        ('unpack', '$output = $source->read_initialized(2);', 1),
    ):
        app = project(ctx, f'{mode}-{name}', template.replace('STEP', operation), **{'peer.phs': PEER})
        observed = execute(ctx, profile, mode, app, HERE / 'rollback.phs', b'armed|committed')
        results.append(observed)
        if observed['state'] != 'observed':
            continue
        audit = ctx.current / (app.name + '-allocator')
        audit.mkdir()
        (audit / 'gen').symlink_to(app / '.scpp' / mode / 'compiler/generated')
        try:
            probe = rollback.compile_probe(audit, audit, sanitize)
            count, output = rollback.run(probe, 0)
            denials = [rollback.run(probe, ordinal)[1] for ordinal in range(1, count + 1)]
            preserved = [ordinal for ordinal, trace in enumerate(denials, 1) if trace == PRIOR]
            observed.update(allocation_requests=count, guarded_denials=preserved,
                            denial_outputs_hex=[trace.hex() for trace in denials], zero_live_blocks=True)
            if (output != b'armed|committed' or len(preserved) < minimum_denials
                or any(trace not in (b'', PRIOR) for trace in denials)):
                observed.update(state='failed', reason='Allocation failure did not preserve the prior values')
        except (AssertionError, OSError, subprocess.SubprocessError) as error:
            observed.update(state='failed', reason=repr(error))
    return results


def generic_cases(ctx, profile, mode):
    results = []
    for name, source, expected in (('capacity', 'generic_capacity.phs', b'128'),
                                   ('read-write', 'generic_main.phs', GENERIC)):
        app = project(ctx, f'{mode}-generic-{name}', (HERE / source).read_bytes(),
                      **{'peer.phs': PEER, 'generic.phs': (HERE / 'generic.phs').read_bytes()})
        observed = execute(ctx, profile, mode, app, HERE / source, expected)
        if 'artifacts' in observed:
            caller = source_unit(app, mode, 'main.phs')
            provider = source_unit(app, mode, 'generic.phs')
            calls = re.findall(r'^[^\n]*\bcall [^\n]*@[^ (\n]*generic_(?:capacity|read|write)[^\n]*',
                               caller, re.M)
            descriptors = set(re.findall(r'ptr (@physical\.[\w.]+)', '\n'.join(calls)))
            observed['descriptor_route'] = dict(
                calls=[line.strip() for line in calls],
                descriptors=[line for line in caller.splitlines() if line.split(' = ', 1)[0] in descriptors],
                views=sorted(set(re.findall(r'\bcall \{ptr,i64,i64\} (@[\w.]+\.view)\(', provider))),
            )
        results.append(observed)

    projected = HERE / 'projected_main.phs'
    app = project(ctx, f'{mode}-generic-record', projected.read_bytes(),
                  **{'record.phs': (HERE / 'projected_record.phs').read_bytes()})
    observed = execute(ctx, profile, mode, app, projected, b'128|130|49|130|17|17')
    if observed['state'] == 'observed':
        caller = source_unit(app, mode, 'main.phs')
        provider = source_unit(app, mode, 'record.phs')
        codecs = '@inline.buffer.text.codec' in caller and 'ptr %inline_codec0' in provider
        layout = '@physical.shared' in caller and '@physical.nullable_string' in caller
        observed.update(distinct_inline_and_heap_descriptors=layout, projected_codec=codecs)
        if not (layout and codecs):
            observed.update(state='failed', reason='Missing shared inline codec or separate heap layout')
    results.append(observed)
    return results


if __name__ == '__main__':
    assert __debug__
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--core', type=Path)
    parser.add_argument('--wide', type=Path)
    parser.add_argument('--revision', help='verify the supplied installed compiler inputs against this pin')
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--scope', choices=('all', 'direct', 'generic'), default='all')
    parser.add_argument('--timeout', type=int, default=60)
    args = parser.parse_args()
    stages = {name: path.resolve() for name, path in (('core', args.core), ('wide', args.wide)) if path is not None}
    work = args.work.resolve()
    if not stages or any(work.is_relative_to(path) or path.is_relative_to(work) for path in stages.values()):
        parser.error('Supply at least one SDK and keep work outside each SDK')
    work.mkdir()
    if args.revision:
        inputs = compiler_inputs(args.revision)
        object_format = git('rev-parse', '--show-object-format')
    ctx = Context(args, work, stages, {})
    report = {}
    failed = False
    for profile, stage in stages.items():
        ctx.current = work / profile
        ctx.current.mkdir()
        pins = dict(catalog=digest(stage / 'runtime_2/module.json'),
                    text=digest(stage / 'compiler/generated/text.json'))
        if args.revision:
            pins['stage'] = stage_info(stage, profile, inputs, object_format)
        results = []
        for mode in MODES:
            if args.scope != 'generic':
                results.extend(direct_cases(ctx, profile, mode))
                results.extend(guarded_cases(ctx, profile, mode, args.sanitize))
            if args.scope != 'direct':
                results.extend(generic_cases(ctx, profile, mode))
        if args.revision:
            pins['unchanged'] = stage_info(stage, profile, inputs, object_format) == pins['stage']
        report[profile] = dict(pins=pins, observations=results)
        failed |= any(item['state'] != 'observed' for item in results) or pins.get('unchanged') is False
        write_json(work / 'report.json', report)
        print(profile, {key: sum(item['state'] == key for item in results) for key in ('observed', 'failed')}, flush=True)
    sys.exit(failed)
