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
COMBINED = b'immediate|retained|rebind-kept|retry|immediate-again|closed'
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


def follow_up(stage, work, env):
    source = (HERE / 'frozen_capture_switch.phs').read_text()
    start = 'db_execute($stmt, "idsb", $immediate)'
    arbitrary = project(work, 'arbitrary_call', source.replace(start, 'observe_statement($stmt)') + '''
function observe_statement(const mysqli_stmt &$stmt): bool { return true; }
''')
    lookalike = project(work, 'lookalike_call', source.replace('if (!' + start,
        '$types string = "idsb";\nif (!imitation\\db_execute($stmt, $types, $immediate)'))
    (lookalike / 'imitation.phs').write_text(r'''namespace imitation;
function db_execute(const \mysqli_stmt &$stmt, const string &$types, dynamic $values): bool { return true; }
''')
    manifest = lookalike / 'module.json'
    data = json.loads(manifest.read_bytes())
    data['sources'].append('imitation.phs')
    manifest.write_text(json.dumps(data))
    for rejected in (arbitrary, lookalike):
        denied = run(stage / 'scpp', 'check', rejected, env=env)
        assert denied.returncode == 1 and DENIAL in denied.stderr, denied
    named = project(work, 'named_call', source.replace(start, 'db_execute(values: $immediate, stmt: $stmt, types: "idsb")'))
    denied = run(stage / 'scpp', 'check', named, env=env)
    assert denied.returncode == 1 and b'Named arguments require a direct source function' in denied.stderr, denied
    print('Follow-up confines arbitrary calls, the user lookalike, and the unsupported named call.', flush=True)
    return project(work, 'capture_switch', source)


def observe_switch(exe, sock, hook, env, mode):
    for reason, status, count in (('invalid', 0, 0), ('allocate', 1, 1)):
        result = run(exe, sock, reason, env=env | {'LD_PRELOAD': str(hook), 'SCPP_MYSQLI_SWITCH_OBSERVER': reason})
        trace = (f'1 statement, 4 live binds, 4 executions, 4 results, 4/4 captures, '
                 f'1/1 descriptors, 1 close, {count} rebind denial\n').encode()
        if status:
            trace = b'allocation_failed\n' + trace
        assert (result.returncode, result.stdout, result.stderr) == (status, COMBINED, trace), (mode, reason, result)
        print(f'{mode} {reason}: {trace.decode().strip()}', flush=True)


def verify(stage, work, candidate=None):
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
    combined = []
    if candidate is not None:
        assert candidate != stage
        print('Follow-up compiler using the unchanged frozen catalog and archive.', flush=True)
        candidate_native = provider(candidate)
        app = follow_up(candidate, work, env)
        for mode in ('debug', 'release'):
            combined.append((mode, build(candidate, app, mode, candidate_native, env)))
    hook = work / 'capture-observer.so'
    if combined:
        successful('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC',
                   HERE / 'frozen_capture_switch_interpose.c', '-ldl', '-o', hook)
    with tempfile.TemporaryDirectory(prefix='scpp-mq-switch-') as tmp:
        with database(Path(tmp), env) as sock:
            for name, mode, exe, expected in executables:
                assert successful(exe, sock, env=env) == expected, (name, mode)
                print(f'{mode} {name} passed on the private socket.', flush=True)
            for mode, exe in combined:
                observe_switch(exe, sock, hook, env, mode)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--candidate-sdk', type=Path, help='independently staged follow-up compiler')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.candidate_sdk.resolve() if args.candidate_sdk else None)
