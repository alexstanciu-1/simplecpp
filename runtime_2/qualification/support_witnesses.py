"""Installed replay routes for the original v0.2 source and behavior oracles."""

import hashlib
import importlib
import json
import re
from pathlib import Path
import runpy
import shutil
import subprocess
import sys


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


ARITY_APPLICATION_BODIES = {
    'fn_g.Q_3_Six_member_4_last',
    'fn_g.Q_6_Packet_member_5_extra',
    'fn_g.Q_6_Packet_member_5_third',
    'fn_g.Q_6_Packet_member_7_current',
    'fn_g.Q_6_Triple_member_4_last',
    'fn_g.roll',
}
ARITY_HASH_BODIES = {
    'fn_g.Q_11_RuntimeHash_member_11_cache_limit',
    'fn_g.Q_11_RuntimeHash_member_11_put_storage',
    'fn_g.Q_11_RuntimeHash_member_15_remove_position',
    'fn_g.Q_11_RuntimeHash_member_15_reserve_storage',
    'fn_g.Q_11_RuntimeHash_member_2_at',
    'fn_g.Q_11_RuntimeHash_member_3_has',
    'fn_g.Q_11_RuntimeHash_member_3_put',
    'fn_g.Q_11_RuntimeHash_member_4_size',
    'fn_g.Q_11_RuntimeHash_member_6_remove',
    'fn_g.runtime_hash_position',
    'fn_g.runtime_hash_rebuild',
    'fn_g.runtime_hash_vacancy',
}


def arity_bodies(observation, app, variant):
    from support_composition import SHARED_DEFINITION

    if observation['state'] != 'observed':
        return
    generated = app / '.scpp' / variant / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    application_owner = 'app/records.phs'
    hash_owner = 'r2_collections/hash.phs'
    owned = {}
    optimizer = {}
    concrete = []
    unexpected_hash_references = []
    for source in observation['artifacts']['llvm_units']:
        unit = (generated / manifest['sources'][source]).read_text()
        for linkage, symbol, _ in SHARED_DEFINITION.findall(unit):
            definitions = optimizer if 'available_externally' in linkage.split() else owned
            definitions.setdefault(symbol, []).append(source)
        concrete.extend(re.findall(r'^define [^\n@]*@(fn_\w+_internal_7_generic_internal_\w+)\(', unit, re.M))
        if source != hash_owner and any(f'@{symbol}(' in unit for symbol in ARITY_HASH_BODIES):
            unexpected_hash_references.append(source)

    expected_application = {symbol: [application_owner] for symbol in ARITY_APPLICATION_BODIES}
    expected_hash = {symbol: [hash_owner] for symbol in ARITY_HASH_BODIES}
    application = {symbol: owners for symbol, owners in owned.items() if symbol not in ARITY_HASH_BODIES}
    provider = {symbol: owners for symbol, owners in owned.items() if symbol in ARITY_HASH_BODIES}
    observation.update(shared_bodies=sorted(application), shared_body_owners=application,
                       provider_shared_body_owners=provider, optimizer_body_sources=optimizer,
                       concrete_bodies=sorted(concrete), unexpected_hash_references=unexpected_hash_references)
    # The weak identity source can request hash plans while preparing this app.
    # An unused provider may be absent, or retain its own complete known set.
    if application != expected_application or concrete:
        observation.update(state='failed', reason='Expected six exact record-unit shared bodies and no concrete generic definitions')
    elif provider not in ({}, expected_hash) or unexpected_hash_references:
        observation.update(state='failed', reason='Unexpected arity collection definitions, owners or provider references')
    elif any(symbol not in owned or len(sources) != len(set(sources))
             or any(source in owned[symbol] for source in sources) for symbol, sources in optimizer.items()):
        observation.update(state='failed', reason='A shared optimizer copy lacks an independent owner or appears more than once')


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
        arity_bodies(original, app, variant)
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
            arity_bodies(warm, app, variant)
            arity_bodies(clean, fresh, variant)
            results.extend((warm, clean))
            if warm['state'] == clean['state'] == 'observed':
                units = warm['artifacts']['llvm_units']
                same = units == clean['artifacts']['llvm_units']
                caller_unchanged = units['app/main.phs'] == original['artifacts']['llvm_units']['app/main.phs']
                restored = label == 'restored'
                results.append(ctx.case(label + '-llvm-equivalence', [profile], variant,
                                        state='observed' if same and caller_unchanged == restored else 'failed',
                                        retained_and_fresh_llvm_equal=same, caller_matches_original=caller_unchanged))
        if kept:
            (app / 'records.phs').write_text(revisions[0][1])
            (app / 'main.phs').write_text(revisions[0][2])
            recovered = ctx.execute('restored-after-denials', profile, variant, app, expected, reference=reference(script))
            arity_bodies(recovered, app, variant)
            if recovered['state'] == 'observed':
                rebuilt = recovered['artifacts']
                previous = original['artifacts']
                same = rebuilt['executable'] == previous['executable']
                same_llvm = rebuilt['llvm_units'] == previous['llvm_units']
                recovered.update(retained_executable_equal=same, retained_llvm_equal=same_llvm)
                if not (same and same_llvm):
                    recovered['state'] = 'failed'
            results.append(recovered)
    return results, []


def composition(ctx, row, profile):
    from support_composition import replay_matrix
    return replay_matrix(ctx, row, profile)


def generic_exports(ctx, label, profile):
    return ctx.driver(label, profile, 'installed_generic_exports.py',
                      coverage=['source library and detached leaf/relay in Debug and Release',
                                'verified generation and archive pins', 'checked Integer denial and warm conflict recovery',
                                'selected nullable Exception and text-hash ownership', 'LLVM manifests and native dependency audit'],
                      variants=MODES)


def library(ctx, row, profile):
    script = RELEASE / 'physical.py'
    publication, package = publish_physical_exports(ctx, profile, runpy.run_path(str(script))['LIBRARY'])
    results = [publication, generic_exports(ctx, 'detached-generic-exports', profile)]
    if package is None:
        return results, []

    pin, archives, functions = package
    symbols = physical_export_symbols(functions)
    expected_calls = dict.fromkeys(symbols, 1) | {'plus_ten': 2}
    status, log, counts = export_definition_counts(ctx, 'physical-export-definitions', archives, symbols)
    publication.update(archive_definition_counts=counts, archive_definition_log=log)
    if status or set(counts.values()) != {1}:
        publication.update(state='failed', reason='Expected one archive definition of every physical export.')
        return results, []

    manifest = dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'],
                    dependencies={'support': {'path': '../support'}, 'runtime': {'modules': ['numeric']}})
    caller = HERE / 'physical_export_consumer.phs'
    app = ctx.app('physical-export-consumer', {'main.phs': caller.read_bytes()}, manifest)
    denied = ctx.app('physical-export-integer-denial', {'main.phs': 'return plus_ten<string>("wrong");\n'}, manifest)
    for mode in MODES:
        record = ctx.execute('physical-export-consumer', profile, mode, app,
                             one_output(b'17|managed text beyond the inline capacity\0old|255|-118'),
                             reference=reference(caller))
        record['detached_package'] = pin
        if record['state'] == 'observed':
            evidence = record['artifacts']
            status, log, linked = export_definition_counts(ctx, 'physical-export-linked-symbols',
                                                            [evidence['executable_path']], symbols)
            generated = app / '.scpp' / mode / 'compiler/generated'
            bundle = json.loads((generated / 'llvm-manifest.json').read_bytes())
            ir = (generated / bundle['sources']['app/main.phs']).read_text()
            calls = {name: len(re.findall(r'\bcall i64 @' + re.escape(symbol) + r'\(', ir))
                     for name, symbol in symbols.items()}
            caller_bodies = re.findall(r'^define [^\n]*@(fn_g\.[^\s(]+|scpp_g_\w+|fn_Q_\w*generic_internal_\w+)\(', ir, re.M)
            record.update(archive_definition_counts=linked, archive_definition_log=log,
                          direct_export_calls=calls, caller_generic_bodies=caller_bodies)
            pinned = all(bundle['link_inputs'].count(path) == 1 for path in archives)
            if status or set(linked.values()) != {1} or not pinned:
                record.update(state='failed', reason='The program did not link each required detached export once.')
            elif calls != expected_calls or caller_bodies:
                record.update(state='failed', reason='Expected direct calls to the archive without caller-owned generic implementations.')
        results.append(record)
        results.append(ctx.reject('physical-export-integer-denial', profile, mode, denied,
                                  'must satisfy Integer', reference=reference(script)))
    return results, []


def publish_physical_exports(ctx, profile, source):
    script = RELEASE / 'physical.py'
    owner = ctx.app('source-library', {'ops.phs': source}, dict(name='support', kind='library', sources=['ops.phs']))
    published, log = ctx.compile('physical-library-publish', profile, 'debug', owner)
    publication = ctx.case('physical-library-publish', [profile], 'debug', state='observed', log=log,
                           reference=reference(script), producer_source_sha256=hashlib.sha256(source.encode()).hexdigest())
    if published.returncode or published.stderr or len(published.stdout.splitlines()) != 1:
        publication.update(state='failed', reason=published.stderr.decode(errors='replace')[:350])
        return publication, None
    package = ctx.current / 'support'
    shutil.copytree(Path(published.stdout.decode().strip()), package)
    owner.rename(ctx.current / 'retired-library-source')
    pin = json.loads((package / 'module.json').read_text())['publication']
    interface = (package / pin / 'interface.json').read_bytes()
    if hashlib.sha256(interface).hexdigest() != pin or list(package.rglob('*.phs')):
        raise ValueError('The physical library was not detached with a verified publication pin')
    contract = json.loads(interface)
    archives = {str(package / pin / (digest + '.a')): digest for digest in contract['archives']}
    if not archives or any(hashlib.sha256(Path(path).read_bytes()).hexdigest() != digest for path, digest in archives.items()):
        raise ValueError('The detached physical export archive differs from its pinned digest')
    functions = contract['functions']
    if set(functions) != {'keep', 'select_middle', 'deep_copy', 'copy_ref', 'plus_ten'}:
        raise ValueError('The physical library changed its exports')
    publication.update(detached_package=pin, archives=archives, exports=functions)
    return publication, (pin, archives, functions)


def physical_export_symbols(functions):
    expected = {
        'copy_ref': (['Element'], ['readonly_reference'], 0),
        'deep_copy': (['Element'], ['value'], 0),
        'keep': (['Element'], ['value'], 0),
        'plus_ten': (['Integer'], ['value'], 0),
        'select_middle': (['Element'] * 3, ['value'] * 3, 1),
    }
    symbols = {}
    for name, (constraints, modes, result) in expected.items():
        signature = functions[name]['generic']
        abi = functions[name]['abi']
        operands = [(operand['mode'], operand['binder']) for operand in signature['parameters']]
        if ([binder['constraint'] for binder in signature['binders']] != constraints
            or operands != list(zip(modes, range(len(modes))))
            or signature['result'] != result or abi['projections'] != [[result, 'element']]
            or abi['needs'] != [result] or abi['storage_only'] != (name != 'plus_ten')
            or (abi['version'], abi['return'], abi['destination']) != (2, 'tagged-i64', 'fresh-trailing-pointer')):
            raise ValueError(f'The detached physical export {name} has a different signature')
        symbols[name] = abi['symbol']
    if len(set(symbols.values())) != len(expected):
        raise ValueError('Detached physical exports do not have distinct symbols')
    return symbols


def export_definition_counts(ctx, label, artifacts, symbols):
    nm, log = ctx.command(label, ['nm', '--defined-only', *artifacts])
    definitions = nm.stdout.decode().split()
    return nm.returncode, log, {key: definitions.count(symbol) for key, symbol in symbols.items()}


def physical_projections(app, mode, artifacts):
    from support_composition import inspect_llvm

    shared, _ = inspect_llvm(app, mode, artifacts)
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    body = (generated / manifest['sources'][manifest['entry']]).read_text()
    concrete = re.findall(r'^define .*@fn_Q_\w*generic_internal_\d+_(\w+?)_internal_', body, re.M)
    return dict(shared=sorted(shared), concrete=concrete)


def physical(ctx, row, profile):
    script = RELEASE / 'physical.py'
    data = runpy.run_path(str(script))
    publication, package = publish_physical_exports(ctx, profile, data['LIBRARY'])
    if package is None:
        return [publication], []
    pin, archives, functions = package
    symbols = {name: fn['abi']['symbol'] for name, fn in functions.items()}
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
                status, log, counts = export_definition_counts(ctx, name + '-archive-definitions',
                                                                [evidence['executable_path']],
                                                                {key: symbols[key] for key in imports_})
                record.update(archive_definition_counts=counts, archive_definition_log=log, local_oracle=list(locals_))
                if status or set(counts.values()) != {1} or not set(archives) <= evidence['link_archives'].keys():
                    record.update(state='failed', reason='The program did not link each required detached export once.')
                projections = physical_projections(app, mode, evidence)
                expected = dict(shared=sorted('fn_g.' + name for name in locals_),
                                concrete=['exchange'] if name == 'physical_replace' else [])
                record.update(physical_projections=projections, expected_physical_projections=expected)
                if projections != expected:
                    record.update(state='failed', reason='The program differs from the original shared and concrete body inventory.')
            result.append(record)
    return result, ['The original physical clients require instrumented caller and provider evidence in both modes.']


def element_key_and_access(ctx, profile):
    observations = []
    for name in ('sharing', 'owned'):
        source = RELEASE / (name + '.phs')
        files = {'main.phs': source.read_text()}
        expectations = one_output('passed')
        if name == 'owned':
            definitions, entry, main = files['main.phs'].partition('function check():void')
            if not entry:
                raise ValueError('The split point in the original nested Element fixture changed')
            files = {'main.phs': entry + main, 'ops.phs': definitions}
            expectations.append((['bounds'], 1, b'', b'sequence_index_out_of_range\n'))
        manifest = dict(name='element-' + name, entry='main.phs', general_api=True, sources=list(files))
        app = ctx.app('element-' + name, files, manifest)
        observations.extend(ctx.execute('element-' + name, profile, mode, app, expectations,
                                        reference=reference(source)) for mode in MODES)

    identity = """class Identity {public int $n;}
$key = new Identity();
$alias = $key;
$other = new Identity();
$inner vector<int> = [17];
$values hash<vector<int>,Identity> = [];
$values[$key] = $inner;
$key->n = 9;
$inner[0] = 88;
if (isset($values[$other]) || !isset($values[$alias])) {return 1;}
echo $values[$alias][0];
"""
    observations.extend(success(ctx, profile, 'nested-owner-key', {'main.phs': identity}, '17',
                                reference(CAPS / 'unified_collections/main.phs')))

    original = reference(STANDARD / 'run.py')
    for name, code, pattern, origin in [
        ('key-policy-float', '$bad hash<int,float> = [];', 'must satisfy HashKey: float64', original),
        ('key-policy-unbound',
         'function deny<V,K>(const vector<hash<V,K>> &$rows, K $key):V {return $rows[0][$key];}',
         'must satisfy HashKey: K', reference(RELEASE / 'owned.phs')),
        ('key-type-read', '$h hash<int,int> = []; echo $h[1.5];', 'Hash key requires int64', original),
        ('key-type-write', '$h hash<int,int> = []; $h[1.5]=7;', 'Hash key requires int64', original),
        ('key-type-presence', '$h hash<int,int> = []; echo isset($h[1.5]);', 'Hash key requires int64', original),
        ('key-type-coalesce', '$h hash<int,int> = []; echo $h[1.5] ?? 2;', 'Hash key requires int64', original),
        ('readonly-vector-write', 'function deny(const vector<int> &$x):void {$x[]=1;}',
         'Cannot write through read-only reference: x', original),
        ('readonly-hash-write', 'function deny(const hash<int,string> &$x):void {$x["k"]=1;}',
         'Cannot write through read-only reference: x', original),
        ('readonly-nested-write', 'function deny(const vector<hash<vector<int>,string>> &$rows):void '
         '{$rows[0]["k"][0]=1;}', 'Cannot write through read-only reference: rows',
         reference(RELEASE / 'sharing.phs')),
        ('private-vector-slot', '$v vector<int> = []; $v->items->clear();',
         'Cannot access private field .*::items', original),
        ('private-sparse-buffer', '$bad sparse_buffer<int>;', 'Type does not accept arguments: sparse_buffer',
         reference(CAPS / 'rt2/installed.py')),
    ]:
        observations.extend(declarative(ctx, profile, name, code, pattern, origin, regex=name == 'private-vector-slot'))
    return observations


ELEMENT_GROUPS = ('identity', 'nullable', 'nested', 'managed', 'deep', 'siblings', 'documents', 'retirement',
                  'callable', 'enums', 'exceptions', 'budget', 'fixed')


def element_copy(ctx, row, profile):
    groups = ELEMENT_GROUPS if row == 'E01' else ('nested', 'identity', 'deep', 'siblings')
    special = {'enums': '[D]enums', 'siblings': 'D2P2D1P1|D2P2D1P1!', 'retirement': '12|12|12|21|[3]4432',
               'exceptions': '[D][D!', 'callable': '[D12]'}
    observations = []
    for name in groups:
        source = ELEMENT / (name + '.phs')
        app = ctx.app(name, {'main.phs': source.read_bytes()},
                      dict(name='app', entry='main.phs', general_api=True, sources=['main.phs']))
        for mode in MODES:
            observations.append(ctx.execute(name, profile, mode, app, one_output(special.get(name, name)),
                                            reference=reference(source)))
    if row == 'E01':
        return observations, ['The installed E01 provider, warm edits and instrumented lifetime receipt is required '
                              'to qualify this row. Select --e01-lifecycle-work to produce it.']
    observations.extend(element_key_and_access(ctx, profile))
    sparse = ctx.stage_reports[profile]['packages'].get('sparse-cursor', {})
    if sparse.get('source'):
        client = CAPS / 'rt2/client.inc'
        _, start, rest = client.read_text().partition('$strings SparseProbe<string,string>;')
        body, end, _ = rest.partition('$permuted SparseProbe<int,int>;')
        if not start or not end:
            raise ValueError('The original managed sparse direct-method fixture changed')
        manifest = dict(name='sparse-text', entry='main.phs', general_api=True, sources=['main.phs'],
                        dependencies={'runtime': {'modules': ['numeric', 'sparse-cursor']}})
        observations.extend(success(ctx, profile, 'sparse-text-direct', {'main.phs': start + body + 'echo "verified";\n'},
                                    'verified', reference(client), manifest=manifest))
        exercise = CAPS / 'rt2/exercise.inc'
        original = {'main.phs': 'if (exercise(17)!==42) {return 1;}\necho "verified";\n',
                    'exercise.phs': exercise.read_bytes()}
        field_manifest = manifest | {'name': 'sparse-mixed-field', 'sources': list(original)}
        observations.extend(success(ctx, profile, 'sparse-mixed-field', original, 'verified',
                                    reference(exercise), manifest=field_manifest))
        sanitizer = ('--sanitize',) if ctx.args.sanitize else ()
        observations.append(ctx.driver('checked-sparse-traversal', profile, 'sparse/check_synchronous.py', sanitizer,
                                       coverage=['selected checked sparse integer-pair traversal',
                                                 'pinned source verification, bounds and warm/fresh recovery'],
                                       variants=MODES, private_copy=True,
                                       sanitizer='address/undefined on the driver-built allocation probe, leak sanitizer disabled' if sanitizer else None))
        observations.append(ctx.driver('detached-sparse-integer-pair', profile, 'sparse/check_archive.py', sanitizer,
                                       coverage=['ordinary installed archive selection with provider sources removed',
                                                 'checked integer-pair traversal, managed-shape rejection and receipt rollback'],
                                       variants=MODES,
                                       sanitizer='address/undefined on the driver-built allocation probe, leak sanitizer disabled' if sanitizer else None))
    else:
        observations.append(ctx.case('checked-sparse-traversal', [profile], None, state='unavailable',
                                     reason='This source-provider witness requires the checked sparse source receipt. '
                                            'An independently published archive needs its own archive witness.'))
    return observations, []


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
    app = ctx.app('original-budget-controls', {'main.phs': checked})
    expected_owners = (2048, 2048, 2048, 1024, 2048, 2024, 1032, 128, 144, 2048)
    for mode in MODES:
        observation = ctx.execute('original-budget-controls', profile, mode, app, one_output('budget'),
                                  reference=reference(original))
        if observation['state'] == 'observed':
            generated = app / '.scpp' / mode / 'compiler/generated'
            manifest = json.loads((generated / 'llvm-manifest.json').read_text())
            unit = (generated / manifest['sources'][manifest['entry']]).read_text()
            main = unit.split('define i32 @main(', 1)[1].split('\n}', 1)[0]
            sizes = [8 * int(width) for width in re.findall(r'alloca \[(\d+) x i64\]', main)]
            observation['expected_owner_bytes'] = expected_owners
            observation['observed_alloca_bytes'] = sizes
            if any(sizes.count(size) < expected_owners.count(size) for size in set(expected_owners)):
                observation.update(state='failed', reason='Incorrect physical sizes in the original inline owner fixture')
        result.append(observation)
    absent = ctx.app('missing-buffer-text', {'main.phs': '$b buffer<?string,128>; $none ?string=null; '
                                            '$b->construct_next($none); $s string=$b->read_initialized(0); echo $s; return 0;'})
    for mode in MODES:
        result.append(ctx.execute('missing-buffer-text', profile, mode, absent, [([], 1, b'', b'carrier_no_value\n')],
                                  reference=reference(ELEMENT / 'run.py')))
    text_field = 'struct TextField {public ?string $value;}'
    record_buffer = '''
    $row TextField;
    $row->value = "payload with a counted\\0byte and independent allocation";
    $rows buffer<TextField,85>;
    $rows->construct_next($row);
    $row->value = null;
    $rows->construct_next($row);
    $rows->grow_to(86);
    $before = $rows->read_initialized(0);
    $after = $rows->read_initialized(1);
    $rows->clear();
    if ($before->value !== "payload with a counted\\0byte and independent allocation" || $after->value !== null) {return 1;}
    echo "record";
    '''
    result.extend(success(ctx, profile, 'inline-record-with-nullable-text',
                          {'main.phs': record_buffer, 'row.phs': text_field}, 'record', reference(original)))
    oversized = text_field + ' $bad buffer<TextField,86>;'
    result.extend(declarative(ctx, profile, 'oversized-record-with-nullable-text', oversized,
                              'exceeds local storage budget', reference(original)))
    # Runtime 2's exact-root Exception field uses an eight-byte control slot.
    for i, element in enumerate(('mixed,86', 'dynamic,86,64', 'BoxedRow,86', 'Problem,256', 'Padded,86',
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
    return result, []


HORIZONTAL = {
    'H01': ('integer_enums floating_boolean null_presence scalar_local_writes scalar_payload_enums '
            'owned_strings numeric_payloads nullable_results generalized_results'),
    'H02': ('global_writes record_references inline_structs value_storage value_construction value_copy '
            'value_move record_field_reads scalar_field_writes managed_field_writes carrier_value_arguments '
            'owner_construction owner_formation owner_collection_storage owner_capture_lifetime required_owner_initialization'),
    'H03': 'integer_control void_never generator_finally async_delivery',
}

# These original native drivers assert zero status and both empty streams on
# their silent success routes. The fixture bodies return a failure status on a
# violated source check, or throw if a required assertion fails.
HORIZONTAL_STATUS_ORACLES = {
    'integer_enums', 'floating_boolean', 'scalar_local_writes', 'scalar_payload_enums',
    'scalar_field_writes', 'owner_collection_storage',
    'integer_control', 'void_never',
}


def horizontal_observations(name, cases):
    observations = one_output(cases['SUCCESS_OUTPUT'].get(name, b''))
    approved_diagnostic = None
    for count, output, error in cases['RUNTIME_FAILURES'].get(name, []):
        if name == 'owner_formation' and (count, output, error) == (3, b'ADD', b'std::exception\n'):
            # Alpha keeps the cleanup trace and the Runtime 2 empty-callable diagnostic.
            approved_diagnostic = {'args': ['arg'] * count, 'preview': 'std::exception', 'runtime2': 'empty_owner'}
            error = b'empty_owner\n'
        observations.append((['arg'] * count, 1, output, error))
    return observations, approved_diagnostic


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
            source = '''function age(int $mode):FAMILY<?int> {
    if ($mode < 0) return false_sentinel;
    if ($mode === 0) return null;
    return $mode - 1;
}
echo is_success(age(-1)), "|", is_success(age(0)), "|", is_success(age(1)),
     "|", age(0) === null, "|", age(1) === 0;
'''
            for family in ('result_or_false', 'result_or_bool'):
                results.extend(success(ctx, profile, f'{family}-nullable-int-return',
                                       {'main.phs': source.replace('FAMILY', family)}, 'false|true|true|true|true',
                                       'specs/carrier_slice.md'))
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
        observations, approved_diagnostic = horizontal_observations(name, cases)
        exit_status_oracle = name in HORIZONTAL_STATUS_ORACLES
        for mode in MODES:
            result = ctx.execute(name, profile, mode, app, observations, reference=reference(RELEASE / 'horizontal.py'),
                                 exit_status_oracle=exit_status_oracle)
            if approved_diagnostic is not None:
                result['approved_diagnostic'] = approved_diagnostic
            results.append(result)
    if row == 'H03':
        lifecycle, gaps = ctx.h03_lifecycle(profile)
        return results + lifecycle, gaps
    return results, []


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


def independent_modules(ctx, profile):
    import p01_differential

    independent = standard('independent_modules')
    results = []
    for module, name, source, expected in (() if ctx.args.p01_case else independent.cases()):
        info = ctx.stage_reports[profile]['packages'].get(module)
        origin = reference(STANDARD / 'independent_modules.py')
        if not info or 'error' in info:
            results.append(ctx.case(name, [profile], None, state='unavailable', reason=f'Missing or invalid {module} package.',
                                    reference=origin))
            continue
        if module == 'process' and name == 'fragments':
            worker = 'compiler/host/fragment_worker.php'
            source = source.replace(str(ROOT / worker), str(ctx.stages[profile] / worker))
        files = {'main.phs': source}
        if name == 'sentinels':
            files.update(independent.mysqli.HELPERS)
        # The original independent module client enables General API for all its probes.
        manifest = dict(name='app', entry='main.phs', general_api=True, sources=list(files),
                        dependencies={'runtime': {'modules': [module]}})
        app = ctx.app(f'module-{module}-{name}', files, manifest)
        label = f'{module}.{name}'
        for mode in MODES:
            if not callable(expected):
                results.append(ctx.execute(label, profile, mode, app, one_output(expected), reference=origin,
                                           exit_status_oracle=expected == ''))
                continue
            try:
                program, artifacts = ctx.build(label, profile, mode, app)
                trial = app / f'oracle-{mode}'
                observed, log = ctx.command(label + '-original-oracle', p01_differential.observe_module_command(
                    label, program, trial), cwd=app)
                results.append(ctx.case(label, [profile], mode, state='observed' if observed.returncode == 0 else 'failed',
                                        oracle_status=observed.returncode, log=log, artifacts=artifacts, reference=origin,
                                        traces=p01_differential.read_trace(trial / 'trace.json')))
            except (OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
                results.append(ctx.case(label, [profile], mode, state='failed', reason=str(error), reference=origin))
    return results


def differential(ctx, row, profile):
    import p01_differential

    results = independent_modules(ctx, profile)
    results.extend(p01_differential.offline(ctx, profile))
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
                product, artifacts = ctx.build(service, profile, mode, app)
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
    gaps = []
    if ctx.args.p01_case:
        gaps.append('This focused replay does not cover the full offline inventory or the supplemental module probes.')
    if any(result.get('outcome') == 'native-reference-required' for result in results):
        gaps.append('Unpaired offline controls need an independently pinned preview capture.')
    return results, gaps


ROUTES = {
    'G01': ('Original arity success, layout edits and warm/fresh LLVM equality', arity),
    'G02': ('Original arity, binder, identity and constraint denials and warm recovery', arity),
    'G03': ('Original generated positive cases and installed shared projection evidence', composition),
    'G04': ('Original generated invalid promises with positive controls', composition),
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
    'H04': ('All 18 original horizontal source denials and valid nullable sentinel returns', horizontal),
    'H05': ('Original C++ flavor unit in the mixed-source installed application', flavor),
    'H06': ('Original JS flavor unit in the mixed-source installed application', flavor),
    'H07': ('Original Python flavor unit in the mixed-source installed application', flavor),
    'P01': ('Original offline module oracles plus explicitly requested hosted fixtures', differential),
}
