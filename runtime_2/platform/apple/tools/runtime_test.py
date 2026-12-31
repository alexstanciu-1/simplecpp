"""Verify direct and transitive application dependencies on a disposable installed SDK."""
import json
from pathlib import Path
import shutil
import subprocess
import sys


def check(sdk, fixture, project):
    root = sdk / 'host-tools/runtime'
    receipt = json.loads((root / 'manifest.json').read_text())
    project.mkdir()
    for name in ('module.json', 'main.phs'):
        shutil.copyfile(fixture / name, project / name)

    def build(error=None):
        result = subprocess.run([sdk / 'scpp', 'build', project, '--release'], capture_output=True, timeout=60)
        if error is not None:
            assert result.returncode and error in result.stderr, result
            return
        assert result.returncode == 0, result
        return Path(result.stdout.decode().strip()).resolve(strict=True)

    program = build()
    original = program.read_bytes()
    for name in sorted(receipt['files']):
        dependency = root / name
        absent = root / (name + '.held')
        dependency.rename(absent)
        try:
            build(b'Incompatible SDK runtime dependency')
            assert program.read_bytes() == original
        finally:
            absent.rename(dependency)
        print(name, 'missing file rejected', flush=True)
    assert build().read_bytes() == original
    observed = subprocess.run([program], capture_output=True, timeout=20)
    assert (observed.returncode, observed.stdout) == (0, b'wide selection verified'), observed
    print('Recovered after restoring every packaged runtime dependency', flush=True)


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
