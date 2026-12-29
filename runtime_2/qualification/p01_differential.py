"""Capture pinned preview observations and replay the P01 offline corpus.

Use capture with a relocated preview compiler and an independently recorded
SDK interface pin. The emitted reference.json is an input to support_replay.py
--row P01 --p01-reference with its reported SHA-256. Repeat --p01-case to keep
an installed replay local and focused. Capture and replay retain exact bytes.
"""

import argparse
from contextlib import chdir
import hashlib
import importlib
import json
import locale
import os
from pathlib import Path
import runpy
import subprocess
import sys
from unittest.mock import patch
from urllib.parse import quote


HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
TESTS = ROOT / 'compiler/tests'
STANDARD = TESTS / 'compiler_capabilities/standard_collections'
FORMAT = 'runtime-2-p01-native-v1'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def corpus():
    if str(STANDARD) not in sys.path:
        sys.path.insert(0, str(STANDARD))
    with chdir(ROOT):
        return importlib.import_module('fixture_runtime'), importlib.import_module('fixture_controls')


def original_driver(name):
    runtime, _ = corpus()
    return TESTS / ('lowered_ir_errors.py' if name in runtime.ERROR_CASES else 'lowered_ir_collections.py')


def canonical_sources(app):
    return {path.name: sha(path) for path in sorted(app.iterdir())
            if path.name == 'module.json' or path.suffix == '.phs'}


def requested(app):
    manifest = json.loads((app / 'module.json').read_bytes())
    return manifest.get('dependencies', {}).get('runtime', {}).get('modules', [])


def read_trace(path):
    return json.loads(path.read_bytes()) if path.is_file() else []


def record_program_observations(program, output, invoke):
    """Record each assertion driver's real executable exits and output bytes."""
    observed = []
    real_run = subprocess.run

    def execute(command, *args, **kwargs):
        if not isinstance(command, (list, tuple)) or Path(command[0]).resolve() != program:
            return real_run(command, *args, **kwargs)
        # Some frozen collection oracles requested stdout alone.
        kwargs.pop('capture_output', None)
        kwargs['stdout'] = kwargs['stderr'] = subprocess.PIPE
        check = kwargs.pop('check', False)
        text = kwargs.pop('text', False)
        universal = kwargs.pop('universal_newlines', False)
        encoding, errors = kwargs.pop('encoding', None), kwargs.pop('errors', None)
        text = text or universal or encoding is not None or errors is not None
        if text:
            encoding, errors = encoding or locale.getpreferredencoding(False), errors or 'strict'
            if isinstance(kwargs.get('input'), str):
                kwargs['input'] = kwargs['input'].encode(encoding, errors)
        result = real_run(command, *args, **kwargs)
        observed.append(dict(args=list(map(os.fsdecode, command[1:])), status=result.returncode,
                             stdout_hex=result.stdout.hex(), stderr_hex=result.stderr.hex()))
        if text:
            result.stdout, result.stderr = (stream.decode(encoding, errors).replace('\r\n', '\n').replace('\r', '\n')
                                            for stream in (result.stdout, result.stderr))
        if check:
            result.check_returncode()
        return result

    try:
        with patch.object(subprocess, 'run', execute):
            invoke()
    finally:
        output.write_text(json.dumps(observed) + '\n')
    if not observed:
        raise ValueError(f'The original witness recorded no executions of {program}')


def child_observe(name, program, output):
    runtime, controls = corpus()

    def invoke():
        if name not in runtime.CASES:
            controls.observe(name, program, output.with_suffix('.cwd'))
            return
        driver = original_driver(name)
        with patch.object(sys, 'argv', [str(driver), '--case', name, '--check-program', str(program)]):
            try:
                runpy.run_path(str(driver), run_name='__main__')
            except SystemExit as error:
                if error.code not in (0, None):
                    raise

    record_program_observations(program, output, invoke)


def observe_command(name, program, output):
    return [sys.executable, '-Bu', __file__, 'observe', name, program, output]


def observe_module_command(name, program, work):
    return [sys.executable, '-Bu', __file__, 'observe-module', name, program, work]


def observe_module(name, program, work):
    """Use the original executable oracle with its files isolated from build output."""
    corpus()
    independent = importlib.import_module('independent_modules')
    for module, case, _, oracle in independent.cases():
        if f'{module}.{case}' == name and callable(oracle):
            work.mkdir()
            trial = work / 'program'
            trial.symlink_to(program)
            record_program_observations(program, work / 'trace.json', lambda: oracle(trial))
            return
    raise ValueError(f'No specialized original module oracle for {name}')


def assert_reference(sdk, pin):
    interface = sdk / 'interface.json'
    if sdk.name != pin or sha(interface) != pin:
        raise ValueError('The preview SDK and its supplied interface pin differ')
    info = json.loads(interface.read_bytes())
    if not info.get('files') or info.get('backend') not in ('cpp', 'llvm'):
        raise ValueError('Expected a published native preview SDK')
    for name, digest in info['files'].items():
        file = (sdk / name).resolve(strict=True)
        if not file.is_relative_to(sdk) or sha(file) != digest:
            raise ValueError(f'Damaged preview SDK input {name}')
    return info


def reference_link(sdk, interface, path):
    relative = path.relative_to(sdk)
    digest = sha(path)
    if interface['files'].get(relative.as_posix()) == digest:
        return digest
    generation = path.parent
    publication = generation.parent / 'module.json'
    index = generation / 'interface.json'
    if (path.suffix != '.a' or path.stem != digest or sha(index) != generation.name
            or json.loads(publication.read_bytes()).get('publication') != generation.name
            or digest not in json.loads(index.read_bytes())['archives']):
        raise ValueError(f'Unverified preview archive input {path}')
    known = {'collections': 'publication', 'runtime-fields': 'fields'}.get(generation.parent.name)
    if known and interface.get('collections', {}).get(known) != generation.name:
        raise ValueError(f'Preview root did not authorize {generation}')
    return digest


def native_command(command, stdout, stderr, *, cwd, env, timeout):
    try:
        result = subprocess.run(command, cwd=cwd, env=env, stdin=subprocess.DEVNULL,
                                capture_output=True, timeout=timeout)
    except subprocess.TimeoutExpired as error:
        result = subprocess.CompletedProcess(command, 124, error.stdout or b'', error.stderr or b'')
    except OSError as error:
        result = subprocess.CompletedProcess(command, 125, b'', str(error).encode())
    stdout.write_bytes(result.stdout)
    stderr.write_bytes(result.stderr)
    return result


def capture(args):
    runtime, controls = corpus()
    preview, sdk = args.preview.resolve(), args.sdk.resolve()
    work = args.work.resolve()
    if any(work.is_relative_to(path) or path.is_relative_to(work) for path in (preview, sdk)):
        raise ValueError('Preview inputs and capture work must be separate trees')
    info = assert_reference(sdk, args.pin)
    compiler = preview / 'compiler'
    files = {path.relative_to(compiler).as_posix(): sha(path)
             for path in sorted(compiler.rglob('*.php')) if path.relative_to(compiler).parts[0] not in ('tests', 'docs', 'examples')}
    if 'main.php' not in files:
        raise ValueError('Expected a preview compiler checkout or archive')
    work.mkdir(parents=True)
    env = dict(os.environ, XDEBUG_MODE='off')
    rows = {}
    report = dict(format=FORMAT, preview=str(preview), sdk=str(sdk), pin=args.pin, sdk_backend=info['backend'],
                  target=args.target, compiler=hashlib.sha256(json.dumps(files, sort_keys=True).encode()).hexdigest(),
                  compiler_main=files['main.php'], records=rows,
                  cxx=subprocess.check_output(['clang++-18', '--version'], text=True).splitlines()[0])
    output = work / 'reference.json'
    for name in dict.fromkeys(args.case):
        family = runtime if name in runtime.CASES else controls
        base = work / name
        base.mkdir(parents=True)
        app = base / 'app'
        family.prepare(name, app)
        row = rows[name] = dict(sources=canonical_sources(app), modules=requested(app))
        missing = sorted(set(row['modules']) - info['modules'].keys())
        if missing:
            row.update(state='unavailable', reason='Missing preview modules: ' + ', '.join(missing))
        else:
            config = base / 'toolchain.json'
            config.write_text(json.dumps(dict(cxx='clang++-18', flags=['-std=c++23', '-stdlib=libc++', '-O1'],
                                               cache=str(work / 'cache'), sdk=dict(root=str(sdk.parent), sha256=args.pin))))
            command = [args.php, compiler / 'main.php', 'build', app, sdk / 'native-layout/facts.json',
                       base / 'generated', base / 'bin', config, '--ir-' + args.target]
            built = native_command(command, base / 'build.out', base / 'build.err', cwd=preview, env=env, timeout=args.timeout)
            row['build'] = dict(status=built.returncode, log=str(base.relative_to(work)))
            if built.returncode:
                row.update(state='unavailable', reason='Preview build did not produce a comparator')
            else:
                receipt = Path(json.loads(built.stdout)['manifest'])
                links = [Path(path).resolve(strict=True) for path in json.loads(receipt.read_bytes())['link_inputs']]
                if not links:
                    raise ValueError(f'Preview did not state its link inputs for {name}')
                linked = {path.relative_to(sdk).as_posix(): reference_link(sdk, info, path) for path in links}
                program = base / 'bin/program'
                trace_file = base / 'trace.json'
                checked = native_command(observe_command(name, program, trace_file), base / 'behavior.out',
                                         base / 'behavior.err', cwd=base, env=env, timeout=args.timeout)
                observations = read_trace(trace_file)
                if checked.returncode or not observations:
                    row.update(state='unavailable', reason='Preview did not satisfy the original witness', traces=observations)
                else:
                    row.update(state='verified', executable=sha(program), manifest=sha(receipt),
                               link_inputs=linked,
                               traces=observations)
        output.write_text(json.dumps(report, indent=2, sort_keys=True) + '\n')
        print(name, row['state'], flush=True)
    print(output, sha(output), flush=True)


def reference_capture(path, pin):
    if path is None:
        return {}, None
    if not pin or sha(path) != pin:
        raise ValueError('The P01 reference capture must match its separately supplied SHA-256')
    report = json.loads(path.read_bytes())
    if report.get('format') != FORMAT or not report.get('pin') or not report.get('compiler'):
        raise ValueError('Invalid P01 native reference capture')
    source = {key: report[key] for key in ('pin', 'compiler', 'compiler_main', 'target', 'sdk_backend')}
    return report['records'], dict(source, capture=pin, path=str(path))


def installed_expectations(name, traces):
    # Alpha keeps the exact absent-callable execution trace and its Runtime 2 diagnostic.
    preview = dict(args=['x'], status=1, stdout_hex=b'16:11:10:5:12:12:12:12:15:11A'.hex(),
                   stderr_hex=b'std::exception\n'.hex())
    if name != 'callables' or not traces or preview not in traces:
        return traces, None
    installed = dict(preview, stderr_hex=b'empty_owner\n'.hex())
    return [installed if trace == preview else trace for trace in traces], dict(preview=preview, runtime2=installed)


def offline(ctx, profile):
    runtime, controls = corpus()
    projects = {name: runtime for name in runtime.CASES} | {name: controls for name in controls.CASES}
    if len(projects) != len(runtime.CASES) + len(controls.CASES):
        raise ValueError('The P01 oracle and control inventories have duplicate names')
    selected = set(ctx.args.p01_case or projects)
    if not selected <= projects.keys():
        raise ValueError(f'Unknown P01 offline fixtures: {sorted(selected - projects.keys())}')
    references, provenance = reference_capture(ctx.args.p01_reference, ctx.args.p01_reference_sha256)
    results = []
    for name, family in projects.items():
        relative_driver = str((original_driver(name) if family is runtime else STANDARD / 'fixture_controls.py').relative_to(ROOT))
        if name not in selected:
            results.append(ctx.case(name, [profile], None, state='not-selected', reference=relative_driver,
                                    reason='Outside this focused offline selection.'))
            continue
        app = ctx.current / ('offline-' + quote(name, safe=''))
        family.prepare(name, app)
        source = canonical_sources(app)
        modules = requested(app)
        packages = ctx.stage_reports[profile]['packages']
        missing = sorted(module for module in modules if module not in packages or 'error' in packages[module])
        if missing:
            results.append(ctx.case(name, [profile], None, state='unavailable', reference=relative_driver,
                                    source_inputs=source, missing_modules=missing,
                                    reason='Required Runtime 2 modules are absent or invalid.'))
            continue
        reference = references.get(name)
        paired = bool(reference and reference.get('state') == 'verified' and reference.get('sources') == source
                      and reference.get('traces'))
        native = dict(provenance, state=reference.get('state'), executable=reference.get('executable'),
                      manifest=reference.get('manifest'), link_inputs=reference.get('link_inputs'),
                      reason=reference.get('reason') if reference.get('sources') == source else 'Preview source identities differ.') if reference else None
        preview_traces = reference['traces'] if paired else None
        expected, approved_diagnostic = installed_expectations(name, preview_traces)
        for mode in ('debug', 'release'):
            facts = dict(reference=relative_driver, source_inputs=source, native=native)
            if approved_diagnostic:
                facts.update(preview_traces=preview_traces, approved_diagnostic=approved_diagnostic)
            try:
                program, artifacts = ctx.build(name, profile, mode, app)
            except (OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
                results.append(ctx.case(name, [profile], mode, state='failed', outcome='installed-build',
                                        reason=str(error), **facts))
                continue
            trace_file = app / ('observations-' + mode + '.json')
            observed, log = ctx.command(name + '-original-witness', observe_command(name, program, trace_file), cwd=app)
            traces = read_trace(trace_file)
            if paired and traces and traces != expected:
                state, outcome = 'failed', 'native-behavior-difference'
            elif observed.returncode or not traces:
                state, outcome = 'failed', 'original-oracle'
            elif paired:
                state, outcome = 'observed', 'paired-native'
            elif family is runtime:
                state, outcome = 'observed', 'original-frozen-oracle'
            else:
                state, outcome = 'partial', 'native-reference-required'
            results.append(ctx.case(name, [profile], mode, state=state, outcome=outcome, log=log,
                                    artifacts=artifacts, traces=traces, expected=expected,
                                    oracle_status=observed.returncode,
                                    reason='This control needs a verified preview trace for the same source.'
                                    if outcome == 'native-reference-required' else None, **facts))
    return results


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_subparsers(dest='mode', required=True)
    freeze = modes.add_parser('capture')
    freeze.add_argument('work', type=Path)
    freeze.add_argument('--preview', type=Path, required=True)
    freeze.add_argument('--sdk', type=Path, required=True)
    freeze.add_argument('--pin', required=True, help='independently recorded SHA-256 of the native preview SDK interface')
    freeze.add_argument('--target', choices=('cpp', 'llvm'), default='cpp')
    freeze.add_argument('--php', default='php')
    freeze.add_argument('--timeout', type=int, default=120)
    freeze.add_argument('--case', action='append', required=True)
    observe = modes.add_parser('observe')
    observe.add_argument('name')
    observe.add_argument('program', type=Path)
    observe.add_argument('output', type=Path)
    module = modes.add_parser('observe-module')
    module.add_argument('name')
    module.add_argument('program', type=Path)
    module.add_argument('work', type=Path)
    args = parser.parse_args()
    if not __debug__:
        parser.error('Qualification needs enabled assertions')
    if args.mode == 'capture':
        runtime, controls = corpus()
        if set(args.case) - set(runtime.CASES + controls.CASES):
            parser.error('Unknown frozen P01 fixture')
        capture(args)
    elif args.mode == 'observe':
        child_observe(args.name, args.program.resolve(strict=True), args.output)
    else:
        observe_module(args.name, args.program.resolve(strict=True), args.work)


if __name__ == '__main__':
    main()
