"""Check confinement and current captures on the frozen Alpha MySQLi package."""

import argparse
import ctypes
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

from fixture import database


HERE = Path(__file__).resolve().parent
COMPILER = 'a3ccce931'
PUBLICATION = '3c5c61781635720b0aa9db48940aafb917b74ca52175df6ebe283d77eaf9a288'
ARCHIVE = '27d488928d7bad53cbc815de07339073752cf804668627af27a6a154422e3b59'
CATALOG = 'b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b'
DENIAL = b'Bound owner must stay confined without aliases of unproven lifetime'
CONTROLS = {
    'immediate_only': ('boxed_execute/main.phs', b'packed|binary|empty|null|failures|retry|zero-args'),
    'retained_only': ('boxed_retained/main.phs', b'retained|binary|empty|null|mismatch|retry'),
}


def sha256(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def run(*command, env=None):
    return subprocess.run(command, env=env, capture_output=True, timeout=30)


def successful(*command, env=None):
    result = run(*command, env=env)
    assert (result.returncode, result.stderr) == (0, b''), (command, result)
    return result.stdout


def project(work, name, source):
    app = work / name
    app.mkdir()
    (app / 'main.phs').write_text(source)
    (app / 'module.json').write_text(json.dumps({
        'name': name, 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': ['mysqli']}},
    }))
    return app


def provider(stage):
    catalog = stage / 'runtime_2/module.json'
    package = catalog.parent / 'mysqli'
    publication = json.loads((package / 'module.json').read_bytes())['publication']
    assert sha256(catalog) == CATALOG and publication == PUBLICATION
    interface = package / publication / 'interface.json'
    assert sha256(interface) == publication and json.loads(interface.read_bytes())['archives'] == [ARCHIVE]
    archive = interface.parent / (ARCHIVE + '.a')
    assert sha256(archive) == ARCHIVE
    roles = json.loads((stage / 'compiler/metadata/mysqli_connector_library.json').read_bytes())
    soname = roles['soname']
    native = Path(os.fsdecode(successful('clang', '--no-default-config', '--target=' + roles['target'],
                                         '-print-file-name=' + soname).strip())).resolve(strict=True)
    connector = ctypes.CDLL(str(native))
    connector.mysql_get_client_info.restype = ctypes.c_char_p
    print(f'MySQLi catalog {CATALOG}; publication {publication}; archive {ARCHIVE}.', flush=True)
    print(f'Connector/C {native}, SHA-256 {sha256(native)}, client {connector.mysql_get_client_info().decode()}.', flush=True)
    print(successful('mariadbd', '--version').decode().strip(), flush=True)
    return archive, soname, native


def build(stage, app, mode, native, env):
    archive, soname, connector = native
    flags = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(successful(stage / 'scpp', 'build', app, *flags, env=env).strip()))
    manifest = json.loads((app / f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1' and str(archive) in manifest['link_inputs']
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not any(manifest['adapters'].values())
    dynamic = successful('readelf', '-d', exe)
    assert set(re.findall(rb'\(NEEDED\).*\[(.*?)\]', dynamic)) == {b'libc.so.6', soname.encode()}
    linked = successful('ldd', exe, env=env).decode()
    match = re.search(r'^\s*' + re.escape(soname) + r' => (\S+) ', linked, flags=re.MULTILINE)
    assert match and Path(match[1]).resolve() == connector, linked
    return exe


def frozen_denials(stage, work, env):
    source = (HERE / 'frozen_capture_switch.phs').read_text()
    head = source.index('$immediate dynamic = ')
    tail = source.index('$number mixed = true;', head)
    for mode in ('debug', 'release'):
        for label, body in (('initial_immediate', source), ('final_immediate', source[:head] + source[tail:])):
            app = project(work, label + '_' + mode, body)
            flags = ('--release',) if mode == 'release' else ()
            denied = run(stage / 'scpp', 'build', app, *flags, env=env)
            statement = 'if (!db_execute($stmt,'
            line = body[:body.index(statement)].count('\n') + 1
            assert denied.returncode == 1 and DENIAL in denied.stderr and f'main.phs:{line}:'.encode() in denied.stderr, denied
            assert not (app / 'build' / mode).exists()
            print(f'{mode} {label}: {denied.stderr.decode().strip()}', flush=True)


def verify(stage, work):
    work.mkdir()
    env = os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'}
    native = provider(stage)
    print(f'Frozen compiler {COMPILER}.', flush=True)
    frozen_denials(stage, work, env)
    executables = []
    for name, (source, expected) in CONTROLS.items():
        app = project(work, name, (HERE / source).read_text())
        for mode in ('debug', 'release'):
            executables.append((name, mode, build(stage, app, mode, native, env), expected))
    with tempfile.TemporaryDirectory(prefix='scpp-mq-switch-') as tmp:
        with database(Path(tmp), env) as sock:
            for name, mode, exe, expected in executables:
                assert successful(exe, sock, env=env) == expected, (name, mode)
                print(f'{mode} {name} passed on the private socket.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
