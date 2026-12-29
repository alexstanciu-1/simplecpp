"""Verify installed E01 edits and lifetime controls against a sealed ordinary replay."""

import argparse
import json
import os
from pathlib import Path
import re
import runpy
import shutil
import subprocess
import sys

from e01_provider import code_shape, provider_recovery, source_pins
from rollback import compile_probe, run as run_rollback
from support_replay import (
    FATAL, ROOT, VARIANTS, artifact_record, compiler_inputs, digest, git, member, stage_info, write_json,
)
from support_witnesses import ELEMENT
from switch_rehearsal import snapshot, tree, tree_identity

ORACLE = ELEMENT / 'run.py'
COPY = ROOT / 'runtime_2/qualification/record_vector_copy'
ENV = os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'}
WARM_GROUPS = ('fixed', 'identity', 'retirement', 'budget')


def run(*command):
    return subprocess.run(command, env=ENV, capture_output=True, timeout=30)


def outcome(process):
    return process.returncode, process.stdout, process.stderr


def positive(program, expected):
    actual = run(program)
    if outcome(actual) != (0, expected.encode(), b''):
        raise ValueError(f'Unexpected E01 behavior: {program}: {outcome(actual)!r}')


def read_replay(path, sha, revision, sdk, groups, modes):
    if digest(path) != sha or path.with_suffix('.sha256').read_text().split() != [sha, path.name]:
        raise ValueError('The E01 ordinary replay differs from its final receipt or supplied SHA-256')
    report = json.loads(path.read_bytes())
    if (report['format'] != 'runtime-2-support-replay-v1' or report['revision'] != revision
            or not report['stage_inputs_unchanged'] or sdk != Path(report['sdks']['core']['path']).resolve()):
        raise ValueError('Expected the named revision and unchanged Core SDK from the E01 replay')
    before = stage_info(sdk, 'core', compiler_inputs(revision), git('rev-parse', '--show-object-format'))
    if report['sdks']['core'] != before or any('error' in package for package in before['packages'].values()):
        raise ValueError('The current Core SDK differs from the E01 replay')
    rows = {}
    for item in report['rows']['E01']['observations']:
        key = item['case'], item['variant']
        if key[0] not in groups or key[1] not in modes:
            continue
        if key in rows or item['profiles'] != ['core'] or item['state'] != 'observed':
            raise ValueError(f'Expected an ordinary passing E01 observation: {key}')
        rows[key] = item
    if set(rows) != {(group, mode) for group in groups for mode in modes}:
        raise ValueError('The E01 replay is missing original group/mode observations')
    return report, before, rows


def require_sdk_archives(artifacts, sdk):
    if any(not Path(archive).resolve().is_relative_to(sdk) for archive in artifacts['link_archives']):
        raise ValueError('An E01 archive resolves outside the attested Core SDK')


def ordinary_case(replay, item, source, expected, sdk):
    mode = item['variant']
    recorded = item['artifacts']
    app = member(replay.parent, 'E01/' + source.stem)
    program = Path(recorded['executable_path'])
    if program != (app / '.scpp' / mode / 'compiler' / 'native' / 'llvm-current' / 'program').resolve(strict=True):
        raise ValueError(f'Unexpected E01 executable path for {source.stem} ({mode})')
    [trace] = item['observations']
    if (trace['state'] != 'observed' or trace['args'] or trace['expected'] !=
            dict(status=0, stdout_hex=expected.encode().hex(), stderr_hex='')):
        raise ValueError(f'Unexpected original E01 oracle for {source.stem} ({mode})')
    if (app / 'main.phs').read_bytes() != source.read_bytes() or artifact_record(app, program, mode) != recorded:
        raise ValueError(f'E01 ordinary artifacts differ from the sealed replay: {source.stem} ({mode})')
    require_sdk_archives(recorded, sdk)
    positive(program, expected)
    return app


class InstalledEdits:
    """Adapt the original Preview edit driver to ordinary installed LLVM 2 products."""

    target = 'llvm'

    def __init__(self, sdk, work, mode):
        self.sdk = sdk
        self.work = work
        self.mode = self.name = mode
        self.app = work / 'inputs'
        self.app.mkdir(parents=True)
        self.events = []
        self.prior = {}

    def prepare(self, source, helpers):
        wanted = {'main.phs': source, **dict(helpers)}
        for path in self.app.glob('*.phs'):
            if path.name not in wanted:
                path.unlink()
        for name, code in wanted.items():
            path = self.app / name
            if not path.exists() or path.read_text() != code:
                path.write_text(code)
        return wanted

    def build(self, label, source, helpers=(), error=None):
        staged = self.prepare(source, helpers)
        out = self.work / label
        app = out / 'app'
        app.mkdir(parents=True, exist_ok=True)
        executable = app / 'build' / self.mode / 'app'
        before = snapshot(app, self.mode) if executable.exists() else None
        for path in app.glob('*.phs'):
            if path.name not in staged:
                path.unlink()
        for name, code in staged.items():
            path = app / name
            if not path.exists() or path.read_text() != code:
                path.write_text(code)
        manifest = app / 'module.json'
        wanted = dict(name='app', entry='main.phs', general_api=True, sources=list(staged))
        if not manifest.exists() or json.loads(manifest.read_bytes()) != wanted:
            write_json(manifest, wanted)
        process = run(self.sdk/'scpp', 'build', *VARIANTS[self.mode], app)
        event = dict(label=label, inputs={name: digest(app/name) for name in staged}, status=process.returncode)
        self.events.append(event)
        if error is not None:
            self.denial(app, process, event, source, error, before)
            return out, {}, None
        if process.returncode or process.stderr or Path(os.fsdecode(process.stdout.strip())) != executable:
            raise ValueError(f'E01 edit failed to build: {label}: {outcome(process)!r}')
        after = snapshot(app, self.mode)
        artifacts = artifact_record(app, executable, self.mode)
        require_sdk_archives(artifacts, self.sdk)
        event.update(artifacts=artifacts, warm_unchanged=before == after)
        native = app / '.scpp' / self.mode / 'compiler/native'
        objects = json.loads((native/'llvm-current/build.json').read_bytes())['objects']
        if any(digest(member(native, name)) != sha for name, sha in objects.items()):
            raise ValueError('Native object differs from the active installed build receipt')
        key = tuple(event['inputs'].items())
        current = artifacts | {'objects': sorted(objects.values())}
        if label.startswith(('clean', 'fixed-clean', 'recovered-clean', 'budget-clean')):
            original = self.prior[key]
            compared = ('llvm_units', 'link_archives', 'needed', 'objects', 'executable')
            event['warm_fresh'] = {field: original[field] == current[field] for field in compared}
            if not all(event['warm_fresh'].values()):
                raise ValueError(f'Warm and fresh E01 artifacts differ: {event["warm_fresh"]}')
        else:
            self.prior[key] = current
        (out/'bin').mkdir(exist_ok=True)
        entry = out/'bin/program'
        entry.unlink(missing_ok=True)
        entry.symlink_to(executable)
        gen = out/'gen'
        gen.unlink(missing_ok=True)
        gen.symlink_to(app/'.scpp'/self.mode/'compiler/generated')
        unchanged = before == after
        return out, {'rebuilt': [] if unchanged else [label], 'native': {'linked': not unchanged}}, None

    def denial(self, app, process, event, source, error, before):
        primary = process.stderr.splitlines()[:1]
        matches = len(primary) == 1 and re.search(error.encode(), primary[0]) is not None
        equivalent = (len(primary) == 1 and error == 'must satisfy Element'
                      and ('vector<unique<Token>>' in source or 'hash<unique<Token>,int>' in source)
                      and b'Generic record argument must satisfy implicit Element: unique<Token> (Element requires Copyable)' in primary[0])
        unchanged = snapshot(app, self.mode) == before if before else None
        unpublished = not any((app/'.scpp'/self.mode/'compiler/native/llvm-generations').glob('*/program'))
        event.update(diagnostic=process.stderr.decode(), expected=error, original_match=matches,
                     wording_difference=equivalent and not matches, warm_unchanged=unchanged, no_product=unpublished)
        if (process.returncode != 1 or process.stdout or not primary or FATAL.search(process.stderr)
                or not re.match(rb'^.+\.phs:\d+:\d+: ', primary[0]) or not (matches or equivalent)
                or (not unchanged if before else not unpublished)):
            raise ValueError(f'Unexpected E01 edit denial: {event}')

    def check(self, label, source, expected):
        built = self.build(label, source)
        positive(built[0]/'bin/program', expected)
        self.events[-1]['stdout'] = expected
        return built


def budget_edits(client):
    """Use the original cross-unit edit with Runtime 2's independent width oracle."""
    main = '$rows buffer<Row,85>; $v vector<int> = []; $v[]=4; echo $rows->capacity(),$v[0]; return 0;'
    good = [('row.phs', 'struct Row {public mixed $data; }')]
    wide = [('row.phs', 'struct Row {public mixed $data; public int $more; }')]
    first, _, _ = client.build('budget-edit', main, good)
    positive(first/'bin/program', '854')
    client.build('budget-edit', main, wide, error='Inline buffer exceeds local storage budget')
    client.build('budget-denied-fresh', main, wide, error='Inline buffer exceeds local storage budget')
    positive(first/'bin/program', '854')
    restored, _, _ = client.build('budget-edit', main, good)
    fresh, _, _ = client.build('budget-clean', main, good)
    for result in (restored, fresh):
        positive(result/'bin/program', '854')


def warm_edits(sdk, mode, work, group, original):
    client = InstalledEdits(sdk, work, mode)
    result = dict(state='observed', events=client.events)
    original['SDK']['execute'] = positive
    try:
        if group == 'budget':
            budget_edits(client)
        elif group == 'identity':
            source = (ELEMENT/'identity.phs').read_text()
            client.check('identity', source, 'identity')
            original['identity_edits'](client, source)
        else:
            original[group+'_edits'](client)
        accepted = [item for item in client.events if item['label'] == client.events[0]['label'] and 'artifacts' in item]
        before, restored = (item['artifacts'] for item in (accepted[0],accepted[-1]))
        compared = ('llvm_units', 'link_archives', 'needed', 'executable')
        result['restore_equal'] = {field: before[field] == restored[field] for field in compared}
        if not all(result['restore_equal'].values()):
            raise ValueError(f'Restored {group} artifacts differ from original')
    except (OSError,ValueError,AssertionError,subprocess.SubprocessError) as error:
        result.update(state='failed', reason=repr(error))
    return result


def instrument(app, mode, artifacts, work, expected, *, leak_check, sample, tail=None,
               status=0, diagnostic=b''):
    generated = app/'.scpp'/mode/'compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    (work/'gen').mkdir(parents=True)
    for origin, filename in manifest['sources'].items():
        source = member(generated, filename)
        if digest(source) != artifacts['llvm_units'][origin]:
            raise ValueError(f'An ordinary LLVM unit changed before instrumentation: {origin}')
        verified = run('opt-18', '-passes=verify', '-disable-output', source)
        if verified.returncode:
            raise ValueError(verified.stderr.decode())
        shutil.copyfile(source, work/'gen'/filename)
    evidence = dict(ordinary_artifacts=artifacts, link_inputs=manifest['link_inputs'],
                    sanitizers=['address', 'undefined'], leak_check=leak_check, state='failed')

    env = ENV | {'ASAN_OPTIONS': f'halt_on_error=1:detect_leaks={int(leak_check)}',
                 'UBSAN_OPTIONS': 'halt_on_error=1:print_stacktrace=1'}
    try:
        program = compile_probe(work, work, True, after_globals=True, link_inputs=manifest['link_inputs'])
        evidence.update(executable=digest(program), counter_ir=digest(work/'probe.ll'),
                        instrumented_units={name: digest(work/filename) for name, filename in manifest['sources'].items()})
        calls, stdout = run_rollback(program, 0, env, status=status, diagnostic=diagnostic)
        if stdout != expected or calls < 0 or (tail is not None and calls < 2):
            raise ValueError('Instrumented E01 success differs from the sealed ordinary behavior')
        trials = range(1, calls + 1)
        if calls and sample and tail is None:
            trials = sorted({1, max(1, calls//2), calls})
        denials = []
        evidence.update(allocations=calls, sampled=sample and tail is None, denials=denials)
        for ordinal in trials:
            reached, trace = run_rollback(program, ordinal, env)
            if tail is not None and (reached != ordinal or (ordinal >= calls - 1 and trace != tail)):
                raise ValueError(f'Unexpected E01 allocation rollback at ordinal {ordinal}: {reached}, {trace!r}')
            denials.append(dict(ordinal=ordinal, observed=reached, stdout_hex=trace.hex(), outstanding=0))
        evidence['state'] = 'observed'
    except (OSError, ValueError, AssertionError, subprocess.SubprocessError) as error:
        if leak_check and 'LeakSanitizer' in repr(error) and 'ptrace' in repr(error):
            evidence.update(state='leak-check-unavailable', reason=repr(error))
        else:
            evidence.update(reason=repr(error))
    return evidence


def targeted_copy(sdk, mode, work, *, leak_check):
    # Reuse the established destination-rollback oracle and exact original source.
    oracle = runpy.run_path(str(COPY/'assignment_check.py'))
    app = work/'app'
    app.mkdir(parents=True)
    (app/'main.phs').write_bytes((COPY/'assignment.phs').read_bytes())
    write_json(app/'module.json', dict(name='app', entry='main.phs', general_api=True, sources=['main.phs']))
    built = run(sdk/'scpp', 'build', *VARIANTS[mode], app)
    if built.returncode or built.stderr:
        raise ValueError(f'E01 transactional vector copy failed to build: {outcome(built)!r}')
    program = Path(os.fsdecode(built.stdout.strip()))
    for index, expected in enumerate(((0, oracle['SUCCESS'], b''),
            (1, oracle['BOUNDS'], b'sequence_index_out_of_range\n'), (0, oracle['SAME'], b''))):
        if outcome(run(program, *(['x']*index))) != expected:
            raise ValueError('E01 transactional vector copy differs from its source oracle')
    artifacts = artifact_record(app, program, mode)
    require_sdk_archives(artifacts, sdk)
    evidence = instrument(app, mode, artifacts, work/'counted', oracle['SUCCESS'],
                          leak_check=leak_check, sample=False, tail=oracle['BOUNDS'])
    if artifact_record(app, program, mode) != artifacts:
        raise ValueError('The ordinary vector copy build changed during instrumentation')
    return evidence


def source_guards(sdk, mode, work, group, original, *, leak_check):
    client = InstalledEdits(sdk, work, mode)
    result = dict(state='observed', declarations=client.events)
    original['declaration_denials'](client, group)
    if group == 'exceptions':
        client.build('root-exception-budget', '$b buffer<?Exception,256>;', error='exceeds local storage budget')
    if group == 'budget':
        original['budget_denials'](client, (ELEMENT/'budget.phs').read_text(), problem_capacity=256)
        built, _, _ = client.build('missing-string', original['ABSENT_TEXT'])
        app = built / 'app'
        expected = (1, b'', b'carrier_no_value\n')
        if outcome(run(built/'bin/program')) != expected:
            raise ValueError('Absent buffer text did not produce the original checked failure')
        evidence = instrument(app, mode, client.events[-1]['artifacts'], work/'absent-counted', b'',
                              leak_check=leak_check, sample=False, status=expected[0], diagnostic=expected[2])
        result.update(state=evidence['state'], absent_text=evidence)
    return result


def verify(args):
    original = runpy.run_path(str(ORACLE))
    groups = args.case or list(original['GROUPS'])
    modes = args.mode or list(VARIANTS)
    warm_groups = args.warm_group or list(WARM_GROUPS)
    if any(len(selection) != len(set(selection)) for selection in (groups, modes, warm_groups)):
        raise ValueError('Select each group and build mode at most once')
    if any(args.work.is_relative_to(path) or path.is_relative_to(args.work) for path in (args.core,args.replay.parent)):
        raise ValueError('Use a new work directory separate from the SDK and ordinary replay')
    replay, before, rows = read_replay(args.replay,args.replay_sha256,args.revision,args.core,groups,modes)
    original_sources = {source: digest(source) for source in (ORACLE, *(ELEMENT/(name+'.phs') for name in original['GROUPS']),
                        COPY/'assignment.phs', COPY/'assignment_check.py', Path(__file__), Path(compile_probe.__code__.co_filename),
                        Path(code_shape.__code__.co_filename))}
    initial_tree = tree(args.core)
    provider_sources = source_pins(args.core, args.revision)
    args.work.mkdir()
    direct = {'enums':'[D]enums','siblings':'D2P2D1P1|D2P2D1P1!','retirement':'12|12|12|21|[3]4432',
              'exceptions':'[D][D!','callable':'[D12]'}
    ordinary = {}
    counted = {}
    warm = {}
    targeted = {}
    provider = {}
    declarations = {}
    shared_code = {}
    for mode in modes:
        for group in groups:
            key = f'{group}-{mode}'
            item = rows[group,mode]
            source = ELEMENT/(group+'.phs')
            if replay['oracle_files'].get(str(source.relative_to(ROOT))) != original_sources[source]:
                raise ValueError(f'Original E01 source differs from the sealed replay: {source}')
            expected = direct.get(group, group)
            app = ordinary_case(args.replay,item,source,expected,args.core)
            ordinary[key] = item
            shared_code[key] = code_shape(app, mode, group)
            executable = Path(item['artifacts']['executable_path'])
            ordinary_before = snapshot(app, mode, executable=executable)
            counted[key] = instrument(app,mode,item['artifacts'],args.work/'counted'/key,expected.encode(),
                                      leak_check=not args.no_leak_check,sample=args.sample)
            ordinary_case(args.replay,item,source,expected,args.core)
            if snapshot(app, mode, executable=executable) != ordinary_before:
                raise ValueError(f'The ordinary E01 build changed during instrumentation: {key}')
            if group in ('enums', 'managed', 'exceptions', 'callable', 'budget'):
                try:
                    declarations[key] = source_guards(args.core, mode, args.work/'declarations'/key,
                                                      group, original, leak_check=not args.no_leak_check)
                except (OSError, ValueError, AssertionError, subprocess.SubprocessError) as error:
                    declarations[key] = dict(state='failed', reason=repr(error))
            if group == 'fixed':
                try:
                    provider[mode] = provider_recovery(args.core, args.work/'provider'/mode, mode, source)
                except (OSError, ValueError, AssertionError, subprocess.SubprocessError) as error:
                    provider[mode] = dict(state='failed', reason=repr(error))
        for group in warm_groups:
            warm[f'{group}-{mode}'] = warm_edits(args.core,mode,args.work/'edits'/mode/group,group,original)
        if not args.skip_targeted_copy:
            try:
                targeted[mode] = targeted_copy(args.core,mode,args.work/'targeted'/mode,leak_check=not args.no_leak_check)
            except (OSError, ValueError, AssertionError, subprocess.SubprocessError) as error:
                targeted[mode] = dict(state='failed', reason=repr(error))
    invariants = dict(
        ordinary_replay=digest(args.replay) == args.replay_sha256,
        sdk_tree=initial_tree == tree(args.core),
        sdk_profile=before == stage_info(args.core, 'core', compiler_inputs(args.revision),
                                         git('rev-parse', '--show-object-format')),
        oracle_and_tools=all(digest(path) == sha for path, sha in original_sources.items()),
    )
    unchanged = all(invariants.values())
    full = (set(groups)==set(original['GROUPS']) and set(modes)==set(VARIANTS) and set(warm_groups)==set(WARM_GROUPS)
            and not args.skip_targeted_copy and not args.sample and not args.no_leak_check)
    phases = (*warm.values(), *counted.values(), *targeted.values(), *declarations.values(), *provider.values())
    observed = all(row['state']=='observed' for row in phases)
    # This status describes the installed companion checks. The support row retains its own gate.
    complete = full and unchanged and observed
    receipt = args.work/'report.json'
    write_json(receipt,dict(format='runtime-2-e01-qualification-v2', revision=args.revision,
                            ordinary_replay=args.replay_sha256, sdk=before,
                            sdk_tree=tree_identity(initial_tree), inputs_unchanged=unchanged, invariants=invariants,
                            original_sources={str(path.relative_to(ROOT)):sha for path,sha in original_sources.items()},
                            ordinary=ordinary, shared_code=shared_code, provider_sources=provider_sources,
                            provider_recovery=provider, declaration_guards=declarations,
                            warm_edits=warm, counted=counted, targeted_copy=targeted,
                            complete=complete,full_selection=full))
    receipt.with_suffix('.sha256').write_text(f'{digest(receipt)}  {receipt.name}\n')
    print(f'E01 {"complete" if complete else "partial"}: {receipt}',flush=True)
    return 0 if complete else 1


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--core', type=Path, required=True)
    parser.add_argument('--revision', required=True)
    parser.add_argument('--replay', type=Path, required=True)
    parser.add_argument('--replay-sha256', required=True)
    parser.add_argument('--case', action='append', choices=runpy.run_path(str(ORACLE))['GROUPS'])
    parser.add_argument('--mode', action='append', choices=VARIANTS)
    parser.add_argument('--warm-group', action='append', choices=WARM_GROUPS)
    parser.add_argument('--skip-targeted-copy', action='store_true')
    parser.add_argument('--sample', action='store_true', help='Sample early, middle and late failures and retain partial status')
    parser.add_argument('--no-leak-check', action='store_true', help='Run ASan/UBSan and counters only, retaining partial status')
    args=parser.parse_args()
    args.work,args.core,args.replay=(path.resolve() for path in (args.work,args.core,args.replay))
    if git('rev-parse', args.revision+'^{commit}') != args.revision or not re.fullmatch('[0-9a-f]{64}',args.replay_sha256):
        parser.error('Supply the full product commit and ordinary replay SHA-256')
    if not __debug__:
        parser.error('E01 qualification requires enabled assertions')
    try:
        return verify(args)
    except (OSError, ValueError, KeyError) as error:
        parser.exit(1, f'E01 qualification input or artifact error: {error}\n')


if __name__ == '__main__':
    sys.exit(main())
