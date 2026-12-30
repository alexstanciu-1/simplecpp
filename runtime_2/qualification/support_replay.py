"""Replay the published v0.2 support rows against explicit installed Runtime 2 SDKs."""

import argparse
from collections import Counter
import csv
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import time

import support_witnesses as witnesses


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
TABLE = ROOT / 'specs/planning/v0.2_release/support_v02.tsv'
WIDE_ONLY = set('curl datetime fcgi io mysqli process regex ui webview json-document json-reader'.split())
VARIANTS = {'debug': (), 'release': ('--release',)}
FATAL = re.compile(rb'Fatal error|Uncaught |Stack trace:|PHP Warning|PHP Notice|LLVM ERROR:')
PIN = re.compile(r'[0-9a-f]{64}')


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def digest_value(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True).encode()).hexdigest()


def h03_preview_info(preview):
    """Pin the Preview compiler, runtime inputs and the archive used by the wait oracle."""
    archive = preview / 'build/clang/libscpp_runtime.a'
    if not (preview / 'compiler/tools/lowered_ir.php').is_file() or not (preview / 'runtime/generated/public').is_dir():
        raise ValueError(f'Incomplete H03 Preview tree: {preview}')
    for path in (preview / 'build', archive.parent, archive, preview / 'compiler', preview / 'runtime'):
        if path.is_symlink():
            raise ValueError(f'Symbolic link in H03 Preview inputs: {path}')
    files = {str(archive.relative_to(preview)): digest(archive)}
    for directory in (preview / 'compiler', preview / 'runtime'):
        for path in directory.rglob('*'):
            if path.is_symlink() or not (path.is_dir() or path.is_file()):
                raise ValueError(f'Unsupported H03 Preview input: {path}')
            if path.is_file():
                files[str(path.relative_to(preview))] = digest(path)
    return dict(path=str(preview), sha256=digest_value(files), files=len(files),
                archive=files[str(archive.relative_to(preview))])


def write_json(path, value):
    temporary = path.with_suffix('.tmp')
    temporary.write_text(json.dumps(value, indent=2, sort_keys=True) + '\n')
    temporary.replace(path)


def git(*args):
    return subprocess.check_output(['git', '-C', ROOT, *args], text=True).strip()


def compiler_inputs(revision):
    """Match the tracked input selection in runtime_2/stage.sh."""
    inputs = {'scpp': git('rev-parse', revision + ':runtime_2/scpp')}
    installed_paths = {
        'runtime_2/frontend-profile': 'compiler/host/frontend-profile',
        'runtime_2/selector/scpp-selector': 'scpp-selector',
        'runtime_2/selector/skip.phs': 'compiler/host/selector-skip.phs',
    }
    common = {'program.php', 'bundle.php', 'structured.php'}
    for line in git('ls-tree', '-r', revision, '--', 'compiler', *installed_paths).splitlines():
        identity, name = line.split('\t', 1)
        blob = identity.rsplit(' ', 1)[1]
        if name in installed_paths:
            inputs[installed_paths[name]] = blob
            continue
        path = Path(name)
        if path.parts[1] in ('generated', 'tests', 'docs') or path.suffix not in ('.php', '.json'):
            continue
        if path.parts[1:3] == ('05_backend', 'emit_cpp'):
            continue
        if path.parts[1:3] == ('05_backend', 'emit_llvm') and (len(path.parts) != 4 or path.name not in common):
            continue
        inputs[name] = blob
    return inputs


def verify_compiler(sdk, inputs, object_format):
    different = []
    for name, blob in inputs.items():
        path = sdk / name
        if not path.is_file():
            different.append(name)
            continue
        contents = path.read_bytes()
        actual = hashlib.new(object_format, f'blob {len(contents)}\0'.encode() + contents).hexdigest()
        if actual != blob:
            different.append(name)
    if different:
        raise ValueError(f'{sdk} differs from candidate compiler inputs: {", ".join(different[:12])}'
                         f' ({len(different)} files)')
    if (sdk / 'compiler/05_backend/emit_cpp').exists():
        raise ValueError(f'{sdk} includes the application C++ emitter')


def member(root, name):
    candidate = (root / name).resolve()
    if not candidate.is_relative_to(root.resolve()):
        raise ValueError(f'Package member escapes its installation: {name}')
    return candidate


def package_info(root):
    module = root if root.is_file() else root / 'module.json'
    data = json.loads(module.read_bytes())
    result = {'manifest': digest(module)}
    pin = data.get('publication')
    if pin is None:
        return result
    if not isinstance(pin, str) or not PIN.fullmatch(pin):
        raise ValueError(f'Invalid publication in {module}')
    interface = member(module.parent, pin + '/interface.json')
    if digest(interface) != pin:
        raise ValueError(f'Stale interface at {interface}')
    result['publication'] = pin
    contract = json.loads(interface.read_bytes())
    if contract.get('format') == 'private-runtime-2-sparse-cursor-v1':
        source = member(interface.parent, 'table.phs')
        if digest(source) != contract['source']:
            raise ValueError(f'Stale sparse source at {source}')
        result['source'] = contract['source']
    result['archives'] = [] if 'source' in result else contract['archives']
    for archive in result['archives']:
        if not PIN.fullmatch(archive) or digest(member(interface.parent, archive + '.a')) != archive:
            raise ValueError(f'Stale archive {archive} at {interface.parent}')
    return result


def stage_info(sdk, profile, inputs, object_format):
    verify_compiler(sdk, inputs, object_format)
    runtime = sdk / 'runtime_2'
    catalog = runtime / 'module.json'
    chosen = json.loads(catalog.read_bytes())
    modules = chosen['modules']
    if chosen['name'] != 'runtime' or 'numeric' not in modules:
        raise ValueError(f'{sdk} lacks the installed runtime catalog')
    if profile == 'core' and WIDE_ONLY.intersection(modules):
        raise ValueError(f'{sdk} was supplied as Core but selects Wide modules')
    if profile == 'wide' and not WIDE_ONLY.intersection(modules):
        raise ValueError(f'{sdk} was supplied as Wide but selects no Wide modules')
    generated = sdk / 'compiler/generated'
    fundamental = generated / 'fundamentals.json'
    inventory = generated / 'inventory.json'
    files = sorted(set(json.loads(inventory.read_bytes())['files']))
    if not files:
        raise ValueError(f'Missing generated compiler inputs in {sdk}')
    packages = {}
    for name, target in sorted(modules.items()):
        try:
            packages[name] = package_info(member(runtime, target))
        except (OSError, ValueError, KeyError) as error:
            packages[name] = {'error': str(error)}
    cooperative = generated / 'private-cooperative'
    private = {}
    selected = cooperative / 'active'
    if selected.is_file():
        pin = selected.read_text().strip()
        if not PIN.fullmatch(pin):
            raise ValueError(f'Invalid cooperative archive pin in {selected}')
        interface = member(cooperative, pin + '/interface.json')
        contract = json.loads(interface.read_bytes())
        archive = contract['archive']
        if digest(interface) != pin or not PIN.fullmatch(archive) or digest(member(interface.parent, archive + '.a')) != archive:
            raise ValueError(f'Damaged cooperative archive under {interface.parent}')
        private['cooperative'] = dict(publication=pin, archive=archive)
    selected_text = generated / 'text.json'
    if selected_text.is_file():
        private['text'] = digest(selected_text)
        index = generated / f"text-{private['text']}.O2.native.json"
        if index.exists() or index.is_symlink():
            pin = json.loads(member(generated, index.name).read_bytes())
            archive = pin['sha256']
            if (pin['format'] != 'runtime2-text-elf-sections-O2-v1' or pin['provider'] != private['text']
                    or pin['abi'] != json.loads(selected_text.read_bytes())['abi']
                    or not PIN.fullmatch(archive) or digest(member(generated, f'text-{archive}.a')) != archive):
                raise ValueError(f'Damaged Release text archive under {generated}')
            private['text_release'] = dict(selection=digest(index), archive=archive)
    generated_profile = json.loads(fundamental.read_bytes())
    target_facts = digest(sdk / 'compiler/metadata/linux-x86_64.json')
    if generated_profile['target'] != target_facts:
        raise ValueError(f'The generated profile in {sdk} has different physical target facts')
    return dict(path=str(sdk), catalog=digest(catalog), defaults=chosen['defaults'], packages=packages,
                private=private, missing_wide_modules=sorted(WIDE_ONLY - modules.keys()) if profile == 'wide' else [],
                compiler_inputs=digest_value(inputs), compiler_input_files=len(inputs),
                fundamentals=digest(fundamental), generated_profile=generated_profile,
                inventory=digest(inventory), generated_inputs=digest_value({f: digest(member(generated, f)) for f in files}),
                target_facts=target_facts)


def artifact_record(app, executable, variant):
    compiler = app / '.scpp' / variant / 'compiler'
    generated = compiler / 'generated'
    executable = executable.resolve()
    if not executable.is_relative_to(compiler.resolve() / 'native/llvm-generations'):
        raise ValueError(f'Expected an LLVM generation executable: {executable}')
    manifest_file = generated / 'llvm-manifest.json'
    data = json.loads(manifest_file.read_bytes())
    if data['format'] != 'scpp-llvm-text-v1' or any(data[k] for k in ('bindings', 'native_sources', 'support_sources', 'helper_calls')):
        raise ValueError(f'Unexpected LLVM manifest inputs in {manifest_file}')
    if not data['sources'] or any(data['adapters'].values()):
        raise ValueError(f'Missing LLVM inputs or selected fallback adapters in {manifest_file}')
    units = {}
    for source, file in data['sources'].items():
        if Path(file).name != file or not file.endswith('.ll') or digest(generated / file) != data['artifacts'][file]:
            raise ValueError(f'Unexpected LLVM source or digest: {file}')
        units[source] = data['artifacts'][file]
    archives = {}
    for filename in data['link_inputs']:
        archive = Path(filename)
        if archive.suffix != '.a' or not PIN.fullmatch(archive.stem) or digest(archive) != archive.stem:
            raise ValueError(f'Unverified archive input: {archive}')
        archives[filename] = archive.stem
    if text := data.get('runtime_text_archive'):
        native = json.loads((executable.parent / 'build.json').read_bytes())
        filename, = (path for path, sha in native['plan']['inputs']
                     if sha == text['sha256'] and Path(path).name == f'text-{sha}.a')
        archive = Path(filename)
        if archive.is_symlink() or digest(archive) != text['sha256']:
            raise ValueError(f'Unverified canonical text archive: {archive}')
        archives[filename] = text['sha256']
    result = subprocess.run(['readelf', '-d', executable], capture_output=True, check=True, text=True, timeout=10)
    needed = re.findall(r'\(NEEDED\).*?\[(.*?)\]', result.stdout)
    if 'libc.so.6' not in needed or any(name.startswith(('libstdc++', 'libc++')) for name in needed):
        raise ValueError(f'Unexpected direct native dependencies: {needed}')
    return dict(manifest=digest(manifest_file), source_inputs=source_inputs(app), llvm_units=units, link_archives=archives,
                needed=needed, executable=digest(executable), executable_path=str(executable))


def source_inputs(app):
    manifest = app / 'module.json'
    sources = json.loads(manifest.read_bytes()).get('sources', [])
    return dict(manifest=digest(manifest), units={file: digest(member(app, file)) for file in sources})


class Context:
    artifacts = staticmethod(artifact_record)

    def __init__(self, args, work, stages, stage_reports):
        self.args = args
        self.work = work
        self.stages = stages
        self.stage_reports = stage_reports
        self.commands = 0
        self.command_dir = work / 'logs'
        self.command_index = work / 'commands.jsonl'

    def command_scope(self, number):
        scope = Context(self.args, self.work, self.stages, self.stage_reports)
        scope.current = self.current
        scope.command_dir = self.command_dir / self.current.name / f'{number:05d}'
        scope.command_index = scope.command_dir / 'commands.jsonl'
        return scope

    def merge_commands(self, scope):
        if scope.command_index.is_file():
            with scope.command_index.open('rb') as source, self.command_index.open('ab') as target:
                shutil.copyfileobj(source, target)

    def command(self, label, command, *, cwd=ROOT, timeout=None, environment=None):
        self.commands += 1
        stem = self.command_dir / f'{self.commands:05d}'
        stem.parent.mkdir(parents=True, exist_ok=True)
        started = time.monotonic()
        env = os.environ | {'XDEBUG_MODE': 'off'} | (environment or {})
        try:
            result = subprocess.run(command, cwd=cwd, env=env, stdin=subprocess.DEVNULL, capture_output=True,
                                    timeout=timeout or self.args.timeout)
        except subprocess.TimeoutExpired as error:
            result = subprocess.CompletedProcess(command, 124, error.stdout or b'', error.stderr or b'')
        except OSError as error:
            result = subprocess.CompletedProcess(command, 125, b'', str(error).encode())
        stem.with_suffix('.out').write_bytes(result.stdout)
        stem.with_suffix('.err').write_bytes(result.stderr)
        record = dict(label=label, argv=list(map(str, command)), cwd=str(cwd), status=result.returncode,
                      elapsed=round(time.monotonic() - started, 3), log=str(stem.relative_to(self.work)),
                      stdout=hashlib.sha256(result.stdout).hexdigest(), stderr=hashlib.sha256(result.stderr).hexdigest())
        with self.command_index.open('a') as log:
            log.write(json.dumps(record) + '\n')
        return result, record['log']

    def case(self, name, profiles, variant, **facts):
        return dict(case=name, profiles=list(profiles), variant=variant, **facts)

    def app(self, name, files, manifest=None):
        app = self.current / name
        app.mkdir(parents=True)
        for file, source in files.items():
            path = member(app, file)
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(source.encode() if isinstance(source, str) else source)
        (app / 'module.json').write_text(json.dumps(manifest or dict(name='app', entry='main.phs', sources=list(files))))
        return app

    def compile(self, label, profile, variant, app, action='build'):
        return self.command(label, [self.stages[profile] / 'scpp', action, *VARIANTS[variant], app])

    def build(self, label, profile, variant, app):
        result, log = self.compile(label, profile, variant, app)
        if result.returncode or result.stderr or len(result.stdout.splitlines()) != 1:
            raise ValueError(f'Build did not publish one product ({result.returncode}, {log}): '
                             + result.stderr.decode(errors='replace')[:300])
        executable = Path(os.fsdecode(result.stdout.strip()))
        return executable, artifact_record(app, executable, variant)

    def execute(self, label, profile, variant, app, expectations, *, reference, exit_status_oracle=False):
        try:
            executable, artifacts = self.build(label, profile, variant, app)
        except (ValueError, KeyError, OSError, subprocess.SubprocessError) as error:
            return self.case(label, [profile], variant, state='failed', reason=str(error), reference=reference,
                             source_inputs=source_inputs(app))
        observations = []
        for args, code, stdout, stderr in expectations:
            actual, log = self.command(label, [executable, *args], cwd=app)
            wanted = (code, stdout, stderr)
            correct = (actual.returncode, actual.stdout, actual.stderr) == wanted
            state = 'failed'
            if correct:
                state = 'observed' if exit_status_oracle or stdout or (code and stderr) else 'empty-oracle'
            observations.append(dict(args=args, state=state, status=actual.returncode, log=log,
                                     expected=dict(status=code, stdout_hex=stdout.hex(), stderr_hex=stderr.hex())))
        states = {row['state'] for row in observations}
        state = 'failed' if 'failed' in states else 'partial' if states != {'observed'} else 'observed'
        case = self.case(label, [profile], variant, state=state, artifacts=artifacts, reference=reference,
                         observations=observations)
        if exit_status_oracle:
            case['exit_status_oracle'] = True
        return case

    def reject(self, label, profile, variant, app, pattern, *, reference, action='build', warm=None, regex=False):
        result, log = self.compile(label, profile, variant, app, action=action)
        # Only the source-located primary diagnostic qualifies. Crashes and warnings fail closed.
        first = result.stderr.splitlines()[:1]
        located = (first and re.match(rb'^.+\.(?:phs|cpp|scpp|js|py):\d+:\d+: ', first[0]))
        matches = located and (re.search(pattern.encode(), first[0]) if regex else pattern.encode() in first[0])
        correct = result.returncode == 1 and not result.stdout and matches and not FATAL.search(result.stderr)
        unchanged = warm is None or all(path.is_file() and digest(path) == old for path, old in warm.items())
        generations = app / '.scpp' / variant / 'compiler/native/llvm-generations'
        unpublished = not any(generations.glob('*/program'))
        return self.case(label, [profile], variant, state='observed' if correct and unchanged and (warm is not None or unpublished) else 'failed',
                         log=log, status=result.returncode, diagnostic=first[0].decode(errors='replace') if first else '',
                         expected=pattern, reference=reference, source_inputs=source_inputs(app),
                         product_unchanged=unchanged if warm else None,
                         no_product=unpublished if warm is None else None)

    def driver(self, label, profile, script, parameters=(), *, coverage, sanitizer=None, variants=None,
               private_copy=False, timeout=None):
        report = self.current / label
        sdk = self.stages[profile]
        if private_copy:
            sdk = Path(shutil.copytree(sdk, self.current / (label + '-sdk'))).resolve()
        result, log = self.command(label, [sys.executable, '-Bu', HERE / script, sdk, report, *parameters],
                                   timeout=timeout)
        if result.returncode or not result.stdout.strip():
            state = 'failed' if result.returncode else 'partial'
        else:
            state = 'observed'
        return self.case(label, [profile], None, state=state, log=log, status=result.returncode,
                         driver=script, observed_variants=list(variants or []) if state == 'observed' else [],
                         coverage=coverage if state == 'observed' else [],
                         sanitizer=sanitizer if state == 'observed' else None,
                         evidence=str(report.relative_to(self.work)))

    def h03_lifecycle(self, profile):
        if self.args.h03_preview is None:
            return [], ['Independent hosted wait instrumentation and worker startup/retirement require their staged provider '
                        'or reference setup. The original source fixture is routed without adding SDK modules.']
        sdk = self.stages[profile]
        stage = self.stage_reports[profile]
        worker = stage['packages'].get('worker-probe', {})
        cooperative = stage['private'].get('cooperative')
        if not cooperative or 'worker-probe' not in stage['defaults'] or not worker.get('publication') or len(worker['archives']) != 1:
            return [self.case('lifecycle-inputs', [profile], None, state='unavailable',
                              reason='H03 requires the installed cooperative and default threaded-worker archive receipts.')], []
        try:
            preview = h03_preview_info(self.args.h03_preview)
        except (OSError, ValueError) as error:
            return [self.case('lifecycle-inputs', [profile], None, state='unavailable', reason=str(error))], []
        if preview['sha256'] != self.args.h03_preview_sha256:
            return [self.case('lifecycle-inputs', [profile], None, state='unavailable', preview=preview,
                              reason='H03 Preview input pin mismatch.', expected=self.args.h03_preview_sha256)], []

        wait = self.current / 'cooperative-wait'
        archive = sdk / 'compiler/generated/private-cooperative' / cooperative['publication'] / (cooperative['archive'] + '.a')
        executions = [
            (wait, 'authored_scheduler/check_wait_modes.py', [self.args.h03_preview, sdk],
             tuple((wait / fixture, mode) for fixture in ('application', 'text') for mode in VARIANTS),
             archive, 'private_cooperative_pin', cooperative['publication'],
             ['real and interrupted timer waits', 'checked wait failure, finalization and prior text preservation']),
        ]
        for mode in VARIANTS:
            batch = self.current / ('worker-lifecycle-' + mode)
            worker_archive = (batch / 'installation/runtime_2/worker-probe' / worker['publication']
                              / (worker['archives'][0] + '.a'))
            executions.append((batch, 'workers_threaded/check_batch.py', [sdk, '--installed-sdk', '--mode', mode],
                               ((batch / 'consumer', mode),), worker_archive, 'private_worker_pin', worker['publication'],
                               ['active and sleep lifecycle', 'partial startup retry, worker reuse and exactly-once joins']))
        observations = []
        for work, script, args, builds, expected, private_pin, publication, coverage in executions:
            result, log = self.command(work.name, [sys.executable, '-Bu', HERE / script, *args, '--work', work])
            artifacts = {}
            receipt = None
            reason = None
            try:
                if result.returncode:
                    raise ValueError('H03 lifecycle oracle failed. See the command log.')
                report_path = work / 'report.json'
                report = json.loads(report_path.read_bytes())
                measured = self.h03_runs(work, report, builds, expected, publication)
                for app, mode in builds:
                    name = app.name + '/' + mode
                    compiler = app / '.scpp' / mode / 'compiler'
                    product = compiler / 'native/program'
                    manifest = json.loads((compiler / 'generated/llvm-manifest.json').read_bytes())
                    emitted = self.artifacts(app, product, mode)
                    record = measured[name]
                    if (manifest.get(private_pin, '').strip() != publication
                            or emitted['link_archives'].get(str(expected)) != expected.stem
                            or emitted['executable'] != record['executable']
                            or emitted['executable_path'] != record['executable_path']):
                        raise ValueError(f'H03 did not run the ordinary product with the expected archive: {expected}')
                    host_names = ('clock_nanosleep',) if private_pin == 'private_cooperative_pin' else ('pthread_create', 'pthread_join')
                    symbols = subprocess.check_output(['readelf', '--dyn-syms', '--wide', product], text=True, timeout=10)
                    imports = {key: re.findall(r'\bUND\s+(' + key + r'@\S+)', symbols) for key in host_names}
                    if any(len(found) != 1 for found in imports.values()):
                        raise ValueError(f'H03 product lacks its expected direct host imports: {product}')
                    emitted['host_imports'] = {key: found[0] for key, found in imports.items()}
                    artifacts[name] = emitted
                receipt = dict(path=str(report_path.relative_to(self.work)), sha256=digest(report_path), observations=report)
            except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
                reason = str(error)
            state = 'observed' if receipt else 'failed'
            helper = ('authored_scheduler/check_installed.py' if private_pin == 'private_cooperative_pin'
                      else 'workers_threaded/check.py')
            observations.append(self.case(work.name, [profile], None, state=state, driver=script, log=log,
                                          status=result.returncode, evidence=str(work.relative_to(self.work)),
                                          observed_variants=sorted({mode for _, mode in builds}) if receipt else [],
                                          coverage=coverage if receipt else [], artifacts=artifacts, preview=preview,
                                          selected_archive=dict(publication=publication, sha256=expected.stem),
                                          helper_input=dict(path=helper, sha256=digest(HERE / helper)),
                                          reason=reason, receipt=receipt))
        if h03_preview_info(self.args.h03_preview) != preview:
            observations.append(self.case('preview-invariance', [profile], None, state='failed',
                                          reason='H03 Preview inputs changed during replay.'))
        return observations, []

    @staticmethod
    def h03_runs(work, report, builds, archive, publication):
        names = {app.name + '/' + mode for app, mode in builds}
        if work.name == 'cooperative-wait':
            native = report['native']
            native_cases = ['real', 'interrupt', 'mixed', 'late', 'error', 'max']
            if (report['fail_stop'] is not False or [item['case'] for item in native['runs']] != native_cases
                    or digest(work / 'preview') != native['executable']
                    or digest(HERE / 'authored_scheduler/wait_modes/probe.c') != report['observer_source']
                    or digest(work / 'probe.so') != report['observer']):
                raise ValueError('Incomplete cooperative wait oracle or an observer input differs.')
            installed = report['installed']
            if set(installed) != names:
                raise ValueError('Cooperative wait oracle lacks the required cases or modes.')
            for app, mode in builds:
                runs = installed[app.name + '/' + mode]['runs']
                if app.name == 'application':
                    fixture = 'wait_modes'
                    covered = [item['case'] for item in runs] == [*native_cases, 'first']
                else:
                    fixture = 'text'
                    covered = [(item['case'], item['args']) for item in runs] == [('late', ['mode'] * count) for count in (0, 1, 3, 4)]
                if not covered:
                    raise ValueError(f'H03 qualifier lacks the accepted {fixture} cases in {mode}.')
                if source_inputs(app) != source_inputs(HERE / 'authored_scheduler' / fixture):
                    raise ValueError(f'H03 cooperative fixture inputs changed: {fixture}')
            return installed
        name, = names
        runs = report['runs']
        expected = {(policy, denied) for policy in ('active', 'sleep') for denied in (False, True)}
        if (report['mode'] != name.split('/')[1] or report['archive'] != archive.stem or report['publication'] != publication
                or report['preserved_on_archive_denial'] is not True or len(runs) != 4
                or {(item['policy'], item['denied']) for item in runs} != expected
                or digest(HERE / 'workers_threaded/reuse_observer.c') != report['observer_source']
                or digest(work / 'reuse-observer.so') != report['observer']):
            raise ValueError('Incomplete worker lifecycle oracle or an observer input differs.')
        return {name: report}


def report_state(observations, gaps):
    states = {item['state'] for item in observations}
    if 'failed' in states:
        return 'failed'
    if 'observed' in states or 'partial' in states:
        return 'partial' if gaps or states != {'observed'} else 'passed'
    return 'unavailable' if 'unavailable' in states else 'missing-witness'


def support_rows():
    rows = list(csv.DictReader(TABLE.read_text().splitlines(), delimiter='\t'))
    runnable = {row['id']: row for row in rows if row['expected'] in ('run', 'diagnostic')}
    outside = [row for row in rows if row['expected'] == 'outside']
    if len(runnable) != 19 or len(runnable) + len(outside) != len(rows) or runnable.keys() != witnesses.ROUTES.keys():
        raise ValueError('The release table and Runtime 2 routes disagree')
    return runnable, outside


def stage_inputs_unchanged(stages, records, inputs, object_format):
    try:
        return all('error' not in records[profile]
                   and stage_info(sdk, profile, inputs, object_format) == records[profile]
                   for profile, sdk in stages.items())
    except (OSError, ValueError, KeyError, TypeError):
        return False


def e01_lifecycle(ctx, report, work):
    row = report['rows']['E01']
    expected = {(name, variant) for name in witnesses.ELEMENT_GROUPS for variant in VARIANTS}
    observed = {(item['case'], item['variant']) for item in row['observations'] if item['state'] == 'observed'}
    if not report['stage_inputs_unchanged'] or observed != expected or len(row['observations']) != len(expected):
        return
    ordinary = ctx.work / 'e01-ordinary.json'
    ordinary_sha = digest_receipt(ordinary, report)
    script = HERE / 'e01_qualification.py'
    for name in (script.name, 'e01_provider.py', 'rollback.py', 'switch_rehearsal.py'):
        report['runner'][name] = digest(HERE / name)
    result, log = ctx.command('e01-provider-edits-and-lifetime',
                              [sys.executable, '-Bu', script, work, '--core', ctx.stages['core'],
                               '--revision', report['revision'], '--replay', ordinary,
                               '--replay-sha256', ordinary_sha])
    receipt = work / 'report.json'
    try:
        evidence = json.loads(receipt.read_bytes())
        pin = digest(receipt)
        sealed = receipt.with_suffix('.sha256').read_text().split() == [pin, receipt.name]
    except (OSError, ValueError):
        evidence, pin, sealed = {}, None, False
    passed = (result.returncode == 0 and sealed and digest(ordinary) == ordinary_sha
              and evidence.get('format') == 'runtime-2-e01-qualification-v2'
              and evidence.get('revision') == report['revision'] and evidence.get('ordinary_replay') == ordinary_sha
              and evidence.get('sdk') == report['sdks']['core'] and evidence.get('inputs_unchanged') is True
              and evidence.get('full_selection') is True and evidence.get('complete') is True)
    phases = ('provider_recovery', 'declaration_guards', 'warm_edits', 'counted', 'targeted_copy')
    failed = (result.returncode == 0 or (not sealed and result.returncode not in (124, 125))
              or any(item.get('state') == 'failed' for phase in phases for item in evidence.get(phase, {}).values()))
    row['observations'].append(ctx.case('provider-edits-and-lifetime', ['core'], None,
                                      state='observed' if passed else ('failed' if failed else 'unavailable'),
                                      log=log, status=result.returncode, source_replay=ordinary_sha,
                                      receipt=dict(path=str(receipt), sha256=pin) if sealed else None))
    if passed:
        row['gaps'].clear()
    row['state'] = report_state(row['observations'], row['gaps'])


def e06_lifecycle(ctx, report, work):
    row = report['rows']['E06']
    cases = sorted({item['case'] for item in row['observations'] if 'physical_projections' in item})
    inventory = {(item['case'], item['variant']) for item in row['observations'] if item['state'] == 'observed'}
    expected = {(name, variant) for name in cases for variant in VARIANTS}
    publications = {item.get('detached_package') for item in row['observations']}
    if (not report['stage_inputs_unchanged'] or len(cases) != 5 or len(row['observations']) != 10
            or inventory != expected or len(publications) != 1 or None in publications):
        return
    publication, = publications
    ordinary = ctx.work / 'e06-ordinary.json'
    ordinary_sha = digest_receipt(ordinary, report)
    work.mkdir(parents=True)
    script = HERE / 'e06_sanitizer.py'
    report['runner'][script.name] = digest(script)
    lifecycle = []
    for name in cases:
        target = work / name
        result, log = ctx.command('e06-instrumented-' + name,
                                  [sys.executable, '-Bu', script, ordinary, target, '--case', name])
        receipt = target / 'report.json'
        try:
            evidence = json.loads(receipt.read_bytes()) if receipt.is_file() else {}
        except (OSError, ValueError):
            evidence = {}
        variants = evidence.get('variants', {})
        observed = (result.returncode == 0 and evidence.get('revision') == report['revision']
                    and evidence.get('case') == name and evidence.get('source_replay') == ordinary_sha
                    and evidence.get('ordinary_publication') == publication
                    and evidence.get('stage_and_package_unchanged') is True and not evidence.get('unmatched_original_clients')
                    and set(variants) == set(VARIANTS)
                    and all(item.get('state') == 'observed' and item.get('leak_check') is True for item in variants.values()))
        failed = result.returncode == 0 or any(item.get('state') == 'failed' for item in variants.values())
        lifecycle.append(ctx.case(name + '-instrumented', ['core'], None,
                                  state='observed' if observed else ('failed' if failed else 'unavailable'),
                                  log=log, status=result.returncode, source_replay=ordinary_sha,
                                  receipt=dict(path=str(receipt), sha256=digest(receipt)) if evidence else None,
                                  evidence=evidence if evidence else None))
    row['observations'].extend(lifecycle)
    if all(item['state'] == 'observed' for item in lifecycle):
        row['gaps'].clear()
    row['state'] = report_state(row['observations'], row['gaps'])


def digest_receipt(path, report):
    write_json(path, report)
    pin = digest(path)
    path.with_suffix('.sha256').write_text(pin + '  ' + path.name + '\n')
    return pin


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--core', type=Path, required=True)
    parser.add_argument('--wide', type=Path, required=True)
    parser.add_argument('--revision', required=True, help='candidate commit used to stage both SDKs')
    parser.add_argument('--row', action='append', help='run only this row (repeatable); report retains all rows')
    parser.add_argument('--composition-case', action='append', metavar='REGEX',
                        help='limit G03/G04 generated cases by suite/id (repeatable)')
    parser.add_argument('--composition-jobs', type=int, default=1, metavar='N',
                        help='maximum concurrent G03/G04 cases (default: 1)')
    parser.add_argument('--timeout', type=int, default=120, help='seconds per individual command')
    parser.add_argument('--sanitize', action='store_true', help='also run instrumented variants in supported installed drivers')
    parser.add_argument('--e01-lifecycle-work', type=Path, help='new separate directory for the E01 provider and lifecycle evidence')
    parser.add_argument('--e06-sanitizer-work', type=Path, help='new separate directory for the E06 caller and provider sanitizer')
    parser.add_argument('--display', help='prepared X11 display for optional Wide hosted smoke')
    parser.add_argument('--service', action='append', default=[], choices=('curl', 'mysqli', 'fcgi'),
                        help='authorize the corresponding disposable local hosted fixture')
    parser.add_argument('--h03-preview', type=Path, help='local built Preview input for H03 lifecycle evidence')
    parser.add_argument('--h03-preview-sha256', help='independently recorded H03 Preview input digest')
    parser.add_argument('--p01-case', action='append', help='limit P01 to named original offline fixtures')
    parser.add_argument('--p01-reference', type=Path, help='P01 native capture generated against a pinned preview SDK')
    parser.add_argument('--p01-reference-sha256', help='independently recorded SHA-256 for the P01 capture')
    args = parser.parse_args()
    try:
        args.composition_case = [re.compile(pattern) for pattern in args.composition_case or []]
    except re.error as error:
        parser.error(str(error))
    if not __debug__ or args.timeout < 1:
        parser.error('Qualification requires enabled assertions and a positive timeout')
    if args.composition_jobs < 1:
        parser.error('--composition-jobs must be positive')
    os.chdir(ROOT)
    rows, outside = support_rows()
    selected = set(args.row) if args.row else rows.keys()
    if not selected <= rows.keys():
        parser.error(f'Unknown runnable support rows: {sorted(selected - rows.keys())}')
    if bool(args.p01_reference) != bool(args.p01_reference_sha256):
        parser.error('Supply both the P01 native capture and its SHA-256')
    if (args.p01_case or args.p01_reference) and 'P01' not in selected:
        parser.error('P01 options require selecting P01')
    if bool(args.h03_preview) != bool(args.h03_preview_sha256):
        parser.error('Supply both the H03 Preview tree and its SHA-256')
    if args.h03_preview is not None:
        if 'H03' not in selected or not PIN.fullmatch(args.h03_preview_sha256):
            parser.error('H03 options require selecting H03 and a hex SHA-256 digest')
        args.h03_preview = args.h03_preview.resolve()
    revision = git('rev-parse', '--verify', args.revision + '^{commit}')
    checkout = git('rev-parse', 'HEAD')
    if subprocess.run(['git', 'merge-base', '--is-ancestor', revision, checkout]).returncode:
        parser.error('The reference checkout must contain the supplied candidate revision')
    work = args.work.resolve()
    stages = {'core': args.core.resolve(), 'wide': args.wide.resolve()}
    if any(work.is_relative_to(path) or path.is_relative_to(work) for path in stages.values()) or stages['core'] == stages['wide']:
        parser.error('Work and the two installed SDK inputs must be separate trees')
    if args.h03_preview is not None and any(path.is_relative_to(args.h03_preview) or args.h03_preview.is_relative_to(path)
                                            for path in (work, *stages.values())):
        parser.error('The H03 Preview input must be separate from work and both SDKs')
    protected = [work, *stages.values(), *([args.h03_preview] if args.h03_preview else [])]
    for row, output in (('E01', args.e01_lifecycle_work), ('E06', args.e06_sanitizer_work)):
        if output is None:
            continue
        path = output.resolve()
        if (row not in selected or path.exists()
                or any(path.is_relative_to(other) or other.is_relative_to(path) for other in protected)):
            parser.error(f'The new {row} evidence directory must be separate from replay work, SDK and Preview inputs')
        protected.append(path)
    work.mkdir(parents=True)
    inputs = compiler_inputs(revision)
    object_format = git('rev-parse', '--show-object-format')
    sdk_records = {}
    for profile, sdk in stages.items():
        try:
            sdk_records[profile] = stage_info(sdk, profile, inputs, object_format)
        except (OSError, ValueError, KeyError, TypeError) as error:
            sdk_records[profile] = dict(path=str(sdk), error=str(error))
    context = Context(args, work, stages, sdk_records)
    recorded = {key: dict(rule=row, route=witnesses.ROUTES[key][0], state='not-selected', observations=[])
                for key, row in rows.items()}
    tools = {}
    for name in ('php', 'clang', 'readelf'):
        version, log = context.command(name + '-version', [name, '--version'], timeout=10)
        lines = version.stdout.decode(errors='replace').splitlines()
        tools[name] = dict(path=shutil.which(name), version=lines[0] if not version.returncode and lines else None, log=log)
    report = dict(format='runtime-2-support-replay-v1', revision=revision, oracle_checkout=checkout,
                  table=digest(TABLE), sdks=sdk_records, rows=recorded, outside=outside, tools=tools,
                  runner={name: digest(HERE / name) for name in ('support_replay.py', 'support_witnesses.py',
                                                               'support_composition.py', 'composition_plan.php')},
                  composition_filters=[pattern.pattern for pattern in args.composition_case],
                  composition_jobs=args.composition_jobs,
                  hosted_requests=dict(display=args.display, services=args.service),
                  requested_variants=list(VARIANTS), requested_sanitizer=args.sanitize, qualification_passed=False)
    if 'P01' in selected:
        report['runner']['p01_differential.py'] = digest(HERE / 'p01_differential.py')
    path = work / 'report.json'
    write_json(path, report)
    for row_id, row in rows.items():
        if row_id not in selected:
            continue
        context.current = work / row_id
        context.current.mkdir()
        profile = row['profile']
        if 'error' in sdk_records[profile]:
            results, gaps = [context.case('stage', [profile], None, state='unavailable', reason=sdk_records[profile]['error'])], []
        else:
            try:
                results, gaps = witnesses.ROUTES[row_id][1](context, row_id, profile)
            except (AssertionError, KeyError, OSError, RuntimeError, TypeError, ValueError, subprocess.SubprocessError) as error:
                results, gaps = [context.case('route', [profile], None, state='failed', reason=repr(error))], []
        record = recorded[row_id]
        record.update(state=report_state(results, gaps), observations=results, gaps=gaps)
        write_json(path, report)
        print(row_id, record['state'], flush=True)
    references = set()
    for row in recorded.values():
        for item in row['observations']:
            if item.get('reference'):
                references.add(ROOT / item['reference'])
            if item.get('driver'):
                references.add(HERE / item['driver'])
    report['oracle_files'] = {str(source.relative_to(ROOT)): digest(source) for source in sorted(references) if source.is_file()}
    unchanged = stage_inputs_unchanged(stages, sdk_records, inputs, object_format)
    report['stage_inputs_unchanged'] = unchanged
    if args.e01_lifecycle_work is not None:
        e01_lifecycle(context, report, args.e01_lifecycle_work.resolve())
        unchanged = unchanged and stage_inputs_unchanged(stages, sdk_records, inputs, object_format)
        report['stage_inputs_unchanged'] = unchanged
        print('E01 with provider and lifecycle evidence', recorded['E01']['state'], flush=True)
    if args.e06_sanitizer_work is not None:
        e06_lifecycle(context, report, args.e06_sanitizer_work.resolve())
        unchanged = unchanged and stage_inputs_unchanged(stages, sdk_records, inputs, object_format)
        report['stage_inputs_unchanged'] = unchanged
        print('E06 with lifecycle evidence', recorded['E06']['state'], flush=True)
    report['states'] = dict(Counter(record['state'] for record in recorded.values()))
    report['selected_complete'] = unchanged and all(recorded[k]['state'] == 'passed' for k in selected)
    report['qualification_passed'] = len(selected) == len(rows) and report['selected_complete']
    digest_receipt(path, report)
    return 0 if report['selected_complete'] else 1


if __name__ == '__main__':
    sys.exit(main())
