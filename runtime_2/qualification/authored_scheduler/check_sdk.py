"""Qualify the ordinary cooperative async SDK installation."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import tempfile

import check_installed as installed


def qualify(work):
    initial = work / 'assembled-sdk'
    sdk = work / 'relocated async sdk'
    ordinary = work / 'ordinary'
    ordinary.mkdir()
    (ordinary / 'module.json').write_text('{"name":"ordinary","entry":"main.phs"}\n')
    (ordinary / 'main.phs').write_text('$table mixed=[]; $table["selected"]=84; echo (int)$table["selected"];\n')
    args = ('bash', installed.REPO / 'runtime_2/stage.sh')
    failed = work / 'unpublished-sdk'
    installed.run(*args, failed, '--cooperative-async', '--profile=invalid', expected=1)
    assert not failed.exists()
    installed.run(*args, initial, '--cooperative-async', '--profile=private-boxed-string-keys-v2')
    initial.rename(sdk)
    (sdk / 'cooperative').rename(work / 'retired-scheduler-source')
    launcher = sdk / 'scpp'
    selection = sdk / 'compiler/generated/private-cooperative/active'
    pin = selection.read_text()
    generation = selection.parent / pin.strip()
    interface = generation / 'interface.json'
    receipt = json.loads(interface.read_text())
    archive = generation / (receipt['archive'] + '.a')
    assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin.strip()
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem

    full = work / 'full'
    shutil.copytree(installed.FIXTURE, full)
    for name, digest in installed.SOURCE_DIGESTS.items():
        assert hashlib.sha256((full / name).read_bytes()).hexdigest() == digest
    for profile, flags in [('debug', ()), ('release', ('--release',))]:
        for mode, output in enumerate(installed.OUTPUTS):
            result = installed.run(launcher, 'run', full, *flags, '--', *(['mode'] * mode))
            assert (result.stdout, result.stderr) == (output, b''), (profile, mode, result)
        installed.check_manifest(full, profile, archive, pin)
        installed.check_text_delivery(launcher, work, profile, flags, archive, pin)

    assert installed.run(launcher, 'run', ordinary).stdout == b'84'
    installed.check_manifest(ordinary, 'debug', None, None)
    combined = work / 'combined'
    shutil.copytree(ordinary, combined, ignore=shutil.ignore_patterns('.scpp', 'build'))
    (combined / 'main.phs').write_text('''
async function number(): int {await async_sleep_ms(1);return 42;}
$table mixed=[]; $table["selected"]=async_wait(number()); echo (int)$table["selected"];
''')
    assert installed.run(launcher, 'run', combined).stdout == b'42'
    manifest = json.loads((combined / '.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)] and manifest['private_cooperative_pin'] == pin

    async_only = work / 'async-only'
    installed.run(*args, async_only, '--cooperative-async')
    assert installed.run(async_only / 'scpp', 'run', full).stdout == installed.SUCCESS

    legacy = installed.stage(work / 'without-async', '--profile=private-boxed-string-keys-v2')
    installed.run('php8.5', legacy.parent / 'publish_text.php')
    assert installed.run(legacy, 'run', ordinary).stdout == b'84'
    installed.rejected(legacy, full, b'Unpublished async result')
    assert installed.run(launcher, 'run', full).stdout == installed.SUCCESS

    private_call = work / 'private-call'
    shutil.copytree(ordinary, private_call, ignore=shutil.ignore_patterns('.scpp', 'build'))
    (private_call / 'main.phs').write_text('\\cooperative_scheduler\\timer_ready(41);\n')
    installed.rejected(launcher, private_call, b'Unknown function')
    assert not (generation / 'module.json').exists()
    assert 'async' not in json.loads((sdk / 'runtime_2/module.json').read_text())['modules']

    hidden = selection.rename(selection.with_suffix('.retired'))
    try:
        installed.rejected(launcher, full, b'Unavailable in runtime_2: cooperative-word-frames')
        assert installed.run(launcher, 'run', ordinary).stdout == b'84'
    finally:
        hidden.rename(selection)
    contents = archive.read_bytes()
    try:
        archive.write_bytes(contents + b'corrupt')
        installed.rejected(launcher, full, b'Missing or stale private Runtime 2 cooperative archive')
        assert installed.run(launcher, 'run', ordinary).stdout == b'84'
    finally:
        archive.write_bytes(contents)
    stale = json.dumps(dict(receipt, format='private-runtime-2-cooperative-archive-v1')).encode()
    stale_hash = hashlib.sha256(stale).hexdigest()
    stale_generation = selection.parent / stale_hash
    stale_generation.mkdir()
    (stale_generation / 'interface.json').write_bytes(stale)
    (stale_generation / archive.name).hardlink_to(archive)
    try:
        selection.write_text(stale_hash+'\n')
        installed.rejected(launcher, full, b'Incompatible private Runtime 2 cooperative interface')
    finally:
        selection.write_text(pin)

    assert installed.run(launcher, 'run', full).stdout == installed.SUCCESS
    installed.check_manifest(full, 'debug', archive, pin)
    installed.check_host_fault(launcher, work, caller_finally=True)
    print(f'Ordinary relocated SDK passes unchanged managed async in debug/release. Scheduler {archive.stem}.')
    qualify_boxed_async(work / 'boxed-async')



def qualify_boxed_async(work, sdk=None):
    work.mkdir()
    if sdk is None:
        stage = ('bash', installed.REPO / 'runtime_2/stage.sh')
        assembled = work / 'assembled-sdk'
        installed.run(*stage, assembled, '--boxed-sdk', '--cooperative-async')
        installed.run(*stage, assembled, '--boxed-sdk', '--cooperative-async', expected=1)
        sdk = assembled.rename(work / 'relocated boxed async sdk')
        (sdk / 'cooperative').rename(work / 'retired-scheduler-source')
        (sdk / 'json').rename(work / 'retired-json-source')
    selection = sdk / 'compiler/generated/private-cooperative/active'
    pin = selection.read_text()
    runtime = sdk / 'runtime_2'
    catalog = json.loads((runtime / 'module.json').read_bytes())
    assert {'fields', 'filesystem', 'json', 'json-structural'} <= catalog['modules'].keys()
    required_archives = {'private-cooperative', 'json'} | ({'json-document', 'json-reader'} & catalog['modules'].keys())
    project = work / 'combined'
    project.mkdir()
    config = {'name': 'boxed-async', 'entry': 'main.phs', 'sources': ['main.phs', 'producer.phs'],
              'dependencies': {'runtime': {'modules': ['json']}}}
    (project / 'module.json').write_text(json.dumps(config))
    (project / 'main.phs').write_text("""
$prior mixed = ["previous heap-backed destination"];
try { $prior = [async_wait(consume(cli_argc() > 1))]; }
catch (Exception $error) { echo $error->get_message(), "|"; }
echo json_encode($prior);
""")
    (project / 'producer.phs').write_text("""
async function produce(bool $replace): string {
    try { return "heap-backed text delivered from the producer"; }
    finally {
        echo "suspend|";
        await async_sleep_ms(2);
        echo "resume|";
        if ($replace) { throw new Exception("replacement"); }
    }
}
async function consume(bool $replace): string { return await produce($replace); }
""")
    launcher = sdk / 'scpp'
    success = b'suspend|resume|["heap-backed text delivered from the producer"]'
    failure = b'suspend|resume|replacement|["previous heap-backed destination"]'
    modes = [('debug', ()), ('release', ('--release',))]
    warm = {}
    for mode, flags in modes:
        assert installed.run(launcher, 'run', project, *flags).stdout == success
        assert installed.run(launcher, 'run', project, *flags, '--', 'replace').stdout == failure
        generated = project / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert manifest['private_cooperative_pin'] == pin, manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        links = [Path(path) for path in manifest['link_inputs']]
        roots = {path.parent.parent.name for path in links}
        assert required_archives <= roots <= required_archives | {'fields'}, (required_archives, roots)
        for archive in links:
            assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
        executable = installed.installed_build(launcher, project, *flags)
        warm[mode] = {path: hashlib.sha256(path.read_bytes()).digest()
                      for path in (executable, generated / 'llvm-manifest.json')}
    selection.unlink()
    try:
        for mode, flags in modes:
            rejected = installed.run(launcher, 'build', project, *flags, expected=1)
            assert b'Unavailable in runtime_2: cooperative-word-frames' in rejected.stderr, rejected
            for path, digest in warm[mode].items():
                assert hashlib.sha256(path.read_bytes()).digest() == digest, (mode, path)
    finally:
        selection.write_text(pin)
    for _, flags in modes:
        assert installed.run(launcher, 'run', project, *flags).stdout == success
    print(f'Relocated boxed and async SDK passes both modes. Scheduler {pin.strip()}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sdk', type=Path, help='replay the boxed async check on a staged disposable SDK')
    args = parser.parse_args()

    def check(work):
        if args.sdk:
            qualify_boxed_async(work / 'boxed-async', args.sdk.resolve())
        else:
            qualify(work)

    if args.work:
        args.work.mkdir()
        check(args.work.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-installed-async-sdk-') as name:
            check(Path(name))
