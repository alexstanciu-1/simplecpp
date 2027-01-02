"""Focused PHS qualification with a staged Runtime 2 SDK and LLVM 2."""
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory


def compile_case(folder: Path, sdk: Path, source: str, diagnostic: str | None = None,
                 *, check_passes: bool = False) -> None:
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (folder / 'module.json').write_text(json.dumps(module))
    (folder / 'main.phs').write_text(source)
    env = dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for stage in ('check', 'build'):
        result = subprocess.run([sdk / 'scpp', stage, folder], env=env, capture_output=True,
                                text=True, timeout=60)
        if diagnostic is None or (stage == 'check' and check_passes):
            if result.returncode or result.stderr:
                raise AssertionError((stage, source, result))
        elif (result.returncode != 1 or result.stdout or not diagnostic or diagnostic not in result.stderr
              or 'Fatal error' in result.stderr):
            raise AssertionError((stage, source, diagnostic, result))


def reject_case(sdk: Path, source: str, diagnostic: str, *, check_passes: bool = False) -> None:
    """Require the same rejection on both paths unless reproducing a build-only gap."""
    with TemporaryDirectory(prefix='phase-b-') as tmp:
        compile_case(Path(tmp), sdk, source, diagnostic, check_passes=check_passes)


def run_case(sdk: Path, source: str, expected: str) -> str:
    """Verify every emitted unit, execute the built program and return its unoptimized IR."""
    with TemporaryDirectory(prefix='phase-b-') as tmp:
        folder = Path(tmp)
        compile_case(folder, sdk, source)
        generated = folder / '.scpp/debug/compiler/generated'
        units = verified_units(generated)
        result = subprocess.run([folder / 'build/debug' / folder.name], cwd=folder,
                                capture_output=True, timeout=5)
        if (result.returncode, result.stdout, result.stderr) != (0, expected.encode(), b''):
            raise AssertionError((source, expected, result))
        return '\n'.join(units.values())


def verified_units(generated: Path) -> dict[str, str]:
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    units = {}
    for name, path in manifest['sources'].items():
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path],
                       check=True, timeout=30)
        units[name] = (generated / path).read_text()
    if not units:
        raise AssertionError(('Missing LLVM units', generated))
    return units
