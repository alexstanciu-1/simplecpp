"""Replay the original generated G03/G04 matrix through an installed launcher."""

from collections import Counter, defaultdict, deque
from concurrent.futures import ThreadPoolExecutor
import hashlib
from itertools import islice
import json
from pathlib import Path
import re
import subprocess


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
MATRIX = ROOT / 'compiler/tests/compiler_capabilities/unified_composition/matrix.php'
FROZEN_COMPOSITION = ROOT / 'compiler/tests/compiler_capabilities/release/composition.py'
REFERENCE = str(MATRIX.relative_to(ROOT))
MODES = ('debug', 'release')
PREVIEW_PROJECTION_PIN = '5712c6dfca8adbef149989299f509d897049b11a3e73011d3648e1e2cf64a5b7'
# Reviewed against the exact Preview inventory, row for row. The only
# changes are RuntimeHash's dbool projection and private Integer binder
# descriptor positions. See the Alpha joined review for the evidence.
RUNTIME2_PROJECTION_PIN = 'd1d0524c0fea942dce7dbe83fda3d4cbc742e96aff26cda8b58d808b406ea951'
PROJECTION_INVENTORIES = {
    PREVIEW_PROJECTION_PIN: 'frozen-preview',
    RUNTIME2_PROJECTION_PIN: 'reviewed-runtime2',
}
COUNTS = {'positive': 4486, 'diagnostic': 32, 'suites': 48, 'groups': 572, 'shared': 5740}
SOURCE_DIAGNOSTIC = re.compile(rb'^.+\.phs:\d+:\d+: (.*)$')
SHARED_DEFINITION = re.compile(r'^define ([^\n@]*)@(fn_g\.[\w.$]+)\(([^\n()]*)\)[^\n]*\{', re.MULTILINE)
FATAL = re.compile(rb'Fatal error|Uncaught |Stack trace:|LLVM ERROR:')


# Use real positive rows from the same semantic family. Families with a matrix
# pair differing only in nominal/nullable qualification use that exact neighbor.
NEIGHBORS = {
    'basic': {
        'element arithmetic': 'integer1+/int', 'independent integers': 'integer2+/int',
        'implicit key': 'lookup/int,string', 'element equality': 'key/int,string',
        'key arithmetic': 'integer1+/int', 'copy only collection': 'vector/project',
        'independent return': 'forward/int,string',
    },
    'boundaries': {
        'noInteger': 'upper/int8', 'distinct': 'resultWidth/flag', 'wrongKey': 'lower/int8',
        'noComparison': 'resultWidth/flag', 'implicitAssign': 'wrap/byte',
    },
    'destinations': {
        'temporary': 'destCommit/int', 'cast': 'destCommit/int', 'wrong': 'destCommit/byte',
        'const': 'destRead/int', 'index': 'destAlias/int', 'inline': 'destRead/int',
        'owner': 'destCommit/int', 'named': 'destForward/int', 'readonly': 'destRead/int',
    },
}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def identity(case):
    return f"{case['suite']}/{case['id']}"


def inventory(ctx):
    if hasattr(ctx, 'composition_inventory'):
        return ctx.composition_inventory
    observed, log = ctx.command('original composition inventory', ['php', MATRIX, '--inventory'])
    if observed.returncode or observed.stderr or not observed.stdout:
        raise ValueError(f'The original composition source oracle failed: {log}')
    cases, grouped = {}, {}
    suites = defaultdict(list)
    for case in map(json.loads, observed.stdout.splitlines()):
        if case['kind'] == 'case':
            suites[case['suite']].append(case)
            cases[identity(case)] = case
        elif case['kind'] == 'group':
            grouped[identity(case)] = case
        else:
            raise ValueError(f"Unexpected composition record {case['kind']}")
        if digest(case['source'].encode()) != case['sha256']:
            raise ValueError(f'Original source fingerprint changed for {identity(case)}')
    counts = Counter('positive' if case['positive'] else 'diagnostic' for case in cases.values())
    if len(suites) != COUNTS['suites'] or len(grouped) != COUNTS['groups'] or counts != {k: COUNTS[k] for k in ('positive', 'diagnostic')}:
        raise ValueError(f'The frozen generator inventory changed: {len(suites)} suites, {len(grouped)} groups, {dict(counts)}')
    for suite, members in suites.items():
        if len({case['id'] for case in members}) != len(members) or any(case['total'] != len(members) or case['ordinal'] != i
                                                                       for i, case in enumerate(members)):
            raise ValueError(f'The declared size, ordering or identity changed for {suite}')
    grouped_ids = [f"{group['suite']}/{case}" for group in grouped.values() for case in group['cases']]
    if Counter(grouped_ids) != {key: 1 for key, case in cases.items() if case['positive']}:
        raise ValueError('Original grouped programs must cover every positive case exactly once')
    pins = {str(path.relative_to(ROOT)): digest(path.read_bytes()) for path in
            [MATRIX, FROZEN_COMPOSITION, *(MATRIX.with_name(name) for name in ('matrix_oracle.php', 'cases.php', 'methods.php'))]}
    evidence = dict(sha256=digest(observed.stdout), log=log, generator=pins, counts=dict(counts),
                    suites={name: len(members) for name, members in suites.items()}, grouped_programs=len(grouped))
    ctx.composition_inventory = (cases, grouped, evidence)
    return ctx.composition_inventory


def neighbor(case):
    group, sample = case['id'].split('/', 1)
    suite = case['suite']
    if suite == 'fixed':
        selected = 'relayFlag/' + sample
    elif suite == 'predicates':
        # These are the exact accepted optional-receiver variants or the adjacent
        # scalar comparison tier for a family without the same optional variant.
        selected = {'bool,Box,int16': 'compareForward/optional-bool,Box,int16',
                    'Box,int16,string': 'compareForward/optional-Box,int16,string'}[sample]
        if group == 'compareMixed':
            selected = 'compareMixed/int16,string,int'
    elif suite == 'presence':
        state, owner = sample.split(',')
        selected = f'{group}/{state},?{owner}'
    else:
        selected = NEIGHBORS[suite][sample]
    return f'{suite}/{selected}'


def prepare(ctx, case, role, number):
    original = case['source']
    marker = None
    if case['positive'] and case['oracle']['status'] == 0:
        # The checked function and its failure arm are unchanged. Only the success
        # edge reports a marker so an empty stdout cannot qualify the case.
        success = 'return 0;'
        check = r'if\(!check(?:_\d+)?\(\)\)\{(?:echo [^;]+;)?return 1;\}'
        if not original.endswith(success) or not re.search(check, original):
            raise ValueError(f'Unexpected success boundary in {identity(case)}')
        marker = 'matrix-check:' + digest((role + ':' + identity(case)).encode())[:16]
        source = original.removesuffix(success) + 'echo "' + marker + '";\n' + success
    else:
        source = original
    app = ctx.current / 'applications' / case['suite'] / f"{case['kind']}-{number:04d}"
    app.mkdir(parents=True)
    (app / 'main.phs').write_text(source)
    (app / 'module.json').write_text(case['manifest'])
    record = dict(case=identity(case), role=role, reference=REFERENCE,
                  original_source=case['sha256'], built_source=digest(source.encode()),
                  manifest=digest(case['manifest'].encode()), success_marker=marker,
                  oracle=case['oracle'], projection_oracle=case.get('projection'), application=str(app.relative_to(ctx.work)))
    if case['kind'] == 'group':
        record['members'] = case['cases']
    else:
        record['ordinal'] = case['ordinal']
    return app, record


def build_boundary(result):
    lines = result.stderr.splitlines()
    diagnostics = [match[1].decode(errors='replace') for line in lines if (match := SOURCE_DIAGNOSTIC.match(line))]
    if result.returncode == 124:
        return 'build-timeout', diagnostics
    if result.returncode == 125:
        return 'build-unavailable', diagnostics
    if result.returncode < 0 or FATAL.search(result.stderr):
        return 'compiler-crash', diagnostics
    if result.returncode == 1 and not result.stdout and diagnostics and len(diagnostics) == len(lines):
        return 'source-diagnostic', diagnostics
    if result.returncode or result.stderr or len(result.stdout.splitlines()) != 1:
        return 'build-failure', diagnostics
    return 'built', diagnostics


def projection_failures(case, plan, defined):
    plans, failures = plan['plans'], []
    primary = plans.get('Duo::probe') or plans.get('probe')
    if primary is None:
        failures.append('No shared probe definition')
    if case['forwarding'] and not (plans.get('inner') or plans.get('Duo::inner')):
        failures.append('No shared forwarded inner definition')
    if plan['concrete']:
        failures.append('Prepared concrete generic implementations: ' + ', '.join(plan['concrete']))
    if set(defined) != {item['symbol'] for item in plans.values()}:
        failures.append('Emitted shared definitions differ from the installed application plan')
    for item in plans.values():
        observed = defined.get(item['symbol'], [])
        ordered = item['ordered_projections']
        if observed[:len(ordered)] != ordered:
            failures.append('Emitted projection order differs from plan for ' + item['symbol'])
    if primary is None:
        return failures, []
    original = case['projection']
    names = sorted(primary['ordered_projections'])
    if original['destinations'] is not None:
        expected = original['destinations']
        if isinstance(expected, list):
            expected = {str(i): v for i, v in enumerate(expected)}
        if primary['destinations'] != expected:
            failures.append('Destination binder mapping differs from the original case')
    # The preview oracle also distinguishes common scalar projections from
    # record-provider projections, whose physical contracts differ by target.
    if not primary['record']:
        if original['required'] is not None and names != original['required']:
            failures.append('Common projection set differs from the original case')
        if original['entry_projections'] is not None and [n for n in names if n.startswith('entry_')] != original['entry_projections']:
            failures.append('Common entry projections differ from the original case')
        if original['table_count'] is not None and sum(n.startswith('table') for n in names) != original['table_count']:
            failures.append('Common table projection count differs from the original case')
    return failures, names


def inspect_llvm(app, variant, artifacts):
    generated = app / '.scpp' / variant / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    entry = manifest['entry']
    sources = artifacts['llvm_units']
    if entry not in sources:
        raise ValueError('Missing verified application LLVM entry unit')
    body = (generated / manifest['sources'][entry]).read_text()
    definitions, optimizer_bodies = {}, {}
    for declaration, symbol, args in SHARED_DEFINITION.findall(body):
        # An imported available_externally body is an optimizer hint. The
        # provider still owns its shared definition. Keep both in the evidence.
        report = optimizer_bodies if 'available_externally' in declaration.split() else definitions
        if symbol in report:
            raise ValueError(f'Duplicate application shared definition {symbol}')
        report[symbol] = re.findall(r'%([\w.$]+)', args)
    return definitions, optimizer_bodies


def observe(ctx, profile, variant, case, app, original):
    label = identity(case)
    record = dict(original, variant=variant, profile=profile)
    compiled, log = ctx.compile(label, profile, variant, app)
    boundary, diagnostics = build_boundary(compiled)
    record['build'] = dict(status=compiled.returncode, log=log, outcome=boundary, diagnostics=diagnostics)
    record['outcome'] = boundary
    if not case['positive']:
        native = app / '.scpp' / variant / 'compiler/native/llvm-generations'
        expected = case['oracle']['diagnostic'].casefold()
        if boundary == 'source-diagnostic' and any(expected in diagnostic.casefold() for diagnostic in diagnostics) and not any(native.glob('*/program')):
            record['outcome'] = 'expected-rejection'
        elif boundary == 'built':
            record['outcome'] = 'unexpected-admission'
        elif boundary == 'source-diagnostic':
            record['outcome'] = 'unexpected-rejection'
        return record
    if boundary != 'built':
        return record
    executable = Path(compiled.stdout.decode().strip())
    try:
        verified = ctx.artifacts(app, executable, variant)
        definitions, optimizer_bodies = inspect_llvm(app, variant, verified)
    except (OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        record.update(outcome='artifact-failure', reason=str(error))
        return record
    record['artifacts'] = verified
    record['llvm_shared_definitions'] = definitions
    record['llvm_imported_optimizer_bodies'] = optimizer_bodies
    wanted = case['oracle']
    stdout = (original['success_marker'] if original['success_marker'] is not None else wanted['stdout']).encode()
    stderr = wanted['stderr'].encode()
    ran, run_log = ctx.command(label + ' behavior', [executable], cwd=app)
    correct = (ran.returncode, ran.stdout, ran.stderr) == (wanted['status'], stdout, stderr)
    runtime_outcome = ('matched' if correct else 'runtime-crash' if ran.returncode < 0 else
                       'runtime-timeout' if ran.returncode == 124 else 'runtime-mismatch')
    record['execution'] = dict(log=run_log, status=ran.returncode, matched=correct, outcome=runtime_outcome,
                               expected_stdout_hex=stdout.hex(), expected_stderr_hex=stderr.hex())
    if case['kind'] == 'group':
        record['outcome'] = runtime_outcome
        return record
    scratch = ctx.current / 'plans' / case['suite'] / app.name / variant
    scratch.mkdir(parents=True)
    planned, plan_log = ctx.command(label + ' installed lowering', ['php', HERE / 'composition_plan.php',
                                                                    ctx.stages[profile], app, scratch, variant])
    record['plan_observation'] = dict(status=planned.returncode, log=plan_log)
    if planned.returncode or planned.stderr or not planned.stdout:
        record['outcome'] = 'plan-unavailable' if correct else runtime_outcome
        return record
    try:
        plan = json.loads(planned.stdout)
        mismatches, names = projection_failures(case, plan, definitions)
    except (KeyError, TypeError, ValueError) as error:
        record.update(outcome='plan-evidence-failure', reason=str(error))
        return record
    outcome = 'sharing-mismatch' if correct and mismatches else runtime_outcome
    record.update(outcome=outcome, plan=plan, primary_projections=names, mismatches=mismatches)
    return record


def observe_case(ctx, profile, task, paired):
    case, role, number = task
    app, frozen = prepare(ctx, case, role, number)
    if (name := identity(case)) in paired:
        frozen['positive_neighbor'] = paired[name]
    for mode in MODES:
        yield observe(ctx, profile, mode, case, app, frozen)


def observe_cases(ctx, profile, tasks, paired):
    jobs = ctx.args.composition_jobs
    if jobs == 1:
        for task in tasks:
            yield from observe_case(ctx, profile, task, paired)
        return

    with ThreadPoolExecutor(max_workers=jobs) as pool:
        def submit(number, task):
            scope = ctx.command_scope(number)
            return scope, pool.submit(list, observe_case(scope, profile, task, paired))

        # Each worker owns a whole application through both modes. Keep both
        # result files and the merged command index in original matrix order.
        remaining = enumerate(tasks, 1)
        pending = deque(submit(*item) for item in islice(remaining, jobs))
        while pending:
            scope, future = pending.popleft()
            try:
                records = future.result()
            finally:
                ctx.merge_commands(scope)
            if (item := next(remaining, None)) is not None:
                pending.append(submit(*item))
            yield from records


def replay_matrix(ctx, row, profile):
    all_cases, groups, pins = inventory(ctx)
    filters = ctx.args.composition_case
    want_positive = row == 'G03'
    selected = {name: case for name, case in all_cases.items()
                if case['positive'] == want_positive and (not filters or any(p.search(name) for p in filters))}
    if not selected:
        return [ctx.case('generated-composition', [profile], None, state='unavailable',
                         reason='The composition selection matched no original cases for this row.')], []
    selection_total = COUNTS['positive' if want_positive else 'diagnostic']
    by_role = {name: ('positive' if want_positive else 'invalid') for name in selected}
    paired = {}
    if not want_positive:
        for name, case in selected.items():
            pair = neighbor(case)
            if not all_cases[pair]['positive']:
                raise ValueError(f'Expected an original positive neighbor for {name}: {pair}')
            paired[name] = pair
            by_role[pair] = 'positive-neighbor'
    covered_groups = [group for group in groups.values() if want_positive
                      and all(f"{group['suite']}/{case}" in selected for case in group['cases'])]
    counters = {mode: Counter() for mode in MODES}
    group_counters = {mode: Counter() for mode in MODES}
    summaries = {mode: Counter() for mode in MODES}
    providers = {mode: [] for mode in MODES}
    sdk = ctx.stage_reports[profile]
    results_path = ctx.current / 'cases.jsonl'
    failures_path = ctx.current / 'misfits.jsonl'
    with results_path.open('w') as stream, failures_path.open('w') as failures:
        individuals = [(all_cases[key], role, all_cases[key]['ordinal']) for key, role in by_role.items()]
        combined = [(group, 'original-group', ordinal) for ordinal, group in enumerate(covered_groups)]
        for record in observe_cases(ctx, profile, individuals + combined, paired):
            mode = record['variant']
            stream.write(json.dumps(record, sort_keys=True) + '\n')
            case_counters = group_counters if record['role'] == 'original-group' else counters
            case_counters[mode][record['outcome']] += 1
            if record['outcome'] not in ('matched', 'expected-rejection'):
                failures.write(json.dumps(record, sort_keys=True) + '\n')
            if 'plan' in record and want_positive:
                suite, sample = record['case'].split('/', 1)
                n = len(record['plan']['plans'])
                c = len(record['plan']['concrete'])
                providers[mode].append([suite, sample, str(n), str(c), ' '.join(record['primary_projections']), ''])
                summaries[mode].update(shared_plans=n, concrete_plans=c, emitted_shared=len(record['llvm_shared_definitions']))
    result = []
    gaps = []
    if len(selected) != selection_total:
        gaps.append(f'Focused selection ran {len(selected)} of {selection_total} original {row} cases. No aggregate qualification.')
    for mode in MODES:
        failed = (set(counters[mode]) | set(group_counters[mode])) - {'matched', 'expected-rejection'}
        projection_hash = None
        projection_inventory = None
        if want_positive and providers[mode]:
            projection_hash = digest(''.join('|'.join(line) + '\n' for line in sorted(providers[mode])).encode())
            if len(providers[mode]) == COUNTS['positive'] and not failed:
                if summaries[mode]['shared_plans'] != COUNTS['shared']:
                    failed.add('shared-count-mismatch')
                projection_inventory = PROJECTION_INVENTORIES.get(projection_hash)
                if projection_inventory is None:
                    gaps.append(f'{mode}: actual projection inventory differs from the frozen Preview '
                                'and reviewed Runtime 2 inventories. Review the per-case differences.')
        result.append(ctx.case('original-generated-composition', [profile], mode, state='failed' if failed else 'observed',
                               reference=REFERENCE, inventory=pins, catalog=sdk['catalog'], fundamentals=sdk['fundamentals'],
                               requested_cases=len(selected), positive_neighbors=len(set(paired.values())),
                               outcomes=dict(counters[mode]), grouped_outcomes=dict(group_counters[mode]),
                               complete_original_groups=len(covered_groups),
                               failure_classes=sorted(failed), shared=dict(summaries[mode]),
                               observed_projection_sha256=projection_hash, projection_rows=len(providers[mode]),
                               matched_projection_inventory=projection_inventory,
                               preview_projection_sha256=PREVIEW_PROJECTION_PIN,
                               reviewed_runtime2_projection_sha256=RUNTIME2_PROJECTION_PIN,
                               preview_shared_plans=COUNTS['shared'],
                               cases=str(results_path.relative_to(ctx.work)), misfits=str(failures_path.relative_to(ctx.work))))
    return result, gaps
