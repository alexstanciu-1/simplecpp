"""Instrument one original, observed E06 client from an existing installed replay."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shlex
import shutil
import subprocess

from support_replay import VARIANTS, artifact_record, compiler_inputs, digest, git, member, package_info, stage_info, write_json
from support_witnesses import RELEASE, physical_export_symbols, reference


CPU = '-march=x86-64-v2'
CHECKS = ('--no-default-config', '-O1', '-g', CPU, '-Wno-override-module', '-fsanitize=address,undefined',
          '-fno-sanitize-recover=all', '-fno-omit-frame-pointer')
IR_DEFINITION = re.compile(r'^(define [^\n]*?\)(?: [\w.]+)*) \{', re.M)
PTRACE = re.compile(rb'==\d+==LeakSanitizer has encountered a fatal error\.\n'
                    rb'==\d+==HINT: For debugging, try setting environment variable LSAN_OPTIONS=verbosity=1:log_threads=1\n'
                    rb'==\d+==HINT: LeakSanitizer does not work under ptrace \(strace, gdb, etc\)\n')


def run(args, *, cwd=None, env=None, checked=True):
    result = subprocess.run(args, cwd=cwd, env=env, capture_output=True, timeout=30)
    if checked and result.returncode:
        raise ValueError(f'{args[0]} failed ({result.returncode}): {os.fsdecode(result.stderr).strip()}')
    return result


def outcome(result):
    return result.returncode, result.stdout, result.stderr


def definitions(path, symbols):
    words = run(['nm', '--defined-only', path]).stdout.decode().split()
    return {name: words.count(symbol) for name, symbol in symbols.items()}


def instrument(source, destination):
    text = source.read_text()
    modified, count = IR_DEFINITION.subn(r'\1 sanitize_address {', text)
    if count != len(re.findall(r'^define ', text, re.M)) or 'sanitize_address' in text:
        raise ValueError(f'Unexpected LLVM definitions in {source}')
    destination.write_text(modified)
    return dict(ordinary_ir=digest(source), instrumented_ir=digest(destination), definitions=count)


def read_replay(path, case, modes):
    receipt = path.with_suffix('.sha256').read_text().split()
    if receipt != [digest(path), path.name]:
        raise ValueError('The E06 replay report differs from its final receipt')
    report = json.loads(path.read_bytes())
    if report['format'] != 'runtime-2-support-replay-v1' or not report['stage_inputs_unchanged']:
        raise ValueError('Expected a finalized E06 replay with an unchanged SDK')
    row = report['rows']['E06']
    selected = [item for item in row['observations'] if item['case'] == case and item['variant'] in modes]
    if len(selected) != len(modes) or {item['variant'] for item in selected} != set(modes):
        raise ValueError(f'Missing original E06 records for {case}')
    for item in selected:
        if item['state'] != 'observed':
            raise ValueError(f'{case} {item["variant"]} lacks an ordinary passing build: {item.get("reason", item["state"])}')
    return report, row, selected


def verify_client(app, item, source, expected, symbols, pinned_archives, primary):
    mode = item['variant']
    recorded = item['artifacts']
    executable = Path(recorded['executable_path'])
    actual = artifact_record(app, executable, mode)
    if actual != recorded or (app / 'main.phs').read_bytes() != source:
        raise ValueError(f'Ordinary client artifacts differ from the replay: {app} ({mode})')
    if not pinned_archives <= actual['link_archives'].keys() or str(primary) not in actual['link_archives']:
        raise ValueError('The ordinary caller lacks its detached package inputs')
    found = definitions(executable, symbols)
    if set(found.values()) != {1} or found != item['archive_definition_counts']:
        raise ValueError(f'Ordinary client export definitions changed: {found}')
    [observation] = item['observations']
    if (observation['state'] != 'observed' or observation['args']
            or observation['expected'] != dict(status=expected[0], stdout_hex=expected[1].hex(), stderr_hex=expected[2].hex())
            or outcome(run([executable], cwd=app, checked=False)) != expected):
        raise ValueError(f'Original source oracle mismatch: {app} ({mode})')
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    if receipt['link_inputs'].count(str(primary)) != 1:
        raise ValueError('Expected exactly one ordinary primary provider archive input')
    return generated, receipt


def provider_sources(directory, primary):
    names = run(['ar', 't', primary]).stdout.decode().splitlines()
    if not names or len(set(names)) != len(names):
        raise ValueError('Expected an ordered set of provider archive members')
    units = []
    for name in names:
        if not re.fullmatch(r'[0-9a-f]{64}\.o', name):
            raise ValueError(f'Unexpected provider archive member: {name}')
        payload = run(['ar', 'p', primary, name]).stdout
        object_digest = hashlib.sha256(payload).hexdigest()
        source = member(directory, Path(name).with_suffix('.ll').name)
        stamp = member(directory, name + '.sha256').read_text()
        if (not source.is_file() or digest(member(directory, name)) != object_digest
                or not re.fullmatch('[0-9a-f]{64}' + object_digest, stamp)):
            raise ValueError(f'Ordinary publisher object does not match the archive: {name}')
        units.append((name, source, object_digest))
    return units


def build_instrumented_provider(directory, primary, work):
    units = provider_sources(directory, primary)
    clang = shutil.which('clang')
    if clang is None:
        raise ValueError('The ordinary Clang driver is unavailable')
    flags = ['--no-default-config', '-O0', '-g', CPU, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir']
    rule = re.search(r'^  command = (.*) -c \$in -o \$out$', (directory / 'build.ninja').read_text(), re.M)
    if rule is None:
        raise ValueError('Expected the ordinary Debug publisher code generation rule')
    driver, *options = shlex.split(rule[1])
    if Path(driver).resolve() != Path(clang).resolve() or options != flags:
        raise ValueError('The retained publisher did not use this Clang and the ordinary Debug flags')
    rebuilt = work / 'publisher-ordinary'
    transformed = work / 'publisher-instrumented'
    rebuilt.mkdir()
    transformed.mkdir()
    for name, source, expected in units:
        shutil.copyfile(source, rebuilt / source.name)
        run([clang, *flags, '-c', source.name, '-o', name], cwd=rebuilt)
        if digest(rebuilt / name) != expected:
            raise ValueError(f'Retained publisher IR does not reproduce archive member {name}')
    records = {}
    for name, source, expected in units:
        copied = transformed / source.name
        records[name] = instrument(source, copied) | {'ordinary_object': expected}
        run([clang, *CHECKS, '-x', 'ir', '-c', copied.name, '-o', name], cwd=transformed)
        records[name]['instrumented_object'] = digest(transformed / name)
    archive = transformed / 'provider-asan.a'
    run(['ar', 'rcs', archive, *records], cwd=transformed)
    if run(['ar', 't', archive]).stdout.decode().splitlines() != list(records):
        raise ValueError('Instrumented provider archive member order changed')
    return archive, records


def observe(work, generated, receipt, primary, instrumented, symbols, expected, leak_check):
    work.mkdir()
    units = {}
    for source, filename in receipt['sources'].items():
        units[source] = instrument(generated / filename, work / filename)
    links = [str(instrumented) if path == str(primary) else path for path in receipt['link_inputs']]
    executable = work / 'program'
    run(['clang', *CHECKS, *[work / name for name in receipt['sources'].values()], *links, '-o', executable])
    if set(definitions(executable, symbols).values()) != {1}:
        raise ValueError('Instrumented program changed the imported export definitions')
    checks = {}
    for name, symbol in ({'entry': 'main'} | symbols).items():
        assembly = run(['objdump', '--disassemble=' + symbol, executable]).stdout
        checks[name] = len(re.findall(rb'\bcall[^\n]*<__asan_report_', assembly))
    if not checks['entry'] or not any(count for name, count in checks.items() if name != 'entry'):
        raise ValueError(f'Missing address checks in caller or provider: {checks}')
    env = os.environ | {'ASAN_OPTIONS': f'halt_on_error=1:detect_leaks={int(leak_check)}'}
    actual = run([executable], cwd=work, env=env, checked=False)
    (work / 'stdout').write_bytes(actual.stdout)
    (work / 'stderr').write_bytes(actual.stderr)
    state = 'failed'
    if outcome(actual) == expected:
        state = 'observed'
    elif (leak_check and actual.returncode == 1 and actual.stdout == expected[1]
          and actual.stderr.startswith(expected[2]) and PTRACE.fullmatch(actual.stderr[len(expected[2]):])):
        state = 'leak-check-unavailable'
    return dict(state=state, artifact=digest(executable), exit_status=actual.returncode,
                leak_check=leak_check, checks=checks, link_inputs=links, caller_units=units)


def verify(args):
    replay, row, selected = read_replay(args.replay, args.case, args.mode or list(VARIANTS))
    sdk = Path(replay['sdks']['core']['path']).resolve()
    target = json.loads((sdk / 'compiler/metadata/installed-target.json').read_bytes())
    if target['id'] != 'linux-x86_64' or '-march=' + target['cpu'] != CPU:
        raise ValueError('Expected the Linux x86-64-v2 SDK for the E06 instrumentation replay')
    root = args.replay.parent
    if any(args.work.is_relative_to(path) or path.is_relative_to(args.work) for path in (sdk, root)):
        raise ValueError('Use a new work directory separate from the SDK and replay')
    inputs = compiler_inputs(replay['revision'])
    object_format = git('rev-parse', '--show-object-format')
    before = stage_info(sdk, 'core', inputs, object_format)
    if before != replay['sdks']['core']:
        raise ValueError('Current Core SDK differs from the E06 replay')
    physical = RELEASE / 'physical.py'
    source = RELEASE / (args.case + '.phs')
    if replay['oracle_files'].get(reference(physical)) != digest(physical):
        raise ValueError('Original physical oracle differs from the E06 replay')
    oracle = runpy.run_path(str(physical))
    stdout, required, _ = oracle['CASES'][args.case]
    checked = args.case == 'physical_checked'
    expected = int(checked), stdout.encode(), b'integer_cast_out_of_range\n' if checked else b''
    support = member(root, 'E06/support')
    package = package_info(support)
    pin = package['publication']
    interface = member(support, pin + '/interface.json')
    paths = {str(member(interface.parent, archive + '.a')) for archive in package['archives']}
    provider = member(root, 'E06/retired-library-source')
    if (provider / 'ops.phs').read_text() != oracle['LIBRARY'] or list(support.rglob('*.phs')):
        raise ValueError('Expected the original publisher sources and a detached consumer package')
    publisher = member(provider, '.scpp/debug/compiler/generated/library-llvm')
    primary = member(interface.parent, digest(publisher / 'provider.a') + '.a')
    if str(primary) not in paths:
        raise ValueError('The retained ordinary provider archive differs from the pinned package')
    exports = physical_export_symbols(json.loads(interface.read_bytes())['functions'])
    symbols = {key: exports[key] for key in required}
    app = member(root, 'E06/' + args.case)
    verified = {}
    for item in selected:
        if item['detached_package'] != pin:
            raise ValueError('Caller replay has a different detached publication pin')
        verified[item['variant']] = verify_client(app, item, source.read_bytes(), expected, symbols, paths, primary)
    args.work.mkdir()
    archive, members = build_instrumented_provider(publisher, primary, args.work)
    variants = {}
    for mode, (generated, receipt) in verified.items():
        result = observe(args.work / mode, generated, receipt, primary, archive, symbols, expected, not args.no_leak_check)
        variants[mode] = result
        print(args.case, mode, result['state'], flush=True)
    for item in selected:
        verify_client(app, item, source.read_bytes(), expected, symbols, paths, primary)
    unchanged = stage_info(sdk, 'core', inputs, object_format) == before and package_info(support) == package
    gaps = [{key: item[key] for key in ('case', 'variant', 'state', 'reason') if key in item}
            for item in row['observations'] if item['state'] != 'observed']
    write_json(args.work / 'report.json', dict(revision=replay['revision'], case=args.case, source_replay=digest(args.replay),
               ordinary_publication=pin, ordinary_archive=digest(primary), instrumented_archive=digest(archive),
               provider_members=members, variants=variants, stage_and_package_unchanged=unchanged,
               unmatched_original_clients=gaps, original_replay_gaps=row['gaps']))
    if any(result['state'] == 'leak-check-unavailable' for result in variants.values()):
        print('LeakSanitizer cannot attach in this host harness. See the saved stderr.', flush=True)
    return unchanged and all(item['state'] == 'observed' for item in variants.values())


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('replay', type=Path, help='existing support_replay.py E06 report.json')
    parser.add_argument('work', type=Path, help='new directory for the instrumented copies')
    parser.add_argument('--case', default='physical_large', choices=(
        'physical', 'physical_checked', 'physical_replace', 'physical_budget', 'physical_large'))
    parser.add_argument('--mode', action='append', choices=VARIANTS, help='default: both recorded build modes')
    parser.add_argument('--no-leak-check', action='store_true', help='run AddressSanitizer without the leak phase')
    args = parser.parse_args()
    args.replay = args.replay.resolve()
    args.work = args.work.resolve()
    try:
        raise SystemExit(0 if verify(args) else 1)
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as error:
        parser.exit(1, f'E06 instrumented replay: {error}\n')
