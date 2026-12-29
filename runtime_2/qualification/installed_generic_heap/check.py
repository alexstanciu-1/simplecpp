"""Qualify oversized shared Element staging through a detached installed archive."""

import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import rollback

COMMITTED = b'ASBF|2|2|4120|'
RETAINED = b'ASF|1|2'
EXPECTED = (COMMITTED + b'second incoming managed value longer than inline|'
            b'original tail longer than the inline limit|separate right payload longer than inline|42')


def project(path, source, options):
    path.mkdir()
    manifest = {'name': path.name, 'sources': ['main.phs'], 'general_api': True} | options
    (path / 'module.json').write_text(json.dumps(manifest))
    shutil.copyfile(HERE / source, path / 'main.phs')


def verify(sdk, work, sanitize):
    work.mkdir()
    provider = work / 'provider'
    client = work / 'client'
    detached = work / 'detached library'
    retired = work / 'provider unavailable'
    project(provider, 'provider.phs', {'kind': 'library'})
    project(client, 'client.phs', {'dependencies': {'provider': {'path': '../' + detached.name}}})
    built = subprocess.check_output([sdk / 'scpp', 'build', provider], timeout=30)
    shutil.copytree(Path(built.decode().strip()).resolve(), detached)
    provider.rename(retired)
    provider_ir = retired / '.scpp/debug/compiler/generated/library-llvm'
    members = subprocess.check_output(['ar', 't', provider_ir / 'provider.a'], text=True, timeout=5).splitlines()
    units = [provider_ir / (Path(member).stem + '.ll') for member in members]
    pin = json.loads((detached / 'module.json').read_text())['publication']

    for mode, flags in (('debug', ()), ('release', ('--release',))):
        compiled = subprocess.check_output([sdk / 'scpp', 'build', *flags, client], timeout=30)
        executable = Path(compiled.decode().strip())
        result = subprocess.run([executable], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, EXPECTED, b''), result
        generated = client / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert any(Path(link).parent == detached / pin for link in manifest['link_inputs']), manifest
        assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources')), manifest
        assert not any(manifest['adapters'].values()), manifest
        assert any('private constant %physical {i64 4120, i64 8' in ir.read_text()
                   for ir in generated.glob('llvm-*.ll'))

        audit = work / ('faults-' + mode)
        audit.mkdir()
        (audit / 'gen').symlink_to(generated)
        observed = rollback.compile_probe(audit, audit, sanitize, units)
        calls, output = rollback.run(observed, 0)
        assert output == EXPECTED, output
        prior = 0
        for ordinal in range(1, calls + 1):
            _, seen = rollback.run(observed, ordinal)
            assert seen in (b'', RETAINED) or (seen.startswith(COMMITTED) and EXPECTED.startswith(seen)), (ordinal, seen)
            prior += seen == RETAINED
        assert prior, mode
        print(f'{mode} {calls} denials, {prior} prior destinations observed, zero live allocations on {pin}', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.sanitize)
