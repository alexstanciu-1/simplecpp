"""Observe installed worker completion, owned error handoff and result rollback."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tarfile
import tempfile

from check import FIXTURE, installed_worker_links, instrument, run

sys.path.insert(0, str(FIXTURE.parent))
from support_replay import ROOT, VARIANTS, artifact_record, compiler_inputs, digest, git, package_info, stage_info, write_json
from switch_rehearsal import tree, tree_identity

THUNK = re.compile(
    r'(^define internal void @submit\.segment\.batch\.\d+\.job\.(\d+)'
    r'\(ptr %context\) \{\n.*?)(  ret void\n\})', re.MULTILINE | re.DOTALL)
SELECT = re.compile(
    r'^(  (%segment\.batch\.\d+\.failed) = icmp ne i64 '
    r'(%segment\.batch\.\d+\.job\.2\.pending), 0)$', re.MULTILINE)
GROW = re.compile(r'^  %segment\.batch\.\d+\.grown = call i1 .*$', re.MULTILINE)
HOST_STORE = re.compile(
    r'(^define hidden i64 @[^ (]+\(ptr %frame, i64 %value\) \{\nentry:\n'
    r'  %command = getelementptr (%r_[A-Za-z0-9_]+), ptr %frame, i32 0, i32 3\n)'
    r'(  store atomic i64 %value, ptr %command release, align 8\n)', re.MULTILINE)


def patch_app(source):
    def completed(match):
        return (match[1] + '  %proof.state = extractvalue { i64, i64 } %result, 1\n'
                + f'  call void @proof_completed(i64 {match[2]}, i64 %proof.state)\n' + match[3])

    text, thunks = THUNK.subn(completed, source)
    text, selectors = SELECT.subn(r'  call void @proof_selected(i64 \3)\n\1', text)
    text, growing = GROW.subn(r'  call void @proof_grow()\n\g<0>', text)
    assert (thunks, selectors, growing) == (3, 1, 1), (thunks, selectors, growing)
    return (text + '\ndeclare void @proof_completed(i64, i64)\n'
            'declare void @proof_selected(i64)\ndeclare void @proof_grow()\n')


def patch_host(source):
    def completed(match):
        return (match[1] + f'  %proof.address = getelementptr {match[2]}, ptr %frame, i32 0, i32 5\n'
                '  %proof.ordinal = load i64, ptr %proof.address\n'
                + match[3] + '  call void @proof_published(i64 %value, i64 %proof.ordinal)\n')

    text, count = HOST_STORE.subn(completed, source)
    assert count == 1, count
    return text + '\ndeclare void @proof_published(i64, i64)\n'


def build_observed(stage, work, manifest, generated, sanitize):
    archive, *companions = installed_worker_links(stage, manifest)
    members = run(['ar', 't', archive]).stdout.decode().splitlines()
    assert members and all(member.endswith('.o') for member in members)
    publisher = stage / 'worker-probe-build/library-llvm'
    flags = ['-O1', '-Wno-override-module']
    if sanitize:
        flags += ['-g', '-fno-omit-frame-pointer', '-fsanitize=address,undefined']

    def build_object(name, text):
        unit = work / (name + '.ll')
        unit.write_text(text)
        if sanitize:
            unit = instrument(unit, work, 'address')
        target = work / (name + '.o')
        run(['clang', *flags, '-c', unit, '-o', target])
        return target

    app_objects = []
    for key, filename in manifest['sources'].items():
        source = (generated / filename).read_bytes()
        assert hashlib.sha256(source).hexdigest() == manifest['artifacts'][filename]
        text = source.decode()
        if key == manifest['entry']:
            text = patch_app(text)
        app_objects.append(build_object(Path(filename).stem, text))

    provider_objects = []
    observed_host_units = 0
    for member in members:
        source = publisher / (Path(member).stem + '.ll')
        text = source.read_text()
        if HOST_STORE.search(text):
            observed_host_units += 1
            text = patch_host(text)
        provider_objects.append(build_object('provider-' + source.stem, text))
    assert observed_host_units == 1
    provider = work / 'observed-provider.a'
    run(['ar', 'rcs', provider, *provider_objects])
    executable = work / 'observed'
    run(['clang', *flags, '-std=c17', '-Wall', '-Wextra', '-Werror', '-pthread',
         '-Wl,--wrap=main,--wrap=malloc,--wrap=free', FIXTURE / 'observe_join.c', *app_objects, provider, *companions,
         '-o', executable])
    return executable


def restore_worker_sources(stage, work, revision):
    source = work / 'candidate'
    archive = work / 'worker-sources.tar'
    with archive.open('wb') as output:
        subprocess.run(['git', '-C', ROOT, 'archive', revision, 'runtime_2/workers',
                        'runtime_2/publish_worker_probe.php'], stdout=output, check=True)
    with tarfile.open(archive) as inputs:
        inputs.extractall(source, filter='data')
    shutil.copytree(source / 'runtime_2/workers', stage / 'workers', dirs_exist_ok=True)
    shutil.copyfile(source / 'runtime_2/publish_worker_probe.php', stage / 'publish_worker_probe.php')
    pinned = package_info(stage / 'runtime_2/worker-probe')
    output = work / 'republished'
    run(['php8.5', stage / 'publish_worker_probe.php', output])
    if package_info(output) != pinned:
        raise ValueError('Rebuilt worker archive does not match the installed publication')
    return pinned


def trace(result):
    return dict(status=result.returncode, stdout=result.stdout.decode(), stderr=result.stderr.decode())


def check_mode(stage, work, variant, sanitize, exact):
    work.mkdir()
    app = work / 'consumer'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(
        dict(name='consumer', general_api=True, entry='main.phs', sources=['main.phs', 'worker.phs'])))
    shutil.copyfile(FIXTURE / 'join_delivery.phs', app / 'main.phs')
    worker = app / 'worker.phs'
    shutil.copyfile(FIXTURE / 'join_delivery_worker.phs', worker)
    build = ['php8.5', stage / 'scpp', 'build', *VARIANTS[variant], app]
    original = worker.read_text()
    worker.write_text(original.replace('return $cell[1];', 'throw new Exception("authored worker error");'))
    denied = run(build, check=False)
    assert denied.returncode and b'MT safety:' in denied.stderr, denied
    worker.write_text(original)
    built = run(build)
    assert not built.stderr and len(built.stdout.splitlines()) == 1, built
    product = Path(os.fsdecode(built.stdout.strip()))
    artifacts = artifact_record(app, product, variant)
    assert artifacts['needed'] == ['libc.so.6'], artifacts
    generated = app / '.scpp' / variant / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    executable = build_observed(stage, work, manifest, generated, sanitize)
    completion = b'complete:2\ncomplete:1\ncomplete:0\n'
    waits = {}
    sanitizer_options = ('halt_on_error=1:detect_leaks=1' if exact else
                         os.environ.get('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0'))
    for mode in ('sleep', 'active'):
        env = {'SCPP_MT_WAIT': mode, 'ASAN_OPTIONS': sanitizer_options, 'UBSAN_OPTIONS': 'halt_on_error=1'}
        regular = run([product], check=False, env=env)
        assert (regular.returncode, regular.stdout, regular.stderr) == (1, b'2:3:4|1:99', b'Segment index\n'), regular
        normal = run([product, 'success'], env=env)
        assert (normal.stdout, normal.stderr) == (b'-9:-19:-29|3:-9', b''), normal
        failure = run([executable], check=False, env=env)
        assert (failure.returncode, failure.stdout, failure.stderr) == (
            1, regular.stdout, completion + b'release:1\nrelease:2\nselect:0\nSegment index\nrelease:0\n'), failure
        success = run([executable, 'success'], env=env)
        assert (success.stdout, success.stderr) == (
            normal.stdout, completion + b'select:none\ngrow:after-all-completions\n'), success
        refused = run([executable, 'success'], check=False, env={**env, 'PROOF_FAIL_GROW': '1'})
        assert (refused.returncode, refused.stdout) == (1, b'-9:-19:-29|1:99'), refused
        allocation = re.fullmatch(
            completion + rb'select:none\ngrow:after-all-completions\ninject:allocation:(\d+)\nallocation_failed\n',
            refused.stderr)
        assert allocation, refused
        waits[mode] = dict(ordinary_failure=trace(regular), ordinary_success=trace(normal),
                           observed_failure=trace(failure), observed_success=trace(success),
                           rejected_growth=trace(refused), rejected_bytes=int(allocation[1]))
        print(f'{variant} {mode}: completion 2→1→0, release 1/2 before selection 0, release 0 after reporting, '
              f'post-join {int(allocation[1])}-byte allocation rollback', flush=True)
    return dict(artifacts=artifacts, observed_executable=digest(executable), unsafe_worker=trace(denied), waits=waits)


def check(sdk, work, sanitize, revision=None):
    before = None
    if revision:
        inputs = compiler_inputs(revision)
        object_format = git('rev-parse', '--show-object-format')
        before = stage_info(sdk, 'core', inputs, object_format)
        if 'worker-probe' not in before['defaults'] or any('error' in package for package in before['packages'].values()):
            raise ValueError('Expected a verified Core SDK with ordinary worker activation')
        initial_tree = tree(sdk)
    stage = Path(shutil.copytree(sdk, work / 'installation', symlinks=True))
    if revision:
        provider = restore_worker_sources(stage, work, revision)
        if provider != before['packages']['worker-probe']:
            raise ValueError('The copied worker archive differs from the original SDK')
    else:
        run(['php8.5', stage / 'publish_text.php'])
        run(['php8.5', stage / 'publish_worker_probe.php', '--activate'])
        provider = package_info(stage / 'runtime_2/worker-probe')
    (stage / 'workers').rename(work / 'removed-sources')
    variants = VARIANTS if revision else ('debug',)
    observations = {variant: check_mode(stage, work / variant, variant, sanitize, bool(revision))
                    for variant in variants}
    if revision and (tree(sdk) != initial_tree or before != stage_info(sdk, 'core', inputs, object_format)):
        raise ValueError('The original Core SDK changed during qualification')
    report = work / 'report.json'
    witness_files = ('check_join_delivery.py', 'check.py', 'join_delivery.phs', 'join_delivery_worker.phs', 'observe_join.c')
    write_json(report, dict(format='runtime-2-r04-after-join-v1', revision=revision, core=before,
                            core_tree=tree_identity(initial_tree) if revision else None,
                            worker=provider, sanitizers=sanitize, leak_check=bool(revision),
                            observations=observations, sources={name: digest(FIXTURE / name) for name in witness_files},
                            clang=run(['clang', '--version']).stdout.decode().strip()))
    report.with_suffix('.sha256').write_text(f'{digest(report)}  {report.name}\n')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--revision', help='exact product commit of an already activated Core SDK')
    parser.add_argument('--work', type=Path, help='new directory for retained artifacts and traces')
    args = parser.parse_args()
    if not __debug__:
        parser.error('Qualification requires enabled assertions')
    sdk = args.stage.resolve()
    revision = git('rev-parse', '--verify', args.revision + '^{commit}') if args.revision else None
    if revision and not args.work:
        parser.error('Exact qualification requires --work for retained evidence')
    if args.work:
        work = args.work.resolve()
        if work.is_relative_to(sdk) or sdk.is_relative_to(work):
            parser.error('Use a new work directory separate from the SDK')
        work.mkdir()
        check(sdk, work, args.sanitize or bool(revision), revision)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-installed-worker-join-') as name:
            check(sdk, Path(name), args.sanitize)
