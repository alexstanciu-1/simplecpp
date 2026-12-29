"""Qualify checked extraction of the installed inline file_stamp."""

import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


HERE = Path(__file__).resolve().parent
MODULE = {'name': 'stamp_cast', 'general_api': True, 'sources': ['main.phs', 'paths.phs'],
          'dependencies': {'runtime': {'modules': ['filesystem']}}}


def run(*args):
    return subprocess.run(args, capture_output=True, timeout=15, env={**os.environ, 'XDEBUG_MODE': 'off'})


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def qualify(stage, work):
    work.mkdir()
    client = work / 'client'
    client.mkdir()
    (client / 'module.json').write_text(json.dumps(MODULE))
    for source in MODULE['sources']:
        shutil.copyfile(HERE / source, client / source)
    before, selected, missing = (work / name for name in ('before', 'selected', 'missing'))
    before.write_bytes(b'old')
    selected.write_bytes(b'new\0bytes')
    os.utime(before, ns=(-4_000_000_000, -4_000_000_000))
    os.utime(selected, ns=(9_000_000_000, 9_000_000_000))

    filesystem = stage / 'runtime_2/filesystem'
    pin = json.loads((filesystem / 'module.json').read_text())['publication']
    interface = filesystem / pin / 'interface.json'
    assert digest(interface) == pin
    metadata = json.loads(interface.read_text())
    assert metadata['records']['file_stamp'] == {'storage': 'inline-readonly-words-v1', 'fields': ['mtime', 'size']}
    role = metadata['functions']['filesystem_stamp']
    assert (role['result'], role['abi']) == ('result<file_stamp>', 'ordinary-inline-record-v1'), role
    archives = {interface.parent / (identity + '.a') for identity in metadata['archives']}
    assert all(digest(archive) == archive.stem for archive in archives)
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        built = run(stage / 'scpp', 'build', client, *flags)
        assert built.returncode == 0 and not built.stderr, built
        executable = Path(built.stdout.decode().strip())
        generated = client / f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert archives <= set(map(Path, manifest['link_inputs'])), manifest
        assert manifest['format'] == 'scpp-llvm-text-v1', manifest
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
        assert not any(manifest['adapters'].values()), manifest
        unit = (generated / manifest['sources']['stamp_cast/main.phs']).read_text()
        assert 'call i64 @' + role['symbol'] + '(ptr ' in unit
        assert 'define i64 @' + role['symbol'] + '(' not in unit
        for path, expected in [(selected, (0, b'1:9:9', b'')), (missing, (1, b'1:-4:3', b'carrier_no_value\n'))]:
            result = run(executable, before, path)
            assert (result.returncode, result.stdout, result.stderr) == expected, result

    main = client / 'main.phs'
    main.write_text('$stamp file_stamp=["mtime"=>0,"size"=>0]; $copy=(file_stamp)$stamp;')
    wrong = run(stage / 'scpp', 'build', client)
    assert wrong.returncode == 1 and b'Cast to file_stamp requires result<file_stamp>' in wrong.stderr, wrong
    main.write_text('$stamp=(file_stamp)fs_size("missing");')
    wrong = run(stage / 'scpp', 'build', client)
    assert wrong.returncode == 1 and b'Cast to file_stamp requires result<file_stamp>' in wrong.stderr, wrong
    (client / 'module.json').write_text(json.dumps({**MODULE, 'general_api': False}))
    main.write_text('$stamp=(file_stamp)fs_file_stamp("missing");')
    hidden = run(stage / 'scpp', 'build', client)
    assert hidden.returncode == 1 and b'Unknown function: fs_file_stamp' in hidden.stderr, hidden
    print(f'Checked file_stamp cast, rollback, and visibility passed on {pin} in Debug and Release.')


if __name__ == '__main__':
    qualify(*(Path(argument).resolve() for argument in sys.argv[1:]))
