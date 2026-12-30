"""Replay the joined frozen Core cases with the native Mach-O dependency inspector."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


def check(source, sdk, work):
    sys.path.insert(0, str(source / 'runtime_2/qualification/core_frozen'))
    import check as frozen

    work.mkdir()
    app = work / 'core_fixture'
    shutil.copytree(frozen.FIXTURE, app)
    required = set()
    for package in ('fields', 'filesystem', 'form', 'query'):
        root = sdk / 'runtime_2' / package
        pin = json.loads((root / 'module.json').read_text())['publication']
        interface = json.loads((root / pin / 'interface.json').read_text())
        required.update(str(root / pin / (digest + '.a')) for digest in interface['archives'])
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        built = subprocess.check_output([sdk / 'scpp', 'build', *flags, app], timeout=90)
        executable = Path(os.fsdecode(built.strip()))
        manifest = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources')), manifest
        assert not any(manifest['adapters'].values()), manifest
        assert required <= set(manifest['link_inputs']), manifest['link_inputs']
        libraries = subprocess.check_output(['xcrun', 'otool', '-L', executable], text=True, timeout=15)
        print(libraries, flush=True)
        assert [line.split()[0] for line in libraries.splitlines()[1:]] == ['/usr/lib/libSystem.B.dylib']
        frozen.verify(executable, work)
        print(f'{mode} matched all {len(frozen.CASES)} unchanged Core outcomes', flush=True)


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
