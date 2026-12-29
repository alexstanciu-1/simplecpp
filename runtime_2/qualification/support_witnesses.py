"""Installed replay routes for the original v0.2 source and behavior oracles."""

import hashlib
import importlib
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import sys

import replay


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
TESTS = ROOT / 'compiler/tests'
CAPS = TESTS / 'compiler_capabilities'
RELEASE = CAPS / 'release'
STANDARD = CAPS / 'standard_collections'
ELEMENT = CAPS / 'element_eligibility'
MODES = ('debug', 'release')


def reference(path):
    return str(path.relative_to(ROOT))


def standard(name):
    if str(STANDARD) not in sys.path:
        sys.path.insert(0, str(STANDARD))
    return importlib.import_module(name)


def one_output(stdout):
    return [([], 0, stdout.encode() if isinstance(stdout, str) else stdout, b'')]


def success(ctx, profile, name, files, stdout, source_oracle, *, manifest=None):
    app = ctx.app(name, files, manifest)
    return [ctx.execute(name, profile, mode, app, one_output(stdout), reference=source_oracle) for mode in MODES]


def declarative(ctx, profile, name, source, expectation, origin, *, modules=(), regex=False):
    manifest = dict(name='app', entry='main.phs', sources=['main.phs'])
    if modules:
        manifest['dependencies'] = {'runtime': {'modules': list(modules)}}
    app = ctx.app(name, {'main.phs': source}, manifest)
    return [ctx.reject(name, profile, mode, app, expectation, reference=origin, regex=regex) for mode in MODES]


def arity(ctx, row, profile):
    script = RELEASE / 'arity.py'
    cases = runpy.run_path(str(script))
    revisions = cases['revisions']()
    results = []
    for variant in MODES:
        def prepare(label, records, main):
            return ctx.app(label, {'records.phs': records, 'main.phs': main})

        app = prepare(variant + '-retained', revisions[0][1], revisions[0][2])
        expected = one_output(cases['OUTPUT'])
        original = ctx.execute('initial', profile, variant, app, expected, reference=reference(script))
        if original['state'] != 'observed':
            results.append(original)
            continue
        kept = None
        if row == 'G01':
            results.append(original)
        else:
            evidence = original['artifacts']
            manifest = app / '.scpp' / variant / 'compiler/generated/llvm-manifest.json'
            kept = {Path(evidence['executable_path']): evidence['executable'], manifest: evidence['manifest']}
        for label, records, main, error in revisions[1:]:
            if (row == 'G01') != (error is None):
                continue
            (app / 'records.phs').write_text(records)
            (app / 'main.phs').write_text(main)
            safe_label = f'{variant}-fresh-{label.replace(" ", "-")}'
            fresh = prepare(safe_label, records, main)
            if error is not None:
                results.append(ctx.reject(label + '-warm', profile, variant, app, error, reference=reference(script), warm=kept))
                results.append(ctx.reject(label + '-fresh', profile, variant, fresh, error, reference=reference(script)))
                continue
            warm = ctx.execute(label + '-warm', profile, variant, app, expected, reference=reference(script))
            clean = ctx.execute(label + '-fresh', profile, variant, fresh, expected, reference=reference(script))
            results.extend((warm, clean))
            if warm['state'] == clean['state'] == 'observed':
                same = warm['artifacts']['llvm_units'] == clean['artifacts']['llvm_units']
                results.append(ctx.case(label + '-llvm-equivalence', [profile], variant,
                                        state='observed' if same else 'failed', retained_and_fresh_llvm_equal=same))
        if kept:
            (app / 'records.phs').write_text(revisions[0][1])
            (app / 'main.phs').write_text(revisions[0][2])
            recovered = ctx.execute('restored-after-denials', profile, variant, app, expected, reference=reference(script))
            if recovered['state'] == 'observed':
                same = recovered['artifacts']['executable'] == original['artifacts']['executable']
                recovered['retained_executable_equal'] = same
                if not same:
                    recovered['state'] = 'failed'
            results.append(recovered)
    return results, []


def composition(ctx, row, profile):
    if row == 'G04':
        cases = [('missing-element', 'function no<T>(T $x):void where T:Copyable { $slots buffer<T>; }',
                  r'must satisfy Element|Element requires'),
                 ('unsupported-operator', 'function misuse<T>(T $x):int {return $x+1;}', r'Unsupported binary operands')]
        results = []
        for name, source, pattern in cases:
            results.extend(declarative(ctx, profile, name, source, pattern, reference(ELEMENT / 'run.py'), regex=True))
        return results, ['The 32 invalid promises and their neighboring cases in the generated Wide composition matrix '
                         'still need an installed launcher route.']
    names = {'module.unified_generics', 'module.unified_records', 'module.unified_composition'}
    results = []
    for row in replay.generic_clients():
        if row['id'] not in names:
            continue
        folder = CAPS / row['id'].removeprefix('module.')
        results.extend(success(ctx, profile, row['id'], row['files'], row['out'], reference(folder / 'module.json'), manifest=row['module']))
    return results, ['The generated Wide matrix has a separate projection count and behavioral oracle. '
                     'Blank-output original modules verify compilation and linkage only.']


def generic_exports(ctx, label, profile):
    return ctx.driver(label, profile, 'installed_generic_exports.py',
                      coverage=['source library and detached leaf/relay in Debug and Release',
                                'verified generation and archive pins', 'checked Integer denial and warm conflict recovery',
                                'selected nullable Exception and text-hash ownership', 'LLVM manifests and native dependency audit'],
                      variants=MODES)


def library(ctx, row, profile):
    return [generic_exports(ctx, 'detached-generic-exports', profile)], [
        'The preview physical export matrix in physical.py is a separate witness. '
        'The principal detached generic client observes exit status 42 with no output.']


def physical(ctx, row, profile):
    script = RELEASE / 'physical.py'
    data = runpy.run_path(str(script))
    owner = ctx.app('source-library', {'ops.phs': data['LIBRARY']}, dict(name='support', kind='library', sources=['ops.phs']))
    published, log = ctx.compile('physical-library-publish', profile, 'debug', owner)
    if published.returncode or published.stderr or len(published.stdout.splitlines()) != 1:
        return [ctx.case('physical-library-publish', [profile], 'debug', state='failed', log=log,
                         reason=published.stderr.decode(errors='replace')[:350])], []
    package = ctx.current / 'support'
    shutil.copytree(Path(published.stdout.decode().strip()), package)
    owner.rename(ctx.current / 'retired-library-source')
    pin = json.loads((package / 'module.json').read_text())['publication']
    interface = (package / pin / 'interface.json').read_bytes()
    if hashlib.sha256(interface).hexdigest() != pin or list(package.rglob('*.phs')):
        raise ValueError('The physical library was not detached with a verified publication pin')
    contract = json.loads(interface)
    symbols = {name: fn['abi']['symbol'] for name, fn in contract['functions'].items()}
    if set(symbols) != {'keep', 'select_middle', 'deep_copy', 'copy_ref', 'plus_ten'}:
        raise ValueError('The physical library changed its exports')
    archive_paths = {str(package / pin / (digest + '.a')) for digest in contract['archives']}
    result = []
    for name, (stdout, imports_, locals_) in data['CASES'].items():
        app = ctx.app(name, {'main.phs': (RELEASE / (name + '.phs')).read_bytes()},
                      dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'],
                           dependencies={'support': {'path': '../support'}}))
        failure = name == 'physical_checked'
        expectation = [([], int(failure), stdout.encode(), b'integer_cast_out_of_range\n' if failure else b'')]
        for mode in MODES:
            record = ctx.execute(name, profile, mode, app, expectation, reference=reference(script))
            record['detached_package'] = pin
            if record['state'] == 'observed':
                evidence = record['artifacts']
                nm, log = ctx.command(name + '-archive-definitions', ['nm', '--defined-only', evidence['executable_path']])
                definitions = nm.stdout.decode().split()
                counts = {key: definitions.count(symbols[key]) for key in imports_}
                record.update(archive_definition_counts=counts, archive_definition_log=log, local_oracle=list(locals_))
                if nm.returncode or set(counts.values()) != {1} or not archive_paths <= evidence['link_archives'].keys():
                    record.update(state='failed', reason='The program did not link each required detached export once.')
            result.append(record)
    return result, ['The original allocation and scratch projections and instrumented lifetime proof require a separate '
                    'installed sanitizer adapter. The behavior oracle, archive pin and imported export counts are recorded here.']


def element_copy(ctx, row, profile):
    groups = ('identity', 'nullable', 'nested', 'managed', 'deep', 'siblings', 'documents', 'retirement',
              'callable', 'enums', 'exceptions', 'budget', 'fixed') if row == 'E01' else ('nested', 'identity', 'deep', 'siblings')
    special = {'enums': '[D]enums', 'siblings': 'D2P2D1P1|D2P2D1P1!', 'retirement': '12|12|12|21|[3]4432',
               'exceptions': '[D][D!', 'callable': '[D12]'}
    observations = []
    for name in groups:
        source = ELEMENT / (name + '.phs')
        required = ('json',) if name == 'documents' else ()
        if required and any(key not in ctx.stage_reports[profile]['packages'] for key in ('json-document', 'json-reader')):
            observations.append(ctx.case(name, [profile], None, state='unavailable',
                                         reason='The original document types require Wide document and pull-reader companions.',
                                         reference=reference(source)))
            continue
        app = ctx.app(name, {'main.phs': source.read_bytes()},
                      dict(name='app', entry='main.phs', sources=['main.phs'], dependencies={'runtime': {'modules': list(required)}}))
        for mode in MODES:
            observations.append(ctx.execute(name, profile, mode, app, one_output(special.get(name, name)),
                                            reference=reference(source)))
    if row == 'E01':
        return observations, ['The original provider-specific Element edit states and instrumentation must be matched '
                              'before calling the whole storage/copy family qualified.']
    sparse = ctx.stage_reports[profile]['packages'].get('sparse-cursor', {})
    if sparse.get('source'):
        sanitizer = ('--sanitize',) if ctx.args.sanitize else ()
        observations.append(ctx.driver('checked-sparse-traversal', profile, 'sparse/check_synchronous.py', sanitizer,
                                       coverage=['selected checked sparse integer-pair traversal',
                                                 'pinned source verification, bounds and warm/fresh recovery'],
                                       variants=MODES, private_copy=True,
                                       sanitizer='address/undefined on the driver-built allocation probe, leak sanitizer disabled' if sanitizer else None))
    else:
        observations.append(ctx.case('checked-sparse-traversal', [profile], None, state='unavailable',
                                     reason='This source-provider witness requires the checked sparse source receipt. '
                                            'An independently published archive needs its own archive witness.'))
    return observations, ['Full HashKey and access denials and detached sparse shapes require independent evidence.']


def unique_element(ctx, row, profile):
    result = []
    for name, type_name in [('buffer', 'buffer<unique<Token>>'), ('vector', 'vector<unique<Token>>'),
                            ('hash', 'hash<unique<Token>,int>')]:
        source = f'struct Token {{public int $id;}} $v {type_name};'
        result.extend(declarative(ctx, profile, name, source, 'Element requires Copyable', reference(ELEMENT / 'run.py')))
    return result, []


def imports(ctx, row, profile):
    source = '$n int16=3; echo $n;'
    origin = reference(HERE / 'numeric_transport/check.py')
    results = declarative(ctx, profile, 'numeric-no-import', source, r'(Unknown or unsupported type: int16|requires module[^\n]*numeric)', origin, regex=True)
    numeric = dict(name='app', entry='main.phs', sources=['main.phs'], dependencies={'runtime': {'modules': ['numeric']}})
    results.extend(success(ctx, profile, 'numeric-import', {'main.phs': source}, '3', origin, manifest=numeric))
    json_origin = 'specs/planning/v0.2_release/runtime_2_support_evidence.md'
    if 'error' in ctx.stage_reports['wide']:
        results.append(ctx.case('wide-json-import-pairs', ['wide'], None, state='unavailable',
                                reason=ctx.stage_reports['wide']['error']))
        return results, []
    module = dict(name='app', entry='main.phs', sources=['main.phs'], dependencies={'runtime': {'modules': ['json']}})
    for name, companion in [('json_document', 'json-document'), ('json_pull_reader', 'json-reader')]:
        source = f'function admitted(const {name} &$value):int {{return 1;}} echo 1;'
        pattern = rf'Unknown or unsupported parameter type: {name}|requires module[^\n]*json'
        for selection in ('core', 'wide'):
            results.extend(declarative(ctx, selection, name + '-' + selection + '-no-import', source, pattern, json_origin, regex=True))
        # The positive control proves declaration admission. It never uses an opaque handle.
        results.extend(success(ctx, 'wide', name + '-import', {'main.phs': source}, '1', json_origin, manifest=module)
                       if ctx.stage_reports['wide']['packages'].get(companion, {}).get('publication') else
                       [ctx.case(name + '-import', ['wide'], None, state='unavailable', reason=f'{companion} is missing or invalid.')])
    return results, []


def budget(ctx, row, profile):
    original = ELEMENT / 'budget.phs'
    checked = original.read_text()
    result = success(ctx, profile, 'byte-at-limit', {'main.phs': '$slots buffer<byte,2043>; echo $slots->capacity();'},
                     '2043', reference(ELEMENT / 'run.py'))
    result.extend(success(ctx, profile, 'original-budget-controls', {'main.phs': checked}, 'budget', reference(original)))
    for i, element in enumerate(('mixed,86', 'dynamic,86,64', 'BoxedRow,86', 'Problem,128', 'Padded,86',
                                 'SharedSlots,64', 'buffer<byte,23,64>,86', 'byte,2044', 'byte,2040,64')):
        source = checked.split('$m buffer<')[0] + '$bad buffer<' + element + '>;'
        result.extend(declarative(ctx, profile, f'oversized-{i}', source, 'exceeds local storage budget', reference(ELEMENT / 'run.py')))
    main = '$rows buffer<Row,85>; $v vector<int> = []; $v[]=4; echo $rows->capacity(),$v[0]; return 0;'
    for mode in MODES:
        positive = 'struct Row {public mixed $data; }'
        app = ctx.app('field-layout-' + mode, {'main.phs': main, 'row.phs': positive})
        initial = ctx.execute('layout-before-edit', profile, mode, app, one_output('854'), reference=reference(ELEMENT / 'run.py'))
        result.append(initial)
        if initial['state'] != 'observed':
            continue
        data = initial['artifacts']
        executable = Path(data['executable_path'])
        (app / 'row.phs').write_text('struct Row {public mixed $data; public int $more;}')
        result.append(ctx.reject('layout-grew', profile, mode, app, 'exceeds local storage budget',
                                 reference=reference(ELEMENT / 'run.py'), warm={executable: data['executable']}))
        (app / 'row.phs').write_text(positive)
        result.append(ctx.execute('layout-restored', profile, mode, app, one_output('854'), reference=reference(ELEMENT / 'run.py')))
    return result, ['The preview driver also checks backing alloca sizes. The installed probes report actual admission '
                    'and warm rollback but do not assert preview alloca spellings.']


HORIZONTAL = {
    'H01': ('integer_enums floating_boolean null_presence scalar_local_writes scalar_payload_enums '
            'owned_strings numeric_payloads nullable_results generalized_results'),
    'H02': ('global_writes record_references inline_structs value_storage value_construction value_copy '
            'value_move record_field_reads scalar_field_writes managed_field_writes carrier_value_arguments '
            'owner_construction owner_formation owner_collection_storage owner_capture_lifetime required_owner_initialization'),
    'H03': 'integer_control void_never generator_finally async_delivery',
}


def horizontal(ctx, row, profile):
    results = []
    script = RELEASE / 'horizontal.php'
    if row != 'H03':
        batch = ctx.current / 'generated-writes'
        batch.mkdir()
        generated, log = ctx.command('original-horizontal-oracle', ['php', script, batch])
        if generated.returncode or generated.stderr:
            return [ctx.case('horizontal-oracle', [profile], None, state='failed', reason=f'Generator failure in {log}')], []
        states, denials = json.loads(generated.stdout)
        if len(states) != 106 or len(denials) != 18:
            raise ValueError('The original horizontal oracle inventory changed')
        if row == 'H04':
            for i, (name, data) in enumerate(denials.items()):
                results.extend(declarative(ctx, profile, f'{i:02d}-{name}', data['source'], data['reject'], reference(script)))
            return results, []
        modes = []
        for i, (label, case) in enumerate(states.items()):
            if label.startswith(row + '.'):
                error = (case['error'] + '\n').encode() if case['error'] else b''
                modes.append((['arg'] * i, int(bool(error)), case['output'].encode(), error))
        for variant in MODES:
            results.append(ctx.execute('generated-write-and-alias-states', profile, variant, batch, modes, reference=reference(script)))
        if row == 'H01':
            peers = RELEASE / 'horizontal_peers.phs'
            results.extend(success(ctx, profile, 'peers', {'main.phs': peers.read_bytes()}, 'Rok', reference(peers)))
    cases = runpy.run_path(str(CAPS / 'run.py'))
    expected_names = {name for family in HORIZONTAL.values() for name in family.split()}
    if expected_names != set(cases['FIXTURE_NAMES']):
        raise ValueError('The original horizontal fixture inventory changed')
    for name in HORIZONTAL[row].split():
        app = ctx.current / name
        app.mkdir()
        cases['stage_fixture'](name, app)
        observations = one_output(cases['SUCCESS_OUTPUT'].get(name, b''))
        observations.extend((['arg'] * i, 1, out, error) for i, out, error in cases['RUNTIME_FAILURES'].get(name, []))
        for mode in MODES:
            results.append(ctx.execute(name, profile, mode, app, observations, reference=reference(RELEASE / 'horizontal.py')))
    extra = []
    if row == 'H03':
        extra.append('Independent hosted wait instrumentation and worker startup/retirement require their staged provider '
                     'or reference setup. The original source fixture is routed without adding SDK modules.')
    return results, extra


def flavor(ctx, row, profile):
    original = standard('cross_source')
    source_unit = {'H05': 'library.cpp', 'H06': 'table.js', 'H07': 'read.py'}[row]
    app = ctx.current / 'cross-flavor'
    original.prepare('cross-flavor', app)
    results = []
    for mode in MODES:
        result = ctx.execute('cross-flavor', profile, mode, app, one_output(original.CASES['cross-flavor'][0]),
                             reference=reference(STANDARD / 'cross_source.py'))
        if result['state'] == 'observed':
            matches = {path: hash_ for path, hash_ in result['artifacts']['llvm_units'].items() if Path(path).name == source_unit}
            if len(matches) != 1:
                result.update(state='failed', reason=f'Expected exactly one LLVM unit for {source_unit}')
            result['flavor_unit'] = matches
        results.append(result)
    return results, []


def differential(ctx, row, profile):
    original = standard('fixture_runtime')
    independent = standard('independent_modules')
    results = []
    for module, name, source, expected in independent.cases():
        info = ctx.stage_reports[profile]['packages'].get(module)
        origin = reference(STANDARD / 'independent_modules.py')
        if not info or 'error' in info:
            results.append(ctx.case(name, [profile], None, state='unavailable', reason=f'Missing or invalid {module} package.',
                                    reference=origin))
            continue
        if callable(expected):
            results.append(ctx.case(name, [profile], None, state='unavailable',
                                    reason='This module probe needs its specialized environment and callback oracle.', reference=origin))
            continue
        files = {'main.phs': source}
        if name == 'sentinels':
            files.update(independent.mysqli.HELPERS)
        manifest = dict(name='app', entry='main.phs', sources=list(files),
                        dependencies={'runtime': {'modules': [module]}})
        app = ctx.app(f'module-{module}-{name}', files, manifest)
        for mode in MODES:
            results.append(ctx.execute(f'{module}.{name}', profile, mode, app, one_output(expected), reference=origin))
    for name in original.CASES:
        app = ctx.current / ('offline-' + name)
        original.prepare(name, app)
        for mode in MODES:
            try:
                program, artifacts = ctx.build(name, profile, mode, app)
            except (OSError, ValueError, KeyError) as error:
                results.append(ctx.case(name, [profile], mode, state='failed', reason=str(error)))
                continue
            driver = TESTS / ('lowered_ir_errors.py' if name in original.ERROR_CASES else 'lowered_ir_collections.py')
            result, log = ctx.command(name + '-original-oracle', [sys.executable, '-Bu', driver, '--case', name,
                                                                 '--check-program', program], cwd=app)
            state = 'observed' if not result.returncode and result.stdout.strip() else 'failed' if result.returncode else 'partial'
            results.append(ctx.case(name, [profile], mode, state=state, log=log, status=result.returncode, artifacts=artifacts,
                                    reference=reference(driver), coverage='Independent original fixture oracle'))
    controls = standard('fixture_controls')
    results.append(ctx.case('native-differential-controls', [profile], None, state='unavailable',
                            reason='The original fixtures require an independently pinned native comparator and per-case traces.',
                            cases=list(controls.CASES), reference=reference(STANDARD / 'fixture_controls.py')))
    for service in ('curl', 'mysqli', 'fcgi'):
        reason = None
        if service not in ctx.args.service:
            reason = 'Local hosted fixture was not requested.'
        elif not ctx.stage_reports[profile]['packages'].get(service, {}).get('publication'):
            reason = 'The Wide package is absent or invalid.'
        elif service == 'mysqli' and not all(shutil.which(x) for x in ('mariadbd', 'mariadb-install-db', 'mariadb')):
            reason = 'mariadbd, mariadb-install-db and mariadb are required for a disposable database.'
        elif service == 'fcgi' and not shutil.which('cgi-fcgi'):
            reason = 'cgi-fcgi is required for the local FastCGI client.'
        if reason:
            results.append(ctx.case(service, [profile], None, state='unavailable', reason=reason,
                                    reference=reference(STANDARD / 'service_clients.py')))
            continue
        service_driver = standard('service_clients')
        app = ctx.current / service
        service_driver.stage(service, app)
        for mode in MODES:
            try:
                _, artifacts = ctx.build(service, profile, mode, app)
                product = app / 'build' / mode / json.loads((app / 'module.json').read_text())['name']
                service_driver.verify(service, product, ctx.current)
                results.append(ctx.case(service, [profile], mode, state='observed', artifacts=artifacts,
                                        reference=reference(STANDARD / 'service_clients.py'),
                                        hosted='disposable local process, file or Unix-socket fixture'))
            except (AssertionError, OSError, RuntimeError, ValueError, subprocess.SubprocessError) as error:
                results.append(ctx.case(service, [profile], mode, state='failed', reason=repr(error)))
    wide_modules = json.loads((HERE / 'wide_selection/module.json').read_text())['dependencies']['runtime']['modules']
    absent = [name for name in wide_modules if name not in ctx.stage_reports[profile]['packages']
              or 'error' in ctx.stage_reports[profile]['packages'][name]]
    display_reason = 'An explicit X11 display with usable GTK/WebKit is required.' if not ctx.args.display else None
    if ctx.args.display:
        verified, _ = ctx.command('wide-display-preflight', ['xdpyinfo', '-display', ctx.args.display], timeout=10)
        if verified.returncode:
            display_reason = 'The requested display is unavailable or xdpyinfo is missing.'
    if absent or display_reason:
        results.append(ctx.case('wide-desktop-selection', [profile], None, state='unavailable',
                                reason=display_reason or 'The Wide catalog is incomplete.', absent_modules=absent))
    else:
        target = ctx.current / 'wide-selection'
        executed, log = ctx.command('wide-desktop-selection', [sys.executable, '-Bu', HERE / 'wide_selection/check.py',
                                                              ctx.stages[profile], target],
                                    environment={'DISPLAY': ctx.args.display})
        state = 'observed' if executed.returncode == 0 and b'boxed release matched' in executed.stdout else 'failed'
        results.append(ctx.case('wide-desktop-selection', [profile], None, state=state, log=log,
                                coverage='GTK/WebKit initialization and boxed/query/JSON and regex smoke' if state == 'observed' else None,
                                reference='runtime_2/qualification/wide_selection/check.py'))
    return results, ['Wide import and desktop selection do not substitute for the native differential controls.']


ROUTES = {
    'G01': ('Original arity success, layout edits and warm/fresh LLVM equality', arity),
    'G02': ('Original arity, binder, identity and constraint denials and warm recovery', arity),
    'G03': ('Original grouped generic applications and missing generated projection matrix', composition),
    'G04': ('Original capability denial reductions and missing generated negative matrix', composition),
    'G05': ('Ordinary installed detached generic exports and remaining physical export matrix', library),
    'E01': ('Original Element copy, range, list and map groups', element_copy),
    'E02': ('Original buffer/vector/hash unique-owner Element denials', unique_element),
    'E03': ('Installed Core numeric and Core/Wide JSON import controls', imports),
    'E04': ('Original fixed storage boundary, adjacent sizes and cross-unit layout edit', budget),
    'E05': ('Original nested Element groups and staged sparse access witness', element_copy),
    'E06': ('Original physical lifetime sources through a verified detached library', physical),
    'H01': ('Original operator, checked failure, peer evaluation and generated write oracles', horizontal),
    'H02': ('Original alias, ownership, assignment and generated write oracles', horizontal),
    'H03': ('Original control, traversal, transfer and suspension source oracles', horizontal),
    'H04': ('All 18 original horizontal source-denial expectations', horizontal),
    'H05': ('Original C++ flavor unit in the mixed-source installed application', flavor),
    'H06': ('Original JS flavor unit in the mixed-source installed application', flavor),
    'H07': ('Original Python flavor unit in the mixed-source installed application', flavor),
    'P01': ('Original offline module oracles plus explicitly requested hosted fixtures', differential),
}
