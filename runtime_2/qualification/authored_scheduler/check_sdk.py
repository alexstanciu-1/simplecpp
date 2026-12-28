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


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.work.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-installed-async-sdk-') as name:
            qualify(Path(name))
