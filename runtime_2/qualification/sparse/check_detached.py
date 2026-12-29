"""Check the sparse provider pin after relocating an ordinary installed SDK."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil

from check import HERE, invoke
from check_cursor import verify_ir
from check_installed import installed, published, verify_links


def project(path, manifest, source):
    path.mkdir()
    (path / 'module.json').write_text(json.dumps(manifest))
    (path / 'main.phs').write_text(source)


def build(stage, app, options=()):
    result = invoke(stage / 'scpp', 'build', app, *options)
    assert result.returncode == 0, result
    return Path(result.stdout.decode().strip())


def verify_output(program, expected):
    run = invoke(program)
    assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run


def verify_pin(stage, path, pin):
    manifest = json.loads(path.read_bytes())
    assert manifest['private_sparse_cursor_pin'] == pin, manifest
    verify_links(stage, manifest)
    units = []
    for key in ('detached_sparse/main.phs', f'runtime-sparse-cursor/{pin}/table.phs'):
        filename = manifest['sources'][key]
        contents = (path.parent / filename).read_bytes()
        assert hashlib.sha256(contents).hexdigest() == manifest['artifacts'][filename], key
        units.append(contents.decode())
    verify_ir(*units, kinds=('private_rows',))


def verify(stage, work, installed_sdk=False):
    work.mkdir(parents=True)
    publishing = work / 'publishing-sdk'
    shutil.copytree(stage, publishing)
    app = work / 'sparse-app'
    project(app, {
        'name': 'detached_sparse', 'general_api': True, 'entry': 'main.phs',
        'sources': ['main.phs'], 'dependencies': {'runtime': {'modules': ['sparse-cursor']}},
    }, (HERE / 'detached_client.phs').read_text())
    _, pin = installed(publishing) if installed_sdk else published(publishing, app)
    (publishing / 'sparse-cursor-source.phs').unlink()
    (publishing / 'publish_sparse_cursor.php').unlink()
    sdk = work / 'relocated SDK'
    publishing.rename(sdk)

    modes = (('debug', ()), ('release', ('--release',)))
    prior = {}
    for mode, options in modes:
        program = build(sdk, app, options)
        verify_output(program, b'5:15')
        path = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        verify_pin(sdk, path, pin)
        prior[mode] = (program, program.read_bytes(), path, path.read_bytes())

    author = work / 'archive-author'
    project(author, {
        'name': 'runtime-sparse-cursor', 'kind': 'library', 'sources': ['main.phs'],
    }, 'export function ordinary_scalar(): int {return 7;}\n')
    archive = build(sdk, author)
    provider = sdk / 'runtime_2/sparse-cursor'
    saved_provider = work / 'source-provider'
    provider.rename(saved_provider)
    try:
        shutil.copytree(archive, provider)
        consumer = work / 'ordinary-app'
        project(consumer, {
            'name': 'archive_consumer', 'entry': 'main.phs', 'sources': ['main.phs'],
            'dependencies': {'runtime-sparse-cursor': {'path': str(provider)}},
        }, 'echo ordinary_scalar();\n')
        verify_output(build(sdk, consumer), b'7')

        for mode, options in modes:
            result = invoke(sdk / 'scpp', 'build', app, *options)
            assert result.returncode == 1 and b'Expected an installed Runtime 2 sparse cursor provider' in result.stderr, result
            program, binary, path, manifest = prior[mode]
            assert program.read_bytes() == binary and path.read_bytes() == manifest, mode
            verify_output(program, b'5:15')
    finally:
        if provider.exists():
            provider.rename(work / 'detached-ordinary-archive')
        saved_provider.rename(provider)

    for mode, options in modes:
        program, binary, path, manifest = prior[mode]
        assert build(sdk, app, options) == program, mode
        assert program.read_bytes() == binary and path.read_bytes() == manifest, mode
        verify_output(program, b'5:15')

    print('Relocated sparse source and ordinary archive denial passed both profiles')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--installed', action='store_true', help='Require the SDK installer to have published sparse cursors')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.installed)
