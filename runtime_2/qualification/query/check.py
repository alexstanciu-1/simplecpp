"""Replay published PHP query construction against the detached installed provider."""

import argparse
from contextlib import contextmanager
import hashlib
import json
from pathlib import Path
import subprocess as sp


HERE = Path(__file__).resolve().parent
PUBLISHED = HERE.parents[2] / 'compiler/tests/fixtures/lowered_ir/runtime_module/query.phs'
ADVANCED = (
    b'PSMid!7=old%20valueid!-8=b%2Bc|new|0=0.1&1=1.0E%2B14&2=4.9406564584125E-324'
    b'&3=-0&4=INF&5=-INF&6=NAN|$7%5BA%20B%5D=1.25;$7%5B4%5D=0;$7%5Bblank%5D=;last=x%00y'
    b'|page=1|286|old|http_build_query(): expected a mixed table with scalar or table entries'
)
WARNING = b'Warning: unexpected NAN value was coerced to string\n'
FIXTURE = 'return check_query_bindings();'


def run(*args):
    return sp.run(args, capture_output=True, timeout=30)


def app(work, name, source, helper=None):
    project = work / name
    project.mkdir()
    (project / 'main.phs').write_text(source)
    files = ['main.phs']
    if helper is not None:
        files += ['query.phs']
        (project / 'query.phs').write_text(helper)
    (project / 'module.json').write_text(json.dumps({
        'name': name.replace('-', '_'), 'general_api': True, 'sources': files,
    }))
    return project


def package(stage, packed):
    root = stage / 'runtime_2/query'
    pin = json.loads((root / 'module.json').read_bytes())['publication']
    generation = root / pin
    data = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(data).hexdigest() == pin
    interface = json.loads(data)
    assert len(interface['functions']) == (40 if packed else 36), interface
    services = set(interface['services'])
    assert {'canonical-string', 'r2.format_query_binary64'} <= services, interface
    assert ('boxed-table-archive-v1' in services) == packed, interface
    assert 'collections' in interface['requires'], interface
    archives = {generation / (digest + '.a') for digest in interface['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return archives


@contextmanager
def detach(stage):
    paths = [path for path in (stage / 'query', stage / 'query-build/source') if path.exists()]
    try:
        for path in paths:
            path.rename(path.with_name(path.name + '-detached'))
        yield
    finally:
        for path in paths:
            moved = path.with_name(path.name + '-detached')
            if moved.exists():
                moved.rename(path)


def observe(executable, expected):
    result = run(executable)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


def build(stage, project, mode, archives, *, query_used=True):
    options = ('--release',) if mode == 'release' else ()
    result = run(stage / 'scpp', 'build', *options, project)
    assert result.returncode == 0 and not result.stderr, result
    generated = project / '.scpp' / mode / 'compiler' / 'generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    links = {Path(path) for path in manifest['link_inputs']}
    if query_used:
        assert archives <= links, manifest
    else:
        assert archives.isdisjoint(links), manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), manifest
    assert not any(manifest['adapters'].values()) and not list(generated.glob('*.cpp')), manifest
    binary = Path(result.stdout.decode().strip())
    linked = run('readelf', '-d', binary)
    assert b'libstdc++' not in linked.stdout and b'libc++' not in linked.stdout, linked
    return binary


def verify(stock, packed, work, native, native_advanced):
    work.mkdir()
    source = PUBLISHED.read_text()
    fixtures = {
        stock: app(work, 'typed', FIXTURE, ''.join(line for line in source.splitlines(keepends=True) if '$box' not in line)),
        packed: app(work, 'published', FIXTURE, source),
    }
    advanced = app(work, 'advanced', (HERE / 'advanced.phs').read_text())
    plain = app(work, 'plain', 'echo 7;')
    denied = {
        stock: app(work, 'denied-stock', 'http_build_query(7);'),
        packed: app(work, 'denied-packed', '$value dynamic = []; http_build_query($value);'),
    }
    if native:
        observe(native, (0, b'', b''))
    if native_advanced:
        observe(native_advanced, (0, ADVANCED, WARNING))

    for stage, project in fixtures.items():
        archives = package(stage, stage == packed)
        with detach(stage):
            for mode in ('debug', 'release'):
                observe(build(stage, project, mode, archives), (0, b'', b''))
                observe(build(stage, plain, mode, archives, query_used=False), (0, b'7', b''))
                if stage == packed:
                    observe(build(stage, advanced, mode, archives), (0, ADVANCED, WARNING))
                print(f'{stage.name} {mode} detached query archive verified', flush=True)
            result = run(stage / 'scpp', 'check', denied[stage])
            assert result.returncode == 1 and b'Unsupported first argument type for http_build_query' in result.stderr, result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stock', type=Path)
    parser.add_argument('packed', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    parser.add_argument('--native-advanced', type=Path)
    args = parser.parse_args()
    verify(args.stock.resolve(), args.packed.resolve(), args.work.resolve(), args.native, args.native_advanced)
