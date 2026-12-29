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


def qualify(stage, work, native):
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

    launch = sdk / 'scpp'
    run(['php8.5', sdk / 'publish_text.php'])
    denied = run([launch, 'check', app], check=False)
    assert denied.returncode and b'MT segments unavailable in this runtime' in denied.stderr, denied
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'retired worker sources')
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        binary = Path(run([launch, 'build', *flags, app]).stdout.decode().strip())
        generated = app / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        archive, = map(Path, manifest['link_inputs'])
        assert archive.parent.name == pin, manifest
        linked = run(['readelf', '-d', binary]).stdout
        assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', linked) == [b'libc.so.6'], linked
        verify(binary)
    print(f'Hash grants verified in both modes and wait policies with {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
