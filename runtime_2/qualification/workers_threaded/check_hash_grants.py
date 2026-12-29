"""Check joined reads and writes over canonical insertion-ordered hashes."""

import argparse
import json
from pathlib import Path
import re
import shutil

from check import FIXTURE, run


CASES = (
    (0, b'1004:31|11:9:11', b''),
    (0, b'2048:2052|3:4:9', b''),
    (1, b'777:888|1', b'Overlapping read and write segments\n'),
    (1, b'777:888|1', b'Segment bounds\n'),
    (0, b'16:20|11:9:11', b''),
    (0, b'0:31|11:9:11', b''),
    (0, b'1:329|22:17', b''),
    (1, b'91:92|17:17', b'Overlapping read and write segments\n'),
    (0, b'2:1|22:17', b''),
)


def verify(binary):
    for wait in ('active', 'sleep'):
        for mode, expected in enumerate(CASES):
            seen = run([binary, *(['arg'] * mode)], env={'SCPP_MT_WAIT': wait}, check=False)
            assert (seen.returncode, seen.stdout, seen.stderr) == expected, (wait, mode, seen)


def check_scalar(binary, expected):
    for wait in ('active', 'sleep'):
        seen = run([binary], env={'SCPP_MT_WAIT': wait})
        assert (seen.stdout, seen.stderr) == (expected, b''), (wait, seen)


def build(launcher, app, pin, mode):
    flags = ['--release'] if mode == 'release' else []
    binary = Path(run([launcher, 'build', *flags, app]).stdout.decode().strip())
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    archive, = map(Path, manifest['link_inputs'])
    assert archive.parent.name == pin, manifest
    linked = run(['readelf', '-d', binary]).stdout
    assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', linked) == [b'libc.so.6'], linked
    return binary


def qualify(stage, work, native, native_byte):
    work.mkdir()
    sdk = Path(shutil.copytree(stage, work / 'relocated worker SDK', symlinks=True))
    app = work / 'consumer'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({
        'name': 'worker-hash', 'entry': 'main.phs', 'sources': ['main.phs', 'worker.phs'],
        'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    shutil.copyfile(FIXTURE / 'hash_grants.phs', app / 'main.phs')
    shutil.copyfile(FIXTURE / 'hash_grants_worker.phs', app / 'worker.phs')
    if native is not None:
        verify(native)
    if native_byte is not None:
        check_scalar(native_byte, b'7:8|7:3')

    launch = sdk / 'scpp'
    run(['php8.5', sdk / 'publish_text.php'])
    denied = run([launch, 'check', app], check=False)
    assert denied.returncode and b'MT segments unavailable in this runtime' in denied.stderr, denied
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'retired worker sources')
    for mode in ('debug', 'release'):
        verify(build(launch, app, pin, mode))
    for filename, expected in (
        ('byte_hash_grants', b'7:8|7:3'),
        ('scalar_hash_grants', b'3:15|true:false|7:3'),
        ('extended_scalar_hash_grants', b'2:7|true:true|-5:3'),
    ):
        project = work / filename
        project.mkdir()
        (project / 'module.json').write_text(json.dumps({
            'name': filename, 'entry': 'main.phs', 'sources': ['main.phs'],
            'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}},
        }))
        shutil.copyfile(FIXTURE / (filename + '.phs'), project / 'main.phs')
        for mode in ('debug', 'release'):
            check_scalar(build(launch, project, pin, mode), expected)
    print(f'Hash grants verified in both modes and wait policies with {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    parser.add_argument('--native-byte', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None,
            args.native_byte.resolve() if args.native_byte else None)
