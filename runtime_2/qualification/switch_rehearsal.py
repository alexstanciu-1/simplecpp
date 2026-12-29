"""Rehearse a sequential provider/backend switch using disposable installed SDK copies."""

import argparse
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess

from p01_differential import assert_reference, reference_link
from support_replay import (
    PIN, ROOT, VARIANTS, artifact_record, compiler_inputs, digest, digest_value,
    git, source_inputs, stage_info, write_json,
)


FIXTURE = ROOT / 'compiler/tests/fixtures/lowered_ir/records'
SOURCES = ('main.phs', 'model.phs', 'pricing.phs')
ENV = {'PATH': '/usr/bin:/bin', 'LANG': 'C', 'XDEBUG_MODE': 'off'}
BACKENDS = {'preview': 'LLVM', 'runtime2': 'LLVM 2'}


def tree(sdk):
    """Fingerprint installed files and refuse links that would reach outside a private copy."""
    entries = {}
    for path in sorted(sdk.rglob('*')):
        relative = path.relative_to(sdk).as_posix()
        status = path.lstat()
        if path.is_symlink():
            link = path.readlink()
            if link.is_absolute() or not path.resolve(strict=True).is_relative_to(sdk):
                raise ValueError(f'SDK link would escape the copied tree: {path}')
            content = ('link', str(link))
        elif stat.S_ISDIR(status.st_mode):
            content = ('directory',)
        elif stat.S_ISREG(status.st_mode):
            content = ('file', digest(path))
        else:
            raise ValueError(f'Unsupported entry in an installed SDK: {path}')
        entries[relative] = (status.st_mode, status.st_mtime_ns, content)
    return entries


def tree_identity(entries):
    return digest_value({path: (mode, content) for path, (mode, _, content) in entries.items()})


def preview_identity(sdk, pin):
    selection = json.loads((sdk / 'sdk/selection.json').read_bytes())
    if selection != {'sha256': pin}:
        raise ValueError(f'The installed preview selection differs from the supplied pin: {sdk}')
    package = sdk / 'sdk' / pin
    interface = assert_reference(package, pin)
    return dict(provider=pin, publisher=interface['backend'], target=interface['target'],
                launcher=digest(sdk / 'scpp'))


def runtime2_identity(sdk, revision, profile, catalog_pin, fundamentals_pin):
    if digest(sdk / 'runtime_2/module.json') != catalog_pin:
        raise ValueError(f'The installed Runtime 2 catalog differs from the supplied pin: {sdk}')
    stage = stage_info(sdk, profile, compiler_inputs(revision), git('rev-parse', '--show-object-format'))
    if stage['fundamentals'] != fundamentals_pin:
        raise ValueError(f'The installed Runtime 2 compiler profile differs from the supplied fundamentals digest: {sdk}')
    if stage['missing_wide_modules'] or any('error' in package for package in stage['packages'].values()):
        raise ValueError(f'Incomplete Runtime 2 {profile} stage: {stage}')
    return dict(revision=revision, profile=profile, launcher=digest(sdk / 'scpp'), stage=stage)


def project(app):
    app.mkdir()
    for source in SOURCES:
        shutil.copyfile(FIXTURE / source, app / source)
    write_json(app / 'module.json', dict(name='switch-rehearsal', entry='main.phs', sources=SOURCES))


def snapshot(app, profile, *, executable=None):
    work = app / '.scpp' / profile / 'compiler'
    generated = work / 'generated'
    native = work / 'native'
    binary = executable if executable is not None else app / 'build' / profile / app.name
    units = sorted(generated.glob('*.ll'))
    objects = sorted(native.glob('llvm-objects/*.o'))
    assert units and objects, work
    files = [binary, generated / 'llvm-manifest.json', native / 'llvm-current/build.json', *units, *objects]
    return {str(path.relative_to(app)): dict(sha256=digest(path), mtime_ns=path.stat().st_mtime_ns,
                                             link=str(path.readlink()) if path.is_symlink() else None)
            for path in files}


class Rehearsal:
    def __init__(self, work, preview_pin):
        self.work = work
        self.active = work / 'active-checkpoint'
        self.preview_pin = preview_pin

    def launch(self, *arguments, status=0, app=None):
        checkpoint = self.active.resolve(strict=True)
        project_dir = app if app is not None else checkpoint / 'application'
        result = subprocess.run([checkpoint / 'sdk/scpp', *arguments], cwd=project_dir, env=ENV,
                                capture_output=True, timeout=30)
        event = dict(active=checkpoint.name, project=str(project_dir), argv=arguments, status=result.returncode,
                     stdout=result.stdout.decode(errors='replace'), stderr=result.stderr.decode(errors='replace'))
        with (self.work / 'events.jsonl').open('a') as log:
            log.write(json.dumps(event) + '\n')
        assert result.returncode == status, (event, status)
        return result

    def select(self, lane):
        pending = self.work / 'pending-checkpoint'
        pending.symlink_to(lane, target_is_directory=True)
        os.replace(pending, self.active)
        version = self.launch('--version')
        assert version.stdout.splitlines()[-1].decode() == 'Backend ' + BACKENDS[lane] and not version.stderr

    def application(self, prepare=False):
        app = self.active.resolve() / 'application'
        for profile, flags in VARIANTS.items():
            product = app / 'build' / profile / 'application'
            if prepare:
                checked = self.launch('check', *flags)
                assert not checked.stdout and not checked.stderr and not product.exists()
            built = self.launch('build', *flags)
            assert Path(built.stdout.decode().strip()) == product and not built.stderr
            for arguments, expected in [((), 180), (('one argument',), 104)]:
                executed = self.launch('run', *flags, '--', *arguments, status=expected)
                assert not executed.stdout and not executed.stderr
        return launch_snapshots(app)

    def audit(self, lane):
        sdk = self.work / lane / 'sdk'
        app = self.work / lane / 'application'
        assert not list(app.rglob('*.cpp'))
        if lane == 'runtime2':
            assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
            assert not (sdk / 'compiler/05_backend/emit_llvm/unit.php').exists()
        records = {}
        for profile in VARIANTS:
            binary = app / 'build' / profile / 'application'
            manifest = app / '.scpp' / profile / 'compiler/generated/llvm-manifest.json'
            if lane == 'runtime2':
                record = artifact_record(app, binary, profile)
                assert record['needed'] == ['libc.so.6'], record
                assert all(Path(path).is_relative_to(sdk) for path in record['link_archives']), record
            else:
                data = json.loads(manifest.read_bytes())
                assert data['format'] == 'scpp-llvm-text-v1' and data['link_inputs']
                assert not any(data.get(key) for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
                assert not any(data['adapters'].values())
                package = sdk / 'sdk' / self.preview_pin
                interface = json.loads((package / 'interface.json').read_bytes())
                archives = {path: reference_link(package, interface, Path(path)) for path in data['link_inputs']}
                record = dict(executable=digest(binary), manifest=digest(manifest), link_archives=archives)
            records[profile] = record
        write_json(self.work / (lane + '-artifacts.json'), records)

    def verify(self):
        self.select('preview')
        original = self.application(prepare=True)
        self.audit('preview')
        candidate = self.work / 'runtime2'
        registry = candidate / 'sdk/compiler/generated/types/registry.php'
        saved = self.work / 'withheld-candidate-registry'
        registry.rename(saved)
        try:
            self.select('runtime2')
            for action in ('check', 'build', 'run'):
                denied = self.launch(action, '--diagnostics=json', status=1)
                errors = json.loads(denied.stderr)['diagnostics']
                assert 'republish' in errors[0]['message'].lower() and not denied.stdout
            assert not (candidate / 'application/build').exists()
            self.select('preview')
            assert self.application() == original
        finally:
            saved.rename(registry)
        self.select('runtime2')
        promoted = self.application(prepare=True)
        self.audit('runtime2')
        self.reject_warm_candidate(registry, saved, original, promoted)
        self.select('preview')
        assert self.application() == original
        assert launch_snapshots(candidate / 'application') == promoted
        self.select('runtime2')
        assert self.application() == promoted
        self.select('preview')
        assert self.application() == original
        write_json(self.work / 'preservation.json', dict(preview=original, runtime2=promoted))

    def reject_warm_candidate(self, registry, saved, original, promoted):
        projects = {lane: self.work / lane / 'application' for lane in BACKENDS}
        expected = dict(preview=original, runtime2=promoted)
        registry.rename(saved)
        observations = []
        try:
            for profile, flags in VARIANTS.items():
                for action in ('check', 'build', 'run'):
                    denied = self.launch(action, *flags, '--diagnostics=json', status=1)
                    errors = json.loads(denied.stderr)['diagnostics']
                    assert 'republish' in errors[0]['message'].lower() and not denied.stdout
                    assert {lane: launch_snapshots(app) for lane, app in projects.items()} == expected
                    observations.append(dict(profile=profile, action=action, status=denied.returncode,
                                             diagnostics=errors))
        finally:
            saved.rename(registry)
        assert self.application() == promoted
        write_json(self.work / 'warm-rejection.json', dict(observations=observations,
                   withheld_registry=digest(registry), unchanged_artifacts=sum(
                       len(files) for profiles in expected.values() for files in profiles.values())))

    def shared_directory(self):
        """Contrast in-place rebuilding with preservation in the paired lanes."""
        app = self.work / 'shared-output-control'
        project(app)
        observations = []
        for lane in ('preview', 'runtime2', 'preview'):
            self.select(lane)
            result = self.launch('run', app=app, status=180)
            assert not result.stdout and not result.stderr
            artifacts = snapshot(app, 'debug')
            observations.append(dict(lane=lane, executable=artifacts[f'build/debug/{app.name}'],
                                     manifest=artifacts['.scpp/debug/compiler/generated/llvm-manifest.json']))
        for artifact in ('executable', 'manifest'):
            assert observations[0][artifact]['sha256'] == observations[-1][artifact]['sha256']
        write_json(self.work / 'shared-output.json', observations)


def launch_snapshots(app):
    return {profile: snapshot(app, profile) for profile in VARIANTS}


def qualify(args):
    work = args.work.resolve()
    sources = {lane: getattr(args, lane + '_sdk').resolve(strict=True) for lane in BACKENDS}
    for path in sources.values():
        if not path.is_dir() or work.is_relative_to(path) or path.is_relative_to(work):
            raise ValueError(f'Use a fresh work directory outside both installed SDKs: {work}')
    revision = git('rev-parse', '--verify', '--end-of-options', args.runtime2_revision + '^{commit}')
    if args.runtime2_revision != revision:
        raise ValueError('Supply the exact Runtime 2 compiler commit')
    for pin in (args.preview_pin, args.runtime2_catalog, args.runtime2_fundamentals):
        if not PIN.fullmatch(pin):
            raise ValueError('SDK pins must be full lowercase SHA-256 digests')

    work.mkdir(parents=True)
    originals = {lane: tree(path) for lane, path in sources.items()}
    try:
        identities = {}
        for lane, source in sources.items():
            private = work / lane / 'sdk'
            shutil.copytree(source, private, symlinks=True)
            fingerprint = tree_identity(originals[lane])
            if tree_identity(tree(private)) != fingerprint:
                raise ValueError(f'SDK changed during the private copy: {source}')
            identity = (preview_identity(private, args.preview_pin) if lane == 'preview'
                        else runtime2_identity(private, revision, args.runtime2_profile,
                                               args.runtime2_catalog, args.runtime2_fundamentals))
            identities[lane] = dict(input=str(source), copy=str(private), tree_sha256=fingerprint,
                                    entries=len(originals[lane]), **identity)
            project(work / lane / 'application')
        write_json(work / 'identities.json', identities)
        inputs = {lane: source_inputs(work / lane / 'application') for lane in BACKENDS}
        assert inputs['preview'] == inputs['runtime2']
        write_json(work / 'source-inputs.json', inputs)
        rehearsal = Rehearsal(work, args.preview_pin)
        rehearsal.verify()
        if args.shared_directory_control:
            rehearsal.shared_directory()
        assert {lane: source_inputs(work / lane / 'application') for lane in BACKENDS} == inputs
        assert rehearsal.active.readlink() == Path('preview')
    finally:
        for lane, source in sources.items():
            assert tree(source) == originals[lane], f'Supplied SDK changed: {source}'
    receipts = ['identities.json', 'events.jsonl', 'source-inputs.json', 'preservation.json',
                'preview-artifacts.json', 'runtime2-artifacts.json', 'warm-rejection.json']
    if args.shared_directory_control:
        receipts.append('shared-output.json')
    report = work / 'report.json'
    write_json(report, dict(format='runtime-2-switch-rehearsal-v1', revision=revision,
                            profile=args.runtime2_profile, sdk_inputs_unchanged=True, final_checkpoint='preview',
                            driver=digest(Path(__file__)), receipts={name: digest(work / name) for name in receipts}))
    report.with_suffix('.sha256').write_text(f'{digest(report)}  {report.name}\n')
    print('Preview and Runtime 2 passed isolated promotion and rollback in Debug and Release.', flush=True)
    print(f'Both supplied SDKs were preserved. Receipts: {work}', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--preview-sdk', type=Path, required=True)
    parser.add_argument('--preview-pin', required=True)
    parser.add_argument('--runtime2-sdk', type=Path, required=True)
    parser.add_argument('--runtime2-revision', required=True)
    parser.add_argument('--runtime2-profile', choices=('core', 'wide'), required=True)
    parser.add_argument('--runtime2-catalog', required=True, help='SHA-256 of runtime_2/module.json')
    parser.add_argument('--runtime2-fundamentals', required=True, help='SHA-256 of compiler/generated/fundamentals.json')
    parser.add_argument('--shared-directory-control', action='store_true')
    if not __debug__:
        parser.error('Keep Python assertions enabled for this qualification')
    try:
        qualify(parser.parse_args())
    except (OSError, ValueError) as error:
        parser.exit(1, f'{error}\n')
