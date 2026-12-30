"""Publish the joined Windows Core SDK and reuse the frozen byte and file oracle."""

import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys


def publish(sdk, work):
    def run(script, *args):
        subprocess.run(['php', '-n', sdk / script, *args], check=True, timeout=120)

    run('compiler/metadata/publish.php', sdk / 'compiler/generated',
        '--profile=private-boxed-packed-history-proof-v1', '--cooperative-async')
    run('publish_text.php')
    run('publish_text_archive.php', work / 'text archive', '-O2')
    for module in ('sparse_cursor', 'query', 'form', 'json', 'json_structural', 'filesystem', 'fields'):
        print(f'Publishing {module}', flush=True)
        run(f'publish_{module}.php')


def windows_fixture(source, destination):
    shutil.copytree(source, destination)
    main = destination / 'main.phs'
    data = main.read_bytes()
    check = b'if (fs_is_windows() || !fs_is_link("receipt.link")'
    if data.count(check) != 1:
        raise RuntimeError('Expected exactly one POSIX platform check in the frozen fixture')
    main.write_bytes(data.replace(check, check.replace(b'fs_is_windows()', b'!fs_is_windows()')))


def qualify(source, sdk, work):
    sys.path.insert(0, str(source / 'runtime_2/qualification/core_frozen'))
    import check as frozen

    work.mkdir()
    publish(sdk, work)
    app = work / 'core_fixture'
    windows_fixture(frozen.FIXTURE, app)
    required = set()
    for package in ('fields', 'filesystem', 'form', 'query'):
        root = sdk / 'runtime_2' / package
        pin = json.loads((root / 'module.json').read_bytes())['publication']
        interface = json.loads((root / pin / 'interface.json').read_bytes())
        required.update(root / pin / (digest + '.a') for digest in interface['archives'])
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        product = subprocess.check_output(['php', '-n', sdk / 'scpp', 'build', *flags, app], timeout=120)
        program = Path(os.fsdecode(product.strip()))
        manifest = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
        assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources'))
        assert not any(manifest['adapters'].values()), manifest['adapters']
        assert required <= set(map(Path, manifest['link_inputs'])), manifest['link_inputs']
        headers = subprocess.check_output(['llvm-readobj', '--file-headers', '--coff-imports', program], timeout=15)
        assert b'IMAGE_FILE_MACHINE_AMD64' in headers and b'Magic: 0x20B' in headers
        assert re.findall(rb'^  name: (\S+)', headers.lower(), re.M) == [b'kernel32.dll'], headers
        frozen.verify(program, work)
        print(f'{mode} matched all {len(frozen.CASES)} Windows Core outcomes', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Use native Windows Python with assertions enabled')
    qualify(*(Path(arg).resolve() for arg in sys.argv[1:]))
